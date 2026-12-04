<?php

declare(strict_types=1);

namespace App\Customers\Form;

use AIC\Component\Domain\GuardFields;
use AIC\Database\Contracts\QueryException;
use AIC\Http\Domain\InputValues;
use AIC\Session\Contracts\Session;
use App\Customers\Entity\Customer;
use App\Customers\Repository\CustomerRecordRepository;
use App\Customers\Service\BoughtVehicles;
use App\Customers\Service\CustomerRecords;
use App\Staff\Entity\PageOutcome;
use App\Staff\Form\StaffSeals;
use App\Staff\Service\StaffNotices;
use LogicException;
use RuntimeException;

/**
 * Deleting a customer: the page that asks first, and the delete itself, which leaves a notice for the list and goes
 * there (303). A customer who bought a vehicle stays: the sale holds the record, so the page says so instead and a
 * delete posted anyway answers 422.
 */
final readonly class CustomerDeletes
{
    /**
     * @param CustomerRecords          $customerRecords          The route's customer and the 404 and 400 pages.
     * @param CustomerRecordRepository $customerRecordRepository Deletes the customer.
     * @param StaffSeals               $staffSeals               Checks the form's envelope.
     * @param BoughtVehicles           $boughtVehicles           Whether the customer bought anything.
     * @param CustomerDeleteForm       $customerDeleteForm       The delete page, which names the dealership (#23).
     * @param StaffNotices             $staffNotices             Leaves the delete's notice for the list.
     */
    public function __construct(
        private CustomerRecords $customerRecords,
        private CustomerRecordRepository $customerRecordRepository,
        private StaffSeals $staffSeals,
        private BoughtVehicles $boughtVehicles,
        private CustomerDeleteForm $customerDeleteForm,
        private StaffNotices $staffNotices = new StaffNotices(),
    ) {
    }

    /**
     * @param InputValues $inputValues A request for a customer's delete page, as values.
     * @param GuardFields $guardFields The form's CSRF token and honeypot.
     *
     * @throws RuntimeException When the customer, its purchases or the dealership's name cannot be read (`QueryException`).
     * @throws LogicException   When the envelope cannot be sealed, or a key does not fit the theme.
     *
     * @return PageOutcome The page that asks first, or that says a customer who bought stays; or 404.
     */
    public function confirm(InputValues $inputValues, GuardFields $guardFields): PageOutcome
    {
        $customer = $this->customerRecords->find($inputValues);

        if (!$customer instanceof Customer) {
            return $this->customerRecords->missing();
        }

        return $this->customerDeleteForm->page($guardFields, $customer, $this->bought($customer), 200);
    }

    /**
     * @param Customer    $customer    The customer the route names, as stored.
     * @param InputValues $inputValues The posted delete form.
     * @param GuardFields $guardFields The form's CSRF token and honeypot, to show it again.
     * @param Session     $session     The visitor's session, for the delete's notice.
     *
     * @throws RuntimeException When the customer cannot be read or deleted, for any reason but a sale recorded since the
     *                          check, or the dealership's name cannot be read.
     * @throws LogicException   When the envelope cannot be sealed, or a key does not fit the theme.
     *
     * @return PageOutcome 303 to the list; the delete page again as 422 for a customer who bought; 400 for an envelope
     *                     that is not this customer's; or 404, also when the customer went meanwhile.
     */
    public function delete(
        Customer $customer,
        InputValues $inputValues,
        GuardFields $guardFields,
        Session $session,
    ): PageOutcome {
        if (!$this->staffSeals->holds($inputValues, $customer->path())) {
            return $this->customerRecords->refused();
        }

        if ($this->bought($customer)) {
            return $this->customerDeleteForm->page($guardFields, $customer, true, 422);
        }

        return $this->removed($guardFields, $session, $customer);
    }

    /**
     * @param GuardFields $guardFields The form's CSRF token and honeypot, to show it again.
     * @param Session     $session     The visitor's session, for the delete's notice.
     * @param Customer    $customer    The customer, who bought nothing when it was checked.
     *
     * @throws RuntimeException When the customer cannot be deleted, for any reason but a sale recorded since the check, or
     *                          the dealership's name cannot be read.
     * @throws LogicException   When the envelope cannot be sealed, or a key does not fit the theme.
     *
     * @return PageOutcome 303 to the list; 422 when a sale landed since the check; or 404 when the customer went.
     */
    private function removed(GuardFields $guardFields, Session $session, Customer $customer): PageOutcome
    {
        try {
            $deleted = $this->customerRecordRepository->delete($customer->id);
        } catch (QueryException $queryException) {
            // A sale recorded since the check holds the row by its foreign key.
            if (!$this->bought($customer)) {
                throw $queryException;
            }

            return $this->customerDeleteForm->page($guardFields, $customer, true, 422);
        }

        if (!$deleted) {
            return $this->customerRecords->missing();
        }

        $this->staffNotices->keep($session, 'Deleted ' . $customer->customerDetails->name . "'s record.");

        return new PageOutcome(303, 'Deleted', Customer::PAGES);
    }

    /**
     * @param Customer $customer A customer.
     *
     * @throws QueryException When the purchases cannot be read.
     *
     * @return bool Whether they bought a vehicle.
     */
    private function bought(Customer $customer): bool
    {
        return $this->boughtVehicles->bought($customer) !== [];
    }
}

<?php

declare(strict_types=1);

namespace App\Customers\Form;

use AIC\Component\Domain\GuardFields;
use AIC\Database\Contracts\QueryException;
use AIC\Http\Domain\InputValues;
use AIC\Session\Contracts\Session;
use App\Customers\Entity\Customer;
use App\Customers\Repository\CustomerRecordRepository;
use App\Customers\Service\CustomerRecords;
use App\Staff\Entity\PageOutcome;
use App\Staff\Form\StaffSeals;
use App\Staff\Service\StaffNotices;
use LogicException;

/**
 * The customer form's flows: the blank form, a new customer checked and made, a stored one's form, and that form
 * checked and saved. A refusal shows the form again as 422 with what was typed; a save leaves a notice and goes to
 * the customer (303).
 */
final readonly class CustomerSaves
{
    /**
     * @param CustomerRecords          $customerRecords          The route's customer and the 404 and 400 pages.
     * @param CustomerRecordRepository $customerRecordRepository Saves the customer.
     * @param CustomerChecks           $customerChecks           Checks the form.
     * @param CustomerForm             $customerForm             The form's page.
     * @param StaffSeals               $staffSeals               Checks an edit form's envelope.
     * @param CustomerEntries          $customerEntries          Fills the form.
     * @param StaffNotices             $staffNotices             Leaves the save's notice.
     */
    public function __construct(
        private CustomerRecords $customerRecords,
        private CustomerRecordRepository $customerRecordRepository,
        private CustomerChecks $customerChecks,
        private CustomerForm $customerForm,
        private StaffSeals $staffSeals,
        private CustomerEntries $customerEntries = new CustomerEntries(),
        private StaffNotices $staffNotices = new StaffNotices(),
    ) {
    }

    /**
     * @param GuardFields $guardFields The form's CSRF token and honeypot.
     *
     * @throws LogicException When a key does not fit the theme.
     *
     * @return PageOutcome The blank form.
     */
    public function start(GuardFields $guardFields): PageOutcome
    {
        return $this->customerForm->page($guardFields, $this->customerEntries->blank(), [], '', 200);
    }

    /**
     * @param InputValues $inputValues The posted new customer.
     * @param GuardFields $guardFields The form's CSRF token and honeypot, to show it again.
     * @param Session     $session     The visitor's session, for the save's notice.
     *
     * @throws QueryException When the customers cannot be read or written.
     * @throws LogicException When a key does not fit the theme.
     *
     * @return PageOutcome 303 to the new customer, or the form again as 422.
     */
    public function create(InputValues $inputValues, GuardFields $guardFields, Session $session): PageOutcome
    {
        $customerEntry = $this->customerEntries->posted($inputValues);
        $errors = $this->customerChecks->errors($customerEntry, 0);

        if ($errors !== []) {
            return $this->customerForm->page($guardFields, $customerEntry, $errors, '', 422);
        }

        $id = $this->customerRecordRepository->create($this->customerChecks->details($customerEntry));

        if ($id === null) {
            return $this->customerForm->page($guardFields, $customerEntry, ['email' => CustomerChecks::EMAIL_TAKEN], '', 422);
        }

        return $this->saved($session, Customer::PAGES . '/' . $id, 'Added this customer.');
    }

    /**
     * @param InputValues $inputValues A request for a customer's edit form, as values.
     * @param GuardFields $guardFields The form's CSRF token and honeypot.
     *
     * @throws QueryException When the customer cannot be read.
     * @throws LogicException When the envelope cannot be sealed, or a key does not fit the theme.
     *
     * @return PageOutcome The form filled from the customer, or 404.
     */
    public function edit(InputValues $inputValues, GuardFields $guardFields): PageOutcome
    {
        $customer = $this->customerRecords->find($inputValues);

        if (!$customer instanceof Customer) {
            return $this->customerRecords->missing();
        }

        return $this->customerForm->page($guardFields, $this->customerEntries->filled($customer), [], $customer->path(), 200);
    }

    /**
     * @param Customer    $customer    The customer the route names, as stored.
     * @param InputValues $inputValues The posted edit form.
     * @param GuardFields $guardFields The form's CSRF token and honeypot, to show it again.
     * @param Session     $session     The visitor's session, for the save's notice.
     *
     * @throws QueryException When the customers cannot be read or written.
     * @throws LogicException When the envelope cannot be sealed, or a key does not fit the theme.
     *
     * @return PageOutcome 303 to the customer; the form again as 422; 400 for an envelope that is not this customer's;
     *                     or 404 when the customer went meanwhile.
     */
    public function update(
        Customer $customer,
        InputValues $inputValues,
        GuardFields $guardFields,
        Session $session,
    ): PageOutcome {
        $path = $customer->path();

        if (!$this->staffSeals->holds($inputValues, $path)) {
            return $this->customerRecords->refused();
        }

        $customerEntry = $this->customerEntries->posted($inputValues);
        $errors = $this->customerChecks->errors($customerEntry, $customer->id);

        if ($errors !== []) {
            return $this->customerForm->page($guardFields, $customerEntry, $errors, $path, 422);
        }

        return $this->changed($guardFields, $session, $customer, $customerEntry);
    }

    /**
     * @param GuardFields   $guardFields   The form's CSRF token and honeypot, to show it again.
     * @param Session       $session       The visitor's session, for the save's notice.
     * @param Customer      $customer      The customer as stored.
     * @param CustomerEntry $customerEntry What was posted, found valid.
     *
     * @throws QueryException When the customer cannot be written for any reason but an email taken meanwhile.
     * @throws LogicException When the envelope cannot be sealed, or a key does not fit the theme.
     *
     * @return PageOutcome 303 to the customer; the form again as 422 when another save took the email since the
     *                     check; or 404 when the customer went meanwhile.
     */
    private function changed(
        GuardFields $guardFields,
        Session $session,
        Customer $customer,
        CustomerEntry $customerEntry,
    ): PageOutcome {
        $customerDetails = $this->customerChecks->details($customerEntry);

        try {
            $updated = $this->customerRecordRepository->update($customer->id, $customerDetails);
        } catch (QueryException $queryException) {
            if (!$this->customerRecordRepository->taken($customerDetails->email, $customer->id)) {
                throw $queryException;
            }

            $errors = ['email' => CustomerChecks::EMAIL_TAKEN];

            return $this->customerForm->page($guardFields, $customerEntry, $errors, $customer->path(), 422);
        }

        if (!$updated) {
            return $this->customerRecords->missing();
        }

        return $this->saved($session, $customer->path(), 'Saved your changes.');
    }

    /**
     * @param Session $session The session of the post that saved.
     * @param string  $path    The customer's path.
     * @param string  $message The notice its page shows.
     *
     * @throws LogicException Never in practice: a redirect's outcome fills no region.
     *
     * @return PageOutcome 303 to the customer.
     */
    private function saved(Session $session, string $path, string $message): PageOutcome
    {
        $this->staffNotices->keep($session, $message);

        return new PageOutcome(303, 'Saved', $path);
    }
}

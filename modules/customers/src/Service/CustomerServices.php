<?php

declare(strict_types=1);

namespace App\Customers\Service;

use AIC\Entity\Application\EntityStore;
use AIC\Form\Application\EnvelopeCodec;
use AIC\Module\Attribute\Tagged;
use App\Customers\Contracts\CustomerPurchases;
use App\Customers\Form\CustomerChecks;
use App\Customers\Form\CustomerDeleteForm;
use App\Customers\Form\CustomerDeletes;
use App\Customers\Form\CustomerForm;
use App\Customers\Form\CustomerSaves;
use App\Customers\Repository\CustomerRecordRepository;
use App\Staff\Contracts\DealershipNames;
use App\Staff\Form\StaffSeals;
use App\Staff\Service\StaffDealership;
use App\Staff\Service\StaffPages;
use App\Staff\Service\StaffPanels;

/**
 * The factory the manifest names for the customer record's services, each built from the entity store, the envelope
 * codec and the `CustomerPurchases` plugins, so the generated handler parts make one call apiece
 * rather than each writing out the graph the controllers share (gate:14).
 */
final readonly class CustomerServices
{
    /**
     * @param EntityStore              $entityStore              The entity store.
     * @param EnvelopeCodec            $envelopeCodec            Seals and opens envelopes with the app secret.
     * @param CustomerRecordRepository $customerRecordRepository Reads and writes a customer at a time.
     * @param list<object>             $customerPurchases        The `CustomerPurchases` plugins, in tag order (`#[Tagged]`).
     * @param list<object>             $dealershipNames          The `DealershipNames` plugins (`#[Tagged]`), which name
     *                                                           the dealership on the record and the delete page.
     */
    public function __construct(
        private EntityStore $entityStore,
        private EnvelopeCodec $envelopeCodec,
        private CustomerRecordRepository $customerRecordRepository,
        #[Tagged(CustomerPurchases::class)]
        private array $customerPurchases,
        #[Tagged(DealershipNames::class)]
        private array $dealershipNames,
    ) {
    }

    /**
     * @return CustomerSaves The form's flows.
     */
    public function customerSaves(): CustomerSaves
    {
        $customerRecordRepository = $this->customerRecordRepository;
        $staffPanels = $this->staffPanels();
        $staffSeals = new StaffSeals($this->envelopeCodec);

        return new CustomerSaves(
            new CustomerRecords($customerRecordRepository, $staffPanels),
            $customerRecordRepository,
            new CustomerChecks($customerRecordRepository),
            new CustomerForm($staffPanels, $staffSeals),
            $staffSeals,
        );
    }

    /**
     * @return CustomerDeletes The delete's flows.
     */
    public function customerDeletes(): CustomerDeletes
    {
        $staffSeals = new StaffSeals($this->envelopeCodec);
        $staffPanels = $this->staffPanels();
        $customerRecordRepository = $this->customerRecordRepository;
        $customerRecords = new CustomerRecords($customerRecordRepository, $staffPanels);

        return new CustomerDeletes(
            $customerRecords,
            $customerRecordRepository,
            $staffSeals,
            $this->boughtVehicles(),
            new CustomerDeleteForm($staffPanels, $staffSeals, $this->staffDealership()),
        );
    }

    /**
     * @return CustomerRecords The route's customer, and the customer pages' 404 and 400 pages.
     */
    public function customerRecords(): CustomerRecords
    {
        return new CustomerRecords($this->customerRecordRepository, $this->staffPanels());
    }

    /**
     * @return CustomerCards The customer's page.
     */
    public function customerCards(): CustomerCards
    {
        return new CustomerCards($this->customerRecords(), $this->staffPanels(), $this->boughtVehicles(), $this->staffDealership());
    }

    /**
     * @return BoughtVehicles Asks the `CustomerPurchases` plugins what a customer bought.
     */
    private function boughtVehicles(): BoughtVehicles
    {
        return new BoughtVehicles($this->entityStore, $this->customerPurchases);
    }

    /**
     * @return StaffDealership The dealership's name, from the first `DealershipNames` plugin.
     */
    private function staffDealership(): StaffDealership
    {
        return new StaffDealership($this->entityStore, $this->dealershipNames);
    }

    /**
     * @return StaffPanels The customer pages' frame in the staff pages' regions.
     */
    private function staffPanels(): StaffPanels
    {
        return new StaffPanels(new StaffPages(), 'customer');
    }
}

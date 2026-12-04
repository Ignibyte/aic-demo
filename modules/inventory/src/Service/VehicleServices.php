<?php

declare(strict_types=1);

namespace App\Inventory\Service;

use AIC\Entity\Application\EntityStore;
use AIC\Module\Attribute\Tagged;
use App\Brochures\Service\Brochures;
use App\Finance\Contracts\FinanceRates;
use App\Finance\Service\DealershipRates;
use App\Inventory\Contracts\VehiclePanel;
use App\Inventory\Contracts\VehicleSales;
use App\Inventory\Form\VehicleChecks;
use App\Inventory\Form\VehicleSaves;
use App\Inventory\Repository\VehicleRecordRepository;
use App\Photos\Service\PhotoGalleries;
use App\Staff\Form\StaffSeals;
use App\Staff\Service\StaffPages;
use App\Staff\Service\StaffPanels;

/**
 * The factory the manifest names for the vehicle record's services: each from the entity store, the vehicle's
 * repository, the envelope seal and the `VehicleSales` plugins, with photos' gallery for the vehicle's photos (#16).
 * The build splits the module's handlers into parts and each part builds what its controllers take, so a graph the
 * controllers share would be written out in every part; through here each part makes one call. Its products also
 * reach the classes the wiring builds: `VehiclePhotoForms` takes `vehicleRecords()` and `vehicleCards()`, and the
 * delete's, the row's and the bulk edit's flows take `vehicleRecords()` and `soldVehicles()`. The vehicle form queues
 * the car's brochure after a save (#44). The vehicle's page shows finance's payment calculator (#26) at the
 * dealership's APR, which the first `FinanceRates` plugin gives. It takes staff's seals as the wiring builds them
 * rather than the envelope codec, so the generated parts that build it do not repeat one statement long enough for
 * gate:14. The vehicle's page places the `VehiclePanel` plugins' panels (#31), which `VehicleRecords` asks, each
 * sealing its version through staff's seals.
 */
final readonly class VehicleServices
{
    /**
     * @param EntityStore             $entityStore             The entity store, handed to the plugins.
     * @param VehicleRecordRepository $vehicleRecordRepository One vehicle at a time, by its VIN.
     * @param StaffSeals              $staffSeals              Seals and checks a record's path in its forms' envelopes.
     * @param list<object>            $vehicleSales            The `VehicleSales` plugins, in tag order (`#[Tagged]`).
     * @param list<object>            $financeRates            The `FinanceRates` plugins, in tag order (`#[Tagged]`).
     * @param list<object>            $vehiclePanels           The `VehiclePanel` plugins, in tag order (`#[Tagged]`).
     * @param PhotoGalleries          $photoGalleries          The vehicle's photo gallery, with its ZIP's link (#36).
     * @param Brochures               $brochures               Queues a car's brochure after the form saves it (#44).
     */
    public function __construct(
        private EntityStore $entityStore,
        private VehicleRecordRepository $vehicleRecordRepository,
        private StaffSeals $staffSeals,
        #[Tagged(VehicleSales::class)]
        private array $vehicleSales,
        #[Tagged(FinanceRates::class)]
        private array $financeRates,
        #[Tagged(VehiclePanel::class)]
        private array $vehiclePanels,
        private PhotoGalleries $photoGalleries,
        private Brochures $brochures,
    ) {
    }

    /**
     * @return VehicleSaves The form's flows.
     */
    public function vehicleSaves(): VehicleSaves
    {
        $vehicleChecks = new VehicleChecks($this->vehicleRecordRepository, $this->soldVehicles());

        return new VehicleSaves($this->vehicleRecords(), $vehicleChecks, $this->staffSeals, $this->brochures);
    }

    /**
     * @return VehicleCards The vehicle's page, its photos and its payment calculator with it.
     */
    public function vehicleCards(): VehicleCards
    {
        $dealershipRates = new DealershipRates($this->entityStore, $this->financeRates);

        return new VehicleCards($this->vehicleRecords(), $this->soldVehicles(), $this->photoGalleries, $dealershipRates);
    }

    /**
     * @return VehicleRecords The route's vehicle, its id, the vehicle pages' 404 and warning pages, and the panels the
     *                        plugins give its page.
     */
    public function vehicleRecords(): VehicleRecords
    {
        $staffPanels = new StaffPanels(new StaffPages(), 'vehicle');
        $vehicleRecordRepository = $this->vehicleRecordRepository;

        return new VehicleRecords($vehicleRecordRepository, $staffPanels, $this->entityStore, $this->staffSeals, $this->vehiclePanels);
    }

    /**
     * @return SoldVehicles Asks the `VehicleSales` plugins about a vehicle's sale.
     */
    public function soldVehicles(): SoldVehicles
    {
        return new SoldVehicles($this->entityStore, $this->vehicleSales);
    }
}

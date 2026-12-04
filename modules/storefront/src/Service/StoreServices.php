<?php

declare(strict_types=1);

namespace App\Storefront\Service;

use App\Brochures\Service\Brochures;
use App\Chat\Service\ChatDesk;
use App\Inventory\Repository\ListedVehicleRepository;
use App\Leads\Service\LeadDesk;
use App\Photos\Service\VehiclePhotos;

/**
 * The storefront module's factory (#18): the car's page, which `CarPage` and both lead posts share. Built here, it
 * reaches the generated wiring as one product, so the three handlers fit one generated part instead of three that
 * each spell its whole tree (gate:14).
 */
final readonly class StoreServices
{
    /**
     * @param StorePages              $storePages              The public pages' frame, the dealership's profile in its
     *                                                         header and footer.
     * @param LeadDesk                $leadDesk                The lead forms, and a sent one recorded.
     * @param ChatDesk                $chatDesk                A chat started on a car's page (#32).
     * @param Brochures               $brochures               The cars' kept brochures, which the car's page links (#44).
     * @param ListedVehicleRepository $listedVehicleRepository The vehicles for sale.
     * @param VehiclePhotos           $vehiclePhotos           Their photos.
     */
    public function __construct(
        private StorePages $storePages,
        private LeadDesk $leadDesk,
        private ChatDesk $chatDesk,
        private Brochures $brochures,
        private ListedVehicleRepository $listedVehicleRepository,
        private VehiclePhotos $vehiclePhotos,
    ) {
    }

    /**
     * @return CarPages A car's page, its lead forms with it.
     */
    public function carPages(): CarPages
    {
        $carFinder = new CarFinder($this->listedVehicleRepository, $this->vehiclePhotos, $this->brochures);
        $carProfiles = new CarProfiles($this->vehiclePhotos);

        return new CarPages($this->storePages, $carFinder, $carProfiles, $this->leadDesk, $this->chatDesk);
    }
}

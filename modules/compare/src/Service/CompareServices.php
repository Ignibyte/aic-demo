<?php

declare(strict_types=1);

namespace App\Compare\Service;

use App\Inventory\Repository\ListedVehicleRepository;
use App\Photos\Service\VehiclePhotos;
use App\Storefront\Service\StorePages;

/**
 * The compare module's factory (#33): the comparison, built here from the cars, their photos and the store's frame, so
 * it reaches the generated wiring as one product and the generated handler names few classes, as storefront's
 * `StoreServices` does for the car's page.
 */
final readonly class CompareServices
{
    /**
     * @param ListedVehicleRepository $listedVehicleRepository The cars for sale.
     * @param VehiclePhotos           $vehiclePhotos           Their photos.
     * @param StorePages              $storePages              The store's frame and the dealership's profile.
     */
    public function __construct(
        private ListedVehicleRepository $listedVehicleRepository,
        private VehiclePhotos $vehiclePhotos,
        private StorePages $storePages,
    ) {
    }

    /**
     * @return CarComparisons The comparison.
     */
    public function carComparisons(): CarComparisons
    {
        return new CarComparisons($this->storePages, new ComparisonTables($this->listedVehicleRepository, $this->vehiclePhotos));
    }
}

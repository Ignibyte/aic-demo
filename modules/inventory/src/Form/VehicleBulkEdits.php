<?php

declare(strict_types=1);

namespace App\Inventory\Form;

use AIC\Database\Contracts\QueryException;
use App\Inventory\Entity\BulkEdit;
use App\Inventory\Entity\Vehicle;
use InvalidArgumentException;

use function array_diff;

/**
 * A bulk edit's checks (#29): whether each ticked vehicle may take the edit, by the vehicle form's checks, and each
 * ticked VIN no vehicle has, refused as no longer on the lot. `VehicleBulkWork` asks it inside the batch's transaction,
 * over the vehicles read `FOR UPDATE`; it reads and writes nothing itself.
 */
final readonly class VehicleBulkEdits
{
    /**
     * @param VehicleChecks $vehicleChecks The vehicle form's checks, which check each vehicle.
     */
    public function __construct(
        private VehicleChecks $vehicleChecks,
    ) {
    }

    /**
     * @param BulkEdit      $bulkEdit A bulk edit that can be applied as posted.
     * @param list<Vehicle> $vehicles The vehicles that have its VINs, read for update.
     * @param string        $today    The clock's today, which the checks count from.
     *
     * @throws QueryException           When a taken VIN or a vehicle's sale cannot be read.
     * @throws InvalidArgumentException When an entity type the checks go through is malformed.
     *
     * @return array<string, string> Why each refused VIN is refused, by the vehicle form's checks, or as no longer on
     *                               the lot when no vehicle has it; empty when every vehicle may take the edit.
     */
    public function refusals(BulkEdit $bulkEdit, array $vehicles, string $today): array
    {
        $refusals = [];
        $found = [];

        foreach ($vehicles as $vehicle) {
            $found[] = $vehicle->vin;
            $error = $this->vehicleChecks->bulkError($bulkEdit, $vehicle, $today);

            if ($error === '') {
                continue;
            }

            $refusals[$vehicle->vin] = $error;
        }

        return $this->missing($bulkEdit, $found, $refusals);
    }

    /**
     * @param BulkEdit              $bulkEdit A bulk edit.
     * @param list<string>          $found    The VINs of the vehicles found for it.
     * @param array<string, string> $refusals Why each refused vehicle was refused, by VIN.
     *
     * @return array<string, string> Those refusals, and each of its VINs no vehicle has, refused as no longer on the lot.
     */
    private function missing(BulkEdit $bulkEdit, array $found, array $refusals): array
    {
        foreach (array_diff($bulkEdit->vins, $found) as $vin) {
            $refusals[$vin] = VehicleChecks::NOT_LISTED;
        }

        return $refusals;
    }
}

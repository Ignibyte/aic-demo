<?php

declare(strict_types=1);

namespace App\Inventory\Repository;

use AIC\Database\Contracts\QueryException;
use AIC\Database\Contracts\Row;
use App\Inventory\Entity\Vehicle;
use App\Inventory\Entity\VehicleLot;
use App\Inventory\Entity\VehiclePrice;
use App\Inventory\Enum\VehicleLocation;
use App\Inventory\Enum\VehicleStatus;
use UnexpectedValueException;

/**
 * A row of `vehicles` read into a `Vehicle`, and a `Vehicle` as the values the entity store saves by field, for the
 * repositories that read and write vehicles: the list's, the batch's, the public side's and the one that writes a
 * vehicle at a time. A repository of its own, so they take it as #388 asks (a Repository takes repositories, not
 * Services); it reads a stored status and location by matching their values, as `VehicleStatuses` does for the pages.
 */
final readonly class VehicleRowRepository
{
    /**
     * @param Row $row A row of the `vehicles` entity type.
     *
     * @throws QueryException           When a column is missing or of another type.
     * @throws UnexpectedValueException When its status is no status.
     *
     * @return Vehicle The vehicle.
     */
    public function vehicle(Row $row): Vehicle
    {
        return new Vehicle(
            $row->string('vin'),
            $row->int('year'),
            $row->string('make'),
            $row->string('model'),
            $row->string('trim'),
            $row->string('body_style'),
            $row->int('mileage'),
            $row->string('exterior_colour'),
            new VehiclePrice($row->int('list_price'), $row->int('cost')),
            $this->status($row->string('status')),
            new VehicleLot($row->string('added_on'), $this->location($row->stringOrNull('location') ?? '')),
        );
    }

    /**
     * @param Vehicle $vehicle A vehicle.
     *
     * @return array<string, string|int> Its values by field, every writable field of `VehicleTable`'s but its location,
     *                                   which a bulk move alone writes (#29), so a save keeps it as it is.
     */
    public function values(Vehicle $vehicle): array
    {
        return [
            'added_on' => $vehicle->lot->addedOn,
            'body_style' => $vehicle->bodyStyle,
            'cost' => $vehicle->price->cost,
            'exterior_colour' => $vehicle->exteriorColour,
            'list_price' => $vehicle->price->list,
            'make' => $vehicle->make,
            'mileage' => $vehicle->mileage,
            'model' => $vehicle->model,
            'status' => $vehicle->status->value,
            'trim' => $vehicle->trim,
            'vin' => $vehicle->vin,
            'year' => $vehicle->year,
        ];
    }

    /**
     * @param string $value A status as `vehicles.status` stores it.
     *
     * @throws UnexpectedValueException When it is no status's value.
     *
     * @return VehicleStatus The status.
     */
    private function status(string $value): VehicleStatus
    {
        return match ($value) {
            VehicleStatus::InStock->value => VehicleStatus::InStock,
            VehicleStatus::OnHold->value => VehicleStatus::OnHold,
            VehicleStatus::Sold->value => VehicleStatus::Sold,
            default => throw new UnexpectedValueException('No vehicle status is stored as "' . $value . '".'),
        };
    }

    /**
     * @param string $value A location as `vehicles.location` stores it; empty for none.
     *
     * @return VehicleLocation|null The location; null for none, or for a value that is no location's.
     */
    private function location(string $value): ?VehicleLocation
    {
        return match ($value) {
            VehicleLocation::FrontRow->value => VehicleLocation::FrontRow,
            VehicleLocation::Showroom->value => VehicleLocation::Showroom,
            VehicleLocation::BackLot->value => VehicleLocation::BackLot,
            VehicleLocation::ServiceBay->value => VehicleLocation::ServiceBay,
            default => null,
        };
    }
}

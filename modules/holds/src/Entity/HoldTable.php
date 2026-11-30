<?php

declare(strict_types=1);

namespace App\Holds\Entity;

use AIC\Entity\Domain\EntityType;
use AIC\Entity\Domain\Field;
use AIC\Entity\Domain\FieldType;
use App\Customers\Entity\CustomerTable;
use App\Inventory\Entity\VehicleTable;
use App\Staff\Entity\StaffTable;
use InvalidArgumentException;

/**
 * The holds' entity type (#20): `holds`, keyed by `id`, each referring to its vehicle, its customer and the member of
 * staff who placed it (null when they are gone), which a read joins to show a hold as staff read it (#50).
 */
final readonly class HoldTable
{
    /**
     * @param VehicleTable  $vehicleTable  The vehicles' type, which `vehicle_id` refers to.
     * @param CustomerTable $customerTable The customers' type, which `customer_id` refers to.
     * @param StaffTable    $staffTable    The users' type, which `placed_by` refers to.
     */
    public function __construct(
        private VehicleTable $vehicleTable = new VehicleTable(),
        private CustomerTable $customerTable = new CustomerTable(),
        private StaffTable $staffTable = new StaffTable(),
    ) {
    }

    /**
     * @throws InvalidArgumentException When a field or the type is malformed.
     *
     * @return EntityType The holds.
     */
    public function type(): EntityType
    {
        return new EntityType('holds', 'id', [
            new Field('vehicle_id', FieldType::Reference, false, $this->vehicleTable->type()),
            new Field('customer_id', FieldType::Reference, true, $this->customerTable->type()),
            new Field('placed_by', FieldType::Reference, true, $this->staffTable->type()),
            new Field('note', FieldType::Text),
            new Field('status', FieldType::Text),
            new Field('created_at', FieldType::CreatedAt),
            new Field('updated_at', FieldType::UpdatedAt),
        ]);
    }
}

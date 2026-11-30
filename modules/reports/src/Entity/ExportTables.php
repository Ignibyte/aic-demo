<?php

declare(strict_types=1);

namespace App\Reports\Entity;

use AIC\Entity\Domain\EntityType;
use AIC\Entity\Domain\Field;
use AIC\Entity\Domain\FieldType;
use App\Staff\Entity\StaffTable;
use InvalidArgumentException;

/**
 * The exports' entity type (#21): `report_exports`, keyed by `id`, each referring to the member who asked.
 */
final readonly class ExportTables
{
    /**
     * @param StaffTable $staffTable The users' type, which `user_id` refers to.
     */
    public function __construct(
        private StaffTable $staffTable = new StaffTable(),
    ) {
    }

    /**
     * @throws InvalidArgumentException When a field or the type is malformed.
     *
     * @return EntityType The exports.
     */
    public function exports(): EntityType
    {
        return new EntityType('report_exports', 'id', [
            new Field('user_id', FieldType::Reference, false, $this->staffTable->type()),
            new Field('report', FieldType::Text),
            new Field('from_day', FieldType::Text),
            new Field('to_day', FieldType::Text),
            new Field('status', FieldType::Text),
            new Field('created_at', FieldType::CreatedAt),
        ]);
    }
}

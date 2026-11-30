<?php

declare(strict_types=1);

namespace App\Reports\Repository;

use AIC\Clock\Application\ClockDates;
use AIC\Database\Contracts\QueryException;
use AIC\Database\Contracts\Row;
use AIC\Entity\Application\EntityStore;
use App\Reports\Entity\AgedVehicle;
use App\Reports\Entity\DayFigures;
use App\Reports\Entity\Recipient;
use App\Staff\Entity\StaffTable;
use App\Staff\Enum\Role;
use InvalidArgumentException;

/**
 * What the scheduled reports read (#20), through the entity store: the aged vehicles, from `AgedStockRepository`, and
 * the day's figures, from `DayFigureRepository`, both reports against the clock's today (#50); and the members of staff
 * of some roles from staff's exported users type.
 */
final readonly class ReportRepository
{
    /**
     * The aged vehicles.
     */
    private AgedStockRepository $agedStockRepository;

    /**
     * The day's figures.
     */
    private DayFigureRepository $dayFigureRepository;

    /**
     * @param EntityStore $entityStore The entity store.
     * @param ClockDates  $clockDates  The clock's today, which both reports count against.
     * @param StaffTable  $staffTable  The users' entity type, staff's.
     */
    public function __construct(
        private EntityStore $entityStore,
        ClockDates $clockDates,
        private StaffTable $staffTable = new StaffTable(),
    ) {
        $this->agedStockRepository = new AgedStockRepository($entityStore, $clockDates);
        $this->dayFigureRepository = new DayFigureRepository($entityStore, $clockDates);
    }

    /**
     * @param int $days The threshold.
     *
     * @throws QueryException           When the query fails.
     * @throws InvalidArgumentException When the entity type or the report is malformed.
     *
     * @return list<AgedVehicle> The vehicles not sold on the lot more days than the threshold, the longest first, then by
     *                           VIN.
     */
    public function agedStock(int $days): array
    {
        return $this->agedStockRepository->agedStock($days);
    }

    /**
     * @throws QueryException           When a query fails, or the sales' report gives no row, which it always gives.
     * @throws InvalidArgumentException When an entity type or a report is malformed.
     *
     * @return DayFigures The clock's today and its figures.
     */
    public function day(): DayFigures
    {
        return $this->dayFigureRepository->day();
    }

    /**
     * @param list<Role> $roles Roles.
     *
     * @throws QueryException           When the query fails.
     * @throws InvalidArgumentException When the entity type is malformed.
     *
     * @return list<Recipient> The members of staff who have one of them, by id; a deactivated member is left out (#22).
     */
    public function members(array $roles): array
    {
        $values = [];

        foreach ($roles as $role) {
            $values[] = $role->value;
        }

        $recipients = [];

        $entityQuery = $this->entityStore->query($this->staffTable->type())->whereIn('role', $values)->where('deactivated_on', null);

        foreach ($entityQuery->orderBy('id')->rows() as $row) {
            $recipients[] = $this->recipient($row);
        }

        return $recipients;
    }

    /**
     * @param Row $row A row of the users.
     *
     * @throws QueryException When a column is missing.
     *
     * @return Recipient The member of staff.
     */
    private function recipient(Row $row): Recipient
    {
        return new Recipient($row->int('id'), $row->string('email'));
    }
}

<?php

declare(strict_types=1);

namespace App\Reports\Repository;

use AIC\Clock\Application\ClockDates;
use AIC\Database\Contracts\Row;
use AIC\Entity\Application\EntityStore;
use AIC\Entity\Domain\Comparison;
use App\Reports\Entity\ExportTables;
use App\Reports\Entity\ReportExport;
use App\Reports\Entity\ReportKinds;
use App\Reports\Entity\ReportRange;
use App\Reports\Enum\ReportKind;
use InvalidArgumentException;
use RuntimeException;

/**
 * The CSV exports as they are read (#21, #50): one by id, a member's own within its seven days, and those past them,
 * which `ExportRepository` hands on. An export is past its seven days when it was made before `ClockDates::daysAgo(7)`,
 * the comparison the old `report_export_states` view made against the database's `now()`; the clock is held here, so
 * the repository that queues and completes the exports needs none.
 */
final readonly class ExportReadRepository
{
    /**
     * An export whose file is written.
     */
    public const string READY = 'ready';

    /**
     * The days an export is kept.
     */
    private const int DAYS = 7;

    /**
     * @param EntityStore  $entityStore  The entity store.
     * @param ClockDates   $clockDates   The clock an export's seven days are held against.
     * @param ExportTables $exportTables The exports' type.
     * @param ReportKinds  $reportKinds  Reads a stored report.
     */
    public function __construct(
        private EntityStore $entityStore,
        private ClockDates $clockDates,
        private ExportTables $exportTables = new ExportTables(),
        private ReportKinds $reportKinds = new ReportKinds(),
    ) {
    }

    /**
     * @param int $id An export's id.
     *
     * @throws RuntimeException         When the query fails.
     * @throws InvalidArgumentException When the entity type is malformed.
     *
     * @return ReportExport|null The export, ready or not, past its days or not; null when it is gone.
     */
    public function find(int $id): ?ReportExport
    {
        $row = $this->entityStore->query($this->exportTables->exports())->where('id', $id)->first();

        return $row instanceof Row
            ? $this->export($row)
            : null;
    }

    /**
     * @param int $id     An export's id.
     * @param int $userId The member who asks for it.
     *
     * @throws RuntimeException         When the query fails.
     * @throws InvalidArgumentException When the entity type is malformed.
     *
     * @return ReportExport|null The export when it is that member's and within its seven days; null otherwise.
     */
    public function own(int $id, int $userId): ?ReportExport
    {
        $row = $this->entityStore->query($this->exportTables->exports())
            ->where('id', $id)
            ->where('user_id', $userId)
            ->where('created_at', $this->clockDates->daysAgo(self::DAYS), Comparison::GreaterOrEqual)
            ->first();

        return $row instanceof Row
            ? $this->export($row)
            : null;
    }

    /**
     * @throws RuntimeException         When the query fails.
     * @throws InvalidArgumentException When the entity type is malformed.
     *
     * @return list<int> The exports past their seven days, by id.
     */
    public function expired(): array
    {
        $ids = [];

        $entityQuery = $this->entityStore->query($this->exportTables->exports())
            ->where('created_at', $this->clockDates->daysAgo(self::DAYS), Comparison::LessThan);

        foreach ($entityQuery->orderBy('id')->rows() as $row) {
            $ids[] = $row->int('id');
        }

        return $ids;
    }

    /**
     * @param Row $row A row of `report_exports`.
     *
     * @throws RuntimeException When a column is missing.
     *
     * @return ReportExport|null The export; null when its report is none the page has.
     */
    private function export(Row $row): ?ReportExport
    {
        $reportKind = $this->reportKinds->named($row->string('report'));

        if (!$reportKind instanceof ReportKind) {
            return null;
        }

        $reportRange = new ReportRange($row->string('from_day'), $row->string('to_day'));

        return new ReportExport($row->int('id'), $row->int('user_id'), $reportKind, $reportRange, $row->string('status') === self::READY);
    }
}

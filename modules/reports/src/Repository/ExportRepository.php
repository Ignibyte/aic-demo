<?php

declare(strict_types=1);

namespace App\Reports\Repository;

use AIC\Database\Contracts\Row;
use AIC\Entity\Application\EntityStore;
use App\Reports\Entity\ExportTables;
use App\Reports\Entity\ReportExport;
use App\Reports\Entity\ReportRange;
use App\Reports\Enum\ReportKind;
use App\Staff\Entity\StaffTable;
use InvalidArgumentException;
use RuntimeException;

/**
 * The CSV exports (#21), through the entity store. Asking for one stores it (`store()`), and marking one ready reads
 * the email of the member it is for (`ready()`); `ExportPosts` and `ExportWork` call each inside one transaction with
 * the export's job or its notification, so an export is never left without its job nor its member told twice. A member
 * reads only their own exports, and only within their seven days, which `ExportReadRepository` holds against the
 * clock (#50).
 */
final readonly class ExportRepository
{
    /**
     * The job that writes an export's file.
     */
    public const string JOB = 'report-export';

    /**
     * An export whose file is not written yet.
     */
    private const string QUEUED = 'queued';

    /**
     * @param EntityStore          $entityStore          The entity store.
     * @param ExportReadRepository $exportReadRepository The exports as they are read, held to the clock's seven days (#50).
     * @param ExportTables         $exportTables         The exports' type.
     * @param StaffTable           $staffTable           The users' type, staff's.
     */
    public function __construct(
        private EntityStore $entityStore,
        private ExportReadRepository $exportReadRepository,
        private ExportTables $exportTables = new ExportTables(),
        private StaffTable $staffTable = new StaffTable(),
    ) {
    }

    /**
     * @param string $email The email a member of staff signs in with.
     *
     * @throws RuntimeException         When the users cannot be read.
     * @throws InvalidArgumentException When the users' type is malformed.
     *
     * @return int Their id, the one user with that email; 0 when no member signs in so.
     */
    public function memberId(string $email): int
    {
        return (int) ($this->entityStore->query($this->staffTable->type())->where('email', $email)->totals()->max('id') ?? '0');
    }

    /**
     * `ExportPosts` calls this inside the transaction that queues the export's job.
     *
     * @param int         $userId      The member who asks.
     * @param ReportKind  $reportKind  The report.
     * @param ReportRange $reportRange Its range.
     *
     * @throws RuntimeException         When the statement fails.
     * @throws InvalidArgumentException When a value does not fit its field.
     *
     * @return int The new export's id.
     */
    public function store(int $userId, ReportKind $reportKind, ReportRange $reportRange): int
    {
        return $this->entityStore->insert($this->exportTables->exports(), [
            'from_day' => $reportRange->from,
            'report' => $reportKind->value,
            'status' => self::QUEUED,
            'to_day' => $reportRange->until,
            'user_id' => $userId,
        ]);
    }

    /**
     * `ExportWork` calls this inside the transaction that queues the export's notification: marks the export ready.
     *
     * @param ReportExport $reportExport An export whose file is written.
     *
     * @throws RuntimeException         When a statement fails, or the export is gone.
     * @throws InvalidArgumentException When an entity type is malformed.
     *
     * @return string The email of the member it is for, to tell; empty when they are no longer in `users`.
     */
    public function ready(ReportExport $reportExport): string
    {
        $this->entityStore->update($this->exportTables->exports(), $reportExport->id, ['status' => ExportReadRepository::READY]);
        $row = $this->entityStore->query($this->staffTable->type())->where('id', $reportExport->userId)->first();

        return $row instanceof Row
            ? $row->string('email')
            : '';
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
        return $this->exportReadRepository->find($id);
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
        return $this->exportReadRepository->own($id, $userId);
    }

    /**
     * @throws RuntimeException         When the query fails.
     * @throws InvalidArgumentException When the entity type is malformed.
     *
     * @return list<int> The exports past their seven days, by id.
     */
    public function expired(): array
    {
        return $this->exportReadRepository->expired();
    }

    /**
     * @param int $id An export's id.
     *
     * @throws RuntimeException         When the statement fails, or the export is gone already.
     * @throws InvalidArgumentException When the entity type is malformed.
     */
    public function delete(int $id): void
    {
        $this->entityStore->delete($this->exportTables->exports(), $id);
    }
}

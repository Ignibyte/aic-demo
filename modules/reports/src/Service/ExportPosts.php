<?php

declare(strict_types=1);

namespace App\Reports\Service;

use AIC\Entity\Application\Transactions;
use AIC\Http\Domain\InputValues;
use AIC\Queue\Application\PostgresQueue;
use AIC\Session\Contracts\Session;
use App\Reports\Entity\ExportWrite;
use App\Reports\Entity\ReportKinds;
use App\Reports\Entity\ReportRange;
use App\Reports\Enum\ReportKind;
use App\Reports\Form\RangeChecks;
use App\Reports\Form\RangeFilters;
use App\Reports\Repository\ExportRepository;
use App\Staff\Entity\PageOutcome;
use Throwable;

/**
 * Asking for a CSV export (#21): a manager posts a report and its range; the export is stored and its job queued in
 * one transaction, so an export is never left without its job nor a job without its export, and the answer lands on
 * the reports over that range with `export={id}`, which `ExportDesk` tells the state of. The closure is static: natively
 * a closure does not bind `$this` (AIC #184), so it takes the repository and the queue through `use`.
 */
final readonly class ExportPosts
{
    /**
     * @param ExportRepository $exportRepository The exports.
     * @param RangeChecks      $rangeChecks      Checks the posted range.
     * @param ReportAccess     $reportAccess     Managers only, and whose export it is.
     * @param PostgresQueue    $postgresQueue    Queues the export's job.
     * @param Transactions     $transactions     Stores the export and queues its job together.
     * @param ReportKinds      $reportKinds      Reads the posted report.
     */
    public function __construct(
        private ExportRepository $exportRepository,
        private RangeChecks $rangeChecks,
        private ReportAccess $reportAccess,
        private PostgresQueue $postgresQueue,
        private Transactions $transactions,
        private ReportKinds $reportKinds = new ReportKinds(),
    ) {
    }

    /**
     * @param InputValues $inputValues The posted export form's values: `report`, `from` and `to`.
     * @param Session     $session     The request's session, whose member asks.
     *
     * @throws Throwable When the export cannot be stored or its job queued.
     *
     * @return PageOutcome 303 to the reports over the range with the export named; 403 for a member who is not a
     *                     manager; 422 for no report the page has, or a range that is not one.
     */
    public function post(InputValues $inputValues, Session $session): PageOutcome
    {
        if (!$this->reportAccess->manages($this->reportAccess->member($session))) {
            return $this->reportAccess->refused();
        }

        $reportKind = $this->reportKinds->named($inputValues->posted('report'));
        $rangeCheck = $this->rangeChecks->check($inputValues->posted('from'), $inputValues->posted('to'));
        $userId = $this->reportAccess->userId($session);

        if (!$reportKind instanceof ReportKind || $rangeCheck->refused() || $userId === 0) {
            return $this->reportAccess->unexportable();
        }

        $reportRange = $rangeCheck->reportRange;
        $id = $this->queue($userId, $reportKind, $reportRange);

        return new PageOutcome(303, 'Export queued', RangeFilters::PAGE . '?' . $reportRange->query() . '&export=' . $id);
    }

    /**
     * @param int         $userId      The member who asks.
     * @param ReportKind  $reportKind  The report.
     * @param ReportRange $reportRange Its range.
     *
     * @throws Throwable When a statement fails or the job cannot be queued; the transaction is rolled back first.
     *
     * @return int The new export's id; 0 when the transaction answered none.
     */
    private function queue(int $userId, ReportKind $reportKind, ReportRange $reportRange): int
    {
        $exportRepository = $this->exportRepository;
        $postgresQueue = $this->postgresQueue;
        $exportWrite = $this->transactions->value(
            static function () use ($exportRepository, $postgresQueue, $userId, $reportKind, $reportRange): ExportWrite {
                $id = $exportRepository->store($userId, $reportKind, $reportRange);
                $postgresQueue->dispatch(ExportRepository::JOB, ['export' => (string) $id], 0);

                return new ExportWrite($id);
            },
        );

        return $exportWrite instanceof ExportWrite
            ? $exportWrite->id
            : 0;
    }
}

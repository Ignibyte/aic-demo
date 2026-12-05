<?php

declare(strict_types=1);

namespace App\Reports\Service;

use AIC\Entity\Application\Transactions;
use AIC\Storage\Application\PrivateFiles;
use App\Reports\Entity\ExportFile;
use App\Reports\Entity\ReportExport;
use App\Reports\Repository\ExportRepository;
use App\Reports\Repository\FigureRepository;
use Throwable;

/**
 * What the two export jobs do (#21). Writing one reads the report's figures for its range, the same the page shows,
 * writes them as CSV to the export's file in AIC's private files (#23), then marks it ready and tells its member in one
 * `Transactions::value()`, as `ExportPosts` stores one (a static closure, which takes the repository and the notices
 * through `use`, AIC #184); an export that is gone (pruned, or its member removed) or ready already is left, so a second
 * run tells no one twice. Pruning removes every export past its seven days, its file first and then its row, so no file outlives
 * its row.
 */
final readonly class ExportWork
{
    /**
     * @param ExportRepository $exportRepository The exports.
     * @param FigureRepository $figureRepository The reports' figures.
     * @param PrivateFiles     $privateFiles     AIC's private files, where the exports are kept.
     * @param ExportNotices    $exportNotices    Tells a member their export is ready.
     * @param Transactions     $transactions     Marks an export ready and tells its member in one transaction.
     * @param ReportCsv        $reportCsv        Figures as CSV.
     */
    public function __construct(
        private ExportRepository $exportRepository,
        private FigureRepository $figureRepository,
        private PrivateFiles $privateFiles,
        private ExportNotices $exportNotices,
        private Transactions $transactions,
        private ReportCsv $reportCsv = new ReportCsv(),
    ) {
    }

    /**
     * @param int $id An export's id.
     *
     * @throws Throwable When the export or its figures cannot be read, its file written or its member told.
     */
    public function write(int $id): void
    {
        $reportExport = $this->exportRepository->find($id);

        if (!$reportExport instanceof ReportExport || $reportExport->ready) {
            return;
        }

        $figures = $this->figureRepository->figures($reportExport->reportKind, $reportExport->reportRange);
        $this->privateFiles->put($reportExport->key(), $this->reportCsv->document($reportExport->reportKind, $figures)->text());
        $this->complete($reportExport);
    }

    /**
     * @throws Throwable When the exports cannot be read or one deleted.
     */
    public function prune(): void
    {
        foreach ($this->exportRepository->expired() as $id) {
            $this->privateFiles->delete((new ExportFile($id))->key());
            $this->exportRepository->delete($id);
        }
    }

    /**
     * @param ReportExport $reportExport An export whose file is written.
     *
     * @throws Throwable When a statement fails or the notification cannot be queued; the transaction is rolled back
     *                   first.
     */
    private function complete(ReportExport $reportExport): void
    {
        $exportRepository = $this->exportRepository;
        $exportNotices = $this->exportNotices;
        // `value()` asks the work for an object; it answers the export it marked, which nothing further reads.
        $this->transactions->value(static function () use ($exportRepository, $exportNotices, $reportExport): ReportExport {
            $email = $exportRepository->ready($reportExport);

            if ($email !== '') {
                $exportNotices->ready($reportExport, $email);
            }

            return $reportExport;
        });
    }
}

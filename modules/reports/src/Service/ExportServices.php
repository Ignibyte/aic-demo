<?php

declare(strict_types=1);

namespace App\Reports\Service;

use AIC\Clock\Application\ClockDates;
use AIC\Clock\Application\SystemClock;
use AIC\Entity\Application\EntityStore;
use AIC\Entity\Application\Transactions;
use AIC\Storage\Application\PrivateFiles;
use App\Reports\Repository\ExportReadRepository;
use App\Reports\Repository\ExportRepository;
use App\Reports\Repository\FigureRepository;
use App\Reports\Repository\LeadFigureRepository;
use App\Reports\Repository\MakeFigureRepository;
use App\Reports\Repository\RangeDayRepository;
use App\Reports\Repository\RangeRepository;
use App\Reports\Repository\SaleFigureRepository;

/**
 * The reports module's factory for its export jobs (#21): their work, with the exports and the figures an export
 * writes, built here so the generated jobs make one call apiece rather than each writing out the graph (a generated
 * method's 20 lines, PHPMD's coupling limit). `ScheduledReports` builds the scheduled reports beside it. It needs
 * nothing only the web side has, so the worker gets it too.
 */
final readonly class ExportServices
{
    /**
     * @param EntityStore      $entityStore      The entity store the reads go through.
     * @param PrivateFiles     $privateFiles     AIC's private files, where the exports are kept.
     * @param Transactions     $transactions     Marks an export ready and tells its member in one transaction.
     * @param ScheduledReports $scheduledReports Builds the export's notices beside the scheduled reports' own.
     */
    public function __construct(
        private EntityStore $entityStore,
        private PrivateFiles $privateFiles,
        private Transactions $transactions,
        private ScheduledReports $scheduledReports,
    ) {
    }

    /**
     * @return ExportWork Writes an export's file and tells its member; prunes the exports past their days.
     */
    public function exportWork(): ExportWork
    {
        $clockDates = new ClockDates(new SystemClock());
        $rangeDayRepository = new RangeDayRepository();
        $exportRepository = new ExportRepository($this->entityStore, new ExportReadRepository($this->entityStore, $clockDates));
        $figureRepository = new FigureRepository(
            new SaleFigureRepository($this->entityStore),
            new MakeFigureRepository($this->entityStore, $rangeDayRepository),
            new LeadFigureRepository($this->entityStore, $rangeDayRepository),
            new RangeRepository($clockDates, $rangeDayRepository),
        );

        $exportNotices = $this->scheduledReports->exportNotices();

        return new ExportWork($exportRepository, $figureRepository, $this->privateFiles, $exportNotices, $this->transactions);
    }
}

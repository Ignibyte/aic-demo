<?php

declare(strict_types=1);

namespace App\Reports\Service;

use AIC\Clock\Application\ClockDates;
use AIC\Clock\Application\SystemClock;
use AIC\Entity\Application\EntityStore;
use AIC\Notification\Application\Notifier;
use App\Reports\Repository\AgedStockRepository;
use App\Reports\Repository\DayFigureRepository;
use App\Reports\Repository\RangeDayRepository;
use App\Reports\Repository\ReportRepository;
use App\Settings\Service\DealershipProfiles;

/**
 * The reports module's factory for its scheduled reports (#21): the aged-stock list's and the daily digest's reads and
 * notices, built here so the generated jobs make one call apiece rather than each writing out the graph (a generated
 * method's 20 lines, PHPMD's coupling limit). `ExportServices` builds the export jobs' work beside it.
 */
final readonly class ScheduledReports
{
    /**
     * @param EntityStore        $entityStore        The entity store the reads go through.
     * @param Notifier           $notifier           Queues each delivery of a notification.
     * @param DealershipProfiles $dealershipProfiles The dealership's profile, whose name the notices sign with.
     */
    public function __construct(
        private EntityStore $entityStore,
        private Notifier $notifier,
        private DealershipProfiles $dealershipProfiles,
    ) {
    }

    /**
     * @return ReportRepository The scheduled reports' reads: the aged stock and the day's figures, held to the system
     *                          clock.
     */
    public function reportRepository(): ReportRepository
    {
        $clockDates = new ClockDates(new SystemClock());

        return new ReportRepository(
            $this->entityStore,
            new AgedStockRepository($this->entityStore, $clockDates),
            new DayFigureRepository($this->entityStore, $clockDates, new RangeDayRepository()),
        );
    }

    /**
     * @return ExportNotices Tells a member their export is ready, through the same notifier as the reports' notices.
     */
    public function exportNotices(): ExportNotices
    {
        return new ExportNotices($this->notifier);
    }

    /**
     * @return ReportNotices The aged-stock list and the daily digest, as notifications.
     */
    public function reportNotices(): ReportNotices
    {
        return new ReportNotices($this->notifier, $this->dealershipProfiles);
    }
}

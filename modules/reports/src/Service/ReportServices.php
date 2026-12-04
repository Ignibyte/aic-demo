<?php

declare(strict_types=1);

namespace App\Reports\Service;

use AIC\Entity\Application\Transactions;
use AIC\Queue\Application\PostgresQueue;
use AIC\Storage\Application\PrivateFiles;
use App\Reports\Form\RangeChecks;
use App\Reports\Repository\ExportRepository;
use App\Reports\Repository\FigureRepository;
use App\Reports\Repository\RangeRepository;
use App\Staff\Service\StaffPages;
use App\Staff\Service\StaffPanels;

/**
 * The reports module's factory (#21): who may read the reports, framed as the panel `reports`; the range's check; the
 * export's post, its line and its download; and the page's panels. The page, the export's
 * post and download, and the API share them, so the generated handlers make one call apiece rather than each writing
 * out the graph (PHPMD's coupling limit). It offers nothing the console side asks for: `ExportServices` builds what
 * the jobs need.
 */
final readonly class ReportServices
{
    /**
     * @param PostgresQueue    $postgresQueue    The queue, which an export's job goes on.
     * @param Transactions     $transactions     Stores an export and queues its job together.
     * @param PrivateFiles     $privateFiles     AIC's private files, where the exports are kept.
     * @param ExportRepository $exportRepository The exports, held to the clock's seven days, which the build wires (#50).
     * @param RangeRepository  $rangeRepository  The presets and the days a range may name, from the clock's today,
     *                                           which the range's check, the figures and the page share.
     * @param FigureRepository $figureRepository The reports' figures, which the page's cards show.
     */
    public function __construct(
        private PostgresQueue $postgresQueue,
        private Transactions $transactions,
        private PrivateFiles $privateFiles,
        private ExportRepository $exportRepository,
        private RangeRepository $rangeRepository,
        private FigureRepository $figureRepository,
    ) {
    }

    /**
     * @return ReportAccess The managers' check and its refusals.
     */
    public function reportAccess(): ReportAccess
    {
        return new ReportAccess(new StaffPanels(new StaffPages(), 'reports'), $this->exportRepository);
    }

    /**
     * @return RangeChecks The range a request asks for, checked against the calendar.
     */
    public function rangeChecks(): RangeChecks
    {
        return new RangeChecks($this->rangeRepository);
    }

    /**
     * @return ExportPosts The export's post.
     */
    public function exportPosts(): ExportPosts
    {
        return new ExportPosts(
            $this->exportRepository,
            $this->rangeChecks(),
            $this->reportAccess(),
            $this->postgresQueue,
            $this->transactions,
        );
    }

    /**
     * @return ExportDesk The export's line on the page and its download.
     */
    public function exportDesk(): ExportDesk
    {
        return new ExportDesk($this->exportRepository, $this->reportAccess(), $this->privateFiles);
    }

    /**
     * @return ReportPanels The reports page's panels.
     */
    public function reportPanels(): ReportPanels
    {
        $reportCards = new ReportCards($this->figureRepository);

        return new ReportPanels($this->rangeRepository, $this->rangeChecks(), $this->exportDesk(), $reportCards);
    }
}

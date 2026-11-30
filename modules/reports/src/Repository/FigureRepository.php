<?php

declare(strict_types=1);

namespace App\Reports\Repository;

use AIC\Database\Contracts\QueryException;
use AIC\Entity\Application\EntityStore;
use App\Reports\Entity\ReportFigure;
use App\Reports\Entity\ReportRange;
use App\Reports\Enum\ReportKind;
use InvalidArgumentException;

/**
 * Each report's figures for a range (#21), read from the tables through the entity types sales, inventory and leads
 * export (#50): the sales by month and by salesperson from `SaleFigureRepository`, the stock by make from
 * `MakeFigureRepository` and the leads by kind from `LeadFigureRepository`. The page, the CSV and the API all read
 * their figures from here, so they agree.
 */
final readonly class FigureRepository
{
    /**
     * The sales reports.
     */
    private SaleFigureRepository $saleFigureRepository;

    /**
     * The inventory-by-make report.
     */
    private MakeFigureRepository $makeFigureRepository;

    /**
     * The leads-by-kind report.
     */
    private LeadFigureRepository $leadFigureRepository;

    /**
     * @param EntityStore     $entityStore     The entity store.
     * @param RangeRepository $rangeRepository Today, which a vehicle still on the lot is counted to.
     */
    public function __construct(
        EntityStore $entityStore,
        private RangeRepository $rangeRepository,
    ) {
        $this->saleFigureRepository = new SaleFigureRepository($entityStore);
        $this->makeFigureRepository = new MakeFigureRepository($entityStore);
        $this->leadFigureRepository = new LeadFigureRepository($entityStore);
    }

    /**
     * @param ReportKind  $reportKind  A report.
     * @param ReportRange $reportRange Its range.
     *
     * @throws QueryException           When a query fails.
     * @throws InvalidArgumentException When an entity type or a report is malformed.
     *
     * @return list<ReportFigure> Its lines, in the report's order.
     */
    public function figures(ReportKind $reportKind, ReportRange $reportRange): array
    {
        return match ($reportKind) {
            ReportKind::Sales => $this->saleFigureRepository->months($reportRange),
            ReportKind::Salespeople => $this->saleFigureRepository->salespeople($reportRange),
            ReportKind::Inventory => $this->makeFigureRepository->makes($reportRange, $this->rangeRepository->today()),
            ReportKind::Leads => $this->leadFigureRepository->leads($reportRange),
        };
    }

    /**
     * @param ReportRange $reportRange A range.
     *
     * @throws QueryException           When the query fails.
     * @throws InvalidArgumentException When the entity type or the report is malformed.
     *
     * @return list<ReportFigure> Every month the range touches, the oldest first, with the sales made in the range and
     *                            their revenue; 0 for none.
     */
    public function months(ReportRange $reportRange): array
    {
        return $this->saleFigureRepository->months($reportRange);
    }
}

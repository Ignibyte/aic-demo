<?php

declare(strict_types=1);

namespace App\Dashboard\Repository;

use AIC\Database\Contracts\QueryException;
use AIC\Entity\Application\EntityStore;
use App\Customers\Entity\CustomerTable;
use App\Dashboard\Entity\Figure;
use App\Dashboard\Entity\MonthSales;
use App\Dashboard\Entity\TileFigures;
use App\Inventory\Entity\VehicleTable;
use App\Inventory\Repository\TodayRepository;
use App\Sales\Entity\Sale;
use App\Sales\Repository\SaleRepository;
use InvalidArgumentException;

use function implode;

/**
 * The dashboard's figures, read through the entity API (#14): four reports (`EntityTotals::report()`, #50) over the
 * entity types inventory and sales export, counted against the clock's today, so the module writes no SQL; the
 * vehicles' are `StockFigureRepository`' and the sales' `SalesFigureRepository`'. The sales recorded last, which the dashboard's "Latest
 * sales" lists (#10), come through sales' exported repository; and what the live part shows now, its version, from the
 * counts and latest changes of the tables it reads and today.
 */
final readonly class DashboardRepository
{
    /**
     * The vehicles' figures.
     */
    private StockFigureRepository $stockFigureRepository;

    /**
     * The sales' figures.
     */
    private SalesFigureRepository $salesFigureRepository;

    /**
     * @param EntityStore     $entityStore     The entity store.
     * @param SaleRepository  $saleRepository  The sales, sales'.
     * @param TodayRepository $todayRepository The clock's today, inventory's.
     * @param VehicleTable    $vehicleTable    The `vehicles` entity type, inventory's.
     * @param CustomerTable   $customerTable   The `customers` entity type, customers'.
     */
    public function __construct(
        private EntityStore $entityStore,
        private SaleRepository $saleRepository,
        private TodayRepository $todayRepository,
        private VehicleTable $vehicleTable = new VehicleTable(),
        private CustomerTable $customerTable = new CustomerTable(),
    ) {
        $this->stockFigureRepository = new StockFigureRepository($entityStore);
        $this->salesFigureRepository = new SalesFigureRepository($entityStore);
    }

    /**
     * @throws QueryException           When a query fails, or a report gives no row, which each always gives.
     * @throws InvalidArgumentException When an entity type or a report is malformed.
     *
     * @return TileFigures The stat tiles' figures.
     */
    public function tiles(): TileFigures
    {
        $today = $this->todayRepository->today();
        $stock = $this->stockFigureRepository->stock($today);
        $row = $this->salesFigureRepository->tiles($today);

        return new TileFigures(
            $stock->int('in_stock'),
            $stock->int('on_hold'),
            $row->int('sales'),
            $row->int('last_sales'),
            (int) $row->string('revenue'),
            (int) $row->string('last_revenue'),
            $stock->int('not_sold'),
            (int) ($stock->stringOrNull('days') ?? '0'),
        );
    }

    /**
     * @throws QueryException           When the query fails.
     * @throws InvalidArgumentException When the entity type or the report is malformed.
     *
     * @return list<MonthSales> The last twelve months, the oldest first, 0 sales for a month without one.
     */
    public function months(): array
    {
        return $this->salesFigureRepository->months($this->todayRepository->today());
    }

    /**
     * @throws QueryException           When the query fails.
     * @throws InvalidArgumentException When the entity type or the report is malformed.
     *
     * @return list<Figure> The vehicles not sold per make, the most first, then by make.
     */
    public function makes(): array
    {
        return $this->stockFigureRepository->makes();
    }

    /**
     * @throws QueryException           When the query fails.
     * @throws InvalidArgumentException When the entity type or the report is malformed.
     *
     * @return list<Figure> Each salesperson's revenue over the last twelve months in whole dollars, the most first, then
     *                      by name.
     */
    public function salespeople(): array
    {
        return $this->salesFigureRepository->salespeople($this->todayRepository->today());
    }

    /**
     * @param int $limit How many, at least 1.
     *
     * @throws QueryException           When the query fails.
     * @throws InvalidArgumentException When the limit is below 1.
     *
     * @return list<Sale> The sales recorded last, the latest first.
     */
    public function latest(int $limit): array
    {
        return $this->saleRepository->latest($limit);
    }

    /**
     * @throws QueryException           When a query fails.
     * @throws InvalidArgumentException When an entity type is malformed.
     *
     * @return string What the tiles and the latest sales are now: the vehicles' count and latest change, the sales'
     *                count and latest record, the customers' latest change and the clock's today. Staff names are
     *                left out: `users` keeps no time of change.
     */
    public function version(): string
    {
        $entityTotals = $this->entityStore->query($this->vehicleTable->type())->totals();
        $customers = $this->entityStore->query($this->customerTable->type())->totals();

        return implode('|', [
            (string) $entityTotals->count(),
            $entityTotals->max('updated_at') ?? '',
            $this->saleRepository->version(),
            $customers->max('updated_at') ?? '',
            $this->todayRepository->today(),
        ]);
    }
}

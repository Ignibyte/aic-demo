<?php

declare(strict_types=1);

namespace App\Sales\Repository;

use AIC\Database\Contracts\QueryException;
use AIC\Database\Contracts\Row;
use AIC\Entity\Application\EntityQuery;
use AIC\Entity\Application\EntityStore;
use AIC\Entity\Domain\Comparison;
use App\Sales\Entity\Sale;
use App\Sales\Entity\SaleTable;
use App\Sales\Entity\SaleTotals;
use App\Sales\Form\SaleQuery;
use DateTimeImmutable;
use InvalidArgumentException;

use function date_create_immutable;
use function trim;

/**
 * The sales joined to their vehicle, customer and salesperson through the `sales` entity type's references (#14, AIC
 * #190), each row of that join read into a `Sale`: one by its id, a vehicle's or a customer's, the sales recorded
 * last, and the sales a month and a salesperson keep, totalled and a page at a time. `SaleRepository` and
 * `SaleRecordRepository` take it, and the plugins build it over the entity store each call hands them. The joins are
 * named as the old statement named them: `v`, `c` and `u`, so a condition on the salesperson's login is `u.email` and
 * the vehicle's cost `v.cost`, and their columns come back as `v_vin`, `c_name` and `u_name`.
 */
final readonly class SaleRowRepository
{
    /**
     * @param EntityStore $entityStore The entity store.
     * @param SaleTable   $saleTable   The `sales` entity type.
     */
    public function __construct(
        private EntityStore $entityStore,
        private SaleTable $saleTable = new SaleTable(),
    ) {
    }

    /**
     * @param int $id A sale's id.
     *
     * @throws QueryException           When the query fails.
     * @throws InvalidArgumentException When an entity type or a join is malformed.
     *
     * @return Sale|null The sale with it; null when none has it.
     */
    public function find(int $id): ?Sale
    {
        return $this->first($this->joined()->where('id', $id));
    }

    /**
     * @param string $vin A vehicle's VIN.
     *
     * @throws QueryException           When the query fails.
     * @throws InvalidArgumentException When an entity type or a join is malformed.
     *
     * @return Sale|null Its sale; null when it has none.
     */
    public function forVehicle(string $vin): ?Sale
    {
        return $this->first($this->joined()->where('v.vin', $vin));
    }

    /**
     * @param int $customerId A customer's id.
     *
     * @throws QueryException           When the query fails.
     * @throws InvalidArgumentException When an entity type or a join is malformed.
     *
     * @return list<Sale> What they bought, newest first.
     */
    public function forCustomer(int $customerId): array
    {
        return $this->sales($this->newest($this->joined()->where('customer_id', $customerId)));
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
        return $this->sales($this->joined()->orderByDescending('id')->limit($limit));
    }

    /**
     * @param SaleQuery $saleQuery What the list was asked for.
     * @param int       $limit     How many sales a page holds, at least 1.
     * @param int       $offset    How many come before the page.
     *
     * @throws QueryException           When the query fails.
     * @throws InvalidArgumentException When the limit is below 1 or the offset negative.
     *
     * @return list<Sale> The page's sales, newest first.
     */
    public function page(SaleQuery $saleQuery, int $limit, int $offset): array
    {
        return $this->sales($this->newest($this->matching($saleQuery))->limit($limit)->offset($offset));
    }

    /**
     * @param SaleQuery $saleQuery What the list was asked for.
     *
     * @throws QueryException           When the query fails.
     * @throws InvalidArgumentException When an entity type or a join is malformed.
     *
     * @return SaleTotals How many sales it keeps, their revenue and their gross profit: the revenue less the vehicles'
     *                    cost.
     */
    public function totals(SaleQuery $saleQuery): SaleTotals
    {
        $entityTotals = $this->matching($saleQuery)->totals();
        $revenue = (int) $entityTotals->sum('price');

        return new SaleTotals($entityTotals->count(), $revenue, $revenue - (int) $entityTotals->sum('v.cost'));
    }

    /**
     * The vehicle's title is its year, make, model and trim, trimmed, as the old statement built it.
     *
     * @param Row $row A row of `joined()`.
     *
     * @throws QueryException When a column is missing or of another type.
     *
     * @return Sale The sale.
     */
    public function sale(Row $row): Sale
    {
        $vehicle = trim($row->int('v_year') . ' ' . $row->string('v_make') . ' ' . $row->string('v_model') . ' ' . $row->string('v_trim'));

        return new Sale(
            $row->int('id'),
            $row->string('v_vin'),
            $vehicle,
            $row->int('customer_id'),
            $row->string('c_name'),
            $row->string('u_name'),
            $row->int('price'),
            $row->string('sold_on'),
        );
    }

    /**
     * @throws InvalidArgumentException When an entity type or a join is malformed.
     *
     * @return EntityQuery Every sale, joined to its vehicle as `v`, its customer as `c` and its salesperson as `u`.
     */
    private function joined(): EntityQuery
    {
        return $this->entityStore->query($this->saleTable->type())
            ->with('vehicle_id', 'v')
            ->with('customer_id', 'c')
            ->with('salesperson_id', 'u');
    }

    /**
     * @param SaleQuery $saleQuery What the list was asked for.
     *
     * @throws InvalidArgumentException When an entity type or a join is malformed, or the month is no month.
     *
     * @return EntityQuery The joined sales its month (each of its days) and its salesperson (by login) keep.
     */
    private function matching(SaleQuery $saleQuery): EntityQuery
    {
        $entityQuery = $this->joined();

        if ($saleQuery->month !== '') {
            $entityQuery = $this->inMonth($entityQuery, $saleQuery->month);
        }

        if ($saleQuery->salesperson !== '') {
            $entityQuery->where('u.email', $saleQuery->salesperson);
        }

        return $entityQuery;
    }

    /**
     * @param EntityQuery $entityQuery A query of `joined()`.
     *
     * @throws InvalidArgumentException When the query is not over the sales.
     *
     * @return EntityQuery It in the order the sales are listed in: newest first, then the later recorded.
     */
    private function newest(EntityQuery $entityQuery): EntityQuery
    {
        return $entityQuery->orderByDescending('sold_on')->orderByDescending('id');
    }

    /**
     * @param EntityQuery $entityQuery A query of `joined()`.
     * @param string      $month       A month, `YYYY-MM`.
     *
     * @throws InvalidArgumentException When the query is not over the sales, or the month is no month.
     *
     * @return EntityQuery It keeping the sales from the month's first day to its last.
     */
    private function inMonth(EntityQuery $entityQuery, string $month): EntityQuery
    {
        $first = date_create_immutable($month . '-01');

        if (!$first instanceof DateTimeImmutable) {
            throw new InvalidArgumentException('No month is written ' . $month . '.');
        }

        return $entityQuery->where('sold_on', $first->format('Y-m-d'), Comparison::GreaterOrEqual)
            ->where('sold_on', $first->format('Y-m-t'), Comparison::LessOrEqual);
    }

    /**
     * @param EntityQuery $entityQuery A query of `joined()`.
     *
     * @throws QueryException           When the query fails.
     * @throws InvalidArgumentException When the limit is refused, which 1 never is.
     *
     * @return Sale|null The first sale it keeps; null when it keeps none.
     */
    private function first(EntityQuery $entityQuery): ?Sale
    {
        $row = $entityQuery->limit(1)->first();

        return $row instanceof Row
            ? $this->sale($row)
            : null;
    }

    /**
     * @param EntityQuery $entityQuery A query of `joined()`.
     *
     * @throws QueryException When the query fails.
     *
     * @return list<Sale> Its sales, in its order.
     */
    private function sales(EntityQuery $entityQuery): array
    {
        $sales = [];

        foreach ($entityQuery->rows() as $row) {
            $sales[] = $this->sale($row);
        }

        return $sales;
    }
}

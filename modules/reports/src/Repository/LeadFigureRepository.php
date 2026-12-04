<?php

declare(strict_types=1);

namespace App\Reports\Repository;

use AIC\Database\Contracts\QueryException;
use AIC\Entity\Application\EntityStore;
use AIC\Entity\Domain\Comparison;
use App\Leads\Entity\LeadTable;
use App\Reports\Entity\ReportFigure;
use App\Reports\Entity\ReportRange;
use App\Sales\Entity\SaleTable;
use InvalidArgumentException;

use function array_values;
use function in_array;
use function strtolower;

/**
 * The leads-by-kind report for a range (#21, #50): the questions and test drives that came in during it, and how many
 * became a sale, the lead's car sold to a customer with the lead's email in any case. A relation reaches a sale only
 * through a lead's own id, which no sale holds, so the leads and the sales of their cars are read, and matched here, as
 * the `report_leads` view once matched them in SQL. A lead came in during a range when its `created_at` is from the
 * start of the range's first day, in the clock's zone, to the start of the day after its last.
 */
final readonly class LeadFigureRepository
{
    /**
     * The kinds of lead, by their stored value, with their names.
     */
    private const array KINDS = ['inquiry' => 'Questions', 'test_drive' => 'Test drives'];

    /**
     * @param EntityStore        $entityStore        The entity store.
     * @param RangeDayRepository $rangeDayRepository A day's instants.
     * @param LeadTable          $leadTable          The `leads` entity type, leads'.
     * @param SaleTable          $saleTable          The `sales` entity type, sales'.
     */
    public function __construct(
        private EntityStore $entityStore,
        private RangeDayRepository $rangeDayRepository,
        private LeadTable $leadTable = new LeadTable(),
        private SaleTable $saleTable = new SaleTable(),
    ) {
    }

    /**
     * @param ReportRange $reportRange A range.
     *
     * @throws QueryException           When a query fails.
     * @throws InvalidArgumentException When an entity type is malformed.
     *
     * @return list<ReportFigure> Questions, then test drives: how many came in during the range, and how many of those
     *                            became a sale; 0 for none.
     */
    public function leads(ReportRange $reportRange): array
    {
        $came = $this->came($reportRange);
        $buyers = $this->buyers($came);
        $counts = [];
        $sold = [];

        foreach ($came as $lead) {
            $kind = $lead['kind'];
            $counts[$kind] = ($counts[$kind] ?? 0) + 1;
            $sold[$kind] = ($sold[$kind] ?? 0) + (in_array($lead['email'], $buyers[$lead['vehicle']] ?? [], true) ? 1 : 0);
        }

        $figures = [];

        foreach (self::KINDS as $kind => $label) {
            $figures[] = new ReportFigure($kind, $label, $counts[$kind] ?? 0, $sold[$kind] ?? 0);
        }

        return $figures;
    }

    /**
     * @param ReportRange $reportRange A range.
     *
     * @throws QueryException           When the query fails.
     * @throws InvalidArgumentException When the entity type is malformed.
     *
     * @return list<array{kind: string, vehicle: int, email: string}> The leads that came in during it, by id, each email
     *                                                                in lower case.
     */
    private function came(ReportRange $reportRange): array
    {
        $rangeDayRepository = $this->rangeDayRepository;
        $rows = $this->entityStore->query($this->leadTable->type())
            ->where('created_at', $rangeDayRepository->start($reportRange->from), Comparison::GreaterOrEqual)
            ->where('created_at', $rangeDayRepository->start($rangeDayRepository->next($reportRange->until)), Comparison::LessThan)
            ->orderBy('id')
            ->rows();
        $came = [];

        foreach ($rows as $row) {
            $came[] = ['kind' => $row->string('kind'), 'vehicle' => $row->int('vehicle_id'), 'email' => strtolower($row->string('email'))];
        }

        return $came;
    }

    /**
     * @param list<array{kind: string, vehicle: int, email: string}> $leads The leads that came in.
     *
     * @throws QueryException           When the query fails.
     * @throws InvalidArgumentException When the entity type is malformed.
     *
     * @return array<int, list<string>> The emails, in lower case, of the customers each lead's car was sold to, by the
     *                                  vehicle's id.
     */
    private function buyers(array $leads): array
    {
        $vehicles = [];

        foreach ($leads as $lead) {
            $vehicles[$lead['vehicle']] = (string) $lead['vehicle'];
        }

        if ($vehicles === []) {
            return [];
        }

        $rows = $this->entityStore->query($this->saleTable->type())
            ->with('customer_id', 'c')
            ->whereIn('vehicle_id', array_values($vehicles))
            ->rows();
        $buyers = [];

        foreach ($rows as $row) {
            $buyers[$row->int('vehicle_id')][] = strtolower($row->string('c_email'));
        }

        return $buyers;
    }
}

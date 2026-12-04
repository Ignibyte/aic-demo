<?php

declare(strict_types=1);

namespace App\Settings\Repository;

use AIC\Database\Contracts\QueryException;
use AIC\Database\Contracts\Row;
use AIC\Entity\Application\EntityStore;
use AIC\Entity\Application\RequestRow;
use App\Finance\Contracts\FinanceRates;
use App\Finance\Service\Payments;
use App\Settings\Entity\ProfileTable;
use App\Staff\Contracts\DealershipNames;
use InvalidArgumentException;
use Override;

/**
 * Staff's `DealershipNames` plugin (#23) and finance's `FinanceRates` plugin (#26): the dealership's name and its
 * default APR from its profile's one row, or the defaults until a first save, for the staff pages and the vehicle
 * page's payment calculator. The generated provider builds it with no arguments, as one singleton for both plugin
 * types, so it reads through the entity store each call hands it, the row alone and no other repository. It holds
 * the row in a `RequestRow` (#393), so a layout and a page that both ask read the profile once per request. A save
 * later in the same request is not seen here; the next request reads it.
 */
final readonly class DealershipNameRepository implements DealershipNames, FinanceRates
{
    /**
     * @param ProfileTable $profileTable The profile's type.
     * @param RequestRow   $requestRow   The profile's row, once this request has read it.
     */
    public function __construct(
        private ProfileTable $profileTable = new ProfileTable(),
        private RequestRow $requestRow = new RequestRow(),
    ) {
    }

    /**
     * @param EntityStore $entityStore The entity store.
     *
     * @throws QueryException           When the profile cannot be read.
     * @throws InvalidArgumentException When its entity type is malformed.
     *
     * @return string The dealership's name.
     */
    #[Override]
    public function name(EntityStore $entityStore): string
    {
        $row = $this->row($entityStore);

        return $row instanceof Row
            ? $row->string('name')
            : ProfileTable::NAME;
    }

    /**
     * @param EntityStore $entityStore The entity store.
     *
     * @throws QueryException           When the profile cannot be read.
     * @throws InvalidArgumentException When its entity type is malformed.
     *
     * @return int The dealership's default APR, in basis points; the standard one until a save sets it.
     */
    #[Override]
    public function apr(EntityStore $entityStore): int
    {
        $row = $this->row($entityStore);

        return $row instanceof Row
            ? $row->intOrNull('default_apr_bp') ?? Payments::STANDARD_APR
            : Payments::STANDARD_APR;
    }

    /**
     * @param EntityStore $entityStore The entity store.
     *
     * @throws QueryException           When the query fails.
     * @throws InvalidArgumentException When the entity type is malformed.
     *
     * @return Row|null The profile's one row, read once per request; null until a first save.
     */
    private function row(EntityStore $entityStore): ?Row
    {
        return $this->requestRow->held()
            ? $this->requestRow->row()
            : $this->requestRow->hold(
                $entityStore->query($this->profileTable->type())->where('slot', ProfileTable::SLOT)->first(),
            );
    }
}

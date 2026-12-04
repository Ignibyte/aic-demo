<?php

declare(strict_types=1);

namespace App\Settings\Repository;

use AIC\Database\Contracts\QueryException;
use AIC\Database\Contracts\Row;
use AIC\Entity\Application\EntityStore;
use App\Finance\Service\Payments;
use App\Settings\Entity\DealershipProfile;
use App\Settings\Entity\OpeningHours;
use App\Settings\Entity\ProfileTable;
use InvalidArgumentException;

/**
 * The dealership's profile (#22), through the entity store: its one row, or the defaults while there is none.
 * `ProfileSaveRepository` saves it; this one reads alone, so `DealershipProfiles`, which every module showing the
 * profile takes, needs nothing but the entity store (AIC #388).
 */
final readonly class ProfileRepository
{
    /**
     * @param EntityStore  $entityStore  The entity store.
     * @param ProfileTable $profileTable The profile's type.
     */
    public function __construct(
        private EntityStore $entityStore,
        private ProfileTable $profileTable = new ProfileTable(),
    ) {
    }

    /**
     * @throws QueryException           When the query fails.
     * @throws InvalidArgumentException When the entity type is malformed.
     *
     * @return DealershipProfile The profile as saved; the defaults until a first save.
     */
    public function profile(): DealershipProfile
    {
        $row = $this->entityStore->query($this->profileTable->type())->where('slot', ProfileTable::SLOT)->first();

        return $row instanceof Row
            ? $this->fromRow($row)
            : $this->defaults();
    }

    /**
     * @return DealershipProfile Ridgeway Motors, open Monday to Saturday from 09:00 to 18:00, aged after 60 days, at the
     *                           standard 6.90% APR, with no address or phone: the profile until an admin saves one, as
     *                           the app had it before.
     */
    public function defaults(): DealershipProfile
    {
        $openingHours = new OpeningHours('09:00', '18:00', '123456');

        return new DealershipProfile(ProfileTable::NAME, '', '', $openingHours, 60, Payments::STANDARD_APR);
    }

    /**
     * @param Row $row The profile's row.
     *
     * @throws QueryException When a column is missing.
     *
     * @return DealershipProfile The profile it holds; a null APR, as a row saved before #26 has, is the standard one.
     */
    public function fromRow(Row $row): DealershipProfile
    {
        return new DealershipProfile(
            $row->string('name'),
            $row->string('address'),
            $row->string('phone'),
            new OpeningHours($row->string('opens_at'), $row->string('closes_at'), $row->string('open_days')),
            $row->int('aged_stock_days'),
            $row->intOrNull('default_apr_bp') ?? Payments::STANDARD_APR,
        );
    }
}

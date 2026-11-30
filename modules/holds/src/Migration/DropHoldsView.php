<?php

declare(strict_types=1);

namespace App\Holds\Migration;

use AIC\Schema\Contracts\Migration;
use AIC\Schema\Contracts\Schema;
use InvalidArgumentException;
use Override;

/**
 * Drops `hold_states` (#50): the holds are read joined to their car, customer and member, their 48 hours held against
 * `ClockDates::daysAgo(2)`. `CreateHoldsView` stays, as history a fresh database replays.
 */
final readonly class DropHoldsView implements Migration
{
    /**
     * @return string Its version, after every migration that made a view (#50).
     */
    #[Override]
    public function version(): string
    {
        return '2026_11_30_000004_drop_hold_states';
    }

    /**
     * @param Schema $schema The schema to describe it on.
     *
     * @throws InvalidArgumentException When a view's name is malformed.
     */
    #[Override]
    public function describe(Schema $schema): void
    {
        $schema->dropView('hold_states');
    }
}

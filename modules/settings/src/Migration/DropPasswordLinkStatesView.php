<?php

declare(strict_types=1);

namespace App\Settings\Migration;

use AIC\Schema\Contracts\Migration;
use AIC\Schema\Contracts\Schema;
use InvalidArgumentException;
use Override;

/**
 * Drops `password_link_states` (#50): a link's 24 hours are held against `ClockDates::daysAgo(1)`.
 * `CreatePasswordLinkStatesView` stays, as history a fresh database replays.
 */
final readonly class DropPasswordLinkStatesView implements Migration
{
    /**
     * @return string Its version, after every migration that made a view (#50).
     */
    #[Override]
    public function version(): string
    {
        return '2026_11_30_000003_drop_password_link_states';
    }

    /**
     * @param Schema $schema The schema to describe it on.
     *
     * @throws InvalidArgumentException When a view's name is malformed.
     */
    #[Override]
    public function describe(Schema $schema): void
    {
        $schema->dropView('password_link_states');
    }
}

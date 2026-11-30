<?php

declare(strict_types=1);

namespace App\Staff\Migration;

use AIC\Schema\Contracts\Migration;
use AIC\Schema\Contracts\Schema;
use InvalidArgumentException;
use Override;

/**
 * Drops `staff_today` (#50), which `AddUserDeactivation` made: a deactivation is dated by the clock's today,
 * `ClockDates::today()`, so module code reads no view. `AddUserDeactivation` stays, as history a fresh database replays.
 */
final readonly class DropStaffTodayView implements Migration
{
    /**
     * @return string Its version, after every migration that made a view (#50).
     */
    #[Override]
    public function version(): string
    {
        return '2026_11_30_000001_drop_staff_today';
    }

    /**
     * @param Schema $schema The schema to describe it on.
     *
     * @throws InvalidArgumentException When a view's name is malformed.
     */
    #[Override]
    public function describe(Schema $schema): void
    {
        $schema->dropView('staff_today');
    }
}

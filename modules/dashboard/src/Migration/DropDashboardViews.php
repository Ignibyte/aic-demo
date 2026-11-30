<?php

declare(strict_types=1);

namespace App\Dashboard\Migration;

use AIC\Schema\Contracts\Migration;
use AIC\Schema\Contracts\Schema;
use InvalidArgumentException;
use Override;

/**
 * Drops the dashboard's four views (#50): its tiles, months, makes and salespeople are reports
 * (`EntityTotals::report()`) over the clock's today. `CreateDashboardViews` stays, as history a fresh database replays.
 */
final readonly class DropDashboardViews implements Migration
{
    /**
     * @return string Its version, after every migration that made a view (#50).
     */
    #[Override]
    public function version(): string
    {
        return '2026_11_30_000006_drop_dashboard_views';
    }

    /**
     * @param Schema $schema The schema to describe it on.
     *
     * @throws InvalidArgumentException When a view's name is malformed.
     */
    #[Override]
    public function describe(Schema $schema): void
    {
        $schema->dropView('dashboard_tiles');
        $schema->dropView('dashboard_months');
        $schema->dropView('dashboard_makes');
        $schema->dropView('dashboard_salespeople');
    }
}

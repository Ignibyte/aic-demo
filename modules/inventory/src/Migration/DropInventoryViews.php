<?php

declare(strict_types=1);

namespace App\Inventory\Migration;

use AIC\Schema\Contracts\Migration;
use AIC\Schema\Contracts\Schema;
use InvalidArgumentException;
use Override;

/**
 * Drops `inventory_today` and `vehicle_listings` (#50): today is the clock's, `ClockDates::today()`, and the vehicles
 * for sale are read from `vehicles` with each listing key worked out in PHP. `CreateTodayView` and
 * `CreateVehicleListingsView` stay, as history a fresh database replays.
 */
final readonly class DropInventoryViews implements Migration
{
    /**
     * @return string Its version, after every migration that made a view (#50).
     */
    #[Override]
    public function version(): string
    {
        return '2026_11_30_000002_drop_inventory_views';
    }

    /**
     * @param Schema $schema The schema to describe it on.
     *
     * @throws InvalidArgumentException When a view's name is malformed.
     */
    #[Override]
    public function describe(Schema $schema): void
    {
        $schema->dropView('inventory_today');
        $schema->dropView('vehicle_listings');
    }
}

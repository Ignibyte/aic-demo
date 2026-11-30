<?php

declare(strict_types=1);

/*
 * The dashboard module's manifest (#8): /app, the first page signed-in staff
 * see. It greets the member in the header, then gives this month's figures as
 * stat tiles, the sales recorded last, and three charts drawn on the server:
 * sales by month, inventory by make and revenue by salesperson. Tessera polls
 * the page itself for the tiles and the latest sales every five seconds
 * (#12), answering 204 when nothing changed (#14). Its reports are queries
 * (EntityTotals::report(), #50) over the vehicles, the sales and the staff,
 * whose modules it requires with the customers'; the views its first migration
 * made are history, which DropDashboardViews drops. It writes nothing; staff's protected
 * prefix keeps the route to signed-in staff. The build reads it; nothing reads
 * it at run time.
 *
 * Its routes under /app need `signed-in` (#48): AIC 0.1.2 builds no route
 * under a protected prefix that does not say what it needs (AIC #304).
 */

use AIC\Module\Contracts\ModuleManifest;
use AIC\Module\Contracts\RouteMethod;
use App\Dashboard\Controller\DashboardPage;
use App\Dashboard\Migration\CreateDashboardViews;
use App\Dashboard\Migration\DropDashboardViews;

return (new ModuleManifest('dashboard'))
    ->requires('customers')
    ->requires('inventory')
    ->requires('sales')
    ->requires('staff')
    ->route(RouteMethod::Get, '/app', DashboardPage::class, needs: 'signed-in')
    ->migration(CreateDashboardViews::class)
    ->migration(DropDashboardViews::class);

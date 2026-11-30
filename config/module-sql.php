<?php

declare(strict_types=1);

use App\Chat\Migration\CreateChatMessagesTable;
use App\Dashboard\Migration\CreateDashboardViews;
use App\Holds\Migration\CreateHoldsView;
use App\Inventory\Migration\CreateTodayView;
use App\Inventory\Migration\CreateVehicleListingsView;
use App\Reports\Migration\CreateReportExportsView;
use App\Reports\Migration\CreateReportRangeViews;
use App\Reports\Migration\CreateReportViews;
use App\Settings\Migration\CreatePasswordLinkStatesView;
use App\Staff\Migration\AddUserDeactivation;

/*
 * The migrations kept as history (#50, AIC #358): each made a view before AIC 0.1.4 read summaries as reports, and a
 * fresh database still replays it before the module's later migration drops the view. gate:8's `aic.moduleSql` lets
 * these alone call `Schema::view()`, and no file under `modules/` hands SQL to the database.
 */
return [
    CreateChatMessagesTable::class,
    CreateDashboardViews::class,
    CreateHoldsView::class,
    CreateTodayView::class,
    CreateVehicleListingsView::class,
    CreateReportExportsView::class,
    CreateReportRangeViews::class,
    CreateReportViews::class,
    CreatePasswordLinkStatesView::class,
    AddUserDeactivation::class,
];

<?php

declare(strict_types=1);

/*
 * The holds module's manifest (#20): a vehicle in stock kept for a customer
 * for 48 hours, off the public site and sold to no one else. It owns the
 * holds table (its hold_states view went in #50), the staff pages under /app/holds,
 * which staff's protected prefix keeps to signed-in staff, and the
 * release-holds job, which its schedule queues every 15 minutes (UTC) to
 * release the holds whose time has passed. It exports HoldRepository, which
 * sales asks whether a vehicle is held for another customer, and
 * HoldTraceRepository, which lists a vehicle's holds, as HoldTrace, for its
 * page's panel (#31). It requires
 * staff for who is signed in and the users, inventory for the vehicles and
 * their status, and customers. The build reads it; nothing reads it at run
 * time.
 *
 * Its routes under /app need `signed-in` (#48): AIC 0.1.2 builds no route
 * under a protected prefix that does not say what it needs (AIC #304).
 */

use AIC\Module\Contracts\ModuleManifest;
use AIC\Module\Contracts\RouteMethod;
use App\Holds\Controller\HoldCreatePost;
use App\Holds\Controller\HoldListPage;
use App\Holds\Controller\HoldNewPage;
use App\Holds\Entity\HoldTrace;
use App\Holds\Job\ReleaseHolds;
use App\Holds\Migration\CreateHoldsTable;
use App\Holds\Migration\CreateHoldsView;
use App\Holds\Migration\DropHoldsView;
use App\Holds\Repository\HoldRepository;
use App\Holds\Repository\HoldRowRepository;
use App\Holds\Repository\HoldTraceRepository;
use App\Holds\Service\HoldServices;

return (new ModuleManifest('holds'))
    ->requires('staff')
    ->requires('inventory')
    ->requires('customers')
    ->route(RouteMethod::Get, '/app/holds/new', HoldNewPage::class, needs: 'signed-in')
    ->route(RouteMethod::Post, '/app/holds', HoldCreatePost::class, needs: 'signed-in')
    ->route(RouteMethod::Get, '/app/holds', HoldListPage::class, needs: 'signed-in')
    ->factory(HoldServices::class)
    ->job('release-holds', ReleaseHolds::class)
    ->schedule('release-holds', 'release-holds', [], '*/15 * * * *')
    ->migration(CreateHoldsTable::class)
    ->migration(CreateHoldsView::class)
    ->migration(DropHoldsView::class)
    ->export(HoldRepository::class)
    ->export(HoldTraceRepository::class)
    ->export(HoldRowRepository::class)
    ->export(HoldTrace::class);

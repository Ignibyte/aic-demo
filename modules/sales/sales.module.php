<?php

declare(strict_types=1);

/*
 * The sales module's manifest (#7): the vehicles Ridgeway Motors sells. The
 * sales table, its seed, the list with its filters and totals, the form that
 * records a sale and marks the vehicle sold, and each sale's page and void,
 * all under /app, which the staff module's protected prefix keeps to
 * signed-in staff. It plugs into the vehicle's and the customer's pages, whose
 * modules it requires. It exports its repository and its `Sale`, through which
 * the dashboard reads the sales recorded last (#14), and `SaleTable`, the
 * entity type the dashboard and reports count the sales through (#50). It requires holds, which
 * it asks whether a vehicle is held for another customer, and tells when a
 * held vehicle is sold to its customer (#20). The build reads it; nothing
 * reads it at run time.
 *
 * Its routes under /app need `signed-in` (#48): AIC 0.1.2 builds no route
 * under a protected prefix that does not say what it needs (AIC #304).
 */

use AIC\Module\Contracts\ModuleManifest;
use AIC\Module\Contracts\RouteMethod;
use App\Customers\Contracts\CustomerPurchases;
use App\Inventory\Contracts\VehicleSales;
use App\Sales\Command\SalesSeed;
use App\Sales\Controller\SaleCreatePost;
use App\Sales\Controller\SaleListPage;
use App\Sales\Controller\SaleNewPage;
use App\Sales\Controller\SalePage;
use App\Sales\Controller\SaleVoidPage;
use App\Sales\Controller\SaleVoidPost;
use App\Sales\Entity\Sale;
use App\Sales\Entity\SaleTable;
use App\Sales\Migration\CreateSalesTable;
use App\Sales\Repository\SaleRepository;
use App\Sales\Service\CustomerPurchaseLookup;
use App\Sales\Service\SaleRecordServices;
use App\Sales\Service\SaleServices;
use App\Sales\Service\VehicleSaleLookup;

return (new ModuleManifest('sales'))
    ->requires('inventory')
    ->requires('customers')
    ->requires('staff')
    ->requires('holds')
    ->route(RouteMethod::Get, '/app/sales', SaleListPage::class, needs: 'signed-in')
    ->route(RouteMethod::Get, '/app/sales/new', SaleNewPage::class, needs: 'signed-in')
    ->route(RouteMethod::Post, '/app/sales', SaleCreatePost::class, needs: 'signed-in')
    ->route(RouteMethod::Get, '/app/sales/{id:int}', SalePage::class, needs: 'signed-in')
    ->route(RouteMethod::Get, '/app/sales/{id:int}/void', SaleVoidPage::class, needs: 'signed-in')
    ->route(RouteMethod::Post, '/app/sales/{id:int}/void', SaleVoidPost::class, needs: 'signed-in')
    ->factory(SaleServices::class)
    ->factory(SaleRecordServices::class)
    ->plugin(VehicleSales::class, VehicleSaleLookup::class)
    ->plugin(CustomerPurchases::class, CustomerPurchaseLookup::class)
    ->command('sales:seed', SalesSeed::class)
    ->migration(CreateSalesTable::class)
    ->export(SaleRepository::class)
    ->export(Sale::class)
    ->export(SaleTable::class);

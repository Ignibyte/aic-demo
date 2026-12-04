<?php

declare(strict_types=1);

namespace App\Sales\Service;

use AIC\Database\Contracts\QueryException;
use AIC\Session\Contracts\Session;
use App\Sales\Entity\Sale;
use App\Staff\Entity\PageOutcome;
use App\Staff\Service\StaffDealership;
use App\Staff\Service\StaffNotices;
use App\Staff\Service\StaffPanels;
use App\Theme\Components\DetailCard\ButtonLink;
use App\Theme\Components\DetailCard\ButtonTone;
use App\Theme\Components\DetailCard\DetailCard;
use App\Theme\Components\DetailCard\Fact;
use App\Theme\Components\StatusBadge\BadgeTone;
use App\Theme\Components\StatusBadge\StatusBadge;
use LogicException;

use function number_format;

/**
 * A sale's page: the notice recording it left, then its card with the vehicle, the customer, the salesperson, the
 * price and the day, and buttons to the vehicle, to the customer, to void it or back to the list.
 */
final readonly class SaleCards
{
    /**
     * @param SaleRecords     $saleRecords     The 404 page.
     * @param StaffPanels     $staffPanels     The sale pages' frame.
     * @param StaffDealership $staffDealership The dealership's name, for the page's line.
     * @param StaffNotices    $staffNotices    The recording's notice.
     */
    public function __construct(
        private SaleRecords $saleRecords,
        private StaffPanels $staffPanels,
        private StaffDealership $staffDealership,
        private StaffNotices $staffNotices = new StaffNotices(),
    ) {
    }

    /**
     * @param Sale|null $sale    The sale the route names; null when no sale has its id.
     * @param Session   $session The visitor's session, which may keep the recording's notice.
     *
     * @throws QueryException When the sale cannot be read.
     * @throws LogicException When a key does not fit the theme.
     *
     * @return PageOutcome The sale's page, or 404.
     */
    public function page(?Sale $sale, Session $session): PageOutcome
    {
        // The notice is taken first, so a sale voided before its 303 landed leaves nothing behind.
        $body = $this->staffNotices->take($session, 'sale-notice');

        if (!$sale instanceof Sale) {
            return $this->saleRecords->missing();
        }

        $body['card'] = $this->card($sale);
        $title = 'Sale of the ' . $sale->vehicle;

        $line = 'What ' . $this->staffDealership->name() . ' keeps on this sale.';

        return $this->staffPanels->page($title, 'Sale record', $line, $body, 200);
    }

    /**
     * @param Sale $sale A sale.
     *
     * @return DetailCard Its card.
     */
    private function card(Sale $sale): DetailCard
    {
        return new DetailCard('sale-title', 'Sale of the ' . $sale->vehicle, new StatusBadge('Sold', BadgeTone::Success, 'sale-badge'), [
            new Fact('VIN', $sale->vin, true),
            new Fact('Customer', $sale->customer, false),
            new Fact('Salesperson', $sale->salesperson, false),
            new Fact('Sale price', '$' . number_format($sale->price), false),
            new Fact('Sold on', $sale->soldOn, false),
        ], '', [
            new ButtonLink('The vehicle', $sale->vehiclePath(), 'sale-vehicle-link', ButtonTone::Primary),
            new ButtonLink('The customer', $sale->customerPath(), 'sale-customer-link', ButtonTone::Secondary),
            new ButtonLink('Void', $sale->path() . '/void', 'sale-void', ButtonTone::Error),
            new ButtonLink('Back to the list', Sale::PAGES, 'sale-back', ButtonTone::Ghost),
        ]);
    }
}

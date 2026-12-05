<?php

declare(strict_types=1);

namespace App\Sales\Controller;

use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Database\Contracts\QueryException;
use AIC\Http\Application\RequestInputs;
use AIC\Session\Application\RequestSession;
use App\Sales\Service\SaleCards;
use App\Sales\Service\SaleRecords;
use LogicException;
use Override;
use Psr\Http\Message\ServerRequestInterface;

/**
 * GET /app/sales/{id}: a sale's page, with the notice recording it left; 404 for an id no sale has. The prefix is
 * protected, so only signed-in staff reach it.
 */
final readonly class SalePage implements Page
{
    /**
     * @param RequestInputs  $requestInputs  Reads the request's values.
     * @param RequestSession $requestSession Reads the visitor's session.
     * @param PageDocuments  $pageDocuments  The theme's document around the page.
     * @param SaleRecords    $saleRecords    The route's sale.
     * @param SaleCards      $saleCards      The sale's page.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private RequestSession $requestSession,
        private PageDocuments $pageDocuments,
        private SaleRecords $saleRecords,
        private SaleCards $saleCards,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The request, from a signed-in member of staff.
     *
     * @throws QueryException When the sale cannot be read.
     * @throws LogicException When the request has no session, or a key does not fit the theme.
     *
     * @return PageResponse The sale's page, or 404.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $session = $this->requestSession->read($serverRequest);
        $sale = $this->saleRecords->find($this->requestInputs->read($serverRequest));
        $pageOutcome = $this->saleCards->page($sale, $session);

        return $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle());
    }
}

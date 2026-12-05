<?php

declare(strict_types=1);

namespace App\Inventory\Controller;

use AIC\Component\Domain\KeyedComponent;
use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Database\Contracts\QueryException;
use AIC\Form\Application\FormTokens;
use AIC\Http\Application\RequestInputs;
use AIC\Session\Application\RequestSession;
use App\Inventory\Service\InventoryList;
use App\Staff\Service\StaffPages;
use LogicException;
use Override;
use Psr\Http\Message\ServerRequestInterface;

/**
 * GET /app/inventory: the vehicles on the lot, searched, filtered, sorted and paged by plain GET parameters. The
 * prefix is protected, so only signed-in staff reach it.
 */
final readonly class InventoryListPage implements Page
{
    /**
     * @param RequestInputs  $requestInputs  Reads the request's values.
     * @param FormTokens     $formTokens     Issues the action bar's guard fields (#29).
     * @param RequestSession $requestSession Reads the visitor's session.
     * @param PageDocuments  $pageDocuments  The theme's document around the page.
     * @param StaffPages     $staffPages     The staff pages' regions.
     * @param InventoryList  $inventoryList  The list.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private FormTokens $formTokens,
        private RequestSession $requestSession,
        private PageDocuments $pageDocuments,
        private StaffPages $staffPages,
        private InventoryList $inventoryList,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The request, from a signed-in member of staff.
     *
     * @throws QueryException When the makes cannot be read.
     * @throws LogicException When the request has no session, or a key or a region does not fit the theme.
     *
     * @return PageResponse The list.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $panel = $this->inventoryList->panel(
            $this->requestInputs->read($serverRequest),
            $this->requestSession->read($serverRequest),
            $this->formTokens->guard($serverRequest),
        );
        $pageOutcome = $this->staffPages->page('Inventory', [new KeyedComponent(InventoryList::KEY, $panel)], 200);

        return $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle());
    }
}

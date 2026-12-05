<?php

declare(strict_types=1);

namespace App\Customers\Controller;

use AIC\Component\Domain\KeyedComponent;
use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Database\Contracts\QueryException;
use AIC\Http\Application\RequestInputs;
use AIC\Session\Application\RequestSession;
use App\Customers\Service\CustomerList;
use App\Customers\Service\CustomerQueries;
use App\Staff\Service\StaffPages;
use LogicException;
use Override;
use Psr\Http\Message\ServerRequestInterface;

/**
 * GET /app/customers: Ridgeway Motors' customers, searched and paged by plain GET parameters. The prefix is
 * protected, so only signed-in staff reach it.
 */
final readonly class CustomerListPage implements Page
{
    /**
     * @param RequestInputs   $requestInputs   Reads the request's values.
     * @param RequestSession  $requestSession  Reads the visitor's session.
     * @param PageDocuments   $pageDocuments   The theme's document around the page.
     * @param StaffPages      $staffPages      The staff pages' regions.
     * @param CustomerQueries $customerQueries Reads what the list is asked for.
     * @param CustomerList    $customerList    The list.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private RequestSession $requestSession,
        private PageDocuments $pageDocuments,
        private StaffPages $staffPages,
        private CustomerQueries $customerQueries,
        private CustomerList $customerList,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The request, from a signed-in member of staff.
     *
     * @throws QueryException When the customers cannot be read.
     * @throws LogicException When the request has no session, or a key or a region does not fit the theme.
     *
     * @return PageResponse The list.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $customerQuery = $this->customerQueries->read($this->requestInputs->read($serverRequest));
        $panel = $this->customerList->panel($customerQuery, $this->requestSession->read($serverRequest));
        $pageOutcome = $this->staffPages->page('Customers', [new KeyedComponent(CustomerList::KEY, $panel)], 200);

        return $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle());
    }
}

<?php

declare(strict_types=1);

namespace App\Storefront\Controller;

use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Database\Contracts\QueryException;
use AIC\Form\Application\FormTokens;
use AIC\Http\Application\RequestInputs;
use AIC\Session\Application\RequestSession;
use App\Chat\Service\ChatDesk;
use App\Generated\ThemeLayoutName;
use App\Storefront\Service\CarListing;
use App\Storefront\Service\StorePages;
use LogicException;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use UnexpectedValueException;

/**
 * GET /cars: the cars for sale, filtered, sorted and paged by plain GET parameters, for anyone, signed in or not.
 */
final readonly class CarListPage implements Page
{
    /**
     * @param RequestInputs  $requestInputs  Reads the request's values.
     * @param RequestSession $requestSession Reads the visitor's session.
     * @param FormTokens     $formTokens     Issues the forms' guard fields.
     * @param PageDocuments  $pageDocuments  The theme's document around the page, in its `store` layout.
     * @param StorePages     $storePages     The public pages' frame.
     * @param CarListing     $carListing     The list.
     * @param ChatDesk       $chatDesk       The chat's dock, which every store page carries (#32).
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private RequestSession $requestSession,
        private FormTokens $formTokens,
        private PageDocuments $pageDocuments,
        private StorePages $storePages,
        private CarListing $carListing,
        private ChatDesk $chatDesk,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The request.
     *
     * @throws QueryException           When the makes, the years or the chat cannot be read.
     * @throws LogicException           When the request carries no session, or a key or a region does not fit the theme.
     * @throws UnexpectedValueException When a stored chat side is no side.
     *
     * @return PageResponse The list.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $inputValues = $this->requestInputs->read($serverRequest);
        $session = $this->requestSession->read($serverRequest);
        $dock = $this->chatDesk->chatting($session)
            ? $this->chatDesk->pageDock($inputValues, $session, $this->formTokens->guard($serverRequest))
            : null;
        $pageOutcome = $this->storePages->page('Cars for sale', $this->carListing->parts($inputValues), 200, $dock);

        return $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle(), ThemeLayoutName::Store);
    }
}

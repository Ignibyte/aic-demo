<?php

declare(strict_types=1);

namespace App\Compare\Controller;

use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Form\Application\FormTokens;
use AIC\Http\Application\RequestInputs;
use AIC\Session\Application\RequestSession;
use AIC\Tessera\Application\TesseraRequests;
use App\Chat\Service\ChatDesk;
use App\Compare\Service\CarComparisons;
use App\Generated\ThemeLayoutName;
use LogicException;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;

/**
 * GET /compare: up to three cars for sale side by side, named by their slugs (`?car=<slug>&car=<slug>`), for anyone;
 * the drawer's fragment for Tessera, a page of its own asked plainly, and 422 for four or more.
 */
final readonly class ComparePage implements Page
{
    /**
     * @param RequestInputs   $requestInputs   Reads the request's values.
     * @param RequestSession  $requestSession  Reads the visitor's session.
     * @param FormTokens      $formTokens      Issues the chat dock's guard fields.
     * @param TesseraRequests $tesseraRequests Reads what Tessera sent.
     * @param PageDocuments   $pageDocuments   The theme's document around the page, in its `store` layout.
     * @param CarComparisons  $carComparisons  The comparison.
     * @param ChatDesk        $chatDesk        The chat's dock, which every store page carries (#32).
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private RequestSession $requestSession,
        private FormTokens $formTokens,
        private TesseraRequests $tesseraRequests,
        private PageDocuments $pageDocuments,
        private CarComparisons $carComparisons,
        private ChatDesk $chatDesk,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The request, with its query and its session.
     *
     * @throws LogicException   When an entity type, a key or a region is malformed, or the request has no session.
     * @throws RuntimeException When the cars, their photos, the profile or the chat cannot be read.
     *
     * @return PageResponse The comparison, or the 422.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $session = $this->requestSession->read($serverRequest);
        $inputValues = $this->requestInputs->read($serverRequest);
        $tessera = $this->tesseraRequests->read($serverRequest)->isTessera();
        $dock = $this->chatDesk->chatting($session)
            ? $this->chatDesk->pageDock($inputValues, $session, $this->formTokens->guard($serverRequest))
            : null;
        $pageOutcome = $this->carComparisons->page($inputValues, $tessera, $dock);

        return $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle(), ThemeLayoutName::Store);
    }
}

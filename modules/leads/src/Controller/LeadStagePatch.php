<?php

declare(strict_types=1);

namespace App\Leads\Controller;

use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Form\Application\FormTokens;
use AIC\Http\Application\RequestInputs;
use AIC\Session\Application\RequestSession;
use App\Leads\Form\StageMoves;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/**
 * PATCH /app/leads/{id:int}/stage: a card moved on the leads board (#30), by its menu or by drag. It answers the board,
 * which AIC answers with the two columns the action names; 422 for a stage that is none of the board's, 403 for
 * someone who may not move the lead, 404 for no lead.
 */
final readonly class LeadStagePatch implements Page
{
    /**
     * @param RequestInputs  $requestInputs  Reads the request's values.
     * @param RequestSession $requestSession Reads the visitor's session.
     * @param FormTokens     $formTokens     Issues the guard fields the board's cards carry.
     * @param PageDocuments  $pageDocuments  The theme's document around the page.
     * @param StageMoves     $stageMoves     The move.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private RequestSession $requestSession,
        private FormTokens $formTokens,
        private PageDocuments $pageDocuments,
        private StageMoves $stageMoves,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The move, with its `stage` and session.
     *
     * @throws Throwable When the lead cannot be read or written, the job cannot be queued, the request has no session,
     *                   or a key or a type does not fit; the move's transaction is rolled back first.
     *
     * @return PageResponse The board, 200; 422, 403 or 404.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $session = $this->requestSession->read($serverRequest);
        $guardFields = $this->formTokens->guard($serverRequest);
        $pageOutcome = $this->stageMoves->patch($this->requestInputs->read($serverRequest), $session, $guardFields);

        return $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle());
    }
}

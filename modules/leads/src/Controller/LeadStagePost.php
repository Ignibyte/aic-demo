<?php

declare(strict_types=1);

namespace App\Leads\Controller;

use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Controller\Domain\PageRedirect;
use AIC\Form\Application\FormTokens;
use AIC\Http\Application\RequestInputs;
use AIC\Session\Application\RequestSession;
use App\Leads\Form\StageMoves;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/**
 * POST /app/leads/{id:int}/stage: a card's "Move to" form sent without script (#30). It answers 303 to the board with a
 * notice; 422 for a stage that is none of the board's, 403 for someone who may not move the lead, 404 for no lead.
 */
final readonly class LeadStagePost implements Page
{
    /**
     * @param RequestInputs  $requestInputs  Reads the request's values.
     * @param FormTokens     $formTokens     Issues the form's guard fields.
     * @param RequestSession $requestSession Reads the visitor's session.
     * @param PageDocuments  $pageDocuments  The theme's document around the page.
     * @param StageMoves     $stageMoves     The move.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private FormTokens $formTokens,
        private RequestSession $requestSession,
        private PageDocuments $pageDocuments,
        private StageMoves $stageMoves,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The posted form, with its `stage` and session.
     *
     * @throws Throwable When the lead cannot be read or written, the job cannot be queued, the request has no session,
     *                   or a key or a type does not fit; the move's transaction is rolled back first.
     *
     * @return PageResponse 303 to the board; 422, 403 or 404.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $inputValues = $this->requestInputs->read($serverRequest);
        $session = $this->requestSession->read($serverRequest);
        $pageOutcome = $this->stageMoves->post($inputValues, $session, $this->formTokens->guard($serverRequest));

        return $pageOutcome->path === ''
            ? $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle())
            : new PageRedirect($pageOutcome->path);
    }
}

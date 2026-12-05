<?php

declare(strict_types=1);

namespace App\Leads\Controller;

use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Controller\Domain\PageRedirect;
use AIC\Http\Application\RequestInputs;
use AIC\Session\Application\RequestSession;
use App\Leads\Form\StageMoves;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/**
 * POST /app/leads/{id:int}/close: closes the lead, a move to Lost on the board (#30), 303 to the list; 409 when it is
 * closed already, 403 for someone who may not move it, 404 for no lead.
 */
final readonly class LeadClosePost implements Page
{
    /**
     * @param RequestInputs  $requestInputs  Reads the request's values.
     * @param RequestSession $requestSession Reads the visitor's session.
     * @param PageDocuments  $pageDocuments  The theme's document around the page.
     * @param StageMoves     $stageMoves     The move, of which a close is one.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private RequestSession $requestSession,
        private PageDocuments $pageDocuments,
        private StageMoves $stageMoves,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The posted form, with its session.
     *
     * @throws Throwable When the lead cannot be read or written, the request has no session, or a key, a type or a
     *                   status does not fit; the move's transaction is rolled back first.
     *
     * @return PageResponse 303 to the list; 409, 403 or 404.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $inputValues = $this->requestInputs->read($serverRequest);
        $pageOutcome = $this->stageMoves->close($inputValues, $this->requestSession->read($serverRequest));

        return $pageOutcome->path === ''
            ? $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle())
            : new PageRedirect($pageOutcome->path);
    }
}

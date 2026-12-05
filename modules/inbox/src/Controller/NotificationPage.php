<?php

declare(strict_types=1);

namespace App\Inbox\Controller;

use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Controller\Domain\PageFullVisit;
use AIC\Database\Contracts\QueryException;
use AIC\Http\Application\RequestInputs;
use AIC\Session\Application\RequestSession;
use App\Inbox\Service\InboxMoves;
use LogicException;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use UnexpectedValueException;

/**
 * GET /app/inbox/{id:int}: opens one of the signed-in member's notifications (#19): marks it read and answers 303 to
 * what it is about, or to the inbox when it links nothing, as a full visit for Tessera, since the link may be a file to
 * save (#21); 404 for a notification that is not theirs.
 */
final readonly class NotificationPage implements Page
{
    /**
     * @param RequestInputs  $requestInputs  Reads the request's values.
     * @param RequestSession $requestSession Reads the visitor's session.
     * @param PageDocuments  $pageDocuments  The theme's document around the 404 page.
     * @param InboxMoves     $inboxMoves     The opening.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private RequestSession $requestSession,
        private PageDocuments $pageDocuments,
        private InboxMoves $inboxMoves,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The request, from a signed-in member of staff.
     *
     * @throws QueryException           When the member or the notification cannot be read or written.
     * @throws LogicException           When the request carries no session, or the users' type or the status does not fit.
     * @throws UnexpectedValueException When the kept role is no role.
     *
     * @return PageResponse 303 on; 404.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $pageOutcome = $this->inboxMoves->open($this->requestInputs->read($serverRequest), $this->requestSession->read($serverRequest));

        return $pageOutcome->path === ''
            ? $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle())
            : new PageFullVisit($pageOutcome->path);
    }
}

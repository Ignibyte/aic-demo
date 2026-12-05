<?php

declare(strict_types=1);

namespace App\Chat\Controller;

use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Controller\Domain\PageUnchanged;
use AIC\Database\Contracts\QueryException;
use AIC\Session\Application\RequestSession;
use AIC\Tessera\Application\TesseraRequests;
use App\Chat\Service\ChatInbox;
use App\Staff\Entity\PageOutcome;
use LogicException;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use UnexpectedValueException;

/**
 * GET /app/chats (#32): the staff's chat inbox, the chats the signed-in member sees, open first; its poll answers 204
 * while nothing changed. Signed out, the protected prefix turns it away.
 */
final readonly class ChatListPage implements Page
{
    /**
     * @param RequestSession  $requestSession  Reads the visitor's session.
     * @param TesseraRequests $tesseraRequests Reads what Tessera sent.
     * @param PageDocuments   $pageDocuments   The theme's document around the page.
     * @param ChatInbox       $chatInbox       The list.
     */
    public function __construct(
        private RequestSession $requestSession,
        private TesseraRequests $tesseraRequests,
        private PageDocuments $pageDocuments,
        private ChatInbox $chatInbox,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The request, from a signed-in member, maybe the list's poll.
     *
     * @throws QueryException           When the chats cannot be read.
     * @throws LogicException           When the request carries no session, or the version cannot be sealed, or a type,
     *                                  a key or the status does not fit.
     * @throws UnexpectedValueException When the kept role is no role.
     *
     * @return PageResponse The list; 204 for its poll while nothing changed.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $pageOutcome = $this->chatInbox->list(
            $this->requestSession->read($serverRequest),
            $this->tesseraRequests->read($serverRequest),
        );

        return $pageOutcome instanceof PageOutcome
            ? $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle())
            : new PageUnchanged();
    }
}

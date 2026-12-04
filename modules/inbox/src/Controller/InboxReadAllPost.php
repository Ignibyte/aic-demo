<?php

declare(strict_types=1);

namespace App\Inbox\Controller;

use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Controller\Domain\PageRedirect;
use AIC\Database\Contracts\QueryException;
use AIC\Session\Application\RequestSession;
use App\Inbox\Service\InboxMoves;
use LogicException;
use Override;
use Psr\Http\Message\ServerRequestInterface;

/**
 * POST /app/inbox/read-all: marks every notification of the signed-in member read (#19) and answers 303 to the inbox
 * with a notice; another member's stay as they were.
 */
final readonly class InboxReadAllPost implements Page
{
    /**
     * @param RequestSession $requestSession Reads the visitor's session.
     * @param InboxMoves     $inboxMoves     Marks them.
     */
    public function __construct(
        private RequestSession $requestSession,
        private InboxMoves $inboxMoves,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The posted form, with its session.
     *
     * @throws QueryException When the notifications cannot be written.
     * @throws LogicException When the request carries no session.
     *
     * @return PageResponse 303 to the inbox.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        return new PageRedirect($this->inboxMoves->readAll($this->requestSession->read($serverRequest)));
    }
}

<?php

declare(strict_types=1);

namespace App\Chat\Controller;

use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Controller\Domain\PageRedirect;
use AIC\Form\Application\FormTokens;
use AIC\Http\Application\RequestInputs;
use AIC\Session\Application\RequestSession;
use App\Chat\Entity\Chat;
use App\Chat\Service\ChatInbox;
use App\Chat\Service\ChatReplies;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/**
 * POST /app/chats/{id}/close (#32): the member ends the chat, which queues its transcript when the visitor left an
 * email; 303 to the list with a notice, 409 for a chat that has ended already, 404 or 403.
 */
final readonly class ChatClosePost implements Page
{
    /**
     * @param RequestInputs  $requestInputs  Reads the request's values.
     * @param FormTokens     $formTokens     Issues the form's guard fields.
     * @param RequestSession $requestSession Reads the visitor's session.
     * @param PageDocuments  $pageDocuments  The theme's document around the page.
     * @param ChatInbox      $chatInbox      The chat the route names, when the member may see it.
     * @param ChatReplies    $chatReplies    The close.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private FormTokens $formTokens,
        private RequestSession $requestSession,
        private PageDocuments $pageDocuments,
        private ChatInbox $chatInbox,
        private ChatReplies $chatReplies,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The posted close, routed with the chat's `id`.
     *
     * @throws Throwable When the chat cannot be read or written, the job queued, or a key or a status does not fit.
     *
     * @return PageResponse The answer.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $session = $this->requestSession->read($serverRequest);
        $chat = $this->chatInbox->readable($this->requestInputs->read($serverRequest), $session);
        $pageOutcome = $chat instanceof Chat
            ? $this->chatReplies->close($chat, $this->formTokens->guard($serverRequest), $session)
            : $chat;

        return $pageOutcome->path === ''
            ? $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle())
            : new PageRedirect($pageOutcome->path);
    }
}

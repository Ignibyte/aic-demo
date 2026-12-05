<?php

declare(strict_types=1);

namespace App\Chat\Controller;

use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Controller\Contracts\SignalPatch;
use AIC\Controller\Domain\PageRedirect;
use AIC\Form\Application\FormTokens;
use AIC\Http\Application\RequestInputs;
use AIC\Session\Application\RequestSession;
use AIC\Tessera\Application\TesseraRequests;
use App\Chat\Entity\Chat;
use App\Chat\Service\ChatInbox;
use App\Chat\Service\ChatReplies;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/**
 * POST /app/chats/{id}/messages (#32): the member's reply; 303 to the chat from a plain form, the conversation's
 * fragments with the `chatSent` patch from Tessera; 422 refused, 409 for a chat that has ended, 404 or 403.
 */
final readonly class ChatReplyPost implements Page
{
    /**
     * @param RequestInputs   $requestInputs   Reads the request's values.
     * @param FormTokens      $formTokens      Issues the form's guard fields.
     * @param RequestSession  $requestSession  Reads the visitor's session.
     * @param TesseraRequests $tesseraRequests Reads what Tessera sent.
     * @param PageDocuments   $pageDocuments   The theme's document around the page.
     * @param ChatInbox       $chatInbox       The chat the route names, when the member may see it.
     * @param ChatReplies     $chatReplies     The reply, and the conversation that answers it.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private FormTokens $formTokens,
        private RequestSession $requestSession,
        private TesseraRequests $tesseraRequests,
        private PageDocuments $pageDocuments,
        private ChatInbox $chatInbox,
        private ChatReplies $chatReplies,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The posted reply, routed with the chat's `id`.
     *
     * @throws Throwable When the chat or its messages cannot be read or written, or a key or a status does not fit.
     *
     * @return PageResponse The answer.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $inputValues = $this->requestInputs->read($serverRequest);
        $session = $this->requestSession->read($serverRequest);
        $chat = $this->chatInbox->readable($inputValues, $session);

        if (!$chat instanceof Chat) {
            return $this->pageDocuments->page($chat->regions, $chat->status, $chat->pageTitle());
        }

        $chatReply = $this->chatReplies->reply($chat, $inputValues, $session);

        if ($chatReply->isTaken() && !$this->tesseraRequests->read($serverRequest)->isTessera()) {
            return new PageRedirect($chat->path());
        }

        $pageOutcome = $this->chatReplies->answer($inputValues, $session, $this->formTokens->guard($serverRequest), $chatReply);
        $pageDocument = $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle());

        return $chatReply->isTaken() && $pageOutcome->status === 200
            ? $pageDocument->withSignalPatch(new SignalPatch('@chat-send', '{"chatSent": ' . $chatReply->sent . '}', false))
            : $pageDocument;
    }
}

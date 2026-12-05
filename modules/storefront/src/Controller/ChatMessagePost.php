<?php

declare(strict_types=1);

namespace App\Storefront\Controller;

use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Controller\Contracts\SignalPatch;
use AIC\Controller\Domain\PageRedirect;
use AIC\Form\Application\FormTokens;
use AIC\Http\Application\RequestInputs;
use AIC\Session\Application\RequestSession;
use AIC\Tessera\Application\TesseraRequests;
use App\Generated\ThemeLayoutName;
use App\Storefront\Form\ChatAnswers;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/**
 * POST /chat/messages (#32): the visitor's message to their open chat; 303 back to the store page it was sent from for
 * a plain form, the send form's fragment with the `chatSent` patch for Tessera; 422 refused or over the limit, 409
 * when no chat is open.
 */
final readonly class ChatMessagePost implements Page
{
    /**
     * @param RequestInputs   $requestInputs   Reads the request's values.
     * @param FormTokens      $formTokens      Issues the forms' guard fields.
     * @param RequestSession  $requestSession  Reads the visitor's session.
     * @param TesseraRequests $tesseraRequests Reads what Tessera sent.
     * @param PageDocuments   $pageDocuments   The theme's document around the page, in its `store` layout.
     * @param ChatAnswers     $chatAnswers     The visitor's chat.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private FormTokens $formTokens,
        private RequestSession $requestSession,
        private TesseraRequests $tesseraRequests,
        private PageDocuments $pageDocuments,
        private ChatAnswers $chatAnswers,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The posted send form, with its session.
     *
     * @throws Throwable When the chat or its messages cannot be read or written, the request has no session, or a key
     *                   or a region does not fit the theme.
     *
     * @return PageResponse The answer.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $inputValues = $this->requestInputs->read($serverRequest);
        $session = $this->requestSession->read($serverRequest);
        $chatReply = $this->chatAnswers->send($inputValues, $session);
        $taken = $chatReply->isTaken();

        if ($taken && !$this->tesseraRequests->read($serverRequest)->isTessera()) {
            return new PageRedirect($this->chatAnswers->back($inputValues));
        }

        $pageOutcome = $this->chatAnswers->page($session, $this->formTokens->guard($serverRequest), $taken ? null : $chatReply);
        $regions = $pageOutcome->regions;
        $pageDocument = $this->pageDocuments->page($regions, $pageOutcome->status, $pageOutcome->pageTitle(), ThemeLayoutName::Store);

        return $taken
            ? $pageDocument->withSignalPatch(new SignalPatch('@chat-send', '{"chatSent": ' . $chatReply->sent . '}', false))
            : $pageDocument;
    }
}

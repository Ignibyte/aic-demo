<?php

declare(strict_types=1);

namespace App\Storefront\Controller;

use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Controller\Domain\PageRedirect;
use AIC\Http\Application\RequestInputs;
use AIC\Session\Application\RequestSession;
use App\Storefront\Form\ChatAnswers;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/**
 * POST /chat/end (#32): the visitor ends their open chat, which queues its transcript when they left an email; 303 back
 * to the store page it was sent from, whether or not a chat was open.
 */
final readonly class ChatEndPost implements Page
{
    /**
     * @param RequestInputs  $requestInputs  Reads the request's values.
     * @param RequestSession $requestSession Reads the visitor's session.
     * @param ChatAnswers    $chatAnswers    The visitor's chat.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private RequestSession $requestSession,
        private ChatAnswers $chatAnswers,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The posted end form, with its session.
     *
     * @throws Throwable When the chat cannot be read or written, the job queued, or the request has no session.
     *
     * @return PageResponse 303 back.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $inputValues = $this->requestInputs->read($serverRequest);

        return new PageRedirect($this->chatAnswers->end($inputValues, $this->requestSession->read($serverRequest)));
    }
}

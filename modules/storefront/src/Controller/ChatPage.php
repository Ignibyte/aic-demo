<?php

declare(strict_types=1);

namespace App\Storefront\Controller;

use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Form\Application\FormTokens;
use AIC\Session\Application\RequestSession;
use App\Generated\ThemeLayoutName;
use App\Storefront\Form\ChatAnswers;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/**
 * GET /chat (#32): the visitor's chat on a page of its own, the dock open, which also marks it read; with no chat open,
 * a page that says so and links to the cars.
 */
final readonly class ChatPage implements Page
{
    /**
     * @param FormTokens     $formTokens     Issues the forms' guard fields.
     * @param RequestSession $requestSession Reads the visitor's session.
     * @param PageDocuments  $pageDocuments  The theme's document around the page, in its `store` layout.
     * @param ChatAnswers    $chatAnswers    The visitor's chat.
     */
    public function __construct(
        private FormTokens $formTokens,
        private RequestSession $requestSession,
        private PageDocuments $pageDocuments,
        private ChatAnswers $chatAnswers,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The request, with its session.
     *
     * @throws Throwable When the chat, its messages or the profile cannot be read, the request has no session, or a key
     *                   or a region does not fit the theme.
     *
     * @return PageResponse The page.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $session = $this->requestSession->read($serverRequest);
        // A visitor with no open chat gets no form token, so the page starts no session for them.
        $guardFields = $this->chatAnswers->chatting($session)
            ? $this->formTokens->guard($serverRequest)
            : null;
        $pageOutcome = $this->chatAnswers->page($session, $guardFields);

        return $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle(), ThemeLayoutName::Store);
    }
}

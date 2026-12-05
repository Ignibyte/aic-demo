<?php

declare(strict_types=1);

namespace App\Inbox\Controller;

use AIC\Component\Domain\KeyedComponent;
use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Database\Contracts\QueryException;
use AIC\Form\Application\FormTokens;
use AIC\Http\Application\RequestInputs;
use AIC\Session\Application\RequestSession;
use App\Inbox\Service\InboxList;
use App\Staff\Service\StaffPages;
use LogicException;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use UnexpectedValueException;

/**
 * GET /app/inbox: the signed-in member's notifications (#19), newest first, twenty a page, each linking to its
 * opening, with "Mark all read" while any is unread.
 */
final readonly class InboxPage implements Page
{
    /**
     * @param RequestInputs  $requestInputs  Reads the request's values.
     * @param RequestSession $requestSession Reads the visitor's session.
     * @param FormTokens     $formTokens     Issues "Mark all read"'s guard fields.
     * @param PageDocuments  $pageDocuments  The theme's document around the page.
     * @param StaffPages     $staffPages     The staff pages' regions.
     * @param InboxList      $inboxList      The inbox's panel.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private RequestSession $requestSession,
        private FormTokens $formTokens,
        private PageDocuments $pageDocuments,
        private StaffPages $staffPages,
        private InboxList $inboxList,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The request, from a signed-in member of staff, with an optional `page`.
     *
     * @throws QueryException           When the member or their notifications cannot be read.
     * @throws LogicException           When the request carries no session, or a key, the users' type or the status does not fit.
     * @throws UnexpectedValueException When the kept role is no role.
     *
     * @return PageResponse The inbox.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $panel = $this->inboxList->panel(
            $this->requestInputs->read($serverRequest),
            $this->requestSession->read($serverRequest),
            $this->formTokens->guard($serverRequest),
        );
        $pageOutcome = $this->staffPages->page('Inbox', [new KeyedComponent('inbox', $panel)], 200);

        return $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle());
    }
}

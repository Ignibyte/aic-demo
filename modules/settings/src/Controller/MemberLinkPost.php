<?php

declare(strict_types=1);

namespace App\Settings\Controller;

use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Controller\Domain\PageRedirect;
use AIC\Http\Application\RequestInputs;
use AIC\Session\Application\RequestSession;
use App\Settings\Service\MemberMoves;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/**
 * POST /app/settings/staff/{id}/link (#22): an admin mails a member a new password link, voiding their older ones; 303
 * to the member, 404 and 403.
 */
final readonly class MemberLinkPost implements Page
{
    /**
     * @param RequestInputs  $requestInputs  Reads the request's values.
     * @param RequestSession $requestSession Reads the visitor's session.
     * @param PageDocuments  $pageDocuments  The theme's document around the page.
     * @param MemberMoves    $memberMoves    Changes a member's access.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private RequestSession $requestSession,
        private PageDocuments $pageDocuments,
        private MemberMoves $memberMoves,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The posted Send a password link form, with its session.
     *
     * @throws Throwable When the records cannot be read or written, or the page cannot be built.
     *
     * @return PageResponse 303 to the member; 404; 403 for anyone but an admin.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $inputValues = $this->requestInputs->read($serverRequest);
        $session = $this->requestSession->read($serverRequest);
        $pageOutcome = $this->memberMoves->link($inputValues, $session);

        return $pageOutcome->path === ''
            ? $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle())
            : new PageRedirect($pageOutcome->path);
    }
}

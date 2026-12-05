<?php

declare(strict_types=1);

namespace App\Settings\Controller;

use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Form\Application\FormTokens;
use AIC\Http\Application\RequestInputs;
use AIC\Session\Application\RequestSession;
use App\Settings\Service\MemberPanels;
use App\Settings\Service\SettingsAccess;
use App\Staff\Entity\StaffAccount;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/**
 * GET /app/settings/staff/{id} (#22): a member's page for an admin: the form for their name and role, their access and
 * the buttons that change it; 404 for an id no member has, 403 for anyone but an admin.
 */
final readonly class MemberPage implements Page
{
    /**
     * @param RequestInputs  $requestInputs  Reads the request's values.
     * @param FormTokens     $formTokens     Issues the forms' guard fields.
     * @param RequestSession $requestSession Reads the visitor's session.
     * @param PageDocuments  $pageDocuments  The theme's document around the page.
     * @param SettingsAccess $settingsAccess Admins only; the member the route names; the 404 page.
     * @param MemberPanels   $memberPanels   The member's page.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private FormTokens $formTokens,
        private RequestSession $requestSession,
        private PageDocuments $pageDocuments,
        private SettingsAccess $settingsAccess,
        private MemberPanels $memberPanels,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest A request for a member's page, with its session.
     *
     * @throws Throwable When the records cannot be read or written, or the page cannot be built.
     *
     * @return PageResponse The page; 404; 403 for anyone but an admin.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $session = $this->requestSession->read($serverRequest);
        $staffAccount = $this->settingsAccess->member($this->requestInputs->read($serverRequest), $session);
        $pageOutcome = $staffAccount instanceof StaffAccount
            ? $this->memberPanels->page($this->formTokens->guard($serverRequest), $session, $staffAccount)
            : $this->settingsAccess->refusal($session);

        return $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle());
    }
}

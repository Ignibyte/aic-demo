<?php

declare(strict_types=1);

namespace App\Settings\Controller;

use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Controller\Domain\PageRedirect;
use AIC\Form\Application\FormTokens;
use AIC\Http\Application\RequestInputs;
use AIC\Session\Application\RequestSession;
use App\Settings\Service\MemberSaves;
use App\Settings\Service\SettingsAccess;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/**
 * POST /app/settings/staff (#22): an admin adds a member from a name, an email and a role, with no password, and mails
 * them a link to set one; 303 to their page, 422 for a refused field or a taken email, 403 for anyone but an admin.
 */
final readonly class MemberAddPost implements Page
{
    /**
     * @param RequestInputs  $requestInputs  Reads the request's values.
     * @param FormTokens     $formTokens     Issues the forms' guard fields.
     * @param RequestSession $requestSession Reads the visitor's session.
     * @param PageDocuments  $pageDocuments  The theme's document around the page.
     * @param SettingsAccess $settingsAccess Admins only.
     * @param MemberSaves    $memberSaves    Adds, shows and saves members.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private FormTokens $formTokens,
        private RequestSession $requestSession,
        private PageDocuments $pageDocuments,
        private SettingsAccess $settingsAccess,
        private MemberSaves $memberSaves,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The posted add form, with its session.
     *
     * @throws Throwable When the records cannot be read or written, or the page cannot be built.
     *
     * @return PageResponse 303 to the new member; the settings page as 422; 403 for anyone but an admin.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $session = $this->requestSession->read($serverRequest);
        $pageOutcome = $this->settingsAccess->guard($session) ?? $this->memberSaves->add(
            $this->requestInputs->read($serverRequest),
            $this->formTokens->guard($serverRequest),
            $session,
        );

        return $pageOutcome->path === ''
            ? $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle())
            : new PageRedirect($pageOutcome->path);
    }
}

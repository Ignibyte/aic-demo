<?php

declare(strict_types=1);

namespace App\Settings\Controller;

use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Form\Application\FormTokens;
use AIC\Session\Application\RequestSession;
use App\Settings\Service\SettingsAccess;
use App\Settings\Service\SettingsPanels;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/**
 * GET /app/settings (#22): the settings page for an admin: the dealership's profile, the staff and adding a member. Anyone
 * else signed in gets 403; the prefix is protected, so only signed-in staff reach it.
 */
final readonly class SettingsPage implements Page
{
    /**
     * @param RequestSession $requestSession Reads the visitor's session.
     * @param FormTokens     $formTokens     Issues the forms' guard fields.
     * @param PageDocuments  $pageDocuments  The theme's document around the page.
     * @param SettingsAccess $settingsAccess Admins only.
     * @param SettingsPanels $settingsPanels The settings page.
     */
    public function __construct(
        private RequestSession $requestSession,
        private FormTokens $formTokens,
        private PageDocuments $pageDocuments,
        private SettingsAccess $settingsAccess,
        private SettingsPanels $settingsPanels,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The request, from a signed-in member of staff.
     *
     * @throws Throwable When the profile or the members cannot be read, or the page cannot be built.
     *
     * @return PageResponse The page; 403 for anyone but an admin.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $session = $this->requestSession->read($serverRequest);
        $pageOutcome = $this->settingsAccess->guard($session)
            ?? $this->settingsPanels->page($this->formTokens->guard($serverRequest), $session);

        return $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle());
    }
}

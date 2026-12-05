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
use App\Settings\Service\ProfileSaves;
use App\Settings\Service\SettingsAccess;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/**
 * POST /app/settings/profile (#22): an admin saves the dealership's profile, upserted when the stored one is still the one
 * the form showed; 303 to the settings, 422 for a refused field, 409 for a stale copy, 400 for an altered envelope and
 * 403 for anyone but an admin.
 */
final readonly class ProfilePost implements Page
{
    /**
     * @param RequestInputs  $requestInputs  Reads the request's values.
     * @param FormTokens     $formTokens     Issues the forms' guard fields.
     * @param RequestSession $requestSession Reads the visitor's session.
     * @param PageDocuments  $pageDocuments  The theme's document around the page.
     * @param SettingsAccess $settingsAccess Admins only.
     * @param ProfileSaves   $profileSaves   The profile's save.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private FormTokens $formTokens,
        private RequestSession $requestSession,
        private PageDocuments $pageDocuments,
        private SettingsAccess $settingsAccess,
        private ProfileSaves $profileSaves,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The posted profile form, with its session.
     *
     * @throws Throwable When the records cannot be read or written, or the page cannot be built.
     *
     * @return PageResponse 303 to the settings; the page again as 422 or 409; 400; 403 for anyone but an admin.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $session = $this->requestSession->read($serverRequest);
        $inputValues = $this->requestInputs->read($serverRequest);
        $guardFields = $this->formTokens->guard($serverRequest);
        $pageOutcome = $this->settingsAccess->guard($session) ?? $this->profileSaves->save($inputValues, $guardFields, $session);

        return $pageOutcome->path === ''
            ? $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle())
            : new PageRedirect($pageOutcome->path);
    }
}

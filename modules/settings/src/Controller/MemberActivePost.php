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
use App\Settings\Service\MemberMoves;
use App\Settings\Service\SettingsAccess;
use App\Staff\Entity\StaffAccount;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/**
 * POST /app/settings/staff/{id}/active (#22): an admin deactivates a member (`active=0`) or reactivates them
 * (`active=1`); 303 to the member, 422 for the last active admin, 404 and 403.
 */
final readonly class MemberActivePost implements Page
{
    /**
     * @param RequestInputs  $requestInputs  Reads the request's values.
     * @param FormTokens     $formTokens     Issues the forms' guard fields.
     * @param RequestSession $requestSession Reads the visitor's session.
     * @param PageDocuments  $pageDocuments  The theme's document around the page.
     * @param SettingsAccess $settingsAccess Admins only; the member the route names; the 404 page.
     * @param MemberMoves    $memberMoves    Changes a member's access.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private FormTokens $formTokens,
        private RequestSession $requestSession,
        private PageDocuments $pageDocuments,
        private SettingsAccess $settingsAccess,
        private MemberMoves $memberMoves,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The posted Deactivate or Reactivate form, with its session.
     *
     * @throws Throwable When the records cannot be read or written, or the page cannot be built.
     *
     * @return PageResponse 303 to the member; their page as 422; 404; 403 for anyone but an admin.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $inputValues = $this->requestInputs->read($serverRequest);
        $session = $this->requestSession->read($serverRequest);
        $staffAccount = $this->settingsAccess->member($inputValues, $session);
        $active = $inputValues->posted('active') === '1';
        $pageOutcome = $staffAccount instanceof StaffAccount
            ? $this->memberMoves->activate($staffAccount, $active, $this->formTokens->guard($serverRequest), $session)
            : $this->settingsAccess->refusal($session);

        return $pageOutcome->path === ''
            ? $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle())
            : new PageRedirect($pageOutcome->path);
    }
}

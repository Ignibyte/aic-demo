<?php

declare(strict_types=1);

namespace App\Staff\Controller;

use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Form\Application\FormTokens;
use AIC\Http\Application\RequestInputs;
use AIC\Session\Application\RequestSession;
use App\Staff\Form\SignInForm;
use App\Staff\Service\StaffDealership;
use LogicException;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;

/**
 * GET /sign-in: the sign-in form, carrying the `next` it was sent with, so signing in comes back there.
 */
final readonly class SignInPage implements Page
{
    /**
     * @param PageDocuments   $pageDocuments   The theme's document around the page.
     * @param StaffDealership $staffDealership The dealership's name, for the panel's line.
     * @param FormTokens      $formTokens      Issues the visitor's guard fields.
     * @param RequestSession  $requestSession  Reads the visitor's session.
     * @param RequestInputs   $requestInputs   Reads the request's values.
     * @param SignInForm      $signInForm      The sign-in page.
     */
    public function __construct(
        private PageDocuments $pageDocuments,
        private StaffDealership $staffDealership,
        private FormTokens $formTokens,
        private RequestSession $requestSession,
        private RequestInputs $requestInputs,
        private SignInForm $signInForm,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The request, with its session and perhaps `?next=`.
     *
     * @throws LogicException   When the page does not fit the theme, or the request carries no session.
     * @throws RuntimeException When the dealership's name cannot be read.
     *
     * @return PageResponse The page.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $pageOutcome = $this->signInForm->page(
            $this->requestSession->read($serverRequest),
            $this->formTokens->guard($serverRequest),
            '',
            $this->requestInputs->read($serverRequest)->query('next'),
            '',
            200,
            $this->staffDealership->name(),
        );

        return $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle());
    }
}

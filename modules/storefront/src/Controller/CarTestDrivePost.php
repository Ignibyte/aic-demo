<?php

declare(strict_types=1);

namespace App\Storefront\Controller;

use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Form\Application\FormTokens;
use AIC\Http\Application\RequestInputs;
use AIC\Session\Application\RequestSession;
use App\Generated\ThemeLayoutName;
use App\Leads\Enum\LeadKind;
use App\Storefront\Service\CarPages;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/**
 * POST /cars/{slug}/test-drive (#18): a visitor's test drive request for a car in stock, on a day and at a time in
 * opening hours, recorded for a salesperson; the car's page answers with a thank-you in the test drive's panel (200),
 * or the form again with its errors (422); 404 for a car that is not for sale.
 */
final readonly class CarTestDrivePost implements Page
{
    /**
     * @param RequestInputs  $requestInputs  Reads the request's values.
     * @param FormTokens     $formTokens     Issues the forms' guard fields.
     * @param RequestSession $requestSession Reads the visitor's session.
     * @param PageDocuments  $pageDocuments  The theme's document around the page, in its `store` layout.
     * @param CarPages       $carPages       The car's page.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private FormTokens $formTokens,
        private RequestSession $requestSession,
        private PageDocuments $pageDocuments,
        private CarPages $carPages,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The posted form, routed with the slug, with its session.
     *
     * @throws Throwable When the car, its photos or the leads cannot be read or written, the request has no session, or
     *                   a key or a region does not fit the theme.
     *
     * @return PageResponse The car's page, thanked or refused; or the 404.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $session = $this->requestSession->read($serverRequest);
        $inputValues = $this->requestInputs->read($serverRequest);
        $pageOutcome = $this->carPages->send(LeadKind::TestDrive, $inputValues, $session, $this->formTokens->guard($serverRequest));

        return $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle(), ThemeLayoutName::Store);
    }
}

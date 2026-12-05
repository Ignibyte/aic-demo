<?php

declare(strict_types=1);

namespace App\Storefront\Controller;

use AIC\Component\Domain\GuardFields;
use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Form\Application\FormTokens;
use AIC\Http\Application\RequestInputs;
use AIC\Session\Application\RequestSession;
use App\Generated\ThemeLayoutName;
use App\Inventory\Entity\ListedVehicle;
use App\Storefront\Service\CarPages;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/**
 * GET /cars/{slug}: one car for sale, its photos, details and price, and the forms to ask about it or book a test
 * drive (#18); 404 in the public look for a car that is sold, on hold or unknown, or for a slug that is not the car's
 * own.
 */
final readonly class CarPage implements Page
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
     * @param ServerRequestInterface $serverRequest The request, routed with the slug, with its session.
     *
     * @throws Throwable When the vehicles, their photos or the chat cannot be read, an entity type is malformed, the
     *                   request has no session, or a key or a region does not fit the theme.
     *
     * @return PageResponse The car's page, or the 404.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $inputValues = $this->requestInputs->read($serverRequest);
        $session = $this->requestSession->read($serverRequest);
        $listedVehicle = $this->carPages->car($inputValues);
        // The 404 issues a form token only for an open chat's dock, so a visitor without one gets no session.
        $guardFields = $listedVehicle instanceof ListedVehicle || $this->carPages->chatting($session)
            ? $this->formTokens->guard($serverRequest)
            : null;
        $pageOutcome = $listedVehicle instanceof ListedVehicle && $guardFields instanceof GuardFields
            ? $this->carPages->show($listedVehicle, $session, $guardFields)
            : $this->carPages->missing($inputValues, $session, $guardFields);

        return $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle(), ThemeLayoutName::Store);
    }
}

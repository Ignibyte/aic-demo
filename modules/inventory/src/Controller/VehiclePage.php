<?php

declare(strict_types=1);

namespace App\Inventory\Controller;

use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Form\Application\FormTokens;
use AIC\Http\Application\RequestInputs;
use AIC\Session\Application\RequestSession;
use AIC\Tessera\Domain\TesseraRequest;
use App\Inventory\Service\VehicleCards;
use LogicException;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;

/**
 * GET /app/inventory/{vin}: a vehicle's page, with the notice its last save left; 404 for a VIN no vehicle has. It
 * answers `private, no-cache` when it shows the vehicle (AIC #254, #43), so Tessera paints a click from the answer a
 * hover prefetched. The prefix is protected, so only signed-in staff reach it.
 */
final readonly class VehiclePage implements Page
{
    /**
     * @param RequestInputs  $requestInputs  Reads the request's values.
     * @param FormTokens     $formTokens     Issues the photo forms' guard fields.
     * @param RequestSession $requestSession Reads the visitor's session.
     * @param PageDocuments  $pageDocuments  The theme's document around the page.
     * @param VehicleCards   $vehicleCards   The vehicle's page.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private FormTokens $formTokens,
        private RequestSession $requestSession,
        private PageDocuments $pageDocuments,
        private VehicleCards $vehicleCards,
    ) {
    }

    /**
     * A Tessera visit (`Tessera-Request: visit`) gets each plugin's panel as its skeleton.
     *
     * @param ServerRequestInterface $serverRequest The request, from a signed-in member of staff.
     *
     * @throws LogicException   When the request has no session, or a key does not fit the theme.
     * @throws RuntimeException When the vehicle, its photos or its sale cannot be read, or its stored status or the
     *                          member's role is not one.
     *
     * @return PageResponse The vehicle's page, prefetchable; or 404.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $pageOutcome = $this->vehicleCards->page(
            $this->requestInputs->read($serverRequest),
            $this->requestSession->read($serverRequest),
            $this->formTokens->guard($serverRequest),
            $serverRequest->getHeaderLine(TesseraRequest::REQUEST) === 'visit',
        );
        $pageDocument = $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle());

        return $pageOutcome->status === 200
            ? $pageDocument->prefetchable()
            : $pageDocument;
    }
}

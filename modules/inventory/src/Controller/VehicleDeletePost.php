<?php

declare(strict_types=1);

namespace App\Inventory\Controller;

use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Controller\Domain\PageRedirect;
use AIC\Form\Application\FormTokens;
use AIC\Http\Application\RequestInputs;
use AIC\Session\Application\RequestSession;
use App\Inventory\Entity\Vehicle;
use App\Inventory\Form\VehicleDeletes;
use App\Inventory\Service\VehicleRecords;
use LogicException;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;

/**
 * POST /app/inventory/{vin}/delete: deletes the vehicle when its envelope seals this vehicle's path and it is not sold,
 * then goes to the list (303); else the delete page again (422), 400 for the envelope, or 404.
 */
final readonly class VehicleDeletePost implements Page
{
    /**
     * @param RequestInputs  $requestInputs  Reads the request's values.
     * @param FormTokens     $formTokens     Issues the form's guard fields.
     * @param RequestSession $requestSession Reads the visitor's session.
     * @param PageDocuments  $pageDocuments  The theme's document around the page.
     * @param VehicleRecords $vehicleRecords The route's vehicle, once its envelope holds, and the 404 and 400 pages.
     * @param VehicleDeletes $vehicleDeletes The delete's flows.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private FormTokens $formTokens,
        private RequestSession $requestSession,
        private PageDocuments $pageDocuments,
        private VehicleRecords $vehicleRecords,
        private VehicleDeletes $vehicleDeletes,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The posted form, with its session.
     *
     * @throws RuntimeException When the vehicle or its photos cannot be read, it cannot be deleted (`QueryException`),
     *                          or its stored status is no status (`UnexpectedValueException`).
     * @throws LogicException   When the request has no session, the envelope cannot be sealed, or a key does not fit the theme.
     *
     * @return PageResponse 303 to the list, 422, 400 or 404.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $inputValues = $this->requestInputs->read($serverRequest);
        $found = $this->vehicleRecords->posted($inputValues);
        $session = $this->requestSession->read($serverRequest);
        $pageOutcome = $found instanceof Vehicle
            ? $this->vehicleDeletes->delete($found, $this->formTokens->guard($serverRequest), $session)
            : $found;

        return $pageOutcome->path === ''
            ? $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle())
            : new PageRedirect($pageOutcome->path);
    }
}

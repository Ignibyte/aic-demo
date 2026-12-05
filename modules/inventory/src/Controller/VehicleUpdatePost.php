<?php

declare(strict_types=1);

namespace App\Inventory\Controller;

use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Controller\Domain\PageRedirect;
use AIC\Database\Contracts\QueryException;
use AIC\Form\Application\FormTokens;
use AIC\Http\Application\RequestInputs;
use AIC\Session\Application\RequestSession;
use App\Inventory\Entity\Vehicle;
use App\Inventory\Form\VehicleSaves;
use App\Inventory\Service\VehicleRecords;
use LogicException;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use UnexpectedValueException;

/**
 * POST /app/inventory/{vin}: saves the edit form when its envelope seals this vehicle's path and every field passes,
 * then goes to the vehicle (303); else the form again (422), 400 for the envelope, or 404.
 */
final readonly class VehicleUpdatePost implements Page
{
    /**
     * @param RequestInputs  $requestInputs  Reads the request's values.
     * @param FormTokens     $formTokens     Issues the form's guard fields.
     * @param RequestSession $requestSession Reads the visitor's session.
     * @param PageDocuments  $pageDocuments  The theme's document around the page.
     * @param VehicleRecords $vehicleRecords The route's vehicle, once its envelope holds, and the 404 and 400 pages.
     * @param VehicleSaves   $vehicleSaves   The form's flows.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private FormTokens $formTokens,
        private RequestSession $requestSession,
        private PageDocuments $pageDocuments,
        private VehicleRecords $vehicleRecords,
        private VehicleSaves $vehicleSaves,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The posted form, with its session.
     *
     * @throws QueryException           When the vehicles cannot be read or written, or the brochure's job cannot be queued.
     * @throws UnexpectedValueException When a status is no status.
     * @throws LogicException           When the request has no session, the envelope cannot be sealed, or a key does not fit the theme.
     *
     * @return PageResponse 303 to the vehicle, 422, 400 or 404.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $inputValues = $this->requestInputs->read($serverRequest);
        $found = $this->vehicleRecords->posted($inputValues);
        $guardFields = $this->formTokens->guard($serverRequest);
        $pageOutcome = $found instanceof Vehicle
            ? $this->vehicleSaves->update($found, $inputValues, $guardFields, $this->requestSession->read($serverRequest))
            : $found;

        return $pageOutcome->path === ''
            ? $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle())
            : new PageRedirect($pageOutcome->path);
    }
}

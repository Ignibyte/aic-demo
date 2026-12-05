<?php

declare(strict_types=1);

namespace App\Inventory\Controller;

use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Form\Application\FormTokens;
use AIC\Http\Application\RequestInputs;
use App\Inventory\Form\VehicleDeletes;
use LogicException;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;

/**
 * GET /app/inventory/{vin}/delete: asks before deleting the vehicle, or says a sold vehicle stays on the record; 404
 * for a VIN no vehicle has.
 */
final readonly class VehicleDeletePage implements Page
{
    /**
     * @param RequestInputs  $requestInputs  Reads the request's values.
     * @param FormTokens     $formTokens     Issues the form's guard fields.
     * @param PageDocuments  $pageDocuments  The theme's document around the page.
     * @param VehicleDeletes $vehicleDeletes The delete's flows.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private FormTokens $formTokens,
        private PageDocuments $pageDocuments,
        private VehicleDeletes $vehicleDeletes,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The request, from a signed-in member of staff.
     *
     * @throws RuntimeException When the vehicle cannot be read (`QueryException`), or its stored status is no status
     *                          (`UnexpectedValueException`).
     * @throws LogicException   When the request has no session, the envelope cannot be sealed, or a key does not fit the theme.
     *
     * @return PageResponse The confirmation, the sold vehicle's notice, or 404.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $pageOutcome = $this->vehicleDeletes->confirm($this->requestInputs->read($serverRequest), $this->formTokens->guard($serverRequest));

        return $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle());
    }
}

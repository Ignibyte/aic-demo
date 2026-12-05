<?php

declare(strict_types=1);

namespace App\Inventory\Controller;

use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Database\Contracts\QueryException;
use AIC\Form\Application\FormTokens;
use AIC\Http\Application\RequestInputs;
use App\Inventory\Form\VehicleRowEdits;
use LogicException;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use UnexpectedValueException;

/**
 * GET /app/inventory/{vin}/row (#28): the vehicle's row in the list, shown, for Cancel and Escape in its form; the
 * inventory page holding that row alone, so Tessera gets the row. 404 for no such vehicle.
 */
final readonly class VehicleRowPage implements Page
{
    /**
     * @param RequestInputs   $requestInputs   Reads the request's values.
     * @param FormTokens      $formTokens      Issues the form's guard fields.
     * @param PageDocuments   $pageDocuments   The theme's document around the page.
     * @param VehicleRowEdits $vehicleRowEdits The row's flows.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private FormTokens $formTokens,
        private PageDocuments $pageDocuments,
        private VehicleRowEdits $vehicleRowEdits,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The request, from a signed-in member of staff.
     *
     * @throws QueryException           When the vehicle cannot be read.
     * @throws UnexpectedValueException When its stored status is no status.
     * @throws LogicException           When the request has no session, a key or a value does not fit, or a region does not fit the theme.
     *
     * @return PageResponse The row shown, or 404.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $inputValues = $this->requestInputs->read($serverRequest);
        $pageOutcome = $this->vehicleRowEdits->shown($inputValues, $this->formTokens->guard($serverRequest));

        return $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle());
    }
}

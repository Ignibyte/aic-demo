<?php

declare(strict_types=1);

namespace App\Inventory\Controller;

use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Database\Contracts\QueryException;
use AIC\Form\Application\FormTokens;
use AIC\Http\Application\RequestInputs;
use AIC\Tessera\Application\TesseraRequests;
use App\Inventory\Form\VehicleRowEdits;
use LogicException;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use UnexpectedValueException;

/**
 * PUT /app/inventory/{vin}/row (#28): saves the row's list price and status when its props seal this vehicle's path
 * and the vehicle form's checks pass, then answers the row shown; else the row as a form again (422), 400 for the props,
 * or 404. AIC's form guard has checked the CSRF token before it is routed.
 */
final readonly class VehicleRowPut implements Page
{
    /**
     * @param RequestInputs   $requestInputs   Reads the request's values.
     * @param FormTokens      $formTokens      Issues the form's guard fields.
     * @param TesseraRequests $tesseraRequests Reads what Tessera sent.
     * @param PageDocuments   $pageDocuments   The theme's document around the page.
     * @param VehicleRowEdits $vehicleRowEdits The row's flows.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private FormTokens $formTokens,
        private TesseraRequests $tesseraRequests,
        private PageDocuments $pageDocuments,
        private VehicleRowEdits $vehicleRowEdits,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The row's save, with its fields, props and session.
     *
     * @throws QueryException           When the vehicle cannot be read or written, or the brochure's job cannot be queued.
     * @throws UnexpectedValueException When a status is no status.
     * @throws LogicException           When the request has no session, a key or a value does not fit, or a region does not fit the theme.
     *
     * @return PageResponse The row shown, 422, 400 or 404.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $inputValues = $this->requestInputs->read($serverRequest);
        $tesseraRequest = $this->tesseraRequests->read($serverRequest);
        $guardFields = $this->formTokens->guard($serverRequest);
        $pageOutcome = $this->vehicleRowEdits->save($inputValues, $tesseraRequest, $guardFields);

        return $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle());
    }
}

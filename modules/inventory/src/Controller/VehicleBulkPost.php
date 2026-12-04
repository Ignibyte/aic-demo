<?php

declare(strict_types=1);

namespace App\Inventory\Controller;

use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Controller\Contracts\SignalPatch;
use AIC\Controller\Domain\PageRedirect;
use AIC\Form\Application\FormTokens;
use AIC\Http\Application\RequestInputs;
use AIC\Session\Application\RequestSession;
use AIC\Tessera\Application\TesseraRequests;
use App\Inventory\Form\VehicleBulkEdits;
use App\Inventory\Form\VehicleEntries;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/**
 * POST /app/inventory/bulk (#29): a bulk edit of the inventory list, for every ticked vehicle at once: a status, a lot
 * location, or a delete once confirmed. All are written in one transaction or none is: 200 with the touched rows and
 * the totals line for Tessera, 303 back to the list for a plain post; the rows and why as 422 when any is refused; the
 * page that asks first for a delete posted without its confirmation. Once a batch is applied, the answer carries a
 * signal patch emptying the selection, which the bar and the totals line hold in the `content` region's scope
 * (AIC #253); a refusal keeps it, and a page without script has none. AIC's form guard has checked the CSRF token, and
 * its write ledger answers a repeated Tessera write, before it is routed.
 */
final readonly class VehicleBulkPost implements Page
{
    /**
     * @param RequestInputs    $requestInputs    Reads the request's values.
     * @param FormTokens       $formTokens       Issues the action bar's guard fields, which the answer shows again.
     * @param RequestSession   $requestSession   Reads the visitor's session.
     * @param TesseraRequests  $tesseraRequests  Reads whether Tessera sent it.
     * @param PageDocuments    $pageDocuments    The theme's document around the page.
     * @param VehicleEntries   $vehicleEntries   Reads the bulk edit from what was posted.
     * @param VehicleBulkEdits $vehicleBulkEdits The bulk edit's flow.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private FormTokens $formTokens,
        private RequestSession $requestSession,
        private TesseraRequests $tesseraRequests,
        private PageDocuments $pageDocuments,
        private VehicleEntries $vehicleEntries,
        private VehicleBulkEdits $vehicleBulkEdits,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The posted bulk edit, with its session.
     *
     * @throws Throwable When a read or a write fails (the transaction rolled back first), the request has no session, or
     *                   an answer does not fit the theme.
     *
     * @return PageResponse 200, 303 or 422.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        // `RequestInputs` keeps single text values alone, so the posted lists, the ticked and shown VINs, are read from
        // the body as it was posted.
        $body = (string) $serverRequest->getBody();
        $bulkEdit = $this->vehicleEntries->bulk(
            $this->requestInputs->read($serverRequest),
            $this->formTokens->guard($serverRequest),
            $this->vehicleEntries->texts($body, 'vins'),
            $this->vehicleEntries->texts($body, 'page'),
            $this->tesseraRequests->read($serverRequest)->isTessera(),
        );
        $pageOutcome = $this->vehicleBulkEdits->post($bulkEdit, $this->requestSession->read($serverRequest));

        if ($pageOutcome->path !== '') {
            return new PageRedirect($pageOutcome->path);
        }

        $pageDocument = $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->title);

        // Only an applied batch answers 200 without asking first; a refusal is 422.
        return $pageOutcome->status === 200 && !$bulkEdit->asksFirst()
            ? $pageDocument->withSignalPatch(new SignalPatch('content', '{"selected":[]}'))
            : $pageDocument;
    }
}

<?php

declare(strict_types=1);

namespace App\Panels\Controller;

use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Controller\Domain\PageUnchanged;
use AIC\Http\Application\RequestInputs;
use AIC\Tessera\Application\TesseraRequests;
use App\Panels\Service\PanelPages;
use App\Panels\Service\SimilarVehiclesPanel;
use App\Staff\Entity\PageOutcome;
use LogicException;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;

/**
 * GET /app/inventory/{vin}/similar (#31): the panel of the vehicles like one, which its page's skeleton loads and the
 * arrived panel polls; 204 when nothing changed, 404 for a VIN no vehicle has. The prefix is protected, so only
 * signed-in staff reach it.
 */
final readonly class SimilarVehiclesPage implements Page
{
    /**
     * @param RequestInputs        $requestInputs        Reads the request's values.
     * @param TesseraRequests      $tesseraRequests      Reads what Tessera sent.
     * @param PageDocuments        $pageDocuments        The theme's document around the page.
     * @param PanelPages           $panelPages           The panels' routes' flow.
     * @param SimilarVehiclesPanel $similarVehiclesPanel The panel.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private TesseraRequests $tesseraRequests,
        private PageDocuments $pageDocuments,
        private PanelPages $panelPages,
        private SimilarVehiclesPanel $similarVehiclesPanel,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The request, from a signed-in member of staff.
     *
     * @throws RuntimeException When the vehicles cannot be read.
     * @throws LogicException   When a key, an anchor or a status does not fit, or the props cannot be sealed.
     *
     * @return PageResponse The panel in the vehicle pages' frame, 204, 400 or 404.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $pageOutcome = $this->panelPages->answer(
            $this->requestInputs->read($serverRequest),
            $this->tesseraRequests->read($serverRequest),
            $this->similarVehiclesPanel,
        );

        return $pageOutcome instanceof PageOutcome
            ? $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle())
            : new PageUnchanged();
    }
}

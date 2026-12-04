<?php

declare(strict_types=1);

namespace App\Reports\Controller;

use AIC\Controller\Contracts\Stream;
use AIC\Controller\Contracts\StreamResponse;
use AIC\Http\Application\RequestInputs;
use AIC\Routing\Domain\RouteNotFoundException;
use AIC\Session\Application\RequestSession;
use AIC\Storage\Application\PrivateFiles;
use App\Reports\Entity\ReportExport;
use App\Reports\Service\ExportDesk;
use LogicException;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;

/**
 * GET /app/reports/exports/{id} (#21): the signed-in member's own export, once its file is written and within its
 * seven days, as `text/csv` saved under its report's and range's name; AIC answers its ETag, conditions and byte
 * range (206, 304, 412, 416). Any other export, or none, answers 404.
 */
final readonly class ReportExportStream implements Stream
{
    /**
     * @param RequestInputs  $requestInputs  Reads the request's values.
     * @param RequestSession $requestSession Reads the visitor's session.
     * @param PrivateFiles   $privateFiles   AIC's private files, where the exports are kept.
     * @param ExportDesk     $exportDesk     Finds the member's export.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private RequestSession $requestSession,
        private PrivateFiles $privateFiles,
        private ExportDesk $exportDesk,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The request, from a signed-in member of staff, routed with the id.
     *
     * @throws LogicException   When the request carries no session, or an entity type or the key is malformed.
     * @throws RuntimeException When the export cannot be read, or is not the member's to download
     *                          (`RouteNotFoundException`, which AIC answers 404).
     *
     * @return StreamResponse The CSV.
     */
    #[Override]
    public function stream(ServerRequestInterface $serverRequest): StreamResponse
    {
        $inputValues = $this->requestInputs->read($serverRequest);
        $reportExport = $this->exportDesk->download($inputValues->route('id'), $this->requestSession->read($serverRequest));

        if (!$reportExport instanceof ReportExport) {
            throw new RouteNotFoundException($inputValues->path);
        }

        return $this->privateFiles->download($reportExport->key(), ExportDesk::CSV, $reportExport->fileName(), $serverRequest);
    }
}

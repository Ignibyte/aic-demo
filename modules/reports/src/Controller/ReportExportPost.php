<?php

declare(strict_types=1);

namespace App\Reports\Controller;

use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Controller\Domain\PageRedirect;
use AIC\Http\Application\RequestInputs;
use AIC\Session\Application\RequestSession;
use App\Reports\Service\ExportPosts;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/**
 * POST /app/reports/exports (#21): stores an export of the posted report over the posted range and queues its job,
 * then answers 303 to the reports over that range with the export named; 403 for a salesperson or without the form
 * token, 422 for no report the page has or a range that is not one.
 */
final readonly class ReportExportPost implements Page
{
    /**
     * @param RequestInputs  $requestInputs  Reads the request's values.
     * @param RequestSession $requestSession Reads the visitor's session.
     * @param PageDocuments  $pageDocuments  The theme's document around the page.
     * @param ExportPosts    $exportPosts    The export's post.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private RequestSession $requestSession,
        private PageDocuments $pageDocuments,
        private ExportPosts $exportPosts,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The posted form, with its session.
     *
     * @throws Throwable When the request has no session, the export cannot be stored or its job queued, or a region
     *                   does not fit the theme.
     *
     * @return PageResponse 303 to the reports; 403 or 422.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $inputValues = $this->requestInputs->read($serverRequest);
        $pageOutcome = $this->exportPosts->post($inputValues, $this->requestSession->read($serverRequest));

        return $pageOutcome->path === ''
            ? $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle())
            : new PageRedirect($pageOutcome->path);
    }
}

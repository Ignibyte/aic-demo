<?php

declare(strict_types=1);

namespace App\Reports\Controller;

use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Form\Application\FormTokens;
use AIC\Http\Application\RequestInputs;
use AIC\Session\Application\RequestSession;
use App\Reports\Service\ReportAccess;
use App\Reports\Service\ReportPanels;
use App\Staff\Entity\StaffMember;
use LogicException;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;

/**
 * GET /app/reports (#21): the managers' four reports over a range, this month unless `from` and `to` name another; a
 * refused range answers 422 with each error beside its field and this month's reports. A salesperson gets 403. The
 * prefix is protected, so only signed-in staff reach it.
 */
final readonly class ReportsPage implements Page
{
    /**
     * @param RequestInputs  $requestInputs  Reads the request's values.
     * @param FormTokens     $formTokens     Issues the export forms' guard fields.
     * @param RequestSession $requestSession Reads the visitor's session.
     * @param PageDocuments  $pageDocuments  The theme's document around the page.
     * @param ReportAccess   $reportAccess   Managers only.
     * @param ReportPanels   $reportPanels   The reports' panels.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private FormTokens $formTokens,
        private RequestSession $requestSession,
        private PageDocuments $pageDocuments,
        private ReportAccess $reportAccess,
        private ReportPanels $reportPanels,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The request, from a signed-in member of staff.
     *
     * @throws RuntimeException When the figures cannot be read, or the kept role is no role.
     * @throws LogicException   When the request has no session, or a key or a region does not fit the theme.
     *
     * @return PageResponse The reports; 422 for a refused range; 403 for a salesperson.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $session = $this->requestSession->read($serverRequest);
        $pageOutcome = $this->reportAccess->manager($session) instanceof StaffMember
            ? $this->reportPanels->page($this->requestInputs->read($serverRequest), $session, $this->formTokens->guard($serverRequest))
            : $this->reportAccess->refused();

        return $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle());
    }
}

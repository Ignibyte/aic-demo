<?php

declare(strict_types=1);

namespace App\Dashboard\Controller;

use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Controller\Domain\PageRedirect;
use AIC\Controller\Domain\PageUnchanged;
use AIC\Database\Contracts\QueryException;
use AIC\Session\Application\RequestSession;
use AIC\Tessera\Application\TesseraRequests;
use App\Dashboard\Service\DashboardLive;
use App\Dashboard\Service\DashboardPoll;
use App\Staff\Service\StaffSession;
use LogicException;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use UnexpectedValueException;

/**
 * GET /app: the dashboard, the first page signed-in staff see. The header greets the member by name and role; under it
 * come this month's figures as stat tiles and the sales recorded last, then sales by month, inventory by make and
 * revenue by salesperson as charts. Each part is built from its source when it is rendered (#14, AIC #192), so a
 * Tessera answer for one part reads that part's figures alone. The tiles and the latest sales sit in one live part,
 * which Tessera refreshes from this page every five seconds (#12); it seals its version in its props, and a refresh of
 * it alone whose version still holds answers 204 before anything is built (AIC #193). The prefix is protected, so an
 * anonymous visitor never reaches it; a session without the member goes to sign in.
 */
final readonly class DashboardPage implements Page
{
    /**
     * @param RequestSession  $requestSession  Reads the visitor's session.
     * @param TesseraRequests $tesseraRequests Reads what the request sent Tessera's way.
     * @param PageDocuments   $pageDocuments   The theme's document around the page.
     * @param DashboardLive   $dashboardLive   What the live part's figures are now.
     * @param DashboardPoll   $dashboardPoll   The live part's poll, its refusal, and the dashboard with its version sealed.
     * @param StaffSession    $staffSession    Who is signed in.
     */
    public function __construct(
        private RequestSession $requestSession,
        private TesseraRequests $tesseraRequests,
        private PageDocuments $pageDocuments,
        private DashboardLive $dashboardLive,
        private DashboardPoll $dashboardPoll,
        private StaffSession $staffSession = new StaffSession(),
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The request, from a signed-in member of staff, maybe a refresh of the
     *                                              live part carrying its props.
     *
     * @throws QueryException           When the figures cannot be read.
     * @throws LogicException           When a key does not fit the theme, the live part's props cannot be sealed, or the
     *                                  request carries no session.
     * @throws UnexpectedValueException When the kept role is no role.
     *
     * @return PageResponse The dashboard; 204 for a refresh of the live part whose figures have not changed; 400 when
     *                      its props were altered; or 303 to sign in.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $staffMember = $this->staffSession->member($this->requestSession->read($serverRequest));

        if ($staffMember === null) {
            return new PageRedirect('/sign-in');
        }

        $version = $this->dashboardLive->version();
        $status = $this->dashboardPoll->answer($this->tesseraRequests->read($serverRequest), $version);

        if ($status === DashboardPoll::UNCHANGED) {
            return new PageUnchanged();
        }

        $pageOutcome = $status === DashboardPoll::REFUSED
            ? $this->dashboardPoll->refused()
            : $this->dashboardPoll->page($staffMember, $version);

        return $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle());
    }
}

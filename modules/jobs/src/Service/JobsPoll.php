<?php

declare(strict_types=1);

namespace App\Jobs\Service;

use AIC\Component\Domain\GuardFields;
use AIC\Database\Contracts\QueryException;
use AIC\Session\Contracts\Session;
use AIC\Tessera\Domain\TesseraRequest;
use App\Staff\Entity\PageOutcome;
use App\Staff\Form\StaffSeals;
use App\Staff\Service\StaffPages;
use JsonException;
use LogicException;
use UnexpectedValueException;

/**
 * The jobs page and a refresh of its live part (#35), as the dashboard's `DashboardPoll` answers one (#14, AIC #193):
 * an admin's request whose props for `@jobs-live` were altered gets 400; a refresh of `@jobs-live` alone whose props
 * carry the version the queue has now is answered before the part is built, with nothing (204); any other gets the
 * page. Tessera sends the part's anchor after its props (protocol 2, AIC #194), so the props are read by the anchor
 * wherever the page places the part.
 */
final readonly class JobsPoll
{
    /**
     * @param JobsAccess $jobsAccess Admins only, and the 400 page.
     * @param JobsLive   $jobsLive   The live part and its version.
     * @param StaffSeals $staffSeals Opens a refresh's props.
     * @param StaffPages $staffPages The staff pages' regions.
     * @param JobsIntro  $jobsIntro  The intro panel.
     */
    public function __construct(
        private JobsAccess $jobsAccess,
        private JobsLive $jobsLive,
        private StaffSeals $staffSeals,
        private StaffPages $staffPages,
        private JobsIntro $jobsIntro = new JobsIntro(),
    ) {
    }

    /**
     * The notice is taken only when the whole page is built: a refresh of the part alone, answered with the part
     * alone, gets the intro without it, and the notice waits in the session for the next whole page.
     *
     * @param Session        $session        The visitor's session.
     * @param TesseraRequest $tesseraRequest What the request sent through Tessera, maybe the live part's props.
     * @param GuardFields    $guardFields    The visitor's CSRF token and honeypot, for the failed jobs' forms.
     *
     * @throws QueryException           When the queue cannot be read.
     * @throws JsonException            When the live part's props cannot be sealed.
     * @throws LogicException           When a key or the status does not fit the theme.
     * @throws UnexpectedValueException When the kept role is no role.
     *
     * @return PageOutcome|null The jobs page; 400 when the props were altered; 403 for anyone but an admin; null for a
     *                          refresh of the live part alone whose version holds, which 204 answers.
     */
    public function answer(Session $session, TesseraRequest $tesseraRequest, GuardFields $guardFields): ?PageOutcome
    {
        $refused = $this->jobsAccess->guard($session);

        if ($refused instanceof PageOutcome) {
            return $refused;
        }

        if (!$this->staffSeals->propsHold($tesseraRequest, JobsLive::ANCHOR)) {
            return $this->jobsAccess->altered();
        }

        $version = $this->jobsLive->version();

        if ($this->staffSeals->unchanged($tesseraRequest, JobsLive::ANCHOR, $version)) {
            return null;
        }

        $intro = $tesseraRequest->refreshesOnly('@' . JobsLive::ANCHOR)
            ? $this->jobsIntro->withoutNotice()
            : $this->jobsIntro->panel($session);

        return $this->staffPages->page('Jobs', [$intro, $this->jobsLive->part($guardFields, $version)], 200);
    }
}

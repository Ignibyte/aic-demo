<?php

declare(strict_types=1);

namespace App\Jobs\Controller;

use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Controller\Domain\PageUnchanged;
use AIC\Database\Contracts\QueryException;
use AIC\Form\Application\FormTokens;
use AIC\Session\Application\RequestSession;
use AIC\Tessera\Application\TesseraRequests;
use App\Jobs\Service\JobsPoll;
use App\Staff\Entity\PageOutcome;
use JsonException;
use LogicException;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use UnexpectedValueException;

/**
 * GET /app/jobs (#35): AIC's queue for an admin. An intro panel says what the page shows and names the console that
 * works the queue, with the notice of a retry or a discard when one was kept; under it the live part holds what waits,
 * runs or retries and what failed, newest first, which Tessera refreshes every five seconds. Every answer reads the
 * queue once for the part's version; a refresh of the part alone whose version still holds answers 204 before the
 * part is built. The notice is taken only when the whole page is built: a refresh of the part alone that the queue
 * has changed builds the intro without it, as its answer sends the part alone. Anyone but an admin gets 403.
 */
final readonly class JobsPage implements Page
{
    /**
     * @param RequestSession  $requestSession  Reads the visitor's session.
     * @param TesseraRequests $tesseraRequests Reads what Tessera sent.
     * @param FormTokens      $formTokens      Issues the failed jobs' forms' guard fields.
     * @param PageDocuments   $pageDocuments   The theme's document around the page.
     * @param JobsPoll        $jobsPoll        The page, a refresh's 204 and the refusals.
     */
    public function __construct(
        private RequestSession $requestSession,
        private TesseraRequests $tesseraRequests,
        private FormTokens $formTokens,
        private PageDocuments $pageDocuments,
        private JobsPoll $jobsPoll,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The request, from a signed-in member of staff, maybe a refresh of the
     *                                              live part carrying its props.
     *
     * @throws QueryException           When the queue cannot be read.
     * @throws JsonException            When the live part's props cannot be sealed.
     * @throws LogicException           When the request carries no session, or a key or the status does not fit the
     *                                  theme.
     * @throws UnexpectedValueException When the kept role is no role.
     *
     * @return PageResponse The jobs page; 204 for a refresh of the live part whose version holds; 400 when its props
     *                      were altered; 403 for anyone but an admin.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $pageOutcome = $this->jobsPoll->answer(
            $this->requestSession->read($serverRequest),
            $this->tesseraRequests->read($serverRequest),
            $this->formTokens->guard($serverRequest),
        );

        return $pageOutcome instanceof PageOutcome
            ? $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle())
            : new PageUnchanged();
    }
}

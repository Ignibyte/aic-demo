<?php

declare(strict_types=1);

namespace App\Leads\Controller;

use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Database\Contracts\QueryException;
use AIC\Form\Application\FormTokens;
use AIC\Http\Application\RequestInputs;
use AIC\Session\Application\RequestSession;
use App\Leads\Service\LeadBoard;
use App\Leads\Service\LeadList;
use App\Leads\Service\LeadQueries;
use LogicException;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use UnexpectedValueException;

/**
 * GET /app/leads: the open leads, newest first, filtered by kind and by salesperson; with `view=board`, the leads board
 * (#30), every lead in its stage's column. The prefix is staff's, so a visitor who is not signed in goes to sign in first.
 */
final readonly class LeadListPage implements Page
{
    /**
     * @param RequestInputs  $requestInputs  Reads the request's values.
     * @param FormTokens     $formTokens     Issues the form's guard fields.
     * @param RequestSession $requestSession Reads the visitor's session.
     * @param PageDocuments  $pageDocuments  The theme's document around the page.
     * @param LeadList       $leadList       The list.
     * @param LeadBoard      $leadBoard      The board.
     * @param LeadQueries    $leadQueries    Reads which of the two is asked for, and gives the tabs between them.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private FormTokens $formTokens,
        private RequestSession $requestSession,
        private PageDocuments $pageDocuments,
        private LeadList $leadList,
        private LeadBoard $leadBoard,
        private LeadQueries $leadQueries,
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The request, from a signed-in member of staff.
     *
     * @throws QueryException           When the leads cannot be read.
     * @throws LogicException           When the request has no session, or a key, a type or a status does not fit.
     * @throws UnexpectedValueException When the kept role is no role.
     *
     * @return PageResponse The list, or the board.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $inputValues = $this->requestInputs->read($serverRequest);
        $session = $this->requestSession->read($serverRequest);
        $pageOutcome = $this->leadQueries->board($inputValues)
            ? $this->leadBoard->page($session, $this->formTokens->guard($serverRequest), 0, '', 200)
            : $this->leadList->page($inputValues, $session);

        return $this->pageDocuments->page($pageOutcome->regions, $pageOutcome->status, $pageOutcome->pageTitle());
    }
}

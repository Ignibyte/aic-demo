<?php

declare(strict_types=1);

namespace App\Leads\Service;

use AIC\Component\Domain\GuardFields;
use AIC\Database\Contracts\QueryException;
use AIC\Entity\Application\EntityNotFoundException;
use AIC\Http\Domain\InputValues;
use AIC\Session\Contracts\Session;
use App\Leads\Entity\Lead;
use App\Leads\Repository\LeadMoveRepository;
use App\Leads\Repository\SellerRepository;
use App\Staff\Entity\PageOutcome;
use App\Staff\Service\StaffNotices;
use InvalidArgumentException;
use UnexpectedValueException;

/**
 * A lead reassigned (#18), by its salesperson or a manager: it answers 303 to the lead's page with a notice. A lead
 * that is not there answers 404, someone else's 403 and a closed one 409; a reassign to someone who is not a
 * salesperson shows the page again as 422. It answers a `PageOutcome`, which the controller turns into its response.
 * A close is a move to Lost on the board (#30), so it is `StageMoves`'.
 */
final readonly class LeadMoves
{
    /**
     * Why a reassign is refused.
     */
    private const string NO_SELLER = 'Choose a salesperson on the list.';

    /**
     * @param LeadMoveRepository $leadMoveRepository Writes the lead.
     * @param SellerRepository   $sellerRepository   The salespeople a lead may go to.
     * @param LeadCards          $leadCards          Finds it, and its pages.
     * @param LeadAccess         $leadAccess         Who may move it.
     * @param StaffNotices       $staffNotices       Leaves the reassign's notice.
     */
    public function __construct(
        private LeadMoveRepository $leadMoveRepository,
        private SellerRepository $sellerRepository,
        private LeadCards $leadCards,
        private LeadAccess $leadAccess = new LeadAccess(),
        private StaffNotices $staffNotices = new StaffNotices(),
    ) {
    }

    /**
     * @param InputValues $inputValues The posted reassign form, as values.
     * @param Session     $session     The sender's session.
     * @param GuardFields $guardFields Their form token and honeypot, for the page shown again.
     *
     * @throws QueryException           When the lead cannot be read or written.
     * @throws EntityNotFoundException  When the lead went meanwhile.
     * @throws InvalidArgumentException When a key, a type or a status does not fit.
     * @throws UnexpectedValueException When the kept role is no role.
     *
     * @return PageOutcome 303 to the lead; 422, 409, 403 or 404.
     */
    public function assign(InputValues $inputValues, Session $session, GuardFields $guardFields): PageOutcome
    {
        $lead = $this->held($inputValues, $session);

        if ($lead instanceof PageOutcome) {
            return $lead;
        }

        $email = $inputValues->posted('salesperson');

        foreach ($this->sellerRepository->all() as $seller) {
            if ($seller->email === $email) {
                $this->leadMoveRepository->assign($lead->id, $seller->id);
                $this->staffNotices->keep($session, 'Assigned this lead to ' . $seller->name . '.');

                return new PageOutcome(303, 'Assigned', $lead->path());
            }
        }

        return $this->leadCards->page($session, $guardFields, $lead, self::NO_SELLER, 422);
    }

    /**
     * @param InputValues $inputValues The posted form, as values.
     * @param Session     $session     The sender's session.
     *
     * @throws QueryException           When the lead cannot be read.
     * @throws InvalidArgumentException When a key, a type or a status does not fit.
     * @throws UnexpectedValueException When the kept role is no role.
     *
     * @return Lead|PageOutcome The route's lead when whoever is signed in may move it; else why not: 404, 403 or 409.
     */
    private function held(InputValues $inputValues, Session $session): Lead|PageOutcome
    {
        $lead = $this->leadCards->find($inputValues);

        if (!$lead instanceof Lead) {
            return $this->leadCards->missing();
        }

        if (!$this->leadAccess->mayMove($session, $lead)) {
            return $this->leadCards->refused($lead);
        }

        return $lead->stage->open()
            ? $lead
            : $this->leadCards->closed($lead);
    }
}

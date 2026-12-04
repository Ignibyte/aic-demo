<?php

declare(strict_types=1);

namespace App\Leads\Form;

use AIC\Component\Domain\GuardFields;
use AIC\Http\Domain\InputValues;
use AIC\Queue\Application\PostgresQueue;
use AIC\Session\Contracts\Session;
use App\Leads\Entity\Lead;
use App\Leads\Enum\LeadStage;
use App\Leads\Repository\LeadMoveRepository;
use App\Leads\Service\LeadAccess;
use App\Leads\Service\LeadBoard;
use App\Leads\Service\LeadCards;
use App\Staff\Entity\PageOutcome;
use App\Staff\Service\StaffNotices;
use Closure;
use Throwable;

/**
 * A lead moved to another stage (#30), the one flow for the board's two stage routes and the lead page's close (#18),
 * which is a move to Lost: 303 to the list with its notice, 409 for a lead closed already. A move
 * locks the lead's row, writes its stage and status, records the move and, for Won with a salesperson, queues the
 * `lead-won` job, all in one transaction. With script the board's `PATCH` is answered with the board page, which AIC
 * answers with the two columns the action names, the moved card taking focus; without script the `POST` is answered 303
 * to the board with a notice. A lead that is not there answers 404, one the viewer may not move 403, and a stage that is
 * none of the five 422. Each flow answers a `PageOutcome`, which the controller turns into its response.
 */
final readonly class StageMoves
{
    /**
     * Why a move is refused when its stage is none of the board's.
     */
    public const string NO_STAGE = "Choose one of the board's stages.";

    /**
     * The job a move to Won queues.
     */
    private const string JOB = 'lead-won';

    /**
     * The board comes first so the stage routes' generated handler part does not open as the lead pages' part does,
     * with the lead cards' services (gate:14).
     *
     * @param LeadBoard          $leadBoard          The board, which answers a move.
     * @param LeadMoveRepository $leadMoveRepository Moves the lead and records it.
     * @param PostgresQueue      $postgresQueue      Queues the Won job, through the move's connection.
     * @param LeadCards          $leadCards          Finds the route's lead, and the 404 and 403 pages.
     * @param LeadAccess         $leadAccess         Who moves it, and whether they may.
     * @param StaffNotices       $staffNotices       Leaves a move's notice.
     */
    public function __construct(
        private LeadBoard $leadBoard,
        private LeadMoveRepository $leadMoveRepository,
        private PostgresQueue $postgresQueue,
        private LeadCards $leadCards,
        private LeadAccess $leadAccess = new LeadAccess(),
        private StaffNotices $staffNotices = new StaffNotices(),
    ) {
    }

    /**
     * @param InputValues $inputValues The board's move, with its route's `id` and its `stage`, as values.
     * @param Session     $session     The mover's session.
     * @param GuardFields $guardFields Their form token and honeypot, which the board's cards carry.
     *
     * @throws Throwable When the lead cannot be read or written, the job cannot be queued, or a key or a type does not
     *                   fit; the move's transaction is rolled back first.
     *
     * @return PageOutcome The board, 200, built with the moved lead; 422, 403 or 404.
     */
    public function patch(InputValues $inputValues, Session $session, GuardFields $guardFields): PageOutcome
    {
        $moved = $this->moved($inputValues, $session, $guardFields);

        return $moved instanceof PageOutcome
            ? $moved
            : $this->leadBoard->page($session, $guardFields, $moved[0]->id, '', 200);
    }

    /**
     * @param InputValues $inputValues A card's form posted without script, with its route's `id` and its `stage`.
     * @param Session     $session     The mover's session.
     * @param GuardFields $guardFields Their form token and honeypot, for the board shown again.
     *
     * @throws Throwable When the lead cannot be read or written, the job cannot be queued, or a key or a type does not
     *                   fit; the move's transaction is rolled back first.
     *
     * @return PageOutcome 303 to the board with a notice; 422, 403 or 404.
     */
    public function post(InputValues $inputValues, Session $session, GuardFields $guardFields): PageOutcome
    {
        $moved = $this->moved($inputValues, $session, $guardFields);

        if ($moved instanceof PageOutcome) {
            return $moved;
        }

        [$lead, $leadStage] = $moved;
        $this->staffNotices->keep($session, 'Moved the lead from ' . $lead->leadDetails->name . ' to ' . $leadStage->label() . '.');

        return new PageOutcome(303, 'Moved', Lead::BOARD);
    }

    /**
     * @param InputValues $inputValues The lead page's close form, with its route's `id`, as values.
     * @param Session     $session     The closer's session.
     *
     * @throws Throwable When the lead cannot be read or written, or a key, a type or a status does not fit; the move's
     *                   transaction is rolled back first.
     *
     * @return PageOutcome 303 to the list with a notice; 409, 403 or 404.
     */
    public function close(InputValues $inputValues, Session $session): PageOutcome
    {
        $lead = $this->held($inputValues, $session);

        if (!$lead instanceof Lead) {
            return $lead;
        }

        if (!$lead->stage->open()) {
            return $this->leadCards->closed($lead);
        }

        $this->write($session, $lead, LeadStage::Lost);
        $this->staffNotices->keep($session, 'Closed the lead from ' . $lead->leadDetails->name . '.');

        return new PageOutcome(303, 'Closed', Lead::PAGES);
    }

    /**
     * Moves the lead in one transaction: the lead's row locked, its stage and status written, the move recorded and, for
     * Won with a salesperson, the `lead-won` job queued through the same connection, so all of it commits or none. A lead
     * gone meanwhile, or at that stage already, is left as it is and nothing is written.
     *
     * @param Session   $session   The mover's session: who moves it.
     * @param Lead      $lead      The lead, as read before the lock.
     * @param LeadStage $leadStage Where it goes.
     *
     * @throws Throwable When the lead cannot be read or written, or the job cannot be queued; the transaction is rolled
     *                   back first.
     */
    public function write(Session $session, Lead $lead, LeadStage $leadStage): void
    {
        $boardViewer = $this->leadAccess->viewer($session);
        $payload = $leadStage === LeadStage::Won && $lead->seller !== null
            ? ['by' => $boardViewer->name, 'lead' => (string) $lead->id]
            : [];
        $this->leadMoveRepository->transaction($this->work($lead->id, $leadStage, $boardViewer->userId, $payload));
    }

    /**
     * @param InputValues $inputValues The board's move, with its route's `id` and its `stage`.
     * @param Session     $session     The mover's session.
     * @param GuardFields $guardFields Their form token and honeypot, for the board shown again.
     *
     * @throws Throwable When the lead cannot be read or written, the job cannot be queued, or a key or a type does not
     *                   fit; the move's transaction is rolled back first.
     *
     * @return array{Lead, LeadStage}|PageOutcome The route's lead, as read before the move, and the stage it moved to;
     *                                            else why not: 404, 403, or the board, 422, for a stage that is none of
     *                                            the board's.
     */
    private function moved(InputValues $inputValues, Session $session, GuardFields $guardFields): array|PageOutcome
    {
        $lead = $this->held($inputValues, $session);

        if (!$lead instanceof Lead) {
            return $lead;
        }

        $leadStage = LeadStage::New->stored($inputValues->posted('stage'));

        if (!$leadStage instanceof LeadStage) {
            return $this->leadBoard->page($session, $guardFields, 0, self::NO_STAGE, 422);
        }

        $this->write($session, $lead, $leadStage);

        return [$lead, $leadStage];
    }

    /**
     * The move's transaction: the lead moved under its lock, and the Won job queued when there is one to queue and the
     * lead moved.
     *
     * @param int                   $leadId    The lead's id.
     * @param LeadStage             $leadStage Where it goes.
     * @param int                   $userId    Who moves it; 0 for no user.
     * @param array<string, string> $payload   The Won job's payload; empty for no job.
     *
     * @return Closure(): void The work `transaction()` runs.
     */
    private function work(int $leadId, LeadStage $leadStage, int $userId, array $payload): Closure
    {
        $leadMoveRepository = $this->leadMoveRepository;
        $postgresQueue = $this->postgresQueue;

        return static function () use ($leadMoveRepository, $postgresQueue, $leadId, $leadStage, $userId, $payload): void {
            $stageMove = $leadMoveRepository->moveLocked($leadId, $leadStage, $userId);

            if ($stageMove === null || $payload === []) {
                return;
            }

            $postgresQueue->dispatch(self::JOB, $payload, 0);
        };
    }

    /**
     * @param InputValues $inputValues A request naming a lead by its route's `id`, as values.
     * @param Session     $session     Its session.
     *
     * @throws Throwable When the lead cannot be read, or a key or a type does not fit.
     *
     * @return Lead|PageOutcome The route's lead when whoever is signed in may move it; else why not: 404 or 403.
     */
    private function held(InputValues $inputValues, Session $session): Lead|PageOutcome
    {
        $lead = $this->leadCards->find($inputValues);

        if (!$lead instanceof Lead) {
            return $this->leadCards->missing();
        }

        return $this->leadAccess->mayMove($session, $lead)
            ? $lead
            : $this->leadCards->refused($lead);
    }
}

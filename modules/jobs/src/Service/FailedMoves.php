<?php

declare(strict_types=1);

namespace App\Jobs\Service;

use AIC\Database\Contracts\QueryException;
use AIC\Http\Domain\InputValues;
use AIC\Queue\Application\PostgresQueue;
use AIC\Session\Contracts\Session;
use App\Staff\Entity\PageOutcome;
use App\Staff\Service\StaffNotices;
use Closure;
use InvalidArgumentException;
use UnexpectedValueException;

use function sprintf;

/**
 * A failed job's Retry now and Discard (#35), through AIC's queue alone: `PostgresQueue::retry()` queues it again with
 * its attempts from 0, and `PostgresQueue::discard()` drops it from the failed record. Each is an admin's: anyone else
 * gets the 403 page before the queue is touched. A change keeps its notice for the jobs page and answers 303 there;
 * an id no failed job has, such as one retried or discarded already, answers 404.
 */
final readonly class FailedMoves
{
    /**
     * @param JobsAccess    $jobsAccess    Admins only; the route's id; the 404 page.
     * @param PostgresQueue $postgresQueue AIC's queue.
     * @param StaffNotices  $staffNotices  Keeps a change's notice.
     */
    public function __construct(
        private JobsAccess $jobsAccess,
        private PostgresQueue $postgresQueue,
        private StaffNotices $staffNotices = new StaffNotices(),
    ) {
    }

    /**
     * @param InputValues $inputValues The posted Retry now form, as values.
     * @param Session     $session     The visitor's session.
     *
     * @throws QueryException           When the queue cannot be changed.
     * @throws InvalidArgumentException When a refusal's page does not fit the theme.
     * @throws UnexpectedValueException When the kept role is no role.
     *
     * @return PageOutcome 303 to the jobs page; 404; 403 for anyone but an admin.
     */
    public function retry(InputValues $inputValues, Session $session): PageOutcome
    {
        $notice = 'Queued failed job %d again. It waits with no attempts.';

        return $this->move($inputValues, $session, $this->postgresQueue->retry(...), $notice);
    }

    /**
     * @param InputValues $inputValues The posted Discard form, as values.
     * @param Session     $session     The visitor's session.
     *
     * @throws QueryException           When the failed record cannot be changed.
     * @throws InvalidArgumentException When a refusal's page does not fit the theme.
     * @throws UnexpectedValueException When the kept role is no role.
     *
     * @return PageOutcome 303 to the jobs page; 404; 403 for anyone but an admin.
     */
    public function discard(InputValues $inputValues, Session $session): PageOutcome
    {
        return $this->move($inputValues, $session, $this->postgresQueue->discard(...), 'Discarded failed job %d.');
    }

    /**
     * @param InputValues        $inputValues The posted form, as values.
     * @param Session            $session     The visitor's session.
     * @param Closure(int): bool $change      The queue's change for a failed job's id: whether it was there.
     * @param string             $notice      The notice, its `%d` the id.
     *
     * @throws QueryException           When the queue cannot be changed.
     * @throws InvalidArgumentException When a refusal's page does not fit the theme.
     * @throws UnexpectedValueException When the kept role is no role.
     *
     * @return PageOutcome 303 to the jobs page; 404; 403 for anyone but an admin.
     */
    private function move(InputValues $inputValues, Session $session, Closure $change, string $notice): PageOutcome
    {
        $refused = $this->jobsAccess->guard($session);

        if ($refused !== null) {
            return $refused;
        }

        $id = $this->jobsAccess->failedId($inputValues);

        if ($id === 0 || !$change($id)) {
            return $this->jobsAccess->missing();
        }

        $this->staffNotices->keep($session, sprintf($notice, $id));

        return new PageOutcome(303, 'Saved', JobsAccess::PAGE);
    }
}

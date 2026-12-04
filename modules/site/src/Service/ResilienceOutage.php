<?php

declare(strict_types=1);

namespace App\Site\Service;

use AIC\Session\Contracts\Session;

/**
 * The resilience feed's outage (#34), kept in the visitor's session so each reviewer's outage is their own: how many
 * of the feed's polls are still to fail, and how many failed in the last outage. "Take the feed down" starts one three
 * polls long; `ResilienceFaults` answers those polls 503 and counts them here, and the poll after them answers again.
 */
final readonly class ResilienceOutage
{
    /**
     * How many polls an outage fails.
     */
    public const int POLLS = 3;

    /**
     * The session key that keeps how many polls are still to fail.
     */
    private const string DOWN = 'site.feed.down';

    /**
     * The session key that keeps how many polls failed in the last outage.
     */
    private const string FAILED = 'site.feed.failed';

    /**
     * Starts an outage: the next three polls fail, and none has failed yet.
     *
     * @param Session $session The take-down post's session.
     */
    public function start(Session $session): void
    {
        $session->set(self::DOWN, (string) self::POLLS);
        $session->set(self::FAILED, '0');
    }

    /**
     * Whether this poll fails; when it does, it is counted: one fewer to fail, one more failed.
     *
     * @param Session $session A poll of the feed's session.
     *
     * @return bool True while the outage has polls left to fail.
     */
    public function fails(Session $session): bool
    {
        $down = $this->down($session);

        if ($down < 1) {
            return false;
        }

        $session->set(self::DOWN, (string) ($down - 1));
        $session->set(self::FAILED, (string) ($this->failed($session) + 1));

        return true;
    }

    /**
     * @param Session $session A request's session.
     *
     * @return int How many polls are still to fail; 0 when the feed is up.
     */
    public function down(Session $session): int
    {
        return (int) ($session->get(self::DOWN) ?? '0');
    }

    /**
     * @param Session $session A request's session.
     *
     * @return int How many polls failed in the last outage; 0 when there was none.
     */
    public function failed(Session $session): int
    {
        return (int) ($session->get(self::FAILED) ?? '0');
    }
}

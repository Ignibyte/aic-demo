<?php

declare(strict_types=1);

namespace App\Staff\Service;

use AIC\Session\Contracts\Session;
use App\Theme\Components\Notice\Notice;
use App\Theme\Components\Notice\NoticeTone;

/**
 * The one line a save or a delete leaves for the page it redirects to, kept in the session and cleared when that
 * page shows it as a success notice. One key serves every staff page, so each page a save or a delete redirects to
 * takes it before anything else, a 404 included, and a notice never waits for some later page.
 */
final readonly class StaffNotices
{
    /**
     * The session key that keeps it.
     */
    private const string KEY = 'staff.notice';

    /**
     * @param Session $session The session of the post that saved or deleted.
     * @param string  $message What to tell the next page.
     */
    public function keep(Session $session, string $message): void
    {
        $session->set(self::KEY, $message);
    }

    /**
     * @param Session $session A page's session.
     * @param string  $id      The notice's id.
     *
     * @return array<string, Notice> The kept line as a success notice under the key `notice`, and cleared; empty when
     *                               none is kept.
     */
    public function take(Session $session, string $id): array
    {
        $message = $session->get(self::KEY) ?? '';

        if ($message === '') {
            return [];
        }

        $session->set(self::KEY, '');

        return ['notice' => new Notice($message, NoticeTone::Success, $id)];
    }
}

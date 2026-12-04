<?php

declare(strict_types=1);

namespace App\Staff\Service;

use AIC\Session\Contracts\Session;
use App\Staff\Entity\StaffMember;
use UnexpectedValueException;

/**
 * The signed-in member of staff, kept in the session at sign-in beside the Authenticator's user id, so the header's
 * block (which takes no services) and `/app` show them without the database. Signing out clears the whole session.
 * `StaffStanding` refreshes it on each request from the users table (#22), so a name or role an admin changed reaches
 * the member's next page, and a role check never reads a role they no longer have. It keeps the stamp of the password
 * they signed in with too (#23), which `StaffStanding` holds to the table's.
 */
final readonly class StaffSession
{
    /**
     * The session key that keeps their email.
     */
    private const string EMAIL = 'staff.email';

    /**
     * The session key that keeps their name.
     */
    private const string NAME = 'staff.name';

    /**
     * The session key that keeps their role's stored value.
     */
    private const string ROLE = 'staff.role';

    /**
     * The session key that keeps the stamp of the password they signed in with.
     */
    private const string STAMP = 'staff.stamp';

    /**
     * @param Roles $roles Reads the stored role.
     */
    public function __construct(
        private Roles $roles = new Roles(),
    ) {
    }

    /**
     * @param Session     $session     The session the Authenticator just signed in.
     * @param StaffMember $staffMember Who signed in.
     */
    public function remember(Session $session, StaffMember $staffMember): void
    {
        $session->set(self::EMAIL, $staffMember->email);
        $session->set(self::NAME, $staffMember->name);
        $session->set(self::ROLE, $staffMember->role->value);
        $session->set(self::STAMP, $staffMember->stamp);
    }

    /**
     * @param Session $session A request's session.
     *
     * @return string The stamp of the password the session signed in with; empty for a session from before it was
     *                kept, or none signed in.
     */
    public function stamp(Session $session): string
    {
        return $session->get(self::STAMP) ?? '';
    }

    /**
     * Keeps the member as the users table has them now, writing the session only when something differs.
     *
     * @param Session     $session     A signed-in request's session.
     * @param StaffMember $staffMember The member as the users table has them.
     */
    public function refresh(Session $session, StaffMember $staffMember): void
    {
        $kept = ($session->get(self::EMAIL) ?? '') === $staffMember->email
            && ($session->get(self::NAME) ?? '') === $staffMember->name
            && ($session->get(self::ROLE) ?? '') === $staffMember->role->value;

        if ($kept) {
            return;
        }

        $this->remember($session, $staffMember);
    }

    /**
     * @param Session $session A request's session.
     *
     * @throws UnexpectedValueException When the kept role is no role.
     *
     * @return StaffMember|null Who is signed in; null for an anonymous visitor.
     */
    public function member(Session $session): ?StaffMember
    {
        $email = $session->get(self::EMAIL) ?? '';

        if ($email === '') {
            return null;
        }

        return new StaffMember($email, $session->get(self::NAME) ?? '', $this->roles->stored($session->get(self::ROLE) ?? ''));
    }
}

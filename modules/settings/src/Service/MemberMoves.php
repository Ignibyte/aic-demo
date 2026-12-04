<?php

declare(strict_types=1);

namespace App\Settings\Service;

use AIC\Component\Domain\GuardFields;
use AIC\Http\Domain\InputValues;
use AIC\Session\Contracts\Session;
use App\Staff\Entity\AccountWrite;
use App\Staff\Entity\PageOutcome;
use App\Staff\Entity\StaffAccount;
use App\Staff\Repository\AccountRepository;
use Throwable;

/**
 * A member's access changed (#22), an admin's alone: `POST …/active` deactivates them (`active=0`), as of the
 * database's today, or reactivates them (`active=1`); deactivating the last active admin is refused with 422 and the
 * reason. `POST …/link` sends them a new password link, voiding their older ones, kept in their inbox and mailed when
 * their login is an address; an admin who sends one to themselves gets it the same way (#23). Each goes back to the
 * member's page (303) with a notice; a member who is not there answers 404.
 */
final readonly class MemberMoves
{
    /**
     * @param SettingsAccess    $settingsAccess    Admins only; the member the route names; the 404 page.
     * @param MemberPanels      $memberPanels      The member's page.
     * @param AccountRepository $accountRepository Deactivates and reactivates.
     * @param LinkMails         $linkMails         Mails a link.
     */
    public function __construct(
        private SettingsAccess $settingsAccess,
        private MemberPanels $memberPanels,
        private AccountRepository $accountRepository,
        private LinkMails $linkMails,
    ) {
    }

    /**
     * An admin's post for a member `MemberActivePost` has found.
     *
     * @param StaffAccount $staffAccount The member the route names.
     * @param bool         $active       True to reactivate them, false to deactivate them.
     * @param GuardFields  $guardFields  The visitor's CSRF token and honeypot, to show their page again.
     * @param Session      $session      The visitor's session.
     *
     * @throws Throwable When the member cannot be read or written; a failed change is rolled back.
     *
     * @return PageOutcome 303 to the member; their page as 422 for the last active admin; 404 when they are gone.
     */
    public function activate(
        StaffAccount $staffAccount,
        bool $active,
        GuardFields $guardFields,
        Session $session,
    ): PageOutcome {
        $outcome = $this->accountRepository->activate($staffAccount->id, $active);

        if ($outcome === AccountWrite::MISSING) {
            return $this->settingsAccess->missing();
        }

        if ($outcome === AccountWrite::LAST_ADMIN) {
            return $this->memberPanels->page($guardFields, $session, $staffAccount, MemberEdits::LAST_ADMIN, 422);
        }

        $notice = $active
            ? 'Reactivated ' . $staffAccount->name . '. They can sign in again.'
            : 'Deactivated ' . $staffAccount->name . '. They are signed out and cannot sign in.';
        return $this->memberPanels->saved($session, $staffAccount, $notice);
    }

    /**
     * @param InputValues $inputValues The posted Send a password link form, as values.
     * @param Session     $session     The visitor's session.
     *
     * @throws Throwable When the member cannot be read, or the link cannot be issued or sent.
     *
     * @return PageOutcome 303 to the member; 404; 403 for anyone but an admin.
     */
    public function link(InputValues $inputValues, Session $session): PageOutcome
    {
        $staffAccount = $this->settingsAccess->member($inputValues, $session);

        if (!$staffAccount instanceof StaffAccount) {
            return $this->settingsAccess->refusal($session);
        }

        $this->linkMails->send($staffAccount, false);
        $notice = 'Sent ' . $staffAccount->name . ' a link to set a new password. It works once, for 24 hours.';
        return $this->memberPanels->saved($session, $staffAccount, $notice);
    }
}

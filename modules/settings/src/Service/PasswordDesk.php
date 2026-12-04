<?php

declare(strict_types=1);

namespace App\Settings\Service;

use AIC\Auth\Contracts\PasswordHasher;
use AIC\Component\Domain\GuardFields;
use AIC\Http\Domain\InputValues;
use AIC\Session\Contracts\Session;
use App\Settings\Entity\PasswordLink;
use App\Settings\Form\PasswordChecks;
use App\Settings\Form\SettingsSeals;
use App\Settings\Repository\LinkRepository;
use App\Staff\Entity\PageOutcome;
use App\Staff\Entity\StaffAccount;
use App\Staff\Repository\AccountRepository;
use App\Staff\Service\StaffNotices;
use Throwable;

/**
 * The page a password link lands on, `/password/{token}` (#22), open to anyone who holds the link. A link whose token is
 * altered answers 400, and one used, voided by a newer one or past its 24 hours 404, each in the app's look with
 * nothing changed. An open link shows the set-password form; its post sets the password and spends the link in one
 * transaction, keeps "Your password is set." for the sign-in page and goes there (303). The new password ends the
 * member's other sessions, whose stamp of the old one staff's `StaffStanding` no longer accepts (#23); when the session
 * that set it is the member's own, `SettingsAccess::restamp()` gives it the new stamp, so it stays signed in. The page
 * reads no destination from its request: its one redirect is to `/sign-in`.
 */
final readonly class PasswordDesk
{
    /**
     * @param SettingsAccess    $settingsAccess    The page's frame and its refusals.
     * @param LinkRepository    $linkRepository    The links.
     * @param AccountRepository $accountRepository The link's member.
     * @param SettingsSeals     $settingsSeals     Opens the token.
     * @param PasswordHasher    $passwordHasher    Hashes the password chosen.
     * @param PasswordChecks    $passwordChecks    The form and its checks.
     * @param StaffNotices      $staffNotices      Keeps the sign-in page's line.
     */
    public function __construct(
        private SettingsAccess $settingsAccess,
        private LinkRepository $linkRepository,
        private AccountRepository $accountRepository,
        private SettingsSeals $settingsSeals,
        private PasswordHasher $passwordHasher,
        private PasswordChecks $passwordChecks = new PasswordChecks(),
        private StaffNotices $staffNotices = new StaffNotices(),
    ) {
    }

    /**
     * @param InputValues $inputValues A request for a link's page, as values.
     * @param GuardFields $guardFields The visitor's CSRF token and honeypot.
     *
     * @throws Throwable When the link or its member cannot be read, or the page cannot be built.
     *
     * @return PageOutcome The form; 400 for an altered link; 404 for one used or expired.
     */
    public function page(InputValues $inputValues, GuardFields $guardFields): PageOutcome
    {
        $id = $this->settingsSeals->linkId($inputValues->route('link'));

        if ($id === 0) {
            return $this->settingsAccess->linkAltered();
        }

        $staffAccount = $this->member($this->linkRepository->find($id));

        return $staffAccount instanceof StaffAccount
            ? $this->form($inputValues, $guardFields, $staffAccount, [], 200)
            : $this->settingsAccess->linkSpent();
    }

    /**
     * @param InputValues $inputValues The posted form, as values.
     * @param GuardFields $guardFields The visitor's CSRF token and honeypot.
     * @param Session     $session     The visitor's session.
     *
     * @throws Throwable When the link or its member cannot be read or written; a failed set is rolled back.
     *
     * @return PageOutcome 303 to sign-in; the form as 422; 400 for an altered link; 404 for one used or expired.
     */
    public function post(InputValues $inputValues, GuardFields $guardFields, Session $session): PageOutcome
    {
        $id = $this->settingsSeals->linkId($inputValues->route('link'));

        if ($id === 0) {
            return $this->settingsAccess->linkAltered();
        }

        $passwordLink = $this->linkRepository->find($id);

        return $passwordLink instanceof PasswordLink
            ? $this->set($inputValues, $guardFields, $session, $passwordLink)
            : $this->settingsAccess->linkSpent();
    }

    /**
     * @param InputValues  $inputValues  The posted form, as values.
     * @param GuardFields  $guardFields  The visitor's CSRF token and honeypot.
     * @param Session      $session      The visitor's session.
     * @param PasswordLink $passwordLink The link its token names.
     *
     * @throws Throwable When the link or its member cannot be read or written; a failed set is rolled back.
     *
     * @return PageOutcome 303 to sign-in; the form as 422; 404 for a link used or expired.
     */
    private function set(
        InputValues $inputValues,
        GuardFields $guardFields,
        Session $session,
        PasswordLink $passwordLink,
    ): PageOutcome {
        $staffAccount = $this->member($passwordLink);

        if (!$staffAccount instanceof StaffAccount) {
            return $this->settingsAccess->linkSpent();
        }

        $errors = $this->passwordChecks->errors($inputValues);

        if ($errors !== []) {
            return $this->form($inputValues, $guardFields, $staffAccount, $errors, 422);
        }

        $passwordHash = $this->passwordHasher->hash($this->passwordChecks->password($inputValues));

        if (!$this->linkRepository->use($passwordLink, $passwordHash)) {
            return $this->settingsAccess->linkSpent();
        }

        $this->settingsAccess->restamp($session, $staffAccount, $this->linkRepository->member($staffAccount->id));
        $this->staffNotices->keep($session, 'Your password is set. Sign in with it.');

        return new PageOutcome(303, 'Saved', '/sign-in');
    }

    /**
     * @param PasswordLink|null $passwordLink A link, or null when the token names none.
     *
     * @throws Throwable When the member cannot be read, or their role is no role.
     *
     * @return StaffAccount|null The link's member while the link is open; null when it is used, expired or gone.
     */
    private function member(?PasswordLink $passwordLink): ?StaffAccount
    {
        return $passwordLink instanceof PasswordLink && $passwordLink->open()
            ? $this->accountRepository->find($passwordLink->userId)
            : null;
    }

    /**
     * @param InputValues           $inputValues  A request to a link's route, as values.
     * @param GuardFields           $guardFields  The visitor's CSRF token and honeypot.
     * @param StaffAccount          $staffAccount The link's member.
     * @param array<string, string> $errors       Why each refused field is refused, by name.
     * @param int                   $status       200, or 422 after a refusal.
     *
     * @throws Throwable When a key or the status does not fit the theme.
     *
     * @return PageOutcome The set-password page, posting back to the link's own path.
     */
    private function form(
        InputValues $inputValues,
        GuardFields $guardFields,
        StaffAccount $staffAccount,
        array $errors,
        int $status,
    ): PageOutcome {
        $form = $this->passwordChecks->form($guardFields, LinkMails::PAGES . $inputValues->route('link'), $errors);
        $description = 'For ' . $staffAccount->name . ', who signs in as ' . $staffAccount->email . '. The link works once.';

        return $this->settingsAccess->panel('Set your password', $description, ['form' => $form], $status);
    }
}

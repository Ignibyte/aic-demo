<?php

declare(strict_types=1);

namespace App\Settings\Service;

use AIC\Component\Domain\GuardFields;
use AIC\Http\Domain\InputValues;
use AIC\Session\Contracts\Session;
use App\Settings\Form\MemberChecks;
use App\Settings\Form\MemberEntry;
use App\Settings\Form\MemberFields;
use App\Staff\Entity\PageOutcome;
use App\Staff\Entity\StaffAccount;
use App\Staff\Repository\AccountRepository;
use Throwable;

use function trim;

/**
 * A member added (#22), an admin's alone: `MemberAddPost` refuses anyone else first. Adding checks the name, email and
 * role, stores the member with no password, mails them a link and goes to their page (303) with a notice; a refused
 * field or a taken email answers the settings page again as 422. `MemberPage` shows a member, and their edit form's
 * post is `MemberEdits`'.
 */
final readonly class MemberSaves
{
    /**
     * @param SettingsPanels    $settingsPanels    The settings page, for a refused add.
     * @param MemberPanels      $memberPanels      The new member's page, and the add's notice.
     * @param AccountRepository $accountRepository The members.
     * @param MemberChecks      $memberChecks      Reads and checks a post.
     * @param MemberFields      $memberFields      The add form.
     * @param LinkMails         $linkMails         Mails a new member their link.
     */
    public function __construct(
        private SettingsPanels $settingsPanels,
        private MemberPanels $memberPanels,
        private AccountRepository $accountRepository,
        private MemberChecks $memberChecks,
        private MemberFields $memberFields,
        private LinkMails $linkMails,
    ) {
    }

    /**
     * @param InputValues $inputValues The posted add form, as values.
     * @param GuardFields $guardFields The visitor's CSRF token and honeypot, to show the form again.
     * @param Session     $session     The visitor's session.
     *
     * @throws Throwable When the members cannot be read or written, or the link cannot be issued or sent.
     *
     * @return PageOutcome 303 to the new member; the settings page again as 422.
     */
    public function add(InputValues $inputValues, GuardFields $guardFields, Session $session): PageOutcome
    {
        $memberEntry = $this->memberChecks->posted($inputValues);
        $errors = $this->memberChecks->errors($memberEntry, true);

        if ($errors !== []) {
            return $this->refused($guardFields, $session, $memberEntry, $errors);
        }

        $id = $this->accountRepository->add($memberEntry->email, trim($memberEntry->name), $memberEntry->role);
        $staffAccount = $id === null
            ? null
            : $this->accountRepository->find($id);

        if (!$staffAccount instanceof StaffAccount) {
            return $this->refused($guardFields, $session, $memberEntry, ['email' => MemberChecks::EMAIL_TAKEN]);
        }

        $this->linkMails->send($staffAccount, true);
        $notice = 'Added ' . $staffAccount->name . ' and mailed them a link to set a password.';

        return $this->memberPanels->saved($session, $staffAccount, $notice);
    }

    /**
     * @param GuardFields           $guardFields The visitor's CSRF token and honeypot.
     * @param Session               $session     The visitor's session.
     * @param MemberEntry           $memberEntry What was typed.
     * @param array<string, string> $errors      Why each refused field is refused, by name.
     *
     * @throws Throwable When the page cannot be built.
     *
     * @return PageOutcome The settings page as 422, the add form with what was typed and the errors.
     */
    private function refused(
        GuardFields $guardFields,
        Session $session,
        MemberEntry $memberEntry,
        array $errors,
    ): PageOutcome {
        return $this->settingsPanels->withAdd($guardFields, $session, $this->memberFields->add($guardFields, $memberEntry, $errors), 422);
    }
}

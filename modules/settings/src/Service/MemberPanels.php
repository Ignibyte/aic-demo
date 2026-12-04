<?php

declare(strict_types=1);

namespace App\Settings\Service;

use AIC\Component\Domain\Form;
use AIC\Component\Domain\GuardFields;
use AIC\Component\Domain\KeyedComponent;
use AIC\Session\Contracts\Session;
use App\Settings\Form\AccessForms;
use App\Settings\Form\MemberEntry;
use App\Settings\Form\MemberFields;
use App\Staff\Entity\PageOutcome;
use App\Staff\Entity\StaffAccount;
use App\Staff\Service\StaffNotices;
use App\Staff\Service\StaffPages;
use App\Theme\Components\Panel\Panel;
use InvalidArgumentException;
use LogicException;

/**
 * A member's page, `/app/settings/staff/{id}` (#22): in the staff frame, two panels. The member (the notice a change
 * kept, then the form for their name and role) and their access (whether they may sign in, a refusal's warning, and
 * the Deactivate or Reactivate and Send a password link buttons).
 */
final readonly class MemberPanels
{
    /**
     * @param StaffPages   $staffPages   The staff pages' regions.
     * @param MemberFields $memberFields The edit form.
     * @param AccessForms  $accessForms  The access panel's warning and buttons.
     * @param StaffNotices $staffNotices Keeps a change's notice, and takes it for the page.
     */
    public function __construct(
        private StaffPages $staffPages,
        private MemberFields $memberFields,
        private AccessForms $accessForms = new AccessForms(),
        private StaffNotices $staffNotices = new StaffNotices(),
    ) {
    }

    /**
     * @param StaffAccount $staffAccount A member.
     *
     * @return string Their page's path.
     */
    public function path(StaffAccount $staffAccount): string
    {
        return MemberTable::PAGES . $staffAccount->id;
    }

    /**
     * @param StaffAccount $staffAccount A member.
     *
     * @return array<string, string> Their name and role's stored value, as the edit form shows them and seals them.
     */
    public function shown(StaffAccount $staffAccount): array
    {
        return ['name' => $staffAccount->name, 'role' => $staffAccount->role->value];
    }

    /**
     * @param GuardFields  $guardFields  The visitor's CSRF token and honeypot.
     * @param Session      $session      The visitor's session.
     * @param StaffAccount $staffAccount The member.
     * @param string       $warning      Why a change of their access was refused; empty for none.
     * @param int          $status       200, or 422 with the warning.
     *
     * @throws LogicException When an envelope cannot be sealed, or a key or the status does not fit the theme.
     *
     * @return PageOutcome The page, the edit form filled from the member.
     */
    public function page(
        GuardFields $guardFields,
        Session $session,
        StaffAccount $staffAccount,
        string $warning = '',
        int $status = 200,
    ): PageOutcome {
        $memberEntry = new MemberEntry($staffAccount->name, '', $staffAccount->role->value);
        $form = $this->memberFields->edit($guardFields, $this->path($staffAccount), $memberEntry, [], $this->shown($staffAccount), '');

        return $this->document($guardFields, $session, $staffAccount, $form, $warning, $status);
    }

    /**
     * @param GuardFields  $guardFields  The visitor's CSRF token and honeypot, for the access forms.
     * @param Session      $session      The visitor's session.
     * @param StaffAccount $staffAccount The member.
     * @param Form         $form         The edit form as a post left it.
     * @param string       $warning      Why a change of their access was refused; empty for none.
     * @param int          $status       The page's status: 200, 409 or 422.
     *
     * @throws LogicException When a key or the status does not fit the theme.
     *
     * @return PageOutcome The page.
     */
    public function document(
        GuardFields $guardFields,
        Session $session,
        StaffAccount $staffAccount,
        Form $form,
        string $warning,
        int $status,
    ): PageOutcome {
        $member = [];

        foreach ($this->staffNotices->take($session, 'member-notice') as $key => $notice) {
            $member[] = new KeyedComponent($key, $notice);
        }

        $member[] = new KeyedComponent('form', $form);
        $access = $this->accessForms->body($guardFields, $this->path($staffAccount), $staffAccount->active(), $warning);
        $panels = [
            new KeyedComponent('member', new Panel('member', $staffAccount->name, 'Signs in as ' . $staffAccount->email, true, $member)),
            new KeyedComponent('access', new Panel('access', 'Access', $this->access($staffAccount), true, $access)),
        ];

        return $this->staffPages->page($staffAccount->name, $panels, $status);
    }

    /**
     * @param Session      $session      The session of the post that changed the member.
     * @param StaffAccount $staffAccount The member.
     * @param string       $notice       What their page says was done.
     *
     * @throws InvalidArgumentException Never in practice: a redirect's outcome fills no region.
     *
     * @return PageOutcome 303 to their page, the notice kept for it.
     */
    public function saved(Session $session, StaffAccount $staffAccount, string $notice): PageOutcome
    {
        $this->staffNotices->keep($session, $notice);

        return new PageOutcome(303, 'Saved', $this->path($staffAccount));
    }

    /**
     * @param StaffAccount $staffAccount The member.
     *
     * @return string Whether they may sign in, in a line.
     */
    private function access(StaffAccount $staffAccount): string
    {
        return $staffAccount->active()
            ? 'Active: they may sign in. Deactivating them signs them out on their next request.'
            : 'Deactivated on ' . $staffAccount->deactivatedOn . ': they cannot sign in until they are reactivated.';
    }
}

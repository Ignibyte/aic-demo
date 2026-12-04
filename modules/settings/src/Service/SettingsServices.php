<?php

declare(strict_types=1);

namespace App\Settings\Service;

use AIC\Form\Application\EnvelopeCodec;
use App\Settings\Form\MemberFields;
use App\Settings\Form\ProfileFields;
use App\Settings\Form\SettingsSeals;
use App\Settings\Repository\ProfileRepository;
use App\Settings\Repository\ProfileSaveRepository;
use App\Staff\Repository\AccountRepository;
use App\Staff\Service\StaffPages;
use App\Staff\Service\StaffPanels;

/**
 * The settings module's page factory (#22): who may change the settings and their frame (`SettingsAccess`, the staff
 * panel as `settings`), the settings page, the profile's post and a member's page. The settings page and the profile's
 * post take its products, so the generated wiring makes one call apiece rather than spelling out the pages' graph
 * (PHPMD's coupling limit); `MemberServices` builds one for the member and link desks.
 */
final readonly class SettingsServices
{
    /**
     * @param EnvelopeCodec         $envelopeCodec         Seals the forms' envelopes.
     * @param AccountRepository     $accountRepository     The members, staff's, their deactivation day the clock's (#50).
     * @param ProfileRepository     $profileRepository     The dealership's profile.
     * @param ProfileSaveRepository $profileSaveRepository Saves it.
     */
    public function __construct(
        private EnvelopeCodec $envelopeCodec,
        private AccountRepository $accountRepository,
        private ProfileRepository $profileRepository,
        private ProfileSaveRepository $profileSaveRepository,
    ) {
    }

    /**
     * @return SettingsAccess Admins only, the member a route names, the refusals and the one-panel frame.
     */
    public function settingsAccess(): SettingsAccess
    {
        return new SettingsAccess(new StaffPanels(new StaffPages(), 'settings'), $this->accountRepository);
    }

    /**
     * @return SettingsPanels The settings page: the profile, the staff and the add form.
     */
    public function settingsPanels(): SettingsPanels
    {
        $settingsSeals = $this->settingsSeals();

        return new SettingsPanels(
            new StaffPages(),
            $this->profileRepository,
            new ProfileFields($settingsSeals),
            new MemberFields($settingsSeals),
            new MemberTable($this->accountRepository),
        );
    }

    /**
     * @return ProfileSaves The profile's post.
     */
    public function profileSaves(): ProfileSaves
    {
        $settingsSeals = $this->settingsSeals();
        $profileFields = new ProfileFields($settingsSeals);

        return new ProfileSaves(
            $this->settingsAccess(),
            $this->settingsPanels(),
            $this->profileSaveRepository,
            $profileFields,
            $settingsSeals,
        );
    }

    /**
     * @return SettingsSeals The forms' envelopes and the links' tokens.
     */
    public function settingsSeals(): SettingsSeals
    {
        return new SettingsSeals($this->envelopeCodec);
    }

    /**
     * @return MemberFields The member forms.
     */
    public function memberFields(): MemberFields
    {
        return new MemberFields($this->settingsSeals());
    }

    /**
     * @return MemberPanels A member's page.
     */
    public function memberPanels(): MemberPanels
    {
        return new MemberPanels(new StaffPages(), $this->memberFields());
    }
}

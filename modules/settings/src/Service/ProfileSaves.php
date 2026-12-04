<?php

declare(strict_types=1);

namespace App\Settings\Service;

use AIC\Component\Domain\GuardFields;
use AIC\Http\Domain\InputValues;
use AIC\Session\Contracts\Session;
use App\Settings\Entity\SettingsWrite;
use App\Settings\Form\ProfileChecks;
use App\Settings\Form\ProfileEntry;
use App\Settings\Form\ProfileFields;
use App\Settings\Form\SettingsSeals;
use App\Settings\Repository\ProfileSaveRepository;
use App\Staff\Entity\PageOutcome;
use App\Staff\Service\StaffNotices;
use Throwable;

/**
 * The profile's post, `POST /app/settings/profile` (#22): an admin's save, checked field by field, upserted when the
 * stored profile is still the one the form showed, then 303 to the settings page with a notice. A refused field
 * answers the page again as 422; a save made on a stale copy writes nothing and answers 409 with what changed, the typed
 * values kept and the stored ones sealed, so saving again saves; an envelope that is not the profile form's answers 400.
 * Through Tessera each lands in the same document.
 */
final readonly class ProfileSaves
{
    /**
     * Each field's label in a 409's list, in the form's order.
     */
    private const array LABELS = [
        'address' => 'Address',
        'aged_stock_days' => 'Aged stock after (days)',
        'closes_at' => 'Closes at',
        'default_apr' => 'Default APR (%)',
        'name' => 'Name',
        'opens_at' => 'Opens at',
        'open_days' => 'Open on',
        'phone' => 'Phone',
    ];

    /**
     * @param SettingsAccess        $settingsAccess        The 400 page.
     * @param SettingsPanels        $settingsPanels        The settings page.
     * @param ProfileSaveRepository $profileSaveRepository Reads and saves the profile.
     * @param ProfileFields         $profileFields         The profile form.
     * @param SettingsSeals         $settingsSeals         Opens the form's envelope.
     * @param ProfileChecks         $profileChecks         Reads and checks the post.
     * @param ChangeLines           $changeLines           What a 409 says.
     * @param StaffNotices          $staffNotices          Keeps the save's notice.
     */
    public function __construct(
        private SettingsAccess $settingsAccess,
        private SettingsPanels $settingsPanels,
        private ProfileSaveRepository $profileSaveRepository,
        private ProfileFields $profileFields,
        private SettingsSeals $settingsSeals,
        private ProfileChecks $profileChecks = new ProfileChecks(),
        private ChangeLines $changeLines = new ChangeLines(),
        private StaffNotices $staffNotices = new StaffNotices(),
    ) {
    }

    /**
     * An admin's post: `ProfilePost` refuses anyone else first.
     *
     * @param InputValues $inputValues The posted profile form, as values.
     * @param GuardFields $guardFields The visitor's CSRF token and honeypot.
     * @param Session     $session     The visitor's session.
     *
     * @throws Throwable When the profile cannot be read or written; a failed save is rolled back.
     *
     * @return PageOutcome 303 to the settings; the page again as 422 or 409; 400.
     */
    public function save(InputValues $inputValues, GuardFields $guardFields, Session $session): PageOutcome
    {
        $shown = $this->settingsSeals->shown($inputValues, ProfileFields::ACTION);

        return $shown === null
            ? $this->settingsAccess->altered()
            : $this->checked($inputValues, $guardFields, $session, $shown);
    }

    /**
     * @param InputValues           $inputValues The posted profile form, as values.
     * @param GuardFields           $guardFields The visitor's CSRF token and honeypot.
     * @param Session               $session     The visitor's session.
     * @param array<string, string> $shown       The values the form showed, its envelope whole.
     *
     * @throws Throwable When the profile cannot be read or written; a failed save is rolled back.
     *
     * @return PageOutcome 303 to the settings; the page again as 422 or 409.
     */
    private function checked(
        InputValues $inputValues,
        GuardFields $guardFields,
        Session $session,
        array $shown,
    ): PageOutcome {
        $profileEntry = $this->profileChecks->posted($inputValues);
        $errors = $this->profileChecks->errors($profileEntry);

        if ($errors !== []) {
            $form = $this->profileFields->form($guardFields, $profileEntry, $errors, $shown, '');

            return $this->settingsPanels->withProfile($guardFields, $session, $form, 422);
        }

        if ($this->profileSaveRepository->save($shown, $this->profileChecks->profile($profileEntry)) === SettingsWrite::STALE) {
            return $this->stale($guardFields, $session, $profileEntry, $shown);
        }

        $this->staffNotices->keep($session, "Saved the dealership's profile.");

        return new PageOutcome(303, 'Saved', SettingsAccess::PAGE);
    }

    /**
     * @param GuardFields           $guardFields  The visitor's CSRF token and honeypot.
     * @param Session               $session      The visitor's session.
     * @param ProfileEntry          $profileEntry What was typed, found valid.
     * @param array<string, string> $shown        The values the form showed.
     *
     * @throws Throwable When the profile cannot be read, or the page cannot be built.
     *
     * @return PageOutcome The page as 409: what changed, the typed values, the stored ones sealed.
     */
    private function stale(
        GuardFields $guardFields,
        Session $session,
        ProfileEntry $profileEntry,
        array $shown,
    ): PageOutcome {
        $dealershipProfile = $this->profileSaveRepository->profile();
        $then = $this->profileChecks->profile(new ProfileEntry($shown));
        $message = $this->changeLines->message('the profile', self::LABELS, $then->shown(), $dealershipProfile->shown());
        $form = $this->profileFields->form($guardFields, $profileEntry, [], $dealershipProfile->values(), $message);

        return $this->settingsPanels->withProfile($guardFields, $session, $form, 409);
    }
}

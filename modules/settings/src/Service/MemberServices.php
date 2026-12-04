<?php

declare(strict_types=1);

namespace App\Settings\Service;

use AIC\Auth\Contracts\PasswordHasher;
use AIC\Form\Application\EnvelopeCodec;
use AIC\Queue\Application\PostgresQueue;
use App\Settings\Entity\SettingsConfig;
use App\Settings\Form\MemberChecks;
use App\Settings\Repository\LinkRepository;
use App\Staff\Repository\AccountRepository;
use RuntimeException;

/**
 * The settings module's member and link factory (#22): the desks a member's routes and a password link's use, built
 * from the pages `SettingsServices` makes and the links `LinkServices` makes. It takes the framework's services and the
 * repositories the desks share, which the generated wiring passes, and makes one call per controller, inside PHPCS's
 * 20-line method and PHPMD's coupling limit. It is the one reader of config/settings.php, the site's address, which the password
 * mails' links start with and which storefront's XML feed (#37) asks for by type to write absolute URLs.
 */
final readonly class MemberServices
{
    /**
     * @param PasswordHasher     $passwordHasher     Hashes a chosen password.
     * @param EnvelopeCodec      $envelopeCodec      Seals and opens the envelopes and the links.
     * @param PostgresQueue      $postgresQueue      Queues a link's notification.
     * @param AccountRepository  $accountRepository  The members, staff's, their deactivation day the clock's (#50).
     * @param LinkRepository     $linkRepository     The links, which set a member's password.
     * @param SettingsServices   $settingsServices   The settings pages' pieces the member pages share, the
     *                                               settings' other factory.
     * @param DealershipProfiles $dealershipProfiles The dealership's profile, whose name signs the link mails.
     */
    public function __construct(
        private PasswordHasher $passwordHasher,
        private EnvelopeCodec $envelopeCodec,
        private PostgresQueue $postgresQueue,
        private AccountRepository $accountRepository,
        private LinkRepository $linkRepository,
        private SettingsServices $settingsServices,
        private DealershipProfiles $dealershipProfiles,
    ) {
    }

    /**
     * @throws RuntimeException When config/settings.php does not return a SettingsConfig.
     *
     * @return MemberSaves A member added.
     */
    public function memberSaves(): MemberSaves
    {
        $settingsServices = $this->settingsServices;

        return new MemberSaves(
            $settingsServices->settingsPanels(),
            $settingsServices->memberPanels(),
            $this->accountRepository,
            new MemberChecks($this->accountRepository),
            $settingsServices->memberFields(),
            $this->linkServices()->linkMails(),
        );
    }

    /**
     * @return MemberEdits A member's edit form saved.
     */
    public function memberEdits(): MemberEdits
    {
        $settingsServices = $this->settingsServices;

        return new MemberEdits(
            $settingsServices->settingsAccess(),
            $settingsServices->memberPanels(),
            $this->accountRepository,
            new MemberChecks($this->accountRepository),
            $settingsServices->memberFields(),
            $settingsServices->settingsSeals(),
        );
    }

    /**
     * @throws RuntimeException When config/settings.php does not return a SettingsConfig.
     *
     * @return MemberMoves A member's access changed, or a link mailed.
     */
    public function memberMoves(): MemberMoves
    {
        $settingsServices = $this->settingsServices;
        $linkMails = $this->linkServices()->linkMails();

        $memberPanels = $settingsServices->memberPanels();

        return new MemberMoves($settingsServices->settingsAccess(), $memberPanels, $this->accountRepository, $linkMails);
    }

    /**
     * @return PasswordDesk The page a password link lands on, and its post.
     */
    public function passwordDesk(): PasswordDesk
    {
        $settingsServices = $this->settingsServices;

        return new PasswordDesk(
            $settingsServices->settingsAccess(),
            $this->linkRepository,
            $this->accountRepository,
            $settingsServices->settingsSeals(),
            $this->passwordHasher,
        );
    }

    /**
     * @throws RuntimeException When config/settings.php does not return a SettingsConfig.
     *
     * @return SettingsConfig The site's address.
     */
    public function settingsConfig(): SettingsConfig
    {
        $settingsConfig = require __DIR__ . '/../../../../config/settings.php';

        if (!$settingsConfig instanceof SettingsConfig) {
            throw new RuntimeException('config/settings.php must return a ' . SettingsConfig::class . '.');
        }

        return $settingsConfig;
    }

    /**
     * @throws RuntimeException When config/settings.php does not return a SettingsConfig.
     *
     * @return LinkServices The link mails, which start with the site's address.
     */
    private function linkServices(): LinkServices
    {
        return new LinkServices(
            $this->envelopeCodec,
            $this->postgresQueue,
            $this->settingsConfig(),
            $this->linkRepository,
            $this->dealershipProfiles,
        );
    }
}

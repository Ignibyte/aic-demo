<?php

declare(strict_types=1);

namespace App\Settings\Service;

use AIC\Form\Application\EnvelopeCodec;
use AIC\Notification\Application\Notifier;
use AIC\Queue\Application\PostgresQueue;
use App\Settings\Entity\SettingsConfig;
use App\Settings\Form\SettingsSeals;
use App\Settings\Repository\LinkRepository;

/**
 * The settings module's link mails (#22): a password link issued and its notification queued, which starts with the
 * configured site address, which `MemberServices` hands it from its `settingsConfig()`, the one reader of
 * config/settings.php. `MemberServices` builds it; apart from it, so neither passes PHPMD's coupling limit.
 */
final readonly class LinkServices
{
    /**
     * @param EnvelopeCodec      $envelopeCodec      Seals a link's id.
     * @param PostgresQueue      $postgresQueue      Queues a link's notification.
     * @param SettingsConfig     $settingsConfig     The site's address, which a link starts with.
     * @param LinkRepository     $linkRepository     The links, which set a member's password.
     * @param DealershipProfiles $dealershipProfiles The dealership's profile, whose name signs the mail.
     */
    public function __construct(
        private EnvelopeCodec $envelopeCodec,
        private PostgresQueue $postgresQueue,
        private SettingsConfig $settingsConfig,
        private LinkRepository $linkRepository,
        private DealershipProfiles $dealershipProfiles,
    ) {
    }

    /**
     * @return LinkMails A link issued and its notification sent.
     */
    public function linkMails(): LinkMails
    {
        return new LinkMails(
            $this->linkRepository,
            new SettingsSeals($this->envelopeCodec),
            $this->dealershipProfiles,
            new Notifier($this->postgresQueue),
            $this->settingsConfig,
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Chat\Migration;

use AIC\Schema\Contracts\Migration;
use AIC\Schema\Contracts\Schema;
use InvalidArgumentException;
use Override;

/**
 * Drops `chat_states`, `chat_recent` and `chat_list` (#50): typing and the limits are held against
 * `ClockDates::secondsAgo()`, and the staff list reads each chat's newest message and unread count as related values.
 * `CreateChatMessagesTable` stays, as history a fresh database replays.
 */
final readonly class DropChatViews implements Migration
{
    /**
     * @return string Its version, after every migration that made a view (#50).
     */
    #[Override]
    public function version(): string
    {
        return '2026_11_30_000005_drop_chat_views';
    }

    /**
     * @param Schema $schema The schema to describe it on.
     *
     * @throws InvalidArgumentException When a view's name is malformed.
     */
    #[Override]
    public function describe(Schema $schema): void
    {
        $schema->dropView('chat_states');
        $schema->dropView('chat_recent');
        $schema->dropView('chat_list');
    }
}

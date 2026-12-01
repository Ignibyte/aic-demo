<?php

declare(strict_types=1);

namespace App\Theme\Components\ChatLine;

use AIC\Component\Contracts\Component;

/**
 * One message of a chat's thread (#32), from chat-line.phtml: who wrote it, its text with its line breaks, and the
 * time it was sent. The side reading it sees its own messages at the end of the line and the other side's at the
 * start. A stream appends one after the thread as it arrives. A visitor's line raises the dock's `chatShown` signal to
 * its seq once it is in the dock, so the read the dock posts names only what it showed (#49).
 */
final readonly class ChatLine implements Component
{
    /**
     * @param string $author Who wrote it.
     * @param string $body   Its text; its line breaks show.
     * @param string $time   When it was sent, `YYYY-MM-DD HH:MM UTC`.
     * @param bool   $mine   Whether the side reading it wrote it.
     * @param int    $shown  Its seq, for the visitor's dock to count as shown; 0 on the member's side, whose stream marks
     *                       what it sends.
     */
    public function __construct(
        public string $author,
        public string $body,
        public string $time,
        public bool $mine,
        public int $shown,
    ) {
    }
}

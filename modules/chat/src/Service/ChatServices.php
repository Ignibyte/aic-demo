<?php

declare(strict_types=1);

namespace App\Chat\Service;

use AIC\Entity\Application\EntityStore;
use AIC\Form\Application\EnvelopeCodec;
use AIC\Queue\Application\PostgresQueue;
use App\Chat\Form\ChatForms;
use App\Chat\Repository\ChatMessageRepository;
use App\Chat\Repository\ChatRepository;
use App\Chat\Repository\ChatStaffRepository;

/**
 * The chat module's factory (#32): the visitor's desk, with its parts and writes, built here, so the storefront's
 * generated wiring, which takes the desk, does not spell the chat's tree again beside this module's own (gate:14). No
 * chat handler takes the desk, so only the storefront builds this factory.
 */
final readonly class ChatServices
{
    /**
     * @param EnvelopeCodec         $envelopeCodec         Seals the visitor's envelope.
     * @param PostgresQueue         $postgresQueue         Queues the transcript job.
     * @param ChatNotices           $chatNotices           The start's notification.
     * @param ChatRepository        $chatRepository        The chats.
     * @param ChatMessageRepository $chatMessageRepository Their messages.
     * @param EntityStore           $entityStore           The entity store, over which `ChatAssignees` reads a car's
     *                                                     leads for who a start goes to.
     * @param ChatStaffRepository   $chatStaffRepository   The staff a start can go to.
     * @param ChatForms             $chatForms             The chat's forms.
     */
    public function __construct(
        private EnvelopeCodec $envelopeCodec,
        private PostgresQueue $postgresQueue,
        private ChatNotices $chatNotices,
        private ChatRepository $chatRepository,
        private ChatMessageRepository $chatMessageRepository,
        private EntityStore $entityStore,
        private ChatStaffRepository $chatStaffRepository,
        private ChatForms $chatForms = new ChatForms(),
    ) {
    }

    /**
     * @return ChatDesk The visitor's side of the chat.
     */
    public function chatDesk(): ChatDesk
    {
        return new ChatDesk(
            new ChatVisitors($this->envelopeCodec),
            $this->chatRepository,
            new ChatParts($this->chatMessageRepository, $this->chatForms),
            $this->chatSends(),
        );
    }

    /**
     * @return ChatSends The chat's writes.
     */
    private function chatSends(): ChatSends
    {
        return new ChatSends(
            $this->chatRepository,
            $this->chatMessageRepository,
            new ChatVisitors($this->envelopeCodec),
            new ChatLimits($this->chatRepository),
            new ChatAssignees($this->entityStore, $this->chatStaffRepository),
            $this->chatNotices,
            $this->postgresQueue,
        );
    }
}

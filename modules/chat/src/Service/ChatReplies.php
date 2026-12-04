<?php

declare(strict_types=1);

namespace App\Chat\Service;

use AIC\Component\Domain\GuardFields;
use AIC\Http\Domain\InputValues;
use AIC\Session\Contracts\Session;
use App\Chat\Entity\Chat;
use App\Chat\Entity\ChatReply;
use App\Chat\Enum\ChatSide;
use App\Chat\Form\ChatConversations;
use App\Staff\Entity\PageOutcome;
use App\Staff\Service\StaffNotices;
use Throwable;

/**
 * The member's writes in a chat (#32): a reply, taken, refused (422) or too late (409), and the conversation that
 * answers it; and the close, which queues the transcript and answers 303 to the list with its notice. The controller
 * finds the chat through `ChatInbox` first, which answers 404 or 403, and builds the response: 303 to the chat for a
 * reply taken without Tessera, or the conversation with the `chatSent` patch for Tessera, scoped to `@chat-send`,
 * which AIC writes as the send form's path (AIC #260).
 */
final readonly class ChatReplies
{
    /**
     * @param ChatInbox         $chatInbox         The chat the route names, when the member may see it.
     * @param ChatConversations $chatConversations The conversation's page.
     * @param ChatSends         $chatSends         The reply and the end.
     * @param ChatAccess        $chatAccess        The member who writes.
     * @param StaffNotices      $staffNotices      The close's notice.
     */
    public function __construct(
        private ChatInbox $chatInbox,
        private ChatConversations $chatConversations,
        private ChatSends $chatSends,
        private ChatAccess $chatAccess,
        private StaffNotices $staffNotices = new StaffNotices(),
    ) {
    }

    /**
     * @param Chat        $chat        The chat the route names, which the member may see.
     * @param InputValues $inputValues The posted reply, as values.
     * @param Session     $session     The member's session.
     *
     * @throws Throwable When the chat or its messages cannot be read or written.
     *
     * @return ChatReply Taken (200, its seq), refused (422), or too late (409) when the chat has ended.
     */
    public function reply(Chat $chat, InputValues $inputValues, Session $session): ChatReply
    {
        return $chat->open
            ? $this->chatSends->send($inputValues, $chat, ChatSide::Staff, $this->chatAccess->viewer($session)->userId)
            : new ChatReply(409, '', '', '', ChatReply::ENDED, '', 0);
    }

    /**
     * @param Chat        $chat        The chat the route names, which the member may see.
     * @param GuardFields $guardFields The member's form token and honeypot, for the conversation shown again.
     * @param Session     $session     The member's session, which keeps the close's notice.
     *
     * @throws Throwable When the chat cannot be read or written, the job queued, or a key or a status does not fit.
     *
     * @return PageOutcome 303 to the list with its notice; 409 when the chat had ended.
     */
    public function close(Chat $chat, GuardFields $guardFields, Session $session): PageOutcome
    {
        if (!$this->chatSends->end($chat)) {
            return $this->chatConversations->page($guardFields, $chat, new ChatReply(409, '', '', '', ChatReply::ENDED, '', 0), 409);
        }

        $this->staffNotices->keep($session, 'Closed the chat with ' . $chat->visitorName . '.');

        return new PageOutcome(303, 'Closed', '/app/chats');
    }

    /**
     * @param InputValues $inputValues The posted reply, routed with the chat's `id`, as values.
     * @param Session     $session     The member's session.
     * @param GuardFields $guardFields Their form token and honeypot, for the conversation shown.
     * @param ChatReply   $chatReply   What became of it: refused, too late, or taken from Tessera.
     *
     * @throws Throwable When the chat or its messages cannot be read, or a key or a status does not fit.
     *
     * @return PageOutcome The conversation as it is now: refused (422) or too late (409) with the reason, or taken
     *                     (200), which the controller gives the `chatSent` patch; 404 or 403 when the chat went
     *                     meanwhile.
     */
    public function answer(
        InputValues $inputValues,
        Session $session,
        GuardFields $guardFields,
        ChatReply $chatReply,
    ): PageOutcome {
        $chat = $this->chatInbox->readable($inputValues, $session);

        if ($chat instanceof PageOutcome) {
            return $chat;
        }

        return $chatReply->isTaken()
            ? $this->chatConversations->page($guardFields, $chat, null, 200)
            : $this->chatConversations->page($guardFields, $chat, $chatReply, $chatReply->status);
    }
}

<?php

declare(strict_types=1);

namespace App\Chat\Service;

use AIC\Database\Contracts\QueryException;
use AIC\Http\Domain\InputValues;
use AIC\Session\Contracts\Session;
use App\Chat\Entity\Chat;
use App\Chat\Enum\ChatSide;
use App\Chat\Repository\ChatRepository;
use LogicException;
use UnexpectedValueException;

use function array_key_exists;
use function is_array;
use function is_int;
use function json_decode;
use function min;

/**
 * The chat's marks (#32): the member's typing, for a chat they may see that is open; and the visitor's typing, which
 * the member's stream shows for five seconds, and read, which marks the visitor seen up to the newest message the dock
 * showed (#49), each for the open chat the session's envelope names. A mark with no chat to go on writes nothing.
 */
final readonly class ChatMarks
{
    /**
     * @param ChatVisitors   $chatVisitors   The visitor's envelope.
     * @param ChatRepository $chatRepository The chats.
     * @param ChatAccess     $chatAccess     The member and the chat their route names.
     */
    public function __construct(
        private ChatVisitors $chatVisitors,
        private ChatRepository $chatRepository,
        private ChatAccess $chatAccess,
    ) {
    }

    /**
     * @param InputValues $inputValues The member's typing post, routed with the chat's `id`, as values.
     * @param Session     $session     The member's session.
     *
     * @throws QueryException           When the chat cannot be read or written.
     * @throws LogicException           When a type is malformed.
     * @throws UnexpectedValueException When the kept role is no role.
     */
    public function staffTyping(InputValues $inputValues, Session $session): void
    {
        $chat = $this->chatAccess->routed($inputValues);

        if (!$chat instanceof Chat || !$chat->open || !$this->chatAccess->viewer($session)->mayRead($chat)) {
            return;
        }

        $this->chatRepository->typing($chat->id, ChatSide::Staff);
    }

    /**
     * @param Session $session The visitor's session.
     *
     * @throws QueryException When the chat cannot be read or written.
     * @throws LogicException When a type is malformed.
     */
    public function typing(Session $session): void
    {
        $chat = $this->openChat($session);

        if (!$chat instanceof Chat) {
            return;
        }

        $this->chatRepository->typing($chat->id, ChatSide::Visitor);
    }

    /**
     * Marks the visitor seen up to the seq the dock's `chatShown` signal names, held to the chat's newest; a mark
     * already higher stays as it is. Tessera can hold a read in its queue behind another write, so the read says what
     * the dock showed when it was sent, never what the chat holds when it lands (#49). A read that names no seq writes
     * nothing.
     *
     * @param Session $session The visitor's session.
     * @param string  $signals The read post's `Tessera-Signals` header: the signals of its element's scopes as one
     *                         JSON object; empty for none.
     *
     * @throws QueryException When the chat cannot be read or written.
     * @throws LogicException When a type is malformed.
     */
    public function read(Session $session, string $signals): void
    {
        $shown = $this->shown($signals);

        if ($shown < 1) {
            return;
        }

        $chat = $this->openChat($session);

        if (!$chat instanceof Chat) {
            return;
        }

        $this->chatRepository->see($chat->id, ChatSide::Visitor, min($shown, $chat->lastSeq));
    }

    /**
     * @param string $header A Tessera action's `Tessera-Signals` header: the signals of its element's scopes as one
     *                       JSON object.
     *
     * @return int The `chatShown` signal: the seq of the newest message the dock showed; 0 when there is none, or it
     *             is not an integer.
     */
    private function shown(string $header): int
    {
        $signals = json_decode($header, true);

        if (!is_array($signals) || !array_key_exists('chatShown', $signals) || !is_int($signals['chatShown'])) {
            return 0;
        }

        return $signals['chatShown'];
    }

    /**
     * @param Session $session A visitor's session.
     *
     * @throws QueryException When the chats cannot be read.
     * @throws LogicException When a type is malformed.
     *
     * @return Chat|null The open chat the session's envelope names, when its key is the visitor's; null otherwise.
     */
    private function openChat(Session $session): ?Chat
    {
        $chatVisitor = $this->chatVisitors->visitor($session);

        return $this->chatRepository->visitorsOpen($chatVisitor->chatId, $chatVisitor->key);
    }
}

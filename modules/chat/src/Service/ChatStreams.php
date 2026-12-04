<?php

declare(strict_types=1);

namespace App\Chat\Service;

use AIC\Controller\Contracts\EventSource;
use AIC\Database\Contracts\QueryException;
use AIC\Http\Domain\InputValues;
use AIC\Session\Contracts\Session;
use App\Chat\Entity\Chat;
use App\Chat\Enum\ChatSide;
use App\Chat\Repository\ChatMessageRepository;
use App\Chat\Repository\ChatRepository;
use LogicException;
use UnexpectedValueException;

use function ctype_digit;
use function strlen;

/**
 * Where a connection of a chat's stream starts (#32), for each side: the chat the visitor's envelope names when its
 * key is theirs, or the chat the member's route names when they may see it; after the seq in `Last-Event-ID` when
 * Tessera reconnects, else fresh, so the connection sends the whole thread first and the page names no seq. A request
 * with no chat to serve gets a source that closes at once, since a Stream cannot answer 204.
 */
final readonly class ChatStreams
{
    /**
     * The longest seq read: more digits than that are no seq.
     */
    private const int DIGITS = 9;

    /**
     * @param ChatRepository        $chatRepository        The chats.
     * @param ChatMessageRepository $chatMessageRepository Their messages.
     * @param ChatParts             $chatParts             The thread and lines.
     * @param ChatVisitors          $chatVisitors          The visitor's envelope.
     * @param ChatAccess            $chatAccess            The member and the chat their route names.
     */
    public function __construct(
        private ChatRepository $chatRepository,
        private ChatMessageRepository $chatMessageRepository,
        private ChatParts $chatParts,
        private ChatVisitors $chatVisitors,
        private ChatAccess $chatAccess,
    ) {
    }

    /**
     * @param Session $session The visitor's session.
     * @param string  $last    The request's `Last-Event-ID`; empty when it sent none.
     *
     * @throws QueryException When the chat cannot be read.
     * @throws LogicException When a type is malformed.
     *
     * @return EventSource One connection's events.
     */
    public function visitor(Session $session, string $last): EventSource
    {
        $chatVisitor = $this->chatVisitors->visitor($session);
        $chat = $this->chatRepository->visitors($chatVisitor->chatId, $chatVisitor->key);
        $chatId = $chat instanceof Chat
            ? $chat->id
            : 0;

        return $this->sourceFor(ChatSide::Visitor, $chatId, $last);
    }

    /**
     * @param InputValues $inputValues The member's stream request, routed with the chat's `id`, as values.
     * @param Session     $session     The member's session.
     * @param string      $last        The request's `Last-Event-ID`; empty when it sent none.
     *
     * @throws QueryException           When the chat cannot be read.
     * @throws LogicException           When a type is malformed.
     * @throws UnexpectedValueException When the kept role is no role.
     *
     * @return EventSource One connection's events.
     */
    public function staff(InputValues $inputValues, Session $session, string $last): EventSource
    {
        $chat = $this->chatAccess->routed($inputValues);
        $chatId = $chat instanceof Chat && $this->chatAccess->viewer($session)->mayRead($chat)
            ? $chat->id
            : 0;

        return $this->sourceFor(ChatSide::Staff, $chatId, $last);
    }

    /**
     * @param ChatSide $chatSide The side it serves.
     * @param int      $chatId   The chat; 0 for none.
     * @param string   $last     The request's `Last-Event-ID`; empty when it sent none.
     *
     * @return EventSource The connection's source.
     */
    private function sourceFor(ChatSide $chatSide, int $chatId, string $last): EventSource
    {
        $after = $last !== '' && strlen($last) <= self::DIGITS && ctype_digit($last)
            ? (int) $last
            : -1;

        return new ChatSource($this->chatRepository, $this->chatMessageRepository, $this->chatParts, $chatSide, $chatId, $after);
    }
}

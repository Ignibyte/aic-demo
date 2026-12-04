<?php

declare(strict_types=1);

namespace App\Chat\Service;

use AIC\Component\Domain\GuardFields;
use AIC\Component\Domain\KeyedComponent;
use AIC\Database\Contracts\QueryException;
use AIC\Http\Domain\InputValues;
use AIC\Session\Contracts\Session;
use App\Chat\Entity\Chat;
use App\Chat\Entity\ChatReply;
use App\Chat\Repository\ChatRepository;
use App\Inventory\Entity\ListedVehicle;
use LogicException;
use Throwable;
use UnexpectedValueException;

/**
 * The visitor's side of the chat (#32), exported for the storefront's pages as leads' `LeadDesk` is: the dock every
 * store page places (the open chat, else the start form on a car's page, else nothing), and the start, the send and
 * the end, each for the chat the session's envelope names. A plain post comes back to the store
 * page it was sent from, when `back` names one. The controller reads the request: it hands over the visitor's session,
 * the posted values and the guard fields the dock's forms carry. A page that is not a car's asks `chatting()` first,
 * so a visitor with no open chat is issued no form token for a dock the page does not place.
 */
final readonly class ChatDesk
{
    /**
     * The page a plain post comes back to when `back` names no store page.
     */
    public const string CHAT_PAGE = '/chat';

    /**
     * @param ChatVisitors   $chatVisitors   The visitor's envelope.
     * @param ChatRepository $chatRepository The chats.
     * @param ChatParts      $chatParts      The dock, the start form and the `/chat` page's heading.
     * @param ChatSends      $chatSends      The writes.
     */
    public function __construct(
        private ChatVisitors $chatVisitors,
        private ChatRepository $chatRepository,
        private ChatParts $chatParts,
        private ChatSends $chatSends,
    ) {
    }

    /**
     * @param Session $session A store page's session.
     *
     * @throws QueryException When the chats cannot be read.
     * @throws LogicException When a type is malformed.
     *
     * @return bool Whether the session's envelope names an open chat of the visitor's, so a page that is not a car's
     *              places a dock.
     */
    public function chatting(Session $session): bool
    {
        return $this->openChat($session) instanceof Chat;
    }

    /**
     * @param Session        $session     The store page's session.
     * @param GuardFields    $guardFields The visitor's form token and honeypot, which the dock's forms carry.
     * @param string         $back        The page a plain post from the dock comes back to.
     * @param string         $startAction Where a start posts on a car's page; empty on any other page.
     * @param ChatReply|null $chatReply   A refused start or send to show; null for none.
     * @param bool           $open        Whether an open chat's dock renders open.
     *
     * @throws QueryException           When the chat or its messages cannot be read.
     * @throws LogicException           When a key or a type is malformed.
     * @throws UnexpectedValueException When a stored side is no side.
     *
     * @return KeyedComponent|null The dock, keyed and anchored `chat`; null for a page with none.
     */
    public function dock(
        Session $session,
        GuardFields $guardFields,
        string $back,
        string $startAction,
        ?ChatReply $chatReply,
        bool $open,
    ): ?KeyedComponent {
        $chat = $this->openChat($session);
        $refused = $chatReply instanceof ChatReply && !$chatReply->isTaken()
            ? $chatReply
            : null;

        if ($chat instanceof Chat) {
            return $this->chatParts->dock($guardFields, $chat, $this->chatRepository->visitorUnread($chat), $refused, $open, $back);
        }

        return $startAction === ''
            ? null
            : $this->chatParts->start($guardFields, $startAction, $refused);
    }

    /**
     * @param InputValues $inputValues A store page's request, as values, which a plain post from the dock comes back
     *                                 to.
     * @param Session     $session     Its session.
     * @param GuardFields $guardFields The visitor's form token and honeypot, which the dock's forms carry.
     *
     * @throws QueryException           When the chat or its messages cannot be read.
     * @throws LogicException           When a type or a key is malformed.
     * @throws UnexpectedValueException When a stored side is no side.
     *
     * @return KeyedComponent|null The dock for a store page that is not a car's: the visitor's open chat, else none.
     */
    public function pageDock(InputValues $inputValues, Session $session, GuardFields $guardFields): ?KeyedComponent
    {
        return $this->dock($session, $guardFields, $inputValues->target(), '', null, false);
    }

    /**
     * @param Session $session The `/chat` page's session.
     *
     * @throws Throwable When the chat cannot be read or its seen mark written, or the key is malformed.
     *
     * @return KeyedComponent The page's heading: the open chat's car with a link to it, else that none is open; the
     *                        open chat is marked read.
     */
    public function heading(Session $session): KeyedComponent
    {
        $chat = $this->openChat($session);

        if ($chat instanceof Chat) {
            $this->chatSends->read($chat);
        }

        return $this->chatParts->heading($chat);
    }

    /**
     * @param InputValues   $inputValues   The posted start form, as values.
     * @param Session       $session       The visitor's session, which keeps their envelope.
     * @param ListedVehicle $listedVehicle The car for sale it was sent from.
     * @param string        $carPath       The car's page.
     *
     * @throws Throwable When the chats cannot be read or written, or the notification cannot be queued.
     *
     * @return ChatReply Taken (200) or refused (422).
     */
    public function start(
        InputValues $inputValues,
        Session $session,
        ListedVehicle $listedVehicle,
        string $carPath,
    ): ChatReply {
        return $this->chatSends->start($inputValues, $session, $listedVehicle, $carPath);
    }

    /**
     * @param InputValues $inputValues The posted send form, as values.
     * @param Session     $session     The visitor's session.
     *
     * @throws Throwable When the chat or its messages cannot be read or written.
     *
     * @return ChatReply Taken (200, its seq), refused (422), or ended (409) when no chat is open.
     */
    public function send(InputValues $inputValues, Session $session): ChatReply
    {
        $chat = $this->openChat($session);

        return $chat instanceof Chat
            ? $this->chatSends->fromVisitor($inputValues, $chat)
            : new ChatReply(409, '', '', '', ChatReply::ENDED, '', 0);
    }

    /**
     * Ends the visitor's open chat, if any, and forgets it in the session, keeping the visitor's key.
     *
     * @param Session $session The visitor's session.
     *
     * @throws Throwable When the chat cannot be read or written, or the job queued.
     */
    public function end(Session $session): void
    {
        $chatVisitor = $this->chatVisitors->visitor($session);
        $chat = $this->chatRepository->visitorsOpen($chatVisitor->chatId, $chatVisitor->key);

        if (!$chat instanceof Chat) {
            return;
        }

        $this->chatSends->end($chat);
        $this->chatVisitors->keep($session, 0, $chatVisitor->key);
    }

    /**
     * @param InputValues $inputValues A posted chat form, as values.
     *
     * @return string Its `back` when it is a storefront page (`/cars`, below it, or `/chat`) on this site; else `/chat`.
     */
    public function back(InputValues $inputValues): string
    {
        return $this->chatSends->back($inputValues, self::CHAT_PAGE);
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

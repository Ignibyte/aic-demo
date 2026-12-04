<?php

declare(strict_types=1);

namespace App\Chat\Service;

use AIC\Component\Domain\GuardFields;
use AIC\Database\Contracts\QueryException;
use AIC\Http\Domain\InputValues;
use AIC\Session\Contracts\Session;
use AIC\Tessera\Domain\TesseraRequest;
use App\Chat\Entity\Chat;
use App\Chat\Form\ChatConversations;
use App\Chat\Form\ChatLists;
use App\Chat\Repository\ChatStaffRepository;
use App\Staff\Entity\PageOutcome;
use App\Staff\Form\StaffSeals;
use LogicException;
use UnexpectedValueException;

/**
 * The staff's side of the chat (#32): the list of the chats the member sees, which refreshes itself and answers 204
 * while its sealed version holds; a chat's conversation, which marks it seen; and the check every chat route makes
 * first: a chat the route does not name answers 404, and one that went to another salesperson 403.
 */
final readonly class ChatInbox
{
    /**
     * How many chats the list shows.
     */
    private const int SHOWN = 50;

    /**
     * @param ChatAccess          $chatAccess          The member, the chat their route names, and its seen mark.
     * @param ChatStaffRepository $chatStaffRepository The list and its version.
     * @param ChatLists           $chatLists           The list's page.
     * @param ChatConversations   $chatConversations   The conversation's page, the 404 and the 403.
     * @param StaffSeals          $staffSeals          Seals the list's version, and reads it back.
     */
    public function __construct(
        private ChatAccess $chatAccess,
        private ChatStaffRepository $chatStaffRepository,
        private ChatLists $chatLists,
        private ChatConversations $chatConversations,
        private StaffSeals $staffSeals,
    ) {
    }

    /**
     * @param Session        $session        The signed-in member's session.
     * @param TesseraRequest $tesseraRequest What the request sent Tessera's way, maybe the list's poll.
     *
     * @throws QueryException           When the chats cannot be read.
     * @throws LogicException           When the version cannot be sealed, or a type, a key or the status does not fit.
     * @throws UnexpectedValueException When the kept role is no role.
     *
     * @return PageOutcome|null The list; null for its poll while nothing changed, which the controller answers 204.
     */
    public function list(Session $session, TesseraRequest $tesseraRequest): ?PageOutcome
    {
        $summaries = $this->chatStaffRepository->listed($this->chatAccess->viewer($session), self::SHOWN);
        $version = $this->chatStaffRepository->version($summaries);

        if ($this->staffSeals->unchanged($tesseraRequest, 'chat-list', $version)) {
            return null;
        }

        return $this->chatLists->page($session, $summaries, $this->staffSeals->version($version));
    }

    /**
     * @param InputValues $inputValues The conversation's request, routed with the chat's `id`, as values.
     * @param Session     $session     The member's session.
     * @param GuardFields $guardFields Their form token and honeypot, which the send and close forms carry.
     *
     * @throws QueryException           When the chat or its messages cannot be read, or its seen mark written.
     * @throws LogicException           When a type, a key or the status does not fit.
     * @throws UnexpectedValueException When the kept role is no role, or a stored side is no side.
     *
     * @return PageOutcome The conversation; 404 or 403.
     */
    public function view(InputValues $inputValues, Session $session, GuardFields $guardFields): PageOutcome
    {
        $chat = $this->readable($inputValues, $session);

        if ($chat instanceof PageOutcome) {
            return $chat;
        }

        $this->chatAccess->seen($chat);

        return $this->chatConversations->page($guardFields, $chat, null, 200);
    }

    /**
     * @param InputValues $inputValues A request routed with the chat's `id`, as values.
     * @param Session     $session     The member's session.
     *
     * @throws QueryException           When the chat cannot be read.
     * @throws LogicException           When a type or the status does not fit.
     * @throws UnexpectedValueException When the kept role is no role.
     *
     * @return Chat|PageOutcome The chat the route names, as stored now, when the member may see it; else the 404 for
     *                          no chat, or the 403 for one that went to another salesperson.
     */
    public function readable(InputValues $inputValues, Session $session): Chat|PageOutcome
    {
        $chat = $this->chatAccess->routed($inputValues);

        if (!$chat instanceof Chat) {
            return $this->chatConversations->missing();
        }

        return $this->chatAccess->viewer($session)->mayRead($chat)
            ? $chat
            : $this->chatConversations->refused();
    }
}

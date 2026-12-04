<?php

declare(strict_types=1);

namespace App\Chat\Service;

use AIC\Auth\Application\Authenticator;
use AIC\Database\Contracts\QueryException;
use AIC\Http\Domain\InputValues;
use AIC\Session\Contracts\Session;
use App\Chat\Entity\Chat;
use App\Chat\Entity\ChatViewer;
use App\Chat\Enum\ChatSide;
use App\Chat\Repository\ChatRepository;
use App\Staff\Entity\StaffMember;
use App\Staff\Service\StaffSession;
use InvalidArgumentException;
use UnexpectedValueException;

use function ctype_digit;
use function strlen;

/**
 * Who looks at the staff's chats, and which chat a staff route names (#32): the viewer from the session, as the inbox
 * reads its owner, the chat by the route's `id` when the viewer may see it, and the staff's seen mark on it. A manager
 * sees every chat, a salesperson the chats that went to them.
 */
final readonly class ChatAccess
{
    /**
     * @param StaffSession   $staffSession   The signed-in member's name and role.
     * @param ChatRepository $chatRepository The chats.
     */
    public function __construct(
        private StaffSession $staffSession,
        private ChatRepository $chatRepository,
    ) {
    }

    /**
     * @param Session $session A staff request's session, with the user id AIC's sign-in keeps.
     *
     * @throws UnexpectedValueException When the kept role is no role.
     *
     * @return ChatViewer The signed-in member; user 0 for no one.
     */
    public function viewer(Session $session): ChatViewer
    {
        $userId = $session->get(Authenticator::USER) ?? '';
        $staffMember = $this->staffSession->member($session);

        if (!$staffMember instanceof StaffMember || $userId === '' || strlen($userId) > 18 || !ctype_digit($userId)) {
            return new ChatViewer(0, false);
        }

        return new ChatViewer((int) $userId, $staffMember->role->manages());
    }

    /**
     * @param InputValues $inputValues A request routed with an `id`, as values.
     *
     * @throws QueryException           When the chats cannot be read.
     * @throws InvalidArgumentException When a type is malformed.
     *
     * @return Chat|null The chat the route names; null when there is none.
     */
    public function routed(InputValues $inputValues): ?Chat
    {
        $id = $inputValues->route('id');

        return $id !== '' && strlen($id) <= 18 && ctype_digit($id)
            ? $this->chatRepository->find((int) $id)
            : null;
    }

    /**
     * Marks every message of the chat seen by the staff.
     *
     * @param Chat $chat A chat the member reads.
     *
     * @throws QueryException           When the chat cannot be written.
     * @throws InvalidArgumentException When a type is malformed.
     */
    public function seen(Chat $chat): void
    {
        $this->chatRepository->see($chat->id, ChatSide::Staff, $chat->lastSeq);
    }
}

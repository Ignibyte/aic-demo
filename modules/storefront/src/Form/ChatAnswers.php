<?php

declare(strict_types=1);

namespace App\Storefront\Form;

use AIC\Component\Domain\GuardFields;
use AIC\Component\Domain\KeyedComponent;
use AIC\Http\Domain\InputValues;
use AIC\Session\Contracts\Session;
use App\Chat\Entity\ChatReply;
use App\Chat\Service\ChatDesk;
use App\Staff\Entity\PageOutcome;
use App\Storefront\Service\StorePages;
use App\Theme\Components\Notice\Notice;
use App\Theme\Components\Notice\NoticeTone;
use Throwable;

/**
 * The visitor's chat answers in the store's frame (#32): the `/chat` page, the dock open on it, also refused (422) or
 * with the chat ended (409) after a message from the dock; a message sent, which its controller answers with 303 back
 * to the store page it came from for a plain post, or for Tessera the `/chat` page with the `chatSent` patch (scoped to
 * `@chat-send`, which AIC writes as the send form's path, AIC #260), which takes the send form's fragment from it; and
 * "End chat", whose controller answers 303 back. `storefront/src/Service/` is at its cap, so these sit here.
 */
final readonly class ChatAnswers
{
    /**
     * The `/chat` page's title.
     */
    private const string TITLE = 'Your chat';

    /**
     * @param StorePages $storePages The store's frame.
     * @param ChatDesk   $chatDesk   The visitor's chat.
     */
    public function __construct(
        private StorePages $storePages,
        private ChatDesk $chatDesk,
    ) {
    }

    /**
     * @param Session $session The visitor's session.
     *
     * @throws Throwable When the chat cannot be read.
     *
     * @return bool Whether the visitor has a chat open, so the page's dock needs the guard fields.
     */
    public function chatting(Session $session): bool
    {
        return $this->chatDesk->chatting($session);
    }

    /**
     * @param Session          $session     The visitor's session.
     * @param GuardFields|null $guardFields The visitor's CSRF token and the honeypot, which the dock's forms carry; null
     *                                      when no chat is open, so the page issues no token.
     * @param ChatReply|null   $chatReply   A refused or late message, whose status the page answers; null for none (200).
     *
     * @throws Throwable When the chat, its messages or the profile cannot be read, or a key or a region does not fit the
     *                   theme.
     *
     * @return PageOutcome The `/chat` page: a heading naming the car, and the dock open, with the reason first when the
     *                     chat has ended; or that no chat is open.
     */
    public function page(Session $session, ?GuardFields $guardFields, ?ChatReply $chatReply = null): PageOutcome
    {
        $parts = [$this->chatDesk->heading($session)];
        $status = $chatReply instanceof ChatReply
            ? $chatReply->status
            : 200;

        if ($chatReply instanceof ChatReply && $chatReply->status === 409) {
            $parts = [new KeyedComponent('notice', new Notice($chatReply->reason, NoticeTone::Info, 'chat-ended')), ...$parts];
        }

        $dock = $guardFields instanceof GuardFields
            ? $this->chatDesk->dock($session, $guardFields, ChatDesk::CHAT_PAGE, '', $chatReply, true)
            : null;

        return $this->storePages->framed($this->storePages->profile(), self::TITLE, $parts, $status, $dock);
    }

    /**
     * @param InputValues $inputValues The posted send form's values.
     * @param Session     $session     The visitor's session.
     *
     * @throws Throwable When the chat or its messages cannot be read or written.
     *
     * @return ChatReply The message taken, refused (422) or too late for an ended chat (409).
     */
    public function send(InputValues $inputValues, Session $session): ChatReply
    {
        return $this->chatDesk->send($inputValues, $session);
    }

    /**
     * @param InputValues $inputValues The posted form's values, with the store page it came from.
     *
     * @return string The store page to go back to.
     */
    public function back(InputValues $inputValues): string
    {
        return $this->chatDesk->back($inputValues);
    }

    /**
     * @param InputValues $inputValues The posted end form's values, with the store page it came from.
     * @param Session     $session     The visitor's session.
     *
     * @throws Throwable When the chat cannot be read or written, or the job queued.
     *
     * @return string The store page to go back to.
     */
    public function end(InputValues $inputValues, Session $session): string
    {
        $this->chatDesk->end($session);

        return $this->chatDesk->back($inputValues);
    }
}

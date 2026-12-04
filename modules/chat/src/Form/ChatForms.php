<?php

declare(strict_types=1);

namespace App\Chat\Form;

use AIC\Component\Domain\GuardFields;
use AIC\Component\Domain\KeyedComponent;
use App\Chat\Entity\Chat;
use App\Chat\Entity\ChatReply;
use App\Theme\Components\ChatSendForm\ChatSendForm;
use App\Theme\Components\ChatStart\ChatStart;
use App\Theme\Components\FormField\FormField;
use App\Theme\Components\StoreHeading\StoreHeading;
use LogicException;

/**
 * The chat's forms (#32): the start form a car's page offers, and the send form either side writes in, each holding
 * AIC's guard fields (#246), so every send passes the form guard. A refused form comes back with its reason and, for
 * a page with no script, the text as sent. It also gives the heading the `/chat` page shows above the visitor's form.
 */
final readonly class ChatForms
{
    /**
     * @param GuardFields    $guardFields The visitor's form token and honeypot.
     * @param string         $action      Where the start posts, `/cars/<slug>/chat`.
     * @param ChatReply|null $chatReply   A refused start; null for a blank form.
     *
     * @throws LogicException When a key is malformed.
     *
     * @return KeyedComponent The start, keyed and anchored `chat`.
     */
    public function start(GuardFields $guardFields, string $action, ?ChatReply $chatReply): KeyedComponent
    {
        $sent = $chatReply ?? new ChatReply(200, '', '', '', '', '', 0);
        $fields = [
            self::field('name', 'Your name (optional)', 'text', $sent->name, $sent, false),
            self::field('email', 'Your email (optional)', 'email', $sent->email, $sent, false),
            self::field('message', 'Your message', 'textarea', $sent->message, $sent, true),
        ];
        $chatStart = new ChatStart($action, $fields, $sent->reason, $guardFields);

        return new KeyedComponent('chat', $chatStart, '', 'chat');
    }

    /**
     * @param GuardFields    $guardFields The writer's form token and honeypot.
     * @param string         $action      Where a message posts.
     * @param string         $back        The page a plain post comes back to; empty for none.
     * @param string         $typing      The side's typing route.
     * @param string         $label       The box's accessible name.
     * @param ChatReply|null $chatReply   A refused message; null for an empty box.
     * @param bool           $ended       Whether the chat has ended.
     * @param bool           $focused     Whether the box takes focus (#38): the staff side's does while the chat is
     *                                    open, unless a refusal's reason takes it.
     *
     * @throws LogicException When a key is malformed.
     *
     * @return KeyedComponent The send form, keyed `send` and anchored `chat-send`.
     */
    public function send(
        GuardFields $guardFields,
        string $action,
        string $back,
        string $typing,
        string $label,
        ?ChatReply $chatReply,
        bool $ended,
        bool $focused = false,
    ): KeyedComponent {
        $sent = $chatReply ?? new ChatReply(200, '', '', '', '', '', 0);
        $chatSendForm = new ChatSendForm(
            'chat-send-form',
            $action,
            $back,
            $typing,
            $label,
            $sent->message,
            $sent->reason,
            $ended,
            $guardFields,
            $focused && !$ended && $sent->reason === '',
        );

        return new KeyedComponent('send', $chatSendForm, '', 'chat-send');
    }

    /**
     * @param Chat|null $chat The visitor's open chat; null for none.
     *
     * @throws LogicException When the key is malformed.
     *
     * @return KeyedComponent The `/chat` page's heading: the open chat's car with a link to it, else that none is open.
     */
    public function heading(?Chat $chat): KeyedComponent
    {
        if (!$chat instanceof Chat) {
            $lead = 'You have no chat open. Start one from the page of any car for sale.';
            $storeHeading = new StoreHeading('chat-heading', 'No chat open', $lead, '/cars', 'See every car for sale');

            return new KeyedComponent('heading', $storeHeading);
        }

        $lead = 'Your messages with our team are below. Leave the page open, or come back to it while you look around.';
        $storeHeading = new StoreHeading('chat-heading', 'Your chat about the ' . $chat->carTitle, $lead, $chat->carPath, 'See the car');

        return new KeyedComponent('heading', $storeHeading);
    }

    /**
     * @param string    $name      The field's name, which its id ends with.
     * @param string    $label     Its label.
     * @param string    $type      Its input type, or `textarea`.
     * @param string    $value     What it holds.
     * @param ChatReply $chatReply The form's outcome, whose reason may be about this field.
     * @param bool      $required  Whether it must be filled.
     *
     * @throws LogicException When the key is malformed.
     *
     * @return KeyedComponent The field, keyed by its name.
     */
    private static function field(
        string $name,
        string $label,
        string $type,
        string $value,
        ChatReply $chatReply,
        bool $required,
    ): KeyedComponent {
        $error = $chatReply->field === $name
            ? $chatReply->reason
            : '';

        return new KeyedComponent($name, new FormField('chat-' . $name, $name, $label, $type, $value, $error, $required, false));
    }
}

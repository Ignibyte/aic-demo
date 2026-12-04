<?php

declare(strict_types=1);

namespace App\Chat\Form;

use AIC\Form\Domain\SameOriginPath;
use AIC\Http\Domain\InputValues;

use function mb_strlen;
use function preg_match;
use function str_replace;
use function strlen;
use function strtolower;
use function trim;

/**
 * A chat form's fields and their checks (#32): the message, of 1 to 1,000 characters once trimmed, its line breaks
 * kept; the visitor's name, at most 80 and one line, "Visitor" when none is given; and their email, which may be left
 * empty. Each check answers the reason it refuses, or nothing.
 */
final readonly class ChatChecks
{
    /**
     * The longest message, in characters.
     */
    public const int LONGEST = 1_000;

    /**
     * Why a send over the limit is refused.
     */
    public const string TOO_QUICK = 'You are sending messages quickly. Wait a minute, then send again.';

    /**
     * Why a start over the limit is refused.
     */
    public const string TOO_MANY = 'You have started three chats this hour. Wait a while, then start another.';

    /**
     * @param InputValues $inputValues A posted chat form, as values.
     *
     * @return string Its message, trimmed, each line break as one line feed; empty when it is missing or not text.
     */
    public function message(InputValues $inputValues): string
    {
        return trim(str_replace("\r", "\n", str_replace("\r\n", "\n", $inputValues->posted('message'))));
    }

    /**
     * @param InputValues $inputValues A posted start form, as values.
     *
     * @return string The name as typed, trimmed.
     */
    public function name(InputValues $inputValues): string
    {
        return trim($inputValues->posted('name'));
    }

    /**
     * @param InputValues $inputValues A posted start form, as values.
     *
     * @return string The email as typed, trimmed and lower case.
     */
    public function email(InputValues $inputValues): string
    {
        return strtolower(trim($inputValues->posted('email')));
    }

    /**
     * @param InputValues $inputValues A posted chat form, as values.
     * @param string      $otherwise   Where to go when `back` names no store page.
     *
     * @return string Its `back` when it is a storefront page (`/cars`, below it, or `/chat`) on this site, by AIC's own
     *                same-origin rule; else `$otherwise`.
     */
    public function back(InputValues $inputValues, string $otherwise): string
    {
        $back = $inputValues->posted('back');
        $store = preg_match('#^/(cars|chat)([/?]|$)#', $back) === 1 && preg_match(SameOriginPath::PATTERN, $back) === 1;

        return $store
            ? $back
            : $otherwise;
    }

    /**
     * @param string $message The message, trimmed.
     *
     * @return string Why it is refused; empty when it is fine.
     */
    public function messageReason(string $message): string
    {
        if ($message === '') {
            return 'Write a message before you send it.';
        }

        return mb_strlen($message) <= self::LONGEST
            ? ''
            : 'Keep a message to 1,000 characters.';
    }

    /**
     * @param string $name The name, trimmed.
     *
     * @return string Why it is refused; empty when it is fine or empty.
     */
    public function nameReason(string $name): string
    {
        return $name === '' || preg_match('/^[^\\x00-\\x1F\\x7F]{1,80}$/u', $name) === 1
            ? ''
            : 'Keep your name to one line of 80 characters.';
    }

    /**
     * @param string $email The email, trimmed and lower case.
     *
     * @return string Why it is refused; empty when it is fine or empty.
     */
    public function emailReason(string $email): string
    {
        $written = $email === '' || (strlen($email) <= 254 && preg_match('/^[^\\s@]+@[^\\s@.]+(\\.[^\\s@.]+)+$/', $email) === 1);

        return $written
            ? ''
            : 'Give an email like you@example.com, or leave it empty.';
    }
}

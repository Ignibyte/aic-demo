<?php

declare(strict_types=1);

namespace App\Settings\Form;

use AIC\Component\Domain\Form;
use AIC\Component\Domain\GuardFields;
use AIC\Component\Domain\HiddenInput;
use AIC\Component\Domain\KeyedComponent;
use App\Theme\Components\Notice\Notice;
use App\Theme\Components\Notice\NoticeTone;
use App\Theme\Components\SubmitButton\SubmitButton;
use InvalidArgumentException;

/**
 * A member page's access panel (#22): a refusal's warning when there is one, then its two buttons, each a form of its
 * own: Deactivate or Reactivate (`member-active`), posting `active` to `…/active`, and Send a password link
 * (`member-link`), posting to `…/link`. They carry only the form token: the path names the member, and neither saves
 * anything the page showed.
 */
final readonly class AccessForms
{
    /**
     * @param GuardFields $guardFields The visitor's CSRF token and honeypot.
     * @param string      $path        The member's path.
     * @param bool        $active      Whether they may sign in now.
     * @param string      $warning     Why a change of their access was refused; empty for none.
     *
     * @throws InvalidArgumentException When a key is malformed.
     *
     * @return list<KeyedComponent> The warning, keyed `warning`, when there is one; then `active` and `link`.
     */
    public function body(GuardFields $guardFields, string $path, bool $active, string $warning): array
    {
        $body = $warning === ''
            ? []
            : [new KeyedComponent('warning', new Notice($warning, NoticeTone::Warning, 'member-warning'))];
        $body[] = new KeyedComponent('active', $this->active($guardFields, $path, $active));
        $body[] = new KeyedComponent('link', $this->link($guardFields, $path));

        return $body;
    }

    /**
     * @param GuardFields $guardFields The visitor's CSRF token and honeypot.
     * @param string      $path        The member's path.
     * @param bool        $active      Whether they may sign in now.
     *
     * @return Form Deactivate for an active member, Reactivate for a deactivated one.
     */
    private function active(GuardFields $guardFields, string $path, bool $active): Form
    {
        $fields = $active
            ? [new HiddenInput('active', '0'), new SubmitButton('Deactivate', 'member-active', '')]
            : [new HiddenInput('active', '1'), new SubmitButton('Reactivate', 'member-active', '')];

        return new Form('member-active-form', $path . '/active', $fields, $guardFields);
    }

    /**
     * @param GuardFields $guardFields The visitor's CSRF token and honeypot.
     * @param string      $path        The member's path.
     *
     * @return Form Send a password link.
     */
    private function link(GuardFields $guardFields, string $path): Form
    {
        $fields = [new SubmitButton('Send a password link', 'member-link', '')];

        return new Form('member-link-form', $path . '/link', $fields, $guardFields);
    }
}

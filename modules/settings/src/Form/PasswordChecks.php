<?php

declare(strict_types=1);

namespace App\Settings\Form;

use AIC\Component\Domain\Alert;
use AIC\Component\Domain\AlertSeverity;
use AIC\Component\Domain\Form;
use AIC\Component\Domain\GuardFields;
use AIC\Http\Domain\InputValues;
use App\Theme\Components\FormField\FormField;
use App\Theme\Components\SubmitButton\SubmitButton;
use SensitiveParameter;

use function strlen;

/**
 * The set-password form (#22): a new password typed twice, its checks, and the form itself. A password is 12 to 72
 * bytes (bcrypt reads no further), and the second entry must match the first. Neither is ever shown again.
 */
final readonly class PasswordChecks
{
    /**
     * @param InputValues $inputValues A posted set-password form, as values.
     *
     * @return string The password typed first, as typed.
     */
    public function password(InputValues $inputValues): string
    {
        return $inputValues->posted('password');
    }

    /**
     * @param InputValues $inputValues A posted set-password form, as values.
     *
     * @return array<string, string> Why each refused field is refused, by name; empty when the password may be set.
     */
    public function errors(InputValues $inputValues): array
    {
        $password = $this->password($inputValues);
        $length = strlen($password);

        if ($length < 12 || $length > 72) {
            return ['password' => 'Choose a password of 12 to 72 characters.'];
        }

        return $inputValues->posted('confirm') === $password
            ? []
            : ['confirm' => 'Type the same password again.'];
    }

    /**
     * @param GuardFields           $guardFields The visitor's CSRF token and honeypot.
     * @param string                $path        The link's path, where the form posts.
     * @param array<string, string> $errors      Why each refused field is refused, by name.
     *
     * @return Form The form, both fields empty, an alert above them after a refusal.
     */
    public function form(GuardFields $guardFields, #[SensitiveParameter]
        string $path, array $errors, ): Form
    {
        $fields = [];

        if ($errors !== []) {
            $fields[] = new Alert(AlertSeverity::Error, 'Fix the fields marked below.', 'password-error');
        }

        $fields[] = new FormField('password-new', 'password', 'New password', 'password', '', $errors['password'] ?? '', true, false);
        $again = $errors['confirm'] ?? '';
        $fields[] = new FormField('password-confirm', 'confirm', 'The same password again', 'password', '', $again, true, false);
        $fields[] = new SubmitButton('Set my password', 'password-save', '');

        return new Form('password-form', $path, $fields, $guardFields);
    }
}

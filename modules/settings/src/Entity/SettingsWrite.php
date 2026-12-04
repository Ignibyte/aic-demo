<?php

declare(strict_types=1);

namespace App\Settings\Entity;

/**
 * What a settings transaction did (#22): the profile saved or found stale, a password link used or found used already.
 * The write's closure returns it through `Transactions::value()`, and the repository reads it once the transaction
 * has committed, as staff's `AccountWrite` does for a member.
 */
final readonly class SettingsWrite
{
    /**
     * The row was written.
     */
    public const string SAVED = 'saved';

    /**
     * Nothing was written: the profile is no longer the one shown, or the link was used meanwhile.
     */
    public const string STALE = 'stale';

    /**
     * @param string $outcome One of the constants.
     */
    public function __construct(
        public string $outcome,
    ) {
    }
}

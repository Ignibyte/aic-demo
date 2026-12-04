<?php

declare(strict_types=1);

namespace App\Staff\Entity;

/**
 * What a guarded write to a member did (#22), as the value its transaction answers: `AccountRepository` runs the write
 * in `Transactions::value()` (AIC #388), which commits and returns it.
 */
final readonly class AccountWrite
{
    /**
     * The member was written.
     */
    public const string SAVED = 'saved';

    /**
     * The stored member differs from what the form showed, so nothing was written.
     */
    public const string STALE = 'stale';

    /**
     * The write would leave no active admin, so nothing was written.
     */
    public const string LAST_ADMIN = 'last-admin';

    /**
     * No member has that id.
     */
    public const string MISSING = 'missing';

    /**
     * @param string $outcome One of the constants.
     */
    public function __construct(
        public string $outcome,
    ) {
    }
}

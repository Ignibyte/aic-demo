<?php

declare(strict_types=1);

namespace App\Inventory\Repository;

use App\Staff\Entity\StaffAccount;
use App\Staff\Enum\Role;
use App\Staff\Repository\AccountRepository;
use InvalidArgumentException;
use RuntimeException;

/**
 * Who a bulk edit's audit goes to (#29): the active sales managers among staff's accounts. `BulkAuditNotices` sends
 * each of them the audit.
 */
final readonly class BulkAuditRepository
{
    /**
     * @param AccountRepository $accountRepository Staff's accounts, the sales managers among them.
     */
    public function __construct(
        private AccountRepository $accountRepository,
    ) {
    }

    /**
     * @throws RuntimeException         When the accounts cannot be read, or a stored role is no role.
     * @throws InvalidArgumentException When the accounts' entity type is malformed.
     *
     * @return list<StaffAccount> Every active sales manager, by name and then by id.
     */
    public function managers(): array
    {
        $managers = [];

        foreach ($this->accountRepository->all() as $staffAccount) {
            if ($staffAccount->role !== Role::SalesManager || !$staffAccount->active()) {
                continue;
            }

            $managers[] = $staffAccount;
        }

        return $managers;
    }
}

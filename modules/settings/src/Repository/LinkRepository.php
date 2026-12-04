<?php

declare(strict_types=1);

namespace App\Settings\Repository;

use AIC\Clock\Application\ClockDates;
use AIC\Database\Contracts\QueryException;
use AIC\Database\Contracts\Row;
use AIC\Entity\Application\EntityStore;
use AIC\Entity\Application\Transactions;
use AIC\Entity\Domain\Comparison;
use App\Settings\Entity\LinkTables;
use App\Settings\Entity\PasswordLink;
use App\Settings\Entity\SettingsWrite;
use App\Staff\Entity\StaffMember;
use App\Staff\Repository\StaffRepository;
use InvalidArgumentException;
use RuntimeException;
use SensitiveParameter;
use Throwable;

/**
 * The password links (#22), through the entity store. Issuing one voids the member's links still unused, so only the
 * newest works. Using one is one transaction (`Transactions::value()`) that marks it used while it is unused (the one
 * write that can, so a link sets a password once however many posts race) and sets the member's password hash, which
 * `PasswordDesk` made, through staff's `StaffRepository`, so a link is never spent without the password set nor the
 * reverse. Its 24 hours have passed when
 * it was made before `ClockDates::daysAgo(1)` (#50), the comparison the old `password_link_states` view made.
 */
final readonly class LinkRepository
{
    /**
     * @param EntityStore     $entityStore     The entity store.
     * @param Transactions    $transactions    Runs a link's use and answers its outcome.
     * @param StaffRepository $staffRepository Sets a member's password.
     * @param ClockDates      $clockDates      The clock a link's 24 hours are held against.
     * @param LinkTables      $linkTables      The links' table.
     */
    public function __construct(
        private EntityStore $entityStore,
        private Transactions $transactions,
        private StaffRepository $staffRepository,
        private ClockDates $clockDates,
        private LinkTables $linkTables = new LinkTables(),
    ) {
    }

    /**
     * @param int $userId The member whose password it sets.
     *
     * @throws QueryException           When a statement fails.
     * @throws InvalidArgumentException When a value does not fit its field.
     *
     * @return int The new link's id; the member's older unused links are voided.
     */
    public function issue(int $userId): int
    {
        $entityType = $this->linkTables->links();
        $this->entityStore->query($entityType)->where('user_id', $userId)->where('used', false)->changes()->update(['used' => true]);

        return $this->entityStore->insert($entityType, ['used' => false, 'user_id' => $userId]);
    }

    /**
     * @param int $userId A member's id.
     *
     * @throws InvalidArgumentException When the users' type is malformed.
     * @throws RuntimeException         When the member cannot be read (`QueryException`), or their stored role is no
     *                                  role.
     *
     * @return StaffMember|null The member as the users table has them now, with the stamp of their password (#23); null
     *                          when they are gone or deactivated.
     */
    public function member(int $userId): ?StaffMember
    {
        return $this->staffRepository->standing((string) $userId);
    }

    /**
     * @param int $id A link's id.
     *
     * @throws QueryException           When the query fails.
     * @throws InvalidArgumentException When the entity type is malformed.
     *
     * @return PasswordLink|null The link, used, expired or open; null when there is none.
     */
    public function find(int $id): ?PasswordLink
    {
        $links = $this->linkTables->links();
        $row = $this->entityStore->query($links)->where('id', $id)->first();

        if (!$row instanceof Row) {
            return null;
        }

        $expired = $this->entityStore->query($links)
            ->where('id', $id)
            ->where('created_at', $this->clockDates->daysAgo(1), Comparison::LessThan)
            ->first() instanceof Row;

        return new PasswordLink($row->int('id'), $row->int('user_id'), $row->bool('used'), $expired);
    }

    /**
     * @param PasswordLink $passwordLink An open link.
     * @param string       $passwordHash The hash of the password its member chose, checked.
     *
     * @throws Throwable When a statement fails; the transaction is rolled back first.
     *
     * @return bool Whether it set the password; false when another post used the link first.
     */
    public function use(PasswordLink $passwordLink, #[SensitiveParameter]
        string $passwordHash, ): bool
    {
        $linkRepository = $this;
        $settingsWrite = $this->transactions->value(
            static fn (): SettingsWrite => new SettingsWrite($linkRepository->useLocked($passwordLink, $passwordHash)),
        );

        return $settingsWrite instanceof SettingsWrite && $settingsWrite->outcome === SettingsWrite::SAVED;
    }

    /**
     * `use()` calls this inside its transaction.
     *
     * @param PasswordLink $passwordLink An open link.
     * @param string       $passwordHash The hash of the password its member chose.
     *
     * @throws RuntimeException         When a statement fails, or the member is gone.
     * @throws InvalidArgumentException When a value does not fit its field.
     *
     * @return string `SettingsWrite::SAVED`, or `SettingsWrite::STALE` when the link was used meanwhile.
     */
    public function useLocked(PasswordLink $passwordLink, #[SensitiveParameter]
        string $passwordHash, ): string
    {
        $changed = $this->entityStore->query($this->linkTables->links())
            ->where('id', $passwordLink->id)
            ->where('used', false)
            ->changes()
            ->update(['used' => true]);

        if ($changed !== 1) {
            return SettingsWrite::STALE;
        }

        $this->staffRepository->setPasswordHash($passwordLink->userId, $passwordHash);

        return SettingsWrite::SAVED;
    }
}

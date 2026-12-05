<?php

declare(strict_types=1);

namespace App\Settings\Repository;

use AIC\Database\Contracts\QueryException;
use AIC\Entity\Application\EntityStore;
use AIC\Entity\Application\Transactions;
use App\Settings\Entity\DealershipProfile;
use App\Settings\Entity\ProfileTable;
use App\Settings\Entity\SettingsWrite;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Saves the dealership's profile (#22) in one transaction: the defaults are inserted if the row is missing (so there is
 * always a row to lock), the row is read `FOR UPDATE` and compared with the values the form showed, and only when they
 * still match is the profile upserted on its slot, so a save made on a stale copy writes nothing. The closure is static
 * and calls `saveLocked()`: natively a closure does not bind `$this` (AIC #184). Its outcome travels out as the
 * `SettingsWrite` the closure returns through `Transactions::value()`. It is apart from `ProfileRepository` so the
 * profile's readers need no `Transactions` (AIC #388).
 * Made by `bin/aic make:repository` (AIC #389), then filled in.
 */
final readonly class ProfileSaveRepository
{
    /**
     * @param EntityStore       $entityStore       The entity store.
     * @param Transactions      $transactions      Runs a save and answers its outcome.
     * @param ProfileRepository $profileRepository Reads the profile, its row and its defaults.
     * @param ProfileTable      $profileTable      The profile's type.
     */
    public function __construct(
        private EntityStore $entityStore,
        private Transactions $transactions,
        private ProfileRepository $profileRepository,
        private ProfileTable $profileTable = new ProfileTable(),
    ) {
    }

    /**
     * @throws QueryException           When the query fails.
     * @throws InvalidArgumentException When the entity type is malformed.
     *
     * @return DealershipProfile The profile as saved; the defaults until a first save.
     */
    public function profile(): DealershipProfile
    {
        return $this->profileRepository->profile();
    }

    /**
     * @param array<string, string> $seen              Each field's value as the form showed it, by name.
     * @param DealershipProfile     $dealershipProfile The profile to save, checked.
     *
     * @throws Throwable When a statement fails; the transaction is rolled back first.
     *
     * @return string `SettingsWrite::SAVED`, or `SettingsWrite::STALE` when the stored profile is no longer the one shown.
     */
    public function save(array $seen, DealershipProfile $dealershipProfile): string
    {
        $profileSaveRepository = $this;
        $settingsWrite = $this->transactions->value(
            static fn (): SettingsWrite => new SettingsWrite($profileSaveRepository->saveLocked($seen, $dealershipProfile)),
        );

        return $settingsWrite instanceof SettingsWrite
            ? $settingsWrite->outcome
            : SettingsWrite::STALE;
    }

    /**
     * `save()` calls this inside its transaction.
     *
     * @param array<string, string> $seen              Each field's value as the form showed it, by name.
     * @param DealershipProfile     $dealershipProfile The profile to save.
     *
     * @throws RuntimeException         When a statement fails, or the row is gone though just inserted.
     * @throws InvalidArgumentException When a value does not fit its field.
     *
     * @return string `SettingsWrite::SAVED` or `SettingsWrite::STALE`.
     */
    public function saveLocked(array $seen, DealershipProfile $dealershipProfile): string
    {
        $entityType = $this->profileTable->type();
        $this->entityStore->insertIfAbsent($entityType, $this->row($this->profileRepository->defaults()), 'slot');
        $row = $this->entityStore->query($entityType)->where('slot', ProfileTable::SLOT)->forUpdate()->one();
        $stored = $this->profileRepository->fromRow($row)->values();

        foreach (DealershipProfile::FIELDS as $field) {
            if (($stored[$field] ?? '') !== ($seen[$field] ?? '')) {
                return SettingsWrite::STALE;
            }
        }

        $this->entityStore->upsert($entityType, $this->row($dealershipProfile), 'slot');

        return SettingsWrite::SAVED;
    }

    /**
     * @param DealershipProfile $dealershipProfile A profile.
     *
     * @return array<string, string|int> Its row's writable values, the slot included.
     */
    private function row(DealershipProfile $dealershipProfile): array
    {
        $openingHours = $dealershipProfile->openingHours;

        return [
            'address' => $dealershipProfile->address,
            'aged_stock_days' => $dealershipProfile->agedStockDays,
            'closes_at' => $openingHours->closesAt,
            'default_apr_bp' => $dealershipProfile->aprBasisPoints,
            'name' => $dealershipProfile->name,
            'opens_at' => $openingHours->opensAt,
            'open_days' => $openingHours->openDays,
            'phone' => $dealershipProfile->phone,
            'slot' => ProfileTable::SLOT,
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Inventory\Service;

use AIC\Notification\Application\Notifier;
use AIC\Notification\Contracts\Notification;
use App\Inventory\Entity\BulkAudit;
use App\Inventory\Entity\BulkEdit;
use App\Inventory\Entity\Vehicle;
use App\Inventory\Repository\BulkAuditRepository;
use InvalidArgumentException;
use JsonException;
use RuntimeException;

use function count;
use function implode;

/**
 * A bulk edit's audit, delivered (#29): one `notify` job per active sales manager, for the database channel alone,
 * through AIC's Notifier. The bulk edit sends it inside its transaction, and the queue writes through the connection
 * the transaction holds, so the jobs commit with the change or not at all.
 * Made by `bin/aic make:service` (AIC #389), then filled in.
 */
final readonly class BulkAuditNotices
{
    /**
     * @param Notifier            $notifier            Queues each delivery.
     * @param BulkAuditRepository $bulkAuditRepository The active sales managers.
     */
    public function __construct(
        private Notifier $notifier,
        private BulkAuditRepository $bulkAuditRepository,
    ) {
    }

    /**
     * @param BulkEdit      $bulkEdit A bulk edit that was just written.
     * @param list<Vehicle> $vehicles The vehicles it was written to.
     * @param string        $member   Who made it, by name.
     *
     * @throws RuntimeException         When the accounts cannot be read, a stored role is no role, or a job cannot be
     *                                  queued (`QueryException`).
     * @throws JsonException            When a delivery's payload cannot be encoded.
     * @throws InvalidArgumentException When the accounts' entity type is malformed.
     */
    public function send(BulkEdit $bulkEdit, array $vehicles, string $member): void
    {
        $bulkAudit = $this->audit($member, $bulkEdit->done(count($vehicles)), $vehicles);

        foreach ($this->bulkAuditRepository->managers() as $staffAccount) {
            $id = (string) $staffAccount->id;
            $notification = new Notification($id, $staffAccount->email, $bulkAudit->subject, $bulkAudit->body, Vehicle::PAGES);
            $this->notifier->send($notification, ['database']);
        }
    }

    /**
     * @param string        $member   Who did it, by name.
     * @param string        $done     What they did (`Set 3 vehicles to On hold.`).
     * @param list<Vehicle> $vehicles The vehicles it was done to.
     *
     * @return BulkAudit The audit: its subject, and who did what, each vehicle by title and VIN, and the list's link.
     */
    private function audit(string $member, string $done, array $vehicles): BulkAudit
    {
        $lines = [$member . ' made a bulk edit in the inventory list. ' . $done, ''];

        foreach ($vehicles as $vehicle) {
            $lines[] = $vehicle->title() . ', VIN ' . $vehicle->vin;
        }

        $lines[] = '';
        $lines[] = 'Open the list: ' . Vehicle::PAGES;

        return new BulkAudit('Bulk edit: ' . $done, implode("\n", $lines));
    }
}

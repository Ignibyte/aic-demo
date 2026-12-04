<?php

declare(strict_types=1);

namespace App\Inventory\Form;

use AIC\Session\Contracts\Session;
use App\Inventory\Entity\BulkEdit;
use App\Inventory\Entity\BulkOutcome;
use App\Inventory\Entity\Vehicle;
use App\Inventory\Repository\VehicleBatchRepository;
use App\Inventory\Repository\VehicleRecordRepository;
use App\Inventory\Service\BulkAuditNotices;
use App\Photos\Entity\VehiclePhoto;
use App\Photos\Service\VehiclePhotos;
use App\Staff\Entity\PageOutcome;
use App\Staff\Entity\StaffMember;
use App\Staff\Service\StaffSession;
use Throwable;

use function array_diff;
use function count;

/**
 * A bulk edit of the inventory list (#29): set a status, move to a lot location, or delete, for every ticked vehicle at
 * once. One transaction reads the vehicles `FOR UPDATE`, checks every one with the vehicle form's checks, and then
 * writes the change to all of them and sends the sales managers' audit, or, when any vehicle is refused, writes
 * nothing; it answers what it found as a `BulkOutcome`. A delete posted without its confirmation asks first; a deleted
 * vehicle's photo files go once the delete has committed. `VehicleBulkPages` answers. A repeat of a Tessera write is
 * AIC's write ledger's, before this is reached.
 */
final readonly class VehicleBulkEdits
{
    /**
     * @param VehicleBulkPages        $vehicleBulkPages        The answers.
     * @param VehicleBatchRepository  $vehicleBatchRepository  The batch's transaction, its vehicles and its writes.
     * @param BulkAuditNotices        $bulkAuditNotices        Sends the audit to the sales managers.
     * @param VehicleChecks           $vehicleChecks           The vehicle form's checks, which check each vehicle.
     * @param VehicleRecordRepository $vehicleRecordRepository The clock's today, which the checks count from.
     * @param VehiclePhotos           $vehiclePhotos           A delete's photos, read before it and forgotten after.
     * @param StaffSession            $staffSession            Who is signed in, whom the audit names.
     */
    public function __construct(
        private VehicleBulkPages $vehicleBulkPages,
        private VehicleBatchRepository $vehicleBatchRepository,
        private BulkAuditNotices $bulkAuditNotices,
        private VehicleChecks $vehicleChecks,
        private VehicleRecordRepository $vehicleRecordRepository,
        private VehiclePhotos $vehiclePhotos,
        private StaffSession $staffSession = new StaffSession(),
    ) {
    }

    /**
     * @param BulkEdit $bulkEdit A posted bulk edit, read.
     * @param Session  $session  The visitor's session: who made it, and a plain success's notice.
     *
     * @throws Throwable When a read or a write fails (the transaction rolled back first), or an answer does not fit the
     *                   theme.
     *
     * @return PageOutcome What `VehicleBulkPages` answers: the change written, a delete asking first, or a refusal.
     */
    public function post(BulkEdit $bulkEdit, Session $session): PageOutcome
    {
        $asked = $this->asked($bulkEdit);

        if ($asked instanceof PageOutcome) {
            return $asked;
        }

        $photos = $bulkEdit->deletes()
            ? $this->photos($bulkEdit->vins)
            : [];
        $vehicleBulkEdits = $this;
        $staffMember = $this->staffSession->member($session);
        $member = $staffMember instanceof StaffMember
            ? $staffMember->name
            : '';
        $bulkOutcome = $this->vehicleBatchRepository->transaction(
            static fn (): BulkOutcome => $vehicleBulkEdits->apply($bulkEdit, $member),
        );

        return $this->answer($bulkEdit, $session, $bulkOutcome, $photos);
    }

    /**
     * The batch's work, run inside its transaction: it reads the vehicles for update and checks each; when none is
     * refused it writes the change to all of them and sends the audit. It is public because the transaction's closure is
     * static and calls one public method: a closure does not bind `$this` in the native compiler (AIC #184).
     *
     * @param BulkEdit $bulkEdit A bulk edit that can be applied as posted, confirmed when it deletes.
     * @param string   $member   Who made it, by name, for the audit.
     *
     * @throws Throwable When a read, a write or a job's queueing fails; the transaction is then rolled back.
     *
     * @return BulkOutcome The vehicles read and the refusals, for after the commit.
     */
    public function apply(BulkEdit $bulkEdit, string $member): BulkOutcome
    {
        $vehicles = $this->vehicleBatchRepository->locked($bulkEdit->vins);
        $refusals = $this->refusals($bulkEdit, $vehicles);

        if ($refusals === []) {
            $this->vehicleBatchRepository->apply($bulkEdit);
            $this->bulkAuditNotices->send($bulkEdit, $vehicles, $member);
        }

        return new BulkOutcome($vehicles, $refusals);
    }

    /**
     * @param BulkEdit $bulkEdit What it asks.
     *
     * @throws Throwable When the vehicles cannot be read, or the answer cannot be built.
     *
     * @return PageOutcome|null The answer before anything is written: a post refused as it stands, or a delete asking
     *                          first; null when the edit goes on to its transaction.
     */
    private function asked(BulkEdit $bulkEdit): ?PageOutcome
    {
        if ($bulkEdit->problem() !== '') {
            return $this->vehicleBulkPages->refused($bulkEdit, $this->ticked($bulkEdit), []);
        }

        return $bulkEdit->asksFirst()
            ? $this->vehicleBulkPages->confirm($bulkEdit, $this->ticked($bulkEdit))
            : null;
    }

    /**
     * @param BulkEdit $bulkEdit A bulk edit.
     *
     * @throws Throwable When the vehicles cannot be read.
     *
     * @return list<Vehicle> The vehicles that have its VINs; none when it has none, or more than a page.
     */
    private function ticked(BulkEdit $bulkEdit): array
    {
        $vins = $bulkEdit->vins;

        return $vins === [] || count($vins) > BulkEdit::MOST
            ? []
            : $this->vehicleBatchRepository->vehicles($vins);
    }

    /**
     * @param list<string> $vins A delete's VINs.
     *
     * @throws Throwable When the vehicles or their photos cannot be read.
     *
     * @return list<VehiclePhoto> Their vehicles' photos, read before the delete takes their rows by the foreign key.
     */
    private function photos(array $vins): array
    {
        $vehicleIds = $this->vehicleBatchRepository->ids($vins);
        $photos = [];

        if ($vehicleIds === []) {
            return $photos;
        }

        foreach ($this->vehiclePhotos->photosOf($vehicleIds) as $vehiclePhotos) {
            foreach ($vehiclePhotos as $vehiclePhoto) {
                $photos[] = $vehiclePhoto;
            }
        }

        return $photos;
    }

    /**
     * @param BulkEdit           $bulkEdit      What it asked.
     * @param Session            $session       The visitor's session, for a plain success's notice.
     * @param BulkOutcome        $bulkOutcome   What its transaction found.
     * @param list<VehiclePhoto> $vehiclePhotos A delete's photos, read before it; none for another edit.
     *
     * @throws Throwable When the vehicles or the list cannot be read, a file cannot be forgotten, or the answer cannot
     *                   be built.
     *
     * @return PageOutcome The refusal; or, the change written, the rows as they are now, a delete's photo files gone.
     */
    private function answer(
        BulkEdit $bulkEdit,
        Session $session,
        BulkOutcome $bulkOutcome,
        array $vehiclePhotos,
    ): PageOutcome {
        $before = $bulkOutcome->vehicles;

        if ($bulkOutcome->refusals !== []) {
            return $this->vehicleBulkPages->refused($bulkEdit, $before, $bulkOutcome->refusals);
        }

        if (!$bulkEdit->deletes()) {
            $after = $this->vehicleBatchRepository->vehicles($bulkEdit->vins);

            return $this->vehicleBulkPages->applied($bulkEdit, $session, $before, $after);
        }

        $this->vehiclePhotos->forget($vehiclePhotos);

        return $this->vehicleBulkPages->applied($bulkEdit, $session, $before, []);
    }

    /**
     * @param BulkEdit      $bulkEdit A bulk edit that can be applied as posted.
     * @param list<Vehicle> $vehicles The vehicles that have its VINs, read for update.
     *
     * @throws Throwable When the clock's today, a taken VIN or a sale cannot be read.
     *
     * @return array<string, string> Why each refused VIN is refused, by the vehicle form's checks, or as no longer on
     *                               the lot when no vehicle has it; empty when every vehicle may take the edit.
     */
    private function refusals(BulkEdit $bulkEdit, array $vehicles): array
    {
        $today = $this->vehicleRecordRepository->today();
        $refusals = [];
        $found = [];

        foreach ($vehicles as $vehicle) {
            $found[] = $vehicle->vin;
            $error = $this->vehicleChecks->bulkError($bulkEdit, $vehicle, $today);

            if ($error === '') {
                continue;
            }

            $refusals[$vehicle->vin] = $error;
        }

        return $this->missing($bulkEdit, $found, $refusals);
    }

    /**
     * @param BulkEdit              $bulkEdit A bulk edit.
     * @param list<string>          $found    The VINs of the vehicles found for it.
     * @param array<string, string> $refusals Why each refused vehicle was refused, by VIN.
     *
     * @return array<string, string> Those refusals, and each of its VINs no vehicle has, refused as no longer on the lot.
     */
    private function missing(BulkEdit $bulkEdit, array $found, array $refusals): array
    {
        foreach (array_diff($bulkEdit->vins, $found) as $vin) {
            $refusals[$vin] = VehicleChecks::NOT_LISTED;
        }

        return $refusals;
    }
}

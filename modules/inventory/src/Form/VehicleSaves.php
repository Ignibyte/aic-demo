<?php

declare(strict_types=1);

namespace App\Inventory\Form;

use AIC\Component\Domain\GuardFields;
use AIC\Database\Contracts\QueryException;
use AIC\Http\Domain\InputValues;
use AIC\Session\Contracts\Session;
use App\Brochures\Service\Brochures;
use App\Inventory\Entity\Vehicle;
use App\Inventory\Service\VehicleRecords;
use App\Staff\Entity\PageOutcome;
use App\Staff\Form\StaffSeals;
use App\Staff\Service\StaffNotices;
use LogicException;
use UnexpectedValueException;

/**
 * The vehicle form's flows: the blank form, a new vehicle checked and made, a stored one's form, and that form checked
 * and saved. A refusal shows the form again as 422 with what was typed; a save queues the car's brochure (#44), leaves a
 * notice and goes to the vehicle (303).
 */
final readonly class VehicleSaves
{
    /**
     * The form's page.
     */
    private VehicleForm $vehicleForm;

    /**
     * @param VehicleRecords $vehicleRecords The route's vehicle, its repository, which saves it, and the 404 and 400 pages.
     * @param VehicleChecks  $vehicleChecks  Checks the form.
     * @param StaffSeals     $staffSeals     Seals and checks an edit form's envelope.
     * @param Brochures      $brochures      Queues the car's brochure after a save (#44).
     * @param VehicleEntries $vehicleEntries Fills the form.
     * @param StaffNotices   $staffNotices   Leaves the save's notice.
     */
    public function __construct(
        private VehicleRecords $vehicleRecords,
        private VehicleChecks $vehicleChecks,
        StaffSeals $staffSeals,
        private Brochures $brochures,
        private VehicleEntries $vehicleEntries = new VehicleEntries(),
        private StaffNotices $staffNotices = new StaffNotices(),
    ) {
        $this->vehicleForm = new VehicleForm($vehicleRecords->panels(), $staffSeals);
    }

    /**
     * @param GuardFields $guardFields The visitor's CSRF token and the honeypot.
     *
     * @throws QueryException When the database's date cannot be read.
     * @throws LogicException When a key does not fit the theme.
     *
     * @return PageOutcome The blank form: in stock, on the lot from the clock's today.
     */
    public function start(GuardFields $guardFields): PageOutcome
    {
        $vehicleEntry = $this->vehicleEntries->blank($this->vehicleRecords->repository()->today());

        return $this->vehicleForm->page($guardFields, $vehicleEntry, [], '', 200);
    }

    /**
     * @param InputValues $inputValues The posted new vehicle.
     * @param GuardFields $guardFields The visitor's CSRF token and the honeypot, to show the form again.
     * @param Session     $session     The visitor's session, for the save's notice.
     *
     * @throws QueryException           When the vehicles cannot be read or written, or the brochure's job cannot be queued.
     * @throws UnexpectedValueException When the checked status is no status.
     * @throws LogicException           When an envelope cannot be sealed, or a key does not fit the theme.
     *
     * @return PageOutcome 303 to the new vehicle, or the form again as 422.
     */
    public function create(InputValues $inputValues, GuardFields $guardFields, Session $session): PageOutcome
    {
        $vehicleEntry = $this->vehicleEntries->posted($inputValues);
        $errors = $this->vehicleChecks->errors($vehicleEntry, '', $this->vehicleRecords->repository()->today());

        if ($errors !== []) {
            return $this->vehicleForm->page($guardFields, $vehicleEntry, $errors, '', 422);
        }

        $vehicle = $this->vehicleChecks->vehicle($vehicleEntry);

        if (!$this->vehicleRecords->repository()->create($vehicle)) {
            return $this->vehicleForm->page($guardFields, $vehicleEntry, ['vin' => VehicleChecks::VIN_TAKEN], '', 422);
        }

        return $this->saved($session, $vehicle, 'Added this vehicle.');
    }

    /**
     * @param InputValues $inputValues A request for a vehicle's edit form, as values.
     * @param GuardFields $guardFields The visitor's CSRF token and the honeypot.
     *
     * @throws QueryException           When the vehicle cannot be read.
     * @throws UnexpectedValueException When its stored status is no status.
     * @throws LogicException           When the envelope cannot be sealed, or a key does not fit the theme.
     *
     * @return PageOutcome The form filled from the vehicle, or 404.
     */
    public function edit(InputValues $inputValues, GuardFields $guardFields): PageOutcome
    {
        $vehicle = $this->vehicleRecords->find($inputValues);

        if (!$vehicle instanceof Vehicle) {
            return $this->vehicleRecords->missing();
        }

        return $this->vehicleForm->page($guardFields, $this->vehicleEntries->filled($vehicle), [], $vehicle->vin, 200);
    }

    /**
     * @param Vehicle     $vehicle     The vehicle the route names, as stored.
     * @param InputValues $inputValues The posted edit form.
     * @param GuardFields $guardFields The visitor's CSRF token and the honeypot, to show the form again.
     * @param Session     $session     The visitor's session, for the save's notice.
     *
     * @throws QueryException           When the vehicles cannot be read or written, or the brochure's job cannot be queued.
     * @throws UnexpectedValueException When a status is no status.
     * @throws LogicException           When the envelope cannot be sealed, or a key does not fit the theme.
     *
     * @return PageOutcome 303 to the vehicle's path, a new one when its VIN changed; the form again as 422; or 404 when
     *                     the vehicle went meanwhile.
     */
    public function update(
        Vehicle $vehicle,
        InputValues $inputValues,
        GuardFields $guardFields,
        Session $session,
    ): PageOutcome {
        $vehicleEntry = $this->vehicleEntries->posted($inputValues);
        $errors = $this->vehicleChecks->errors($vehicleEntry, $vehicle->vin, $this->vehicleRecords->repository()->today());

        if ($errors !== []) {
            return $this->vehicleForm->page($guardFields, $vehicleEntry, $errors, $vehicle->vin, 422);
        }

        return $this->changed($guardFields, $session, $vehicle, $inputValues);
    }

    /**
     * @param GuardFields $guardFields The visitor's CSRF token and the honeypot, to show the form again.
     * @param Session     $session     The visitor's session, for the save's notice.
     * @param Vehicle     $current     The vehicle as stored.
     * @param InputValues $inputValues The posted edit form, found valid.
     *
     * @throws QueryException           When the vehicle cannot be written for any reason but a VIN taken meanwhile, or
     *                                  the brochure's job cannot be queued.
     * @throws UnexpectedValueException When the checked status is no status.
     * @throws LogicException           When the envelope cannot be sealed, or a key does not fit the theme.
     *
     * @return PageOutcome 303 to the vehicle; the form again as 422 when another save took the VIN since the check;
     *                     or 404 when the vehicle went meanwhile.
     */
    private function changed(
        GuardFields $guardFields,
        Session $session,
        Vehicle $current,
        InputValues $inputValues,
    ): PageOutcome {
        $vehicleEntry = $this->vehicleEntries->posted($inputValues);
        $vehicle = $this->vehicleChecks->vehicle($vehicleEntry);

        try {
            $updated = $this->vehicleRecords->repository()->update($current->vin, $vehicle);
        } catch (QueryException $queryException) {
            if (!$this->vehicleRecords->repository()->taken($vehicle->vin, $current->vin)) {
                throw $queryException;
            }

            return $this->vehicleForm->page($guardFields, $vehicleEntry, ['vin' => VehicleChecks::VIN_TAKEN], $current->vin, 422);
        }

        if (!$updated) {
            return $this->vehicleRecords->missing();
        }

        return $this->saved($session, $vehicle, 'Saved your changes.');
    }

    /**
     * Queues the car's brochure (#44), which the `car-brochure` job writes from it as saved, or deletes when it is not
     * for sale, then leaves the notice.
     *
     * @param Session $session The session of the post that saved.
     * @param Vehicle $vehicle The vehicle as saved.
     * @param string  $message The notice its page shows.
     *
     * @throws QueryException When the vehicle's id cannot be read or the brochure's job cannot be queued.
     * @throws LogicException When the brochure's payload cannot be encoded.
     *
     * @return PageOutcome 303 to the vehicle.
     */
    private function saved(Session $session, Vehicle $vehicle, string $message): PageOutcome
    {
        $this->brochures->queue($this->vehicleRecords->repository()->vehicleId($vehicle->vin));
        $this->staffNotices->keep($session, $message);

        return new PageOutcome(303, 'Saved', $vehicle->path());
    }
}

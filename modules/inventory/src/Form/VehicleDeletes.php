<?php

declare(strict_types=1);

namespace App\Inventory\Form;

use AIC\Component\Domain\GuardFields;
use AIC\Database\Contracts\QueryException;
use AIC\Http\Domain\InputValues;
use AIC\Session\Contracts\Session;
use App\Inventory\Entity\Vehicle;
use App\Inventory\Enum\VehicleStatus;
use App\Inventory\Service\SoldVehicles;
use App\Inventory\Service\VehicleRecords;
use App\Photos\Service\VehiclePhotos;
use App\Staff\Entity\PageOutcome;
use App\Staff\Form\StaffSeals;
use App\Staff\Service\StaffNotices;
use LogicException;
use RuntimeException;

/**
 * Deleting a vehicle: the page that asks first, and the delete itself, which keeps a sold vehicle (422), removes the
 * deleted vehicle's photo files (#16), leaves a notice for the list and goes there (303).
 */
final readonly class VehicleDeletes
{
    /**
     * The delete page.
     */
    private VehicleDeleteForm $vehicleDeleteForm;

    /**
     * @param VehicleRecords $vehicleRecords The route's vehicle, its repository, which deletes it, and the 404 and 400
     *                                       pages.
     * @param StaffSeals     $staffSeals     Seals and checks the form's envelope.
     * @param SoldVehicles   $soldVehicles   Whether a vehicle has a recorded sale.
     * @param VehiclePhotos  $vehiclePhotos  Forgets a deleted vehicle's photo files.
     * @param StaffNotices   $staffNotices   Leaves the delete's notice for the list.
     */
    public function __construct(
        private VehicleRecords $vehicleRecords,
        StaffSeals $staffSeals,
        private SoldVehicles $soldVehicles,
        private VehiclePhotos $vehiclePhotos,
        private StaffNotices $staffNotices = new StaffNotices(),
    ) {
        $this->vehicleDeleteForm = new VehicleDeleteForm($vehicleRecords->panels(), $staffSeals);
    }

    /**
     * @param InputValues $inputValues A request for a vehicle's delete page, as values.
     * @param GuardFields $guardFields The visitor's CSRF token and the honeypot.
     *
     * @throws RuntimeException When the vehicle cannot be read (`QueryException`), or its stored status is no status
     *                          (`UnexpectedValueException`).
     * @throws LogicException   When the envelope cannot be sealed, or a key does not fit the theme.
     *
     * @return PageOutcome The page that asks first, or that says a sold vehicle stays; or 404.
     */
    public function confirm(InputValues $inputValues, GuardFields $guardFields): PageOutcome
    {
        $vehicle = $this->vehicleRecords->find($inputValues);

        if (!$vehicle instanceof Vehicle) {
            return $this->vehicleRecords->missing();
        }

        return $this->vehicleDeleteForm->page($guardFields, $vehicle, 200);
    }

    /**
     * @param Vehicle     $vehicle     The vehicle the route names, as stored.
     * @param GuardFields $guardFields The visitor's CSRF token and the honeypot, to show the page again.
     * @param Session     $session     The visitor's session, for the delete's notice.
     *
     * @throws RuntimeException When the vehicle or its photos cannot be read, it cannot be deleted (`QueryException`),
     *                          or its stored status is no status (`UnexpectedValueException`).
     * @throws LogicException   When the envelope cannot be sealed, or a key does not fit the theme.
     *
     * @return PageOutcome 303 to the list; the delete page again as 422 for a sold vehicle; or 404 when the vehicle went
     *                     meanwhile.
     */
    public function delete(
        Vehicle $vehicle,
        GuardFields $guardFields,
        Session $session,
    ): PageOutcome {
        // Read before the delete: the photos' rows go with the vehicle, by their foreign key, and their files after.
        $vehiclePhotos = $this->vehiclePhotos->photos($this->vehicleRecords->repository()->vehicleId($vehicle->vin));

        if ($vehicle->status !== VehicleStatus::Sold && $this->deleted($vehicle)) {
            $this->vehiclePhotos->forget($vehiclePhotos);
            $this->staffNotices->keep($session, 'Deleted the ' . $vehicle->title() . ', VIN ' . $vehicle->vin . '.');

            return new PageOutcome(303, 'Deleted', Vehicle::PAGES);
        }

        $latest = $this->vehicleRecords->repository()->find($vehicle->vin);

        return $latest instanceof Vehicle
            ? $this->vehicleDeleteForm->page($guardFields, $latest, 422)
            : $this->vehicleRecords->missing();
    }

    /**
     * @param Vehicle $vehicle A vehicle that was not sold when it was read.
     *
     * @throws QueryException When it cannot be deleted for any reason but a sale recorded since it was read.
     * @throws LogicException When an entity type it goes through is malformed.
     *
     * @return bool Whether it was deleted; false when it is gone, sold meanwhile, or held by a sale's foreign key.
     */
    private function deleted(Vehicle $vehicle): bool
    {
        try {
            $deleted = $this->vehicleRecords->repository()->delete($vehicle->vin);
        } catch (QueryException $queryException) {
            // A sale recorded after an edit's check can leave the vehicle unsold while its sale holds the row.
            if ($this->soldVehicles->sale($vehicle->vin) === null) {
                throw $queryException;
            }

            $deleted = false;
        }

        return $deleted;
    }
}

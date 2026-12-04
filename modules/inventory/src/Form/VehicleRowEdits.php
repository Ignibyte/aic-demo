<?php

declare(strict_types=1);

namespace App\Inventory\Form;

use AIC\Component\Domain\GuardFields;
use AIC\Database\Contracts\QueryException;
use AIC\Http\Domain\InputValues;
use AIC\Tessera\Domain\TesseraRequest;
use App\Brochures\Service\Brochures;
use App\Inventory\Entity\Vehicle;
use App\Inventory\Service\VehicleRecords;
use App\Staff\Entity\PageOutcome;
use App\Staff\Form\StaffSeals;
use LogicException;
use UnexpectedValueException;

/**
 * A vehicle's row in the list, edited in place (#28): the row shown, the row as a form, and the form saved. Each answer
 * is `VehicleRowPages`' page holding that row alone, where the list puts it, so a Tessera request from the row is
 * answered with the row and nothing else. The wiring builds it from the row's page, the vehicle's records, the row's
 * form and staff's seals (both sealing with the app secret), the vehicle form's checks and the brochures, its page
 * first, so its generated handler part does not open as the record forms' part does (gate:14). A save is held to its
 * row's props, checked by the vehicle form's own checks over the stored vehicle with the row's fields put in, and saved
 * through the repository as the form saves, then queues the car's brochure (#44); a refusal is the row as a form again,
 * 422.
 */
final readonly class VehicleRowEdits
{
    /**
     * @param VehicleRowPages $vehicleRowPages The page holding the row.
     * @param VehicleRecords  $vehicleRecords  The route's vehicle, its repository, which saves it, and the 404 and 400
     *                                         pages.
     * @param VehicleRowForm  $vehicleRowForm  The row, shown or as a form, its props sealed with the app secret.
     * @param StaffSeals      $staffSeals      Checks the row's props on a save.
     * @param VehicleChecks   $vehicleChecks   The vehicle form's checks.
     * @param Brochures       $brochures       Queues the car's brochure after a save (#44).
     * @param VehicleEntries  $vehicleEntries  Fills the form from the vehicle and the row's post.
     */
    public function __construct(
        private VehicleRowPages $vehicleRowPages,
        private VehicleRecords $vehicleRecords,
        private VehicleRowForm $vehicleRowForm,
        private StaffSeals $staffSeals,
        private VehicleChecks $vehicleChecks,
        private Brochures $brochures,
        private VehicleEntries $vehicleEntries = new VehicleEntries(),
    ) {
    }

    /**
     * @param InputValues $inputValues A request for a vehicle's row, as values.
     * @param GuardFields $guardFields The visitor's CSRF token and the honeypot, which the page's action bar posts (#29).
     *
     * @throws QueryException           When the vehicle cannot be read.
     * @throws UnexpectedValueException When its stored status is no status.
     * @throws LogicException           When a key or a value does not fit, or a region does not fit the theme.
     *
     * @return PageOutcome The row shown, or 404.
     */
    public function shown(InputValues $inputValues, GuardFields $guardFields): PageOutcome
    {
        $vehicle = $this->vehicleRecords->find($inputValues);

        return $vehicle instanceof Vehicle
            ? $this->vehicleRowPages->page($guardFields, $this->vehicleRowForm->shown($vehicle), 200)
            : $this->vehicleRecords->missing();
    }

    /**
     * @param Vehicle     $vehicle     The route's vehicle, as stored.
     * @param GuardFields $guardFields The visitor's CSRF token and the honeypot, which the page's action bar posts (#29).
     *
     * @throws LogicException When a key or a value does not fit, or a region does not fit the theme.
     *
     * @return PageOutcome The row as a form, filled from the vehicle.
     */
    public function form(Vehicle $vehicle, GuardFields $guardFields): PageOutcome
    {
        $editing = $this->vehicleRowForm->editing($vehicle, $this->vehicleEntries->filled($vehicle), []);

        return $this->vehicleRowPages->page($guardFields, $editing, 200);
    }

    /**
     * @param InputValues    $inputValues    A row's save, its fields among its values.
     * @param TesseraRequest $tesseraRequest What the row's Tessera request sent, its props among it.
     * @param GuardFields    $guardFields    The visitor's CSRF token and the honeypot, which the page's action bar posts.
     *
     * @throws QueryException           When the vehicle cannot be read or written, or the brochure's job cannot be queued.
     * @throws UnexpectedValueException When a status is no status.
     * @throws LogicException           When a key or a value does not fit, or a region does not fit the theme.
     *
     * @return PageOutcome The row shown with what was saved; the row as a form again, 422; 400 for props that are not
     *                     this vehicle's row's; or 404.
     */
    public function save(
        InputValues $inputValues,
        TesseraRequest $tesseraRequest,
        GuardFields $guardFields,
    ): PageOutcome {
        $current = $this->vehicleRecords->find($inputValues);

        if (!$current instanceof Vehicle) {
            return $this->vehicleRecords->missing();
        }

        if (!$this->staffSeals->rowHolds($tesseraRequest, VehicleRowForm::ANCHOR . $current->vin, $current->path())) {
            return $this->vehicleRecords->refused();
        }

        $vehicleEntry = $this->vehicleEntries->row($current, $inputValues, VehicleRowForm::FIELDS);
        $errors = $this->vehicleChecks->errors($vehicleEntry, $current->vin, $this->vehicleRecords->repository()->today());

        if ($errors !== []) {
            return $this->vehicleRowPages->page($guardFields, $this->vehicleRowForm->editing($current, $vehicleEntry, $errors), 422);
        }

        $vehicle = $this->vehicleChecks->vehicle($vehicleEntry);

        return $this->kept($current->vin, $vehicle)
            ? $this->vehicleRowPages->page($guardFields, $this->vehicleRowForm->shown($vehicle), 200)
            : $this->vehicleRecords->missing();
    }

    /**
     * Saves the row's vehicle as the form saves it, and queues its brochure when the save is kept (#44).
     *
     * @param string  $vin     The vehicle's VIN as stored, which a row's save does not change.
     * @param Vehicle $vehicle Every value it is to have.
     *
     * @throws QueryException When the vehicle cannot be written, or the brochure's job cannot be queued.
     * @throws LogicException When a value does not fit its field, or the brochure's payload cannot be encoded.
     *
     * @return bool Whether it was saved; false when no vehicle has the VIN any more.
     */
    private function kept(string $vin, Vehicle $vehicle): bool
    {
        if (!$this->vehicleRecords->repository()->update($vin, $vehicle)) {
            return false;
        }

        $this->brochures->queue($this->vehicleRecords->repository()->vehicleId($vin));

        return true;
    }
}

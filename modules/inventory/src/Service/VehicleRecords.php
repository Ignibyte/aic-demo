<?php

declare(strict_types=1);

namespace App\Inventory\Service;

use AIC\Component\Domain\KeyedComponent;
use AIC\Database\Contracts\QueryException;
use AIC\Entity\Application\EntityStore;
use AIC\Http\Domain\InputValues;
use App\Inventory\Contracts\VehiclePanel;
use App\Inventory\Entity\Vehicle;
use App\Inventory\Repository\VehicleRecordRepository;
use App\Staff\Entity\PageOutcome;
use App\Staff\Form\StaffSeals;
use App\Staff\Service\StaffPanels;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use UnexpectedValueException;

use function preg_match;

/**
 * The vehicle a `/app/inventory/{vin}` route names, its VIN checked as a VIN before any query, and its id; and the
 * pages for a vehicle that is not there (404), for a form refused for its envelope (400), and for a refused change to
 * one of its photos; and the panels the `VehiclePanel` plugins give its page (#31), as skeletons for a Tessera visit and
 * inline otherwise. Exported, so the panels' own routes find their vehicle, answer its 404 and frame their panel as
 * the vehicle's page does.
 */
final readonly class VehicleRecords
{
    /**
     * @param VehicleRecordRepository $vehicleRecordRepository Reads a vehicle by its VIN.
     * @param StaffPanels             $staffPanels             The vehicle pages' frame.
     * @param ?EntityStore            $entityStore             The entity store, handed to each panel plugin; null where
     *                                                         no panel is placed.
     * @param ?StaffSeals             $staffSeals              Seals an inline panel's version; null where no panel is
     *                                                         placed.
     * @param list<object>            $vehiclePanels           The `VehiclePanel` plugins, in tag order; empty where no
     *                                                         panel is placed.
     */
    public function __construct(
        private VehicleRecordRepository $vehicleRecordRepository,
        private StaffPanels $staffPanels,
        private ?EntityStore $entityStore = null,
        private ?StaffSeals $staffSeals = null,
        private array $vehiclePanels = [],
    ) {
    }

    /**
     * @return VehicleRecordRepository One vehicle at a time, by VIN, for the forms that save and delete it.
     */
    public function repository(): VehicleRecordRepository
    {
        return $this->vehicleRecordRepository;
    }

    /**
     * @return StaffPanels The vehicle pages' frame, for a form that builds its page in it.
     */
    public function panels(): StaffPanels
    {
        return $this->staffPanels;
    }

    /**
     * @param InputValues $inputValues A request to a vehicle's route, as values.
     *
     * @throws QueryException           When the vehicle cannot be read.
     * @throws UnexpectedValueException When its stored status is no status.
     * @throws InvalidArgumentException When an entity type it goes through is malformed.
     *
     * @return Vehicle|null The vehicle its `vin` names; null when that is no VIN or no vehicle has it.
     */
    public function find(InputValues $inputValues): ?Vehicle
    {
        $vin = $this->routeVin($inputValues);

        return $vin === ''
            ? null
            : $this->vehicleRecordRepository->find($vin);
    }

    /**
     * A posted edit or delete form's vehicle: found by the route's VIN, and only when the form's envelope seals that
     * vehicle's path. Without the seals to check it with, every envelope is refused.
     *
     * @param InputValues $inputValues A posted edit or delete form, as values.
     *
     * @throws QueryException           When the vehicle cannot be read.
     * @throws UnexpectedValueException When its stored status is no status.
     * @throws LogicException           When a key does not fit the theme.
     *
     * @return Vehicle|PageOutcome The vehicle; 404 for no such vehicle; or 400 for an envelope that is not its own.
     */
    public function posted(InputValues $inputValues): Vehicle|PageOutcome
    {
        $vehicle = $this->find($inputValues);

        if (!$vehicle instanceof Vehicle) {
            return $this->missing();
        }

        $staffSeals = $this->staffSeals;

        return $staffSeals instanceof StaffSeals && $staffSeals->holds($inputValues, $vehicle->path())
            ? $vehicle
            : $this->refused();
    }

    /**
     * @param InputValues $inputValues A request to a vehicle's route, as values.
     *
     * @throws QueryException           When the vehicle cannot be read.
     * @throws InvalidArgumentException When an entity type it goes through is malformed.
     *
     * @return int The id of the vehicle its `vin` names, which its photos refer to; 0 when that is no VIN or no vehicle
     *             has it.
     */
    public function vehicleId(InputValues $inputValues): int
    {
        $vin = $this->routeVin($inputValues);

        return $vin === ''
            ? 0
            : $this->vehicleRecordRepository->vehicleId($vin);
    }

    /**
     * @throws InvalidArgumentException When the status does not fit the theme.
     *
     * @return PageOutcome The page for a VIN no vehicle has, 404.
     */
    public function missing(): PageOutcome
    {
        $message = 'No vehicle on the lot has that VIN. It may have been deleted.';

        return $this->staffPanels->warning('Vehicle not found', $message, 'vehicle-missing', 'Back to the list', Vehicle::PAGES, 404);
    }

    /**
     * @throws InvalidArgumentException When the status does not fit the theme.
     *
     * @return PageOutcome The page for an edit or delete form whose envelope is missing, altered or another vehicle's,
     *                     400.
     */
    public function refused(): PageOutcome
    {
        $message = 'This form was issued for another vehicle, or it changed on the way, so nothing was saved. Open the vehicle again.';

        return $this->staffPanels->warning('Form refused', $message, 'vehicle-refused', 'Back to the list', Vehicle::PAGES, 400);
    }

    /**
     * @param Vehicle $vehicle The vehicle a post was for.
     * @param string  $title   The page's title.
     * @param string  $message Why nothing was changed.
     * @param int     $status  403, 400 or 404.
     *
     * @throws InvalidArgumentException When the status does not fit the theme.
     *
     * @return PageOutcome The page: the message as a warning, its id `vehicle-photo-{status}`, and a link back to the
     *                     vehicle; for a refused change to one of its photos (#16).
     */
    public function photoWarning(Vehicle $vehicle, string $title, string $message, int $status): PageOutcome
    {
        return $this->staffPanels->warning($title, $message, 'vehicle-photo-' . $status, 'Back to the vehicle', $vehicle->path(), $status);
    }

    /**
     * @param Vehicle $vehicle The page's vehicle.
     * @param bool    $lazy    Whether the request is a Tessera visit, so each panel is its skeleton.
     *
     * @throws RuntimeException When a panel's version cannot be read.
     * @throws LogicException   When a panel's key, anchor or props do not fit.
     *
     * @return list<KeyedComponent> Each plugin's part, in tag order: its skeleton for a Tessera visit (a link, a
     *                              prefetch, Back and Forward, a redirect followed), which reads nothing, and the panel
     *                              inline for any other request, as with JavaScript off or a submit answered in place;
     *                              none without seals and the entity store.
     */
    public function parts(Vehicle $vehicle, bool $lazy): array
    {
        $staffSeals = $this->staffSeals;
        $entityStore = $this->entityStore;

        if (!$staffSeals instanceof StaffSeals || !$entityStore instanceof EntityStore) {
            return [];
        }

        $parts = [];

        foreach ($this->vehiclePanels as $vehiclePanel) {
            if (!($vehiclePanel instanceof VehiclePanel)) {
                continue;
            }

            $parts[] = $this->part($vehiclePanel, $entityStore, $staffSeals, $vehicle, $lazy);
        }

        return $parts;
    }

    /**
     * Asks one plugin through a parameter typed with the plugin type: natively an `instanceof` does not narrow an
     * `object` local (AIC #61), as `SoldVehicles::pluginSale()` says.
     *
     * @param VehiclePanel $vehiclePanel A panel plugin.
     * @param EntityStore  $entityStore  The entity store it reads through.
     * @param StaffSeals   $staffSeals   Seals its version.
     * @param Vehicle      $vehicle      The page's vehicle.
     * @param bool         $lazy         Whether to give its skeleton.
     *
     * @throws RuntimeException When its version cannot be read.
     * @throws LogicException   When its key, anchor or props do not fit.
     *
     * @return KeyedComponent Its part.
     */
    private function part(
        VehiclePanel $vehiclePanel,
        EntityStore $entityStore,
        StaffSeals $staffSeals,
        Vehicle $vehicle,
        bool $lazy,
    ): KeyedComponent {
        return $vehiclePanel->part($entityStore, $staffSeals, $vehicle, $lazy);
    }

    /**
     * @param InputValues $inputValues A request to a vehicle's route, as values.
     *
     * @return string Its `vin` when it is written in the VIN alphabet; empty otherwise.
     */
    private function routeVin(InputValues $inputValues): string
    {
        $vin = $inputValues->route('vin');

        return preg_match('/^[A-HJ-NPR-Z0-9]{17}$/', $vin) === 1
            ? $vin
            : '';
    }
}

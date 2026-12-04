<?php

declare(strict_types=1);

namespace App\Downloads\Service;

use AIC\Http\Domain\InputValues;
use AIC\Session\Contracts\Session;
use App\Inventory\Entity\Vehicle;
use App\Inventory\Repository\VehicleRecordRepository;
use App\Inventory\Service\VehicleRecords;
use App\Photos\Service\PhotoBundles;
use App\Staff\Service\StaffPages;
use App\Staff\Service\StaffPanels;
use App\Staff\Service\StaffSession;
use LogicException;
use RuntimeException;

/**
 * The photo bundle's download (#36): the route's VIN read through inventory's `VehicleRecords`, which checks it as a
 * VIN before any query, the signed-in member checked, and photos' `PhotoBundles` asked for the vehicle's ZIP, whose key
 * the controller sends from AIC's private files. Any member of staff may have it, whatever their role: it holds the
 * photos the vehicle's page shows them.
 */
final readonly class PhotoBundleDownloads
{
    /**
     * The route's vehicle and its id.
     */
    private VehicleRecords $vehicleRecords;

    /**
     * @param VehicleRecordRepository $vehicleRecordRepository Reads a vehicle by its VIN, for inventory's records.
     * @param PhotoBundles            $photoBundles            The vehicles' photo bundles.
     * @param StaffSession            $staffSession            Who is signed in.
     */
    public function __construct(
        VehicleRecordRepository $vehicleRecordRepository,
        private PhotoBundles $photoBundles,
        private StaffSession $staffSession = new StaffSession(),
    ) {
        $this->vehicleRecords = new VehicleRecords($vehicleRecordRepository, new StaffPanels(new StaffPages(), 'vehicle'));
    }

    /**
     * @param Session     $session     The request's session, which says who is signed in.
     * @param InputValues $inputValues A request for a vehicle's ZIP, routed with its VIN, as values.
     *
     * @throws LogicException   When an entity type or the bundle's key is malformed.
     * @throws RuntimeException When the vehicle cannot be read, or the stored status or the member's kept role is not
     *                          one.
     *
     * @return string The key of the vehicle's bundle in AIC's private files; empty when no member is signed in, the
     *                route names no vehicle, or its bundle is not written, which the controller answers 404.
     */
    public function key(Session $session, InputValues $inputValues): string
    {
        $vehicle = $this->staffSession->member($session) === null
            ? null
            : $this->vehicleRecords->find($inputValues);

        if (!$vehicle instanceof Vehicle) {
            return '';
        }

        $vehicleId = $this->vehicleRecords->vehicleId($inputValues);

        return $this->photoBundles->exists($vehicleId)
            ? $this->photoBundles->key($vehicleId)
            : '';
    }
}

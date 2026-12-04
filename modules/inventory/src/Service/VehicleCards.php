<?php

declare(strict_types=1);

namespace App\Inventory\Service;

use AIC\Component\Domain\GuardFields;
use AIC\Http\Domain\InputValues;
use AIC\Session\Contracts\Session;
use App\Finance\Service\DealershipRates;
use App\Inventory\Entity\Vehicle;
use App\Photos\Service\PhotoGalleries;
use App\Staff\Entity\PageOutcome;
use App\Staff\Service\StaffNotices;
use LogicException;
use RuntimeException;

/**
 * A vehicle's page: the notice its last save left, then its card with its status, what it is, its mileage, list
 * price and day on the lot (never its cost), and buttons to edit it, delete it or go back to the list; then finance's
 * payment calculator at its list price and the dealership's APR (#26); then its photos (#16), with the reason when an
 * upload was refused; then its sale, when one is recorded, or, for a vehicle not sold, a button to record one; then the
 * panels the `VehiclePanel` plugins give (#31). A Tessera visit (a link, a prefetch, Back and Forward, a redirect
 * followed) gets each panel as a skeleton that Tessera loads from the panel's own route, so the page reads none of
 * their data; any other request, a plain one with JavaScript off or a submit answered in place, gets them inline.
 * The page itself answers `private, no-cache` (AIC #254, #43), which its controller makes it when it answers 200, so
 * Tessera paints a click from the answer a hover on the
 * list's VIN link prefetched: it shows no cost, and what changes on it, the panels, arrives from their own routes,
 * which stay `no-store`. A refused upload's 422 and the 404 stay `no-store`.
 */
final readonly class VehicleCards
{
    /**
     * @param VehicleRecords  $vehicleRecords  The route's vehicle, the 404 page and the vehicle pages' frame.
     * @param SoldVehicles    $soldVehicles    The vehicle's sale, and where to record one.
     * @param PhotoGalleries  $photoGalleries  The vehicle's photos.
     * @param DealershipRates $dealershipRates The payment calculator at the dealership's default APR.
     * @param VehicleStatuses $vehicleStatuses The vehicle's card, headed by its status's badge.
     * @param StaffNotices    $staffNotices    The last save's notice.
     */
    public function __construct(
        private VehicleRecords $vehicleRecords,
        private SoldVehicles $soldVehicles,
        private PhotoGalleries $photoGalleries,
        private DealershipRates $dealershipRates,
        private VehicleStatuses $vehicleStatuses = new VehicleStatuses(),
        private StaffNotices $staffNotices = new StaffNotices(),
    ) {
    }

    /**
     * @param InputValues $inputValues A request for a vehicle's page, or a post to one of its routes, as values.
     * @param Session     $session     Its session: the last save's notice, and who is signed in.
     * @param GuardFields $guardFields The visitor's CSRF token and the honeypot, for the photos' forms.
     * @param bool        $lazy        Whether the request is a Tessera visit, so each plugin's panel is its skeleton.
     * @param string      $refusal     Why a photo upload was refused, shown in the gallery; empty for none.
     * @param int         $status      200, or 422 after a refused upload.
     *
     * @throws LogicException   When a key does not fit the theme.
     * @throws RuntimeException When the vehicle, its photos or its sale cannot be read, or its stored status or the
     *                          member's role is not one.
     *
     * @return PageOutcome The vehicle's page, or 404.
     */
    public function page(
        InputValues $inputValues,
        Session $session,
        GuardFields $guardFields,
        bool $lazy,
        string $refusal = '',
        int $status = 200,
    ): PageOutcome {
        // The notice is taken first, so a save whose vehicle went before its 303 landed leaves nothing behind.
        $body = $this->staffNotices->take($session, 'vehicle-notice');
        $vehicle = $this->vehicleRecords->find($inputValues);

        if (!$vehicle instanceof Vehicle) {
            return $this->vehicleRecords->missing();
        }

        $vehicleSale = $this->soldVehicles->sale($vehicle->vin);
        $body['card'] = $this->vehicleStatuses->card($vehicle, $this->soldVehicles->recordPath($vehicle, $vehicleSale));
        $body['finance'] = $this->dealershipRates->calculator($vehicle->price->list);
        $vehicleId = $this->vehicleRecords->vehicleId($inputValues);
        $body['photos'] = $this->photoGalleries->gallery($session, $guardFields, $vehicleId, $vehicle->path(), $vehicle->title(), $refusal);
        $body = [...$body, ...$this->soldVehicles->tables($vehicleSale)];
        $description = 'What the lot keeps on this vehicle.';
        $parts = $this->vehicleRecords->parts($vehicle, $lazy);

        return $this->vehicleRecords->panels()->page($vehicle->title(), 'Vehicle record', $description, $body, $status, $parts);
    }
}

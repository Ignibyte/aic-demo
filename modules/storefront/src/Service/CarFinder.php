<?php

declare(strict_types=1);

namespace App\Storefront\Service;

use AIC\Database\Contracts\QueryException;
use AIC\Http\Domain\InputValues;
use AIC\Routing\Domain\RouteNotFoundException;
use App\Brochures\Service\Brochures;
use App\Inventory\Entity\ListedVehicle;
use App\Inventory\Repository\ListedVehicleRepository;
use App\Photos\Entity\VehiclePhoto;
use App\Photos\Service\VehiclePhotos;
use App\Theme\Components\BrochureLinks\BrochureLinks;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use UnexpectedValueException;

use function preg_match;

/**
 * What a public request names by its route: the car for sale its `slug` names, that car's photo at its `position` and
 * the path its file is served from, and its brochure (#44), with its key, the name `{slug}-brochure.html` it downloads
 * as, and the two links its page shows once it is kept.
 * A car is found by the year and key its slug holds, and only when its own slug is the one asked for, so a slug with
 * the right key and another make answers nothing. It also reads the photos of the cars a list shows, at once (#25).
 */
final readonly class CarFinder
{
    /**
     * @param ListedVehicleRepository $listedVehicleRepository The vehicles for sale.
     * @param VehiclePhotos           $vehiclePhotos           Their photos.
     * @param Brochures               $brochures               Their kept brochures (#44).
     * @param CarSlugs                $carSlugs                Writes and reads slugs.
     */
    public function __construct(
        private ListedVehicleRepository $listedVehicleRepository,
        private VehiclePhotos $vehiclePhotos,
        private Brochures $brochures,
        private CarSlugs $carSlugs = new CarSlugs(),
    ) {
    }

    /**
     * @param string $slug The slug a route named.
     *
     * @throws QueryException           When the vehicles cannot be read.
     * @throws InvalidArgumentException When their entity type is malformed.
     * @throws UnexpectedValueException When a stored status is no status.
     *
     * @return ListedVehicle|null The car for sale with that exact slug; null when none has it, or it is sold or held.
     */
    public function car(string $slug): ?ListedVehicle
    {
        if (!$this->carSlugs->holds($slug)) {
            return null;
        }

        $listedVehicle = $this->listedVehicleRepository->find($this->carSlugs->year($slug), $this->carSlugs->key($slug));

        return $listedVehicle instanceof ListedVehicle && $this->carSlugs->slug($listedVehicle) === $slug
            ? $listedVehicle
            : null;
    }

    /**
     * The photos of the cars a list shows, in one read (#25): the profiler showed `/cars` and the feed reading them once
     * a car.
     *
     * @param list<ListedVehicle> $listedVehicles Cars for sale.
     *
     * @throws LogicException   When the photos' entity type is malformed.
     * @throws RuntimeException When the photos cannot be read.
     *
     * @return array<int, list<VehiclePhoto>> Each car's photos by its id, the first added first; a car with none has
     *                                        no entry.
     */
    public function photosOf(array $listedVehicles): array
    {
        $vehicleIds = [];

        foreach ($listedVehicles as $listedVehicle) {
            $vehicleIds[] = $listedVehicle->id;
        }

        return $this->vehiclePhotos->photosOf($vehicleIds);
    }

    /**
     * @param InputValues $inputValues A request's values, routed with a `slug` and a `position`.
     *
     * @throws LogicException   When an entity type is malformed.
     * @throws RuntimeException When the vehicles or their photos cannot be read, or there is no car for sale or no photo
     *                          there (`RouteNotFoundException`, which AIC answers 404).
     *
     * @return VehiclePhoto The car's photo at that position, from 1.
     */
    public function photo(InputValues $inputValues): VehiclePhoto
    {
        $listedVehicle = $this->car($inputValues->route('slug'));
        $position = $inputValues->route('position');
        $vehiclePhoto = $listedVehicle instanceof ListedVehicle && preg_match('/^[1-9][0-9]{0,2}$/', $position) === 1
            ? $this->vehiclePhotos->photo($listedVehicle->id, (int) $position)
            : null;

        if (!$vehiclePhoto instanceof VehiclePhoto) {
            throw new RouteNotFoundException($inputValues->path);
        }

        return $vehiclePhoto;
    }

    /**
     * @param VehiclePhoto $vehiclePhoto A car's photo.
     *
     * @return string The path its file is served from, inline with its media type; empty when the file is gone.
     */
    public function photoPath(VehiclePhoto $vehiclePhoto): string
    {
        return $this->vehiclePhotos->path($vehiclePhoto);
    }

    /**
     * @param ListedVehicle $listedVehicle A car for sale.
     *
     * @throws InvalidArgumentException When the brochure's key is not a storage key.
     *
     * @return BrochureLinks|null The links its page shows to its brochure, `{car path}/brochure` and its `/download`;
     *                            null while none is kept.
     */
    public function brochureLinks(ListedVehicle $listedVehicle): ?BrochureLinks
    {
        if (!$this->brochures->exists($listedVehicle->id)) {
            return null;
        }

        $path = $this->carSlugs->path($listedVehicle) . '/brochure';

        return new BrochureLinks('car-brochure', $path, $path . '/download');
    }

    /**
     * @param InputValues $inputValues A request's values, routed with a `slug`.
     *
     * @throws LogicException   When an entity type is malformed.
     * @throws RuntimeException When the vehicles cannot be read, or there is no car for sale or no brochure written
     *                          (`RouteNotFoundException`, which AIC answers 404).
     *
     * @return string The key of the car's kept brochure in AIC's private files, sent as `Brochures::HTML`.
     */
    public function brochure(InputValues $inputValues): string
    {
        $listedVehicle = $this->car($inputValues->route('slug'));
        $vehicleId = $listedVehicle instanceof ListedVehicle
            ? $listedVehicle->id
            : 0;

        if (!$this->brochures->exists($vehicleId)) {
            throw new RouteNotFoundException($inputValues->path);
        }

        return $this->brochures->key($vehicleId);
    }

    /**
     * @param InputValues $inputValues A request's values, routed with a `slug` that `brochure()` found a car for.
     *
     * @return string The name its brochure downloads as, `{slug}-brochure.html`: the route's slug, which `car()` found
     *                equal to the car's own.
     */
    public function brochureName(InputValues $inputValues): string
    {
        return $inputValues->route('slug') . '-brochure.html';
    }
}

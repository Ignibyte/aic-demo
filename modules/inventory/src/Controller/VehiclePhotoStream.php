<?php

declare(strict_types=1);

namespace App\Inventory\Controller;

use AIC\Controller\Contracts\Stream;
use AIC\Controller\Contracts\StreamResponse;
use AIC\Controller\Domain\FileDownload;
use AIC\Http\Application\RequestInputs;
use AIC\Routing\Domain\RouteNotFoundException;
use App\Inventory\Service\VehicleRecords;
use App\Photos\Entity\VehiclePhoto;
use App\Photos\Service\VehiclePhotos;
use LogicException;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;

use function preg_match;

/**
 * GET /app/inventory/{vin}/photos/{position}: the vehicle's photo at that position, from 1, sent inline with its media
 * type; AIC answers its ETag, conditions and byte range (206, 304, 412, 416). 404 for no vehicle or no photo there.
 */
final readonly class VehiclePhotoStream implements Stream
{
    /**
     * @param RequestInputs  $requestInputs  Reads the request's values.
     * @param VehicleRecords $vehicleRecords The route's vehicle's id.
     * @param VehiclePhotos  $vehiclePhotos  The photo at the route's position, and its file in AIC's public files.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private VehicleRecords $vehicleRecords,
        private VehiclePhotos $vehiclePhotos,
    ) {
    }

    /**
     * The route's position is a whole number from 1 to 999, or no photo is looked for.
     *
     * @param ServerRequestInterface $serverRequest The request, from a signed-in member of staff, with its range and
     *                                              conditions.
     *
     * @throws LogicException   When an entity type is malformed.
     * @throws RuntimeException When the vehicle or its photos cannot be read, or there is no such photo or its file is
     *                          gone (`RouteNotFoundException`, which AIC answers 404).
     *
     * @return StreamResponse The photo, inline.
     */
    #[Override]
    public function stream(ServerRequestInterface $serverRequest): StreamResponse
    {
        $inputValues = $this->requestInputs->read($serverRequest);
        $vehicleId = $this->vehicleRecords->vehicleId($inputValues);
        $position = $inputValues->route('position');
        $vehiclePhoto = $vehicleId > 0 && preg_match('/^[1-9][0-9]{0,2}$/', $position) === 1
            ? $this->vehiclePhotos->photo($vehicleId, (int) $position)
            : null;
        $path = $vehiclePhoto instanceof VehiclePhoto
            ? $this->vehiclePhotos->path($vehiclePhoto)
            : '';

        if (!$vehiclePhoto instanceof VehiclePhoto || $path === '') {
            throw new RouteNotFoundException($inputValues->path);
        }

        return new FileDownload($path, $vehiclePhoto->mediaType, '', $serverRequest);
    }
}

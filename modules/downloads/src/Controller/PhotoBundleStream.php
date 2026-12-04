<?php

declare(strict_types=1);

namespace App\Downloads\Controller;

use AIC\Controller\Contracts\Stream;
use AIC\Controller\Contracts\StreamResponse;
use AIC\Http\Application\RequestInputs;
use AIC\Routing\Domain\RouteNotFoundException;
use AIC\Session\Application\RequestSession;
use AIC\Storage\Application\PrivateFiles;
use App\Downloads\Service\PhotoBundleDownloads;
use App\Photos\Service\PhotoBundles;
use LogicException;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;

/**
 * GET /app/inventory/{vin}/photos.zip (#36): the vehicle's photos as one ZIP, for a signed-in member of staff, saved as
 * `{VIN}-photos.zip` from AIC's private files once the `photo-bundle` job has written it; AIC answers its ETag,
 * conditions, `If-Range` and byte range (206, 304, 412, 416). No vehicle, no bundle or no member answers 404.
 */
final readonly class PhotoBundleStream implements Stream
{
    /**
     * @param RequestInputs        $requestInputs        Reads the request's values.
     * @param RequestSession       $requestSession       Reads the visitor's session.
     * @param PrivateFiles         $privateFiles         AIC's private files, where the bundles are kept.
     * @param PhotoBundleDownloads $photoBundleDownloads The bundle's key, for a signed-in member.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private RequestSession $requestSession,
        private PrivateFiles $privateFiles,
        private PhotoBundleDownloads $photoBundleDownloads,
    ) {
    }

    /**
     * The download is named by the route's VIN, which is the stored one: the vehicle was found by it.
     *
     * @param ServerRequestInterface $serverRequest The request, from a signed-in member of staff, routed with the VIN,
     *                                              with its range and conditions.
     *
     * @throws LogicException   When the request carries no session, or an entity type or the bundle's key is malformed.
     * @throws RuntimeException When the vehicle cannot be read, or there is no member, no such vehicle or no bundle to
     *                          send (`RouteNotFoundException`, which AIC answers 404).
     *
     * @return StreamResponse The ZIP.
     */
    #[Override]
    public function stream(ServerRequestInterface $serverRequest): StreamResponse
    {
        $inputValues = $this->requestInputs->read($serverRequest);
        $key = $this->photoBundleDownloads->key($this->requestSession->read($serverRequest), $inputValues);

        if ($key === '') {
            throw new RouteNotFoundException($inputValues->path);
        }

        return $this->privateFiles->download($key, PhotoBundles::ZIP, $inputValues->route('vin') . '-photos.zip', $serverRequest);
    }
}

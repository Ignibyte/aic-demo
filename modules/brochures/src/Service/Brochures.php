<?php

declare(strict_types=1);

namespace App\Brochures\Service;

use AIC\Database\Contracts\QueryException;
use AIC\Queue\Application\PostgresQueue;
use AIC\Storage\Application\PrivateFiles;
use InvalidArgumentException;
use JsonException;
use LogicException;

/**
 * Each car for sale's one-page brochure (#44), kept in AIC's private files at `brochures/{vehicle id}.html`: queued
 * as storefront's `car-brochure` job whenever inventory changes the vehicle, written there by that job through AIC's
 * `PageFiles`, and served by the controller that asks for it through AIC's `PrivateFiles::download()`, which answers
 * its ETag, conditions and byte ranges, as `HTML` from `key()` once `exists()` says it is written. AIC builds
 * `PageFiles` for the console alone, and this class is built for web pages too, so the job puts the page at `key()`
 * itself.
 *
 * @api
 */
final readonly class Brochures
{
    /**
     * The job that writes a brochure.
     */
    public const string JOB = 'car-brochure';

    /**
     * The brochure's media type: the page as the site would answer it, which its download is sent as.
     */
    public const string HTML = 'text/html; charset=utf-8';

    /**
     * @param PostgresQueue $postgresQueue Queues the job that writes a brochure.
     * @param PrivateFiles  $privateFiles  AIC's private files, where the brochures are kept.
     */
    public function __construct(
        private PostgresQueue $postgresQueue,
        private PrivateFiles $privateFiles,
    ) {
    }

    /**
     * @param int $vehicleId The id of a vehicle that changed; 0, for a vehicle gone before its id was read, queues
     *                       nothing.
     *
     * @throws QueryException When the job cannot be stored.
     * @throws LogicException When its payload cannot be encoded, which a vehicle's id always can.
     */
    public function queue(int $vehicleId): void
    {
        if ($vehicleId < 1) {
            return;
        }

        try {
            $this->postgresQueue->dispatch(self::JOB, ['vehicle' => (string) $vehicleId], 0);
        } catch (JsonException $jsonException) {
            throw new LogicException('The car-brochure job of vehicle ' . $vehicleId . ' cannot be encoded.', 0, $jsonException);
        }
    }

    /**
     * @param int $vehicleId A vehicle's id.
     *
     * @return string Its brochure's key in the private files.
     */
    public function key(int $vehicleId): string
    {
        return 'brochures/' . $vehicleId . '.html';
    }

    /**
     * @param int $vehicleId A vehicle's id; 0 for none.
     *
     * @throws InvalidArgumentException When the key is not a storage key.
     *
     * @return bool Whether its brochure is written.
     */
    public function exists(int $vehicleId): bool
    {
        return $vehicleId > 0 && $this->privateFiles->exists($this->key($vehicleId));
    }

    /**
     * @param int $vehicleId The id of a vehicle that is not for sale.
     *
     * @throws InvalidArgumentException When the key is not a storage key.
     */
    public function forget(int $vehicleId): void
    {
        $this->privateFiles->delete($this->key($vehicleId));
    }
}

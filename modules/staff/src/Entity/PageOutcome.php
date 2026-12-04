<?php

declare(strict_types=1);

namespace App\Staff\Entity;

use AIC\Component\Contracts\Regions;
use InvalidArgumentException;

/**
 * What a page's flow came to, as a value (AIC #387): the regions to show with their status and title, or a path to go
 * to (303). A Service or Form answers it; the controller turns it into its response, a `PageDocument` or a
 * `PageRedirect`, so neither sees the request nor builds a response.
 */
final readonly class PageOutcome
{
    /**
     * @param int              $status  The page's status: 200, 400, 403, 404, 409 or 422; 303 when it goes elsewhere.
     * @param non-empty-string $title   The page's own title, written before the app's name.
     * @param string           $path    Where to go instead (303); empty when the page shows.
     * @param Regions          $regions What the page shows; none when it goes elsewhere.
     *
     * @throws InvalidArgumentException When a 303 names no path, or another status names one; `Regions` throws it too
     *                                  when a name repeats.
     */
    public function __construct(
        public int $status,
        public string $title,
        public string $path = '',
        public Regions $regions = new Regions([]),
    ) {
        if (($path === '') === ($status === 303)) {
            throw new InvalidArgumentException('A page outcome names a path exactly when it is a 303.');
        }
    }
}

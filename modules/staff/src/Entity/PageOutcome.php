<?php

declare(strict_types=1);

namespace App\Staff\Entity;

use AIC\Component\Contracts\Regions;
use InvalidArgumentException;
use LogicException;

/**
 * What a page's flow came to, as a value (AIC #387): a path to go to (303), or the regions to show with their status
 * and title. A Service or Form answers it; the controller turns it into its response, a `PageRedirect` or a
 * `PageDocument`, so neither sees the request nor builds a response. A 303 carries no title, since nothing shows one.
 * Made by `bin/aic make:value` (AIC #389), then filled in.
 */
final readonly class PageOutcome
{
    /**
     * @param int     $status  The page's status: 200, 400, 403, 404, 409 or 422; 303 when it goes elsewhere.
     * @param string  $path    Where to go instead (303); empty when the page shows.
     * @param string  $title   The page's own title, written before the app's name; empty for a 303.
     * @param Regions $regions What the page shows; none when it goes elsewhere.
     *
     * @throws InvalidArgumentException When a 303 names no path or a title, or another status names a path or no title;
     *                                  `Regions` throws it too when a name repeats.
     */
    public function __construct(
        public int $status,
        public string $path = '',
        public string $title = '',
        public Regions $regions = new Regions([]),
    ) {
        if (($path === '') === ($status === 303)) {
            throw new InvalidArgumentException('A page outcome names a path exactly when it is a 303.');
        }

        if (($title === '') !== ($status === 303)) {
            throw new InvalidArgumentException('A page outcome names a title exactly when it is not a 303.');
        }
    }

    /**
     * @throws LogicException When it is a 303, which shows no page and so has no title.
     *
     * @return non-empty-string The shown page's own title.
     */
    public function pageTitle(): string
    {
        if ($this->title === '') {
            throw new LogicException('A 303 page outcome shows no page and has no title.');
        }

        return $this->title;
    }
}

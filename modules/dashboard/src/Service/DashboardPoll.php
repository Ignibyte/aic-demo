<?php

declare(strict_types=1);

namespace App\Dashboard\Service;

use AIC\Component\Domain\KeyedComponent;
use AIC\Component\Domain\SourcedComponent;
use AIC\Database\Contracts\QueryException;
use AIC\Tessera\Domain\TesseraRequest;
use App\Staff\Entity\PageOutcome;
use App\Staff\Entity\StaffMember;
use App\Staff\Form\StaffSeals;
use App\Staff\Service\StaffDealership;
use App\Staff\Service\StaffPages;
use App\Staff\Service\StaffPanels;
use InvalidArgumentException;
use LogicException;

/**
 * The dashboard's live part as Tessera polls it (#14, AIC #193): the part leads the panel grid, its version sealed in
 * its props, and a refresh of it alone whose props carry the version it has now answers 204 before anything is built.
 * Tessera sends the part's anchor after its props (protocol 2, AIC #194), so its props are read by `@dashboard-live`
 * wherever the page places it (#15); no code here spells a path. It answers a status, and the page or the refusal as
 * a `PageOutcome`; `DashboardPage` builds the response.
 */
final readonly class DashboardPoll
{
    /**
     * The status that asks for the page to be built.
     */
    public const int BUILD = 200;

    /**
     * The status of a refresh of the live part alone whose figures have not changed.
     */
    public const int UNCHANGED = 204;

    /**
     * The status of a request that sent altered props for the live part.
     */
    public const int REFUSED = 400;

    /**
     * @param StaffPages      $staffPages      The staff pages' regions, for the dashboard and its refusal.
     * @param DashboardLive   $dashboardLive   The live part's source.
     * @param DashboardCharts $dashboardCharts The chart panels.
     * @param StaffDealership $staffDealership The dealership's name, for the role line.
     * @param StaffSeals      $staffSeals      Opens a refresh's props and seals the part's.
     */
    public function __construct(
        private StaffPages $staffPages,
        private DashboardLive $dashboardLive,
        private DashboardCharts $dashboardCharts,
        private StaffDealership $staffDealership,
        private StaffSeals $staffSeals,
    ) {
    }

    /**
     * Asked before the page builds anything, so the props are verified where a refusal can still answer 400: any
     * request that sends a token for the live part has it opened, whatever else it names, and only a refresh of the
     * part alone may answer 204.
     *
     * @param TesseraRequest $tesseraRequest What the dashboard's request sent Tessera's way.
     * @param string         $version        What the live part's figures are now (`DashboardLive::version()`).
     *
     * @return int `UNCHANGED` for a refresh of the live part alone whose props carry that version; `REFUSED` when a
     *             request sends altered props for the part; `BUILD` when the page is to be built.
     */
    public function answer(TesseraRequest $tesseraRequest, string $version): int
    {
        if (!$this->staffSeals->propsHold($tesseraRequest, DashboardLive::ANCHOR)) {
            return self::REFUSED;
        }

        return $this->staffSeals->unchanged($tesseraRequest, DashboardLive::ANCHOR, $version)
            ? self::UNCHANGED
            : self::BUILD;
    }

    /**
     * @throws InvalidArgumentException When the page does not fit the theme.
     *
     * @return PageOutcome The page for a request whose props for the live part were altered, 400.
     */
    public function refused(): PageOutcome
    {
        return (new StaffPanels($this->staffPages, 'dashboard'))->warning(
            'Dashboard',
            'The dashboard could not be refreshed. Reload the page.',
            'dashboard-refused',
            'Reload the dashboard',
            '/app',
            400,
        );
    }

    /**
     * @param StaffMember $staffMember Who is signed in.
     * @param string      $version     What the live part's figures are now.
     *
     * @throws LogicException When the props cannot be sealed, or a key, an anchor or the title breaks the grammar.
     * @throws QueryException When the dealership's name cannot be read.
     *
     * @return PageOutcome The dashboard: the greeting and the role line, the live part, then the charts.
     */
    public function page(StaffMember $staffMember, string $version): PageOutcome
    {
        return $this->staffPages->page(
            'Welcome, ' . $staffMember->name,
            [$this->part($version), ...$this->dashboardCharts->parts()],
            200,
            $staffMember->role->label() . ' at ' . $this->staffDealership->name(),
            'Dashboard',
        );
    }

    /**
     * @param string $version What the live part's figures are now.
     *
     * @throws LogicException When the props cannot be sealed, or the key, the anchor or the token breaks the grammar.
     *
     * @return KeyedComponent The live part under its key and anchor, its version sealed in its props, built from its
     *                        source when it is rendered.
     */
    private function part(string $version): KeyedComponent
    {
        $props = $this->staffSeals->version($version);

        return new KeyedComponent(DashboardLive::KEY, new SourcedComponent($this->dashboardLive), $props, DashboardLive::ANCHOR);
    }
}

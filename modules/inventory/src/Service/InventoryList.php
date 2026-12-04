<?php

declare(strict_types=1);

namespace App\Inventory\Service;

use AIC\Component\Domain\GuardFields;
use AIC\Component\Domain\KeyedComponent;
use AIC\Component\Domain\SourcedComponent;
use AIC\Database\Contracts\QueryException;
use AIC\Http\Domain\InputValues;
use AIC\Session\Contracts\Session;
use App\Inventory\Form\VehicleRowForm;
use App\Inventory\Repository\VehicleRepository;
use App\Staff\Service\StaffNotices;
use App\Theme\Components\Panel\Panel;
use LogicException;

/**
 * The inventory list's panel: the notice a delete or a bulk edit left, a link to add a vehicle, the filter bar and the
 * results of the page asked for, anchored `inventory-results` for the controls that refresh them. The results come from
 * their source, `InventoryResults`, which reads the vehicles only when the results are rendered (#14), so a refresh of
 * them alone reads the makes the query is checked against and their own vehicles, and nothing more. A row's own answer
 * (#28) and a bulk edit's (#29) build the panel under the same key, title and results' key, holding their rows alone.
 * The results' action bar posts the visitor's form token, which the controller issues.
 */
final readonly class InventoryList
{
    /**
     * The panel's key on the page, and its id.
     */
    public const string KEY = 'vehicles';

    /**
     * The panel's title.
     */
    public const string TITLE = 'Vehicles on the lot';

    /**
     * The panel's line under its title.
     */
    public const string LINE = 'Search, filter, sort and page the stock';

    /**
     * The results' key in the panel.
     */
    public const string RESULTS = 'table';

    /**
     * @param VehicleRepository $vehicleRepository The vehicles.
     * @param VehicleRowForm    $vehicleRowForm    Each vehicle's row.
     * @param InventoryQueries  $inventoryQueries  Reads what the list is asked for.
     * @param InventoryFilters  $inventoryFilters  The filter bar.
     * @param InventoryTable    $inventoryTable    The table and the pages.
     * @param StaffNotices      $staffNotices      The last delete's or bulk edit's notice.
     */
    public function __construct(
        private VehicleRepository $vehicleRepository,
        private VehicleRowForm $vehicleRowForm,
        private InventoryQueries $inventoryQueries = new InventoryQueries(),
        private InventoryFilters $inventoryFilters = new InventoryFilters(),
        private InventoryTable $inventoryTable = new InventoryTable(),
        private StaffNotices $staffNotices = new StaffNotices(),
    ) {
    }

    /**
     * @param InputValues $inputValues The list's request, with its query parameters, as values.
     * @param Session     $session     Its session, which keeps the last delete's or bulk edit's notice.
     * @param GuardFields $guardFields The visitor's CSRF token and the honeypot, which the action bar posts (#29).
     *
     * @throws QueryException When the makes cannot be read.
     * @throws LogicException When a key is malformed.
     *
     * @return Panel The list, in a wide panel.
     */
    public function panel(InputValues $inputValues, Session $session, GuardFields $guardFields): Panel
    {
        $makes = $this->vehicleRepository->makes();
        $inventoryQuery = $this->inventoryQueries->read($inputValues, $makes);
        $body = [];

        foreach ($this->staffNotices->take($session, 'inventory-notice') as $key => $notice) {
            $body[] = new KeyedComponent($key, $notice);
        }

        $body[] = new KeyedComponent('add', $this->inventoryFilters->addLink());
        $body[] = new KeyedComponent('filters', $this->inventoryFilters->filterBar($inventoryQuery, $makes));
        $inventoryResults = new InventoryResults(
            $this->vehicleRepository,
            $this->inventoryTable,
            $inventoryQuery,
            $this->vehicleRowForm,
            $guardFields,
        );
        $body[] = new KeyedComponent(self::RESULTS, new SourcedComponent($inventoryResults), '', InventoryTable::ANCHOR);

        return new Panel(self::KEY, self::TITLE, self::LINE, true, $body);
    }
}

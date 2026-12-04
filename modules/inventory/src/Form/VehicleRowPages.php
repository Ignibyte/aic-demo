<?php

declare(strict_types=1);

namespace App\Inventory\Form;

use AIC\Component\Domain\GuardFields;
use AIC\Component\Domain\KeyedComponent;
use App\Inventory\Service\InventoryList;
use App\Inventory\Service\InventoryTable;
use App\Staff\Entity\PageOutcome;
use App\Staff\Service\StaffPages;
use App\Theme\Components\Panel\Panel;
use App\Theme\Components\TableResults\TableResults;
use LogicException;

/**
 * The page a vehicle's row answers with (#28): the inventory page, its list's panel holding that row alone under the
 * keys the list gives it, so the row sits at the path it has in the list. A Tessera request from the row finds its
 * target there and AIC answers with the row's fragment alone; a plain request gets the page whole. The page holds the
 * list's action bar and totals line too (#29), so the row's box names a form on its page.
 */
final readonly class VehicleRowPages
{
    /**
     * @param StaffPages     $staffPages     The staff pages' regions.
     * @param InventoryTable $inventoryTable The list's results, of one row.
     */
    public function __construct(
        private StaffPages $staffPages = new StaffPages(),
        private InventoryTable $inventoryTable = new InventoryTable(),
    ) {
    }

    /**
     * @param GuardFields    $guardFields    The visitor's form token and the honeypot, which the action bar posts (#29).
     * @param KeyedComponent $keyedComponent The vehicle's row, shown or as a form.
     * @param int            $status         200, or 422 for a refused save.
     *
     * @throws LogicException When a key does not fit, or a region does not fit the theme.
     *
     * @return PageOutcome The inventory page, its list's panel holding that row alone where the list puts it, with the
     *                     action bar its box posts with and the totals line (#29).
     */
    public function page(GuardFields $guardFields, KeyedComponent $keyedComponent, int $status): PageOutcome
    {
        $bulkBar = $this->inventoryTable->bar($guardFields);
        $tableTotals = $this->inventoryTable->totals(1, 1, 1, [], '', false, [$keyedComponent->key()]);
        $touched = $this->inventoryTable->touched([$keyedComponent], $bulkBar, $tableTotals);

        return $this->frame($touched, $status);
    }

    /**
     * @param TableResults $tableResults The list's results, holding the rows answered.
     * @param int          $status       The page's status.
     *
     * @throws LogicException When a key does not fit; or a region does not fit the theme.
     *
     * @return PageOutcome The inventory page, its list's panel holding those results under their key and anchor, where
     *                     the list puts them, for a row's own answer and a bulk edit's (#29).
     */
    public function frame(TableResults $tableResults, int $status): PageOutcome
    {
        $keyedComponent = new KeyedComponent(InventoryList::RESULTS, $tableResults, '', InventoryTable::ANCHOR);
        $panel = new Panel(InventoryList::KEY, InventoryList::TITLE, InventoryList::LINE, true, [$keyedComponent]);

        return $this->staffPages->page('Inventory', [new KeyedComponent(InventoryList::KEY, $panel)], $status);
    }
}

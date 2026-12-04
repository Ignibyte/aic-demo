<?php

declare(strict_types=1);

namespace App\Sales\Service;

use App\Holds\Repository\HoldRepository;
use App\Sales\Form\SaleChecks;
use App\Sales\Form\SaleFields;
use App\Sales\Form\SaleForm;
use App\Sales\Form\SaleSaves;
use App\Sales\Repository\SaleChoiceRepository;
use App\Sales\Repository\SaleRecordRepository;
use App\Staff\Service\StaffPages;
use App\Staff\Service\StaffPanels;

/**
 * The factory the manifest names for the sale form's services, built from the repositories the generated wiring
 * passes, so the generated handler parts make one call apiece rather than each writing out the graph the controllers
 * share (gate:14). `SaleRecordServices` builds the sale page's and the void's.
 */
final readonly class SaleServices
{
    /**
     * @param SaleChoiceRepository $saleChoiceRepository The form's options, the chosen vehicle and the day.
     * @param SaleRecordRepository $saleRecordRepository One sale at a time, changing its vehicle's status through
     *                                                   inventory.
     * @param HoldRepository       $holdRepository       Whether a vehicle is held for another customer, holds'.
     */
    public function __construct(
        private SaleChoiceRepository $saleChoiceRepository,
        private SaleRecordRepository $saleRecordRepository,
        private HoldRepository $holdRepository,
    ) {
    }

    /**
     * @return SaleSaves The form's flows.
     */
    public function saleSaves(): SaleSaves
    {
        $saleChoiceRepository = $this->saleChoiceRepository;
        $saleForm = new SaleForm(new StaffPanels(new StaffPages(), 'sale'), new SaleFields($saleChoiceRepository));
        $saleChecks = new SaleChecks($saleChoiceRepository, $this->holdRepository);

        return new SaleSaves($saleChoiceRepository, $this->saleRecordRepository, $saleChecks, $saleForm);
    }
}

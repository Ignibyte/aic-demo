<?php

declare(strict_types=1);

namespace App\Sales\Form;

use AIC\Component\Domain\GuardFields;
use AIC\Database\Contracts\QueryException;
use AIC\Http\Domain\InputValues;
use AIC\Session\Contracts\Session;
use App\Sales\Entity\Sale;
use App\Sales\Repository\SaleRecordRepository;
use App\Sales\Service\SaleRecords;
use App\Staff\Entity\PageOutcome;
use App\Staff\Form\StaffSeals;
use App\Staff\Service\StaffNotices;
use LogicException;
use Throwable;

/**
 * Voiding a sale: the page that asks first, and the void itself, which removes the sale, puts its vehicle back in
 * stock, leaves a notice for the vehicle's page and goes there (303).
 */
final readonly class SaleVoids
{
    /**
     * @param SaleRecords          $saleRecords          The route's sale and the 404 and 400 pages.
     * @param SaleRecordRepository $saleRecordRepository Voids the sale.
     * @param SaleVoidForm         $saleVoidForm         The void page.
     * @param StaffSeals           $staffSeals           Checks the form's envelope.
     * @param StaffNotices         $staffNotices         Leaves the void's notice for the vehicle's page.
     */
    public function __construct(
        private SaleRecords $saleRecords,
        private SaleRecordRepository $saleRecordRepository,
        private SaleVoidForm $saleVoidForm,
        private StaffSeals $staffSeals,
        private StaffNotices $staffNotices = new StaffNotices(),
    ) {
    }

    /**
     * @param InputValues $inputValues The request's values, with the route's id.
     * @param GuardFields $guardFields The form's token and honeypot.
     *
     * @throws QueryException When the sale cannot be read.
     * @throws LogicException When the envelope cannot be sealed, or a key does not fit the theme.
     *
     * @return PageOutcome The page that asks first, or 404.
     */
    public function confirm(InputValues $inputValues, GuardFields $guardFields): PageOutcome
    {
        $sale = $this->saleRecords->find($inputValues);

        if (!$sale instanceof Sale) {
            return $this->saleRecords->missing();
        }

        return $this->saleVoidForm->page($guardFields, $sale);
    }

    /**
     * @param InputValues $inputValues The posted void form, with the route's id.
     * @param Session     $session     The visitor's session, where the void's notice is kept.
     *
     * @throws Throwable When the sale cannot be read or voided (the transaction rolled back), or a key does not fit
     *                   the theme.
     *
     * @return PageOutcome 303 to the vehicle's page; 400 for an envelope that is not this sale's; or 404, also when the
     *                     sale went meanwhile.
     */
    public function void(InputValues $inputValues, Session $session): PageOutcome
    {
        $sale = $this->saleRecords->find($inputValues);

        if (!$sale instanceof Sale) {
            return $this->saleRecords->missing();
        }

        if (!$this->staffSeals->holds($inputValues, $sale->path())) {
            return $this->saleRecords->refused();
        }

        if (!$this->saleRecordRepository->void($sale)) {
            return $this->saleRecords->missing();
        }

        $this->staffNotices->keep($session, 'Voided the sale; the vehicle is back in stock.');

        return new PageOutcome(303, 'Voided', $sale->vehiclePath());
    }
}

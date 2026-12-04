<?php

declare(strict_types=1);

namespace App\Sales\Form;

use AIC\Component\Domain\GuardFields;
use AIC\Http\Domain\InputValues;
use AIC\Session\Contracts\Session;
use App\Sales\Entity\Sale;
use App\Sales\Entity\SaleDetails;
use App\Sales\Entity\SaleVehicle;
use App\Sales\Repository\SaleChoiceRepository;
use App\Sales\Repository\SaleRecordRepository;
use App\Staff\Entity\PageOutcome;
use App\Staff\Service\StaffNotices;
use Throwable;

use function strtoupper;
use function trim;

/**
 * The sale form's flows: the form, with the vehicle a vehicle's page chose, and a posted sale checked and recorded.
 * A refusal shows the form again as 422 with what was sent; a recorded sale leaves a notice and goes to the sale (303).
 */
final readonly class SaleSaves
{
    /**
     * @param SaleChoiceRepository $saleChoiceRepository Finds the chosen vehicle, and the day.
     * @param SaleRecordRepository $saleRecordRepository Records the sale.
     * @param SaleChecks           $saleChecks           Checks the form.
     * @param SaleForm             $saleForm             The form's page.
     * @param SaleEntries          $saleEntries          Fills the form.
     * @param StaffNotices         $staffNotices         Leaves the sale's notice.
     */
    public function __construct(
        private SaleChoiceRepository $saleChoiceRepository,
        private SaleRecordRepository $saleRecordRepository,
        private SaleChecks $saleChecks,
        private SaleForm $saleForm,
        private SaleEntries $saleEntries = new SaleEntries(),
        private StaffNotices $staffNotices = new StaffNotices(),
    ) {
    }

    /**
     * @param InputValues $inputValues The request's values; `?vehicle=` may name a VIN.
     * @param GuardFields $guardFields The form's token and honeypot.
     *
     * @throws Throwable When the vehicle, the day or the options cannot be read, or a key does not fit the theme.
     *
     * @return PageOutcome The form: the named vehicle and its list price when it is on the lot and not sold, and today.
     */
    public function start(InputValues $inputValues, GuardFields $guardFields): PageOutcome
    {
        $vin = strtoupper(trim($inputValues->query('vehicle')));
        $saleVehicle = $vin === ''
            ? null
            : $this->saleChoiceRepository->vehicle($vin);
        $today = $this->saleChoiceRepository->currentDay();
        $saleEntry = $saleVehicle instanceof SaleVehicle && !$saleVehicle->sold
            ? $this->saleEntries->start($vin, (string) $saleVehicle->listPrice, $today)
            : $this->saleEntries->start('', '', $today);

        return $this->saleForm->page($guardFields, $saleEntry, [], 200);
    }

    /**
     * @param InputValues $inputValues The posted sale.
     * @param GuardFields $guardFields The form's token and honeypot, for the form shown again.
     * @param Session     $session     The visitor's session, where the sale's notice is kept.
     *
     * @throws Throwable When the sale cannot be checked or recorded (the transaction rolled back), or a key does not
     *                   fit the theme.
     *
     * @return PageOutcome 303 to the new sale, or the form again as 422, also when the vehicle was sold or held
     *                     meanwhile: the entry is checked again then, so the form says which.
     */
    public function create(InputValues $inputValues, GuardFields $guardFields, Session $session): PageOutcome
    {
        $saleEntry = $this->saleEntries->posted($inputValues);
        $saleCheck = $this->saleChecks->check($saleEntry, $this->saleChoiceRepository->currentDay());
        $saleDetails = $saleCheck->saleDetails;

        if (!$saleDetails instanceof SaleDetails) {
            return $this->saleForm->page($guardFields, $saleEntry, $saleCheck->errors, 422);
        }

        $id = $this->saleRecordRepository->record($saleDetails);

        if ($id === null) {
            $errors = $this->saleChecks->check($saleEntry, $this->saleChoiceRepository->currentDay())->errors;
            $errors = $errors === []
                ? ['vehicle' => SaleChecks::ALREADY_SOLD]
                : $errors;

            return $this->saleForm->page($guardFields, $saleEntry, $errors, 422);
        }

        $this->staffNotices->keep($session, 'Recorded the sale.');

        return new PageOutcome(303, 'Saved', Sale::PAGES . '/' . $id);
    }
}

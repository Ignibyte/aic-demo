<?php

declare(strict_types=1);

namespace App\Inventory\Form;

use AIC\Component\Domain\Button;
use AIC\Component\Domain\Form;
use AIC\Component\Domain\GuardFields;
use App\Inventory\Entity\Vehicle;
use App\Inventory\Enum\VehicleStatus;
use App\Staff\Entity\PageOutcome;
use App\Staff\Form\StaffSeals;
use App\Staff\Service\StaffPanels;
use App\Theme\Components\ConfirmCard\ConfirmCard;
use App\Theme\Components\DetailCard\ButtonLink;
use App\Theme\Components\DetailCard\ButtonTone;
use LogicException;

/**
 * A vehicle's delete page: the question, with the form that deletes it (its envelope sealing the vehicle's path) and
 * Keep it, back to the vehicle; or, for a sold vehicle, the warning that it stays on the record, and no form.
 */
final readonly class VehicleDeleteForm
{
    /**
     * @param StaffPanels $staffPanels The vehicle pages' frame.
     * @param StaffSeals  $staffSeals  Seals the vehicle's path.
     */
    public function __construct(
        private StaffPanels $staffPanels,
        private StaffSeals $staffSeals,
    ) {
    }

    /**
     * @param GuardFields $guardFields The visitor's CSRF token and the honeypot, which the form posts.
     * @param Vehicle     $vehicle     The vehicle.
     * @param int         $status      200, or 422 after a refused delete.
     *
     * @throws LogicException When the envelope cannot be sealed, or a key does not fit the theme.
     *
     * @return PageOutcome The page.
     */
    public function page(GuardFields $guardFields, Vehicle $vehicle, int $status): PageOutcome
    {
        $title = 'Delete the ' . $vehicle->title();

        if ($vehicle->status === VehicleStatus::Sold) {
            $message = 'This vehicle is sold, so it stays on the record and cannot be deleted.';

            return $this->staffPanels->warning($title, $message, 'vehicle-sold', 'Back to the vehicle', $vehicle->path(), $status);
        }

        $description = 'A deleted vehicle is gone from the lot for good.';

        return $this->staffPanels->page($title, 'Delete a vehicle', $description, [
            'confirm' => $this->confirmCard($guardFields, $vehicle, $title),
        ], $status);
    }

    /**
     * @param GuardFields $guardFields The visitor's CSRF token and the honeypot, which the form posts.
     * @param Vehicle     $vehicle     A vehicle that is not sold.
     * @param string      $title       The question's start, `Delete the …`.
     *
     * @throws LogicException When the envelope cannot be sealed.
     *
     * @return ConfirmCard The question, the form that deletes it, and Keep it, back to its page.
     */
    private function confirmCard(GuardFields $guardFields, Vehicle $vehicle, string $title): ConfirmCard
    {
        $path = $vehicle->path();
        $form = new Form('vehicle-delete-form', $path . '/delete', [
            $this->staffSeals->field($path),
            new Button('Delete', 'submit', 'vehicle-delete-confirm'),
        ], $guardFields);

        return new ConfirmCard(
            $title . '?',
            'VIN ' . $vehicle->vin,
            'This cannot be undone. Delete this vehicle from the lot?',
            $form,
            new ButtonLink('Keep it', $path, 'vehicle-keep', ButtonTone::Ghost),
        );
    }
}

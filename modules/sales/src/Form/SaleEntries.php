<?php

declare(strict_types=1);

namespace App\Sales\Form;

use AIC\Http\Domain\InputValues;

/**
 * Fills the sale form: from a post, each field as sent (a missing one or an array is empty); or at its start, with
 * the vehicle a vehicle's page chose and its list price, and the day.
 */
final readonly class SaleEntries
{
    /**
     * @param InputValues $inputValues A posted sale form, as the controller read it.
     *
     * @return SaleEntry What it sent.
     */
    public function posted(InputValues $inputValues): SaleEntry
    {
        $values = [];

        foreach (SaleEntry::FIELDS as $field) {
            $values[$field] = $inputValues->posted($field);
        }

        return new SaleEntry($values);
    }

    /**
     * @param string $vin   The chosen vehicle's VIN; empty for none.
     * @param string $price Its list price; empty for none.
     * @param string $today The day, `YYYY-MM-DD`.
     *
     * @return SaleEntry The form's start: the vehicle and its price when one was chosen, and the day.
     */
    public function start(string $vin, string $price, string $today): SaleEntry
    {
        return new SaleEntry(['price' => $price, 'sold_on' => $today, 'vehicle' => $vin]);
    }
}

<?php

declare(strict_types=1);

namespace App\Sales\Service;

use AIC\Http\Domain\InputValues;
use App\Sales\Entity\Choice;
use App\Sales\Form\SaleQuery;

use function in_array;
use function preg_match;

/**
 * Reads the sales list's query parameters, `month`, `salesperson` and `page`, each on its own: one that is missing, a
 * list rather than one value, malformed or not among what the list offers falls back to its default.
 */
final readonly class SaleQueries
{
    /**
     * @param InputValues  $inputValues The list's request, as the controller read it.
     * @param list<string> $months      The months that have sales, `YYYY-MM`.
     * @param list<Choice> $staff       The staff, by login.
     *
     * @return SaleQuery What it asks for: the month and the salesperson when they are offered, and the page when it is
     *                   1 to 9999, else 1.
     */
    public function read(InputValues $inputValues, array $months, array $staff): SaleQuery
    {
        $month = $inputValues->query('month');
        $salesperson = $inputValues->query('salesperson');
        $page = $inputValues->query('page');
        $logins = [];

        foreach ($staff as $choice) {
            $logins[] = $choice->key;
        }

        return new SaleQuery(
            in_array($month, $months, true) ? $month : '',
            in_array($salesperson, $logins, true) ? $salesperson : '',
            preg_match('/^[1-9][0-9]{0,3}$/', $page) === 1 ? (int) $page : 1,
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Customers\Service;

use AIC\Http\Domain\InputValues;
use App\Customers\Form\CustomerQuery;

use function preg_match;
use function trim;

/**
 * Reads the customers list's query parameters, `q` and `page`, each on its own: one that is missing, a list rather
 * than one value, or malformed falls back to its default.
 */
final readonly class CustomerQueries
{
    /**
     * @param InputValues $inputValues The list's request, as values.
     *
     * @return CustomerQuery What it asks for: the search trimmed, and the page when it is 1 to 9999, else 1.
     */
    public function read(InputValues $inputValues): CustomerQuery
    {
        $page = $inputValues->query('page');

        return new CustomerQuery(
            trim($inputValues->query('q')),
            preg_match('/^[1-9][0-9]{0,3}$/', $page) === 1 ? (int) $page : 1,
        );
    }
}

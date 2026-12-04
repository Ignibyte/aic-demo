<?php

declare(strict_types=1);

namespace App\Customers\Form;

use AIC\Http\Domain\InputValues;
use App\Customers\Entity\Customer;

/**
 * Fills the customer form: from a post, each field as sent (a missing one or an array is empty); from a stored
 * customer; from a stored customer with a list row's phone as sent (#28); or blank.
 */
final readonly class CustomerEntries
{
    /**
     * @param InputValues $inputValues A posted customer form's values.
     *
     * @return CustomerEntry What it sent.
     */
    public function posted(InputValues $inputValues): CustomerEntry
    {
        $values = [];

        foreach (CustomerEntry::FIELDS as $field) {
            $values[$field] = $inputValues->posted($field);
        }

        return new CustomerEntry($values);
    }

    /**
     * @param Customer $customer A stored customer.
     *
     * @return CustomerEntry Its details, as the edit form starts.
     */
    public function filled(Customer $customer): CustomerEntry
    {
        $customerDetails = $customer->customerDetails;

        return new CustomerEntry([
            'address' => $customerDetails->address,
            'email' => $customerDetails->email,
            'name' => $customerDetails->name,
            'notes' => $customerDetails->notes,
            'phone' => $customerDetails->phone,
        ]);
    }

    /**
     * @param Customer    $customer    The stored customer.
     * @param InputValues $inputValues A list row's save (#28), which sends the phone.
     *
     * @return CustomerEntry The stored customer's details, with the phone as the row sent it.
     */
    public function row(Customer $customer, InputValues $inputValues): CustomerEntry
    {
        $values = $this->filled($customer)->values;
        $values['phone'] = $inputValues->posted('phone');

        return new CustomerEntry($values);
    }

    /**
     * @return CustomerEntry The new form's start: every field empty.
     */
    public function blank(): CustomerEntry
    {
        return new CustomerEntry([]);
    }
}

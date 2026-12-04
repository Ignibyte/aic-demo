<?php

declare(strict_types=1);

namespace App\Leads\Form;

use AIC\Component\Domain\Form;
use AIC\Component\Domain\GuardFields;
use App\Leads\Entity\Lead;
use App\Leads\Entity\Seller;
use App\Theme\Components\SelectField\SelectField;
use App\Theme\Components\SelectField\SelectOption;
use App\Theme\Components\SubmitButton\SubmitButton;

/**
 * The forms on an open lead's page for someone who may move it (#18): reassign it to another salesperson, named by
 * email as sales' form names one, and close it.
 */
final readonly class LeadActions
{
    /**
     * @param GuardFields  $guardFields The viewer's form token and honeypot.
     * @param Lead         $lead        The lead.
     * @param list<Seller> $sellers     The salespeople.
     * @param string       $error       Why the last reassign was refused; empty when none was.
     *
     * @return Form Reassign: the salespeople, the lead's own chosen.
     */
    public function assign(GuardFields $guardFields, Lead $lead, array $sellers, string $error): Form
    {
        $seller = $lead->seller;
        $current = $seller instanceof Seller
            ? $seller->email
            : '';
        $options = [];

        foreach ($sellers as $choice) {
            $options[] = new SelectOption($choice->email, $choice->name, $choice->email === $current);
        }

        $selectField = new SelectField('lead-salesperson', 'salesperson', 'Salesperson', 'Choose a salesperson', $options, $error, false);
        $fields = [$selectField, new SubmitButton('Reassign', 'lead-assign', '')];

        return new Form('lead-assign-form', $lead->path() . '/assign', $fields, $guardFields);
    }

    /**
     * @param GuardFields $guardFields The viewer's form token and honeypot.
     * @param Lead        $lead        The lead.
     *
     * @return Form Close: one button.
     */
    public function close(GuardFields $guardFields, Lead $lead): Form
    {
        $fields = [new SubmitButton('Close this lead', 'lead-close', '')];

        return new Form('lead-close-form', $lead->path() . '/close', $fields, $guardFields);
    }
}

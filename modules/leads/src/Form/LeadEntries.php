<?php

declare(strict_types=1);

namespace App\Leads\Form;

use AIC\Http\Domain\InputValues;
use App\Leads\Entity\LeadDetails;

/**
 * Fills a lead form's entry (#18): from what was posted, or from a lead that passed its checks, so the thank-you shows
 * the values as they were stored, trimmed and the email lower case.
 */
final readonly class LeadEntries
{
    /**
     * @param InputValues $inputValues A posted lead form, as values.
     *
     * @return LeadEntry Each field as posted; empty when it is missing or not text.
     */
    public function posted(InputValues $inputValues): LeadEntry
    {
        return new LeadEntry(
            $inputValues->posted('name'),
            $inputValues->posted('email'),
            $inputValues->posted('phone'),
            $inputValues->posted('message'),
            $inputValues->posted('drive_on'),
            $inputValues->posted('drive_at'),
        );
    }

    /**
     * @param LeadDetails $leadDetails A lead that passed its checks.
     *
     * @return LeadEntry Its values.
     */
    public function sent(LeadDetails $leadDetails): LeadEntry
    {
        return new LeadEntry(
            $leadDetails->name,
            $leadDetails->email,
            $leadDetails->phone,
            $leadDetails->message,
            $leadDetails->driveOn,
            $leadDetails->driveAt,
        );
    }
}

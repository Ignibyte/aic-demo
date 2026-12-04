<?php

declare(strict_types=1);

namespace App\Holds\Form;

use AIC\Http\Domain\InputValues;
use AIC\Session\Contracts\Session;
use App\Staff\Entity\StaffMember;
use App\Staff\Service\StaffSession;
use UnexpectedValueException;

use function strtoupper;
use function trim;

/**
 * Reads the hold form's values (#20): the VIN `?vehicle=` names for the form's start, a posted form's fields as sent
 * (a missing one or an array is empty), and the login of the member of staff signed in, who places the hold.
 */
final readonly class HoldEntries
{
    /**
     * @param StaffSession $staffSession Who is signed in.
     */
    public function __construct(
        private StaffSession $staffSession = new StaffSession(),
    ) {
    }

    /**
     * @param InputValues $inputValues A request for the form, as the controller read it.
     *
     * @return string The VIN `?vehicle=` names, in capitals; empty for none.
     */
    public function chosenVin(InputValues $inputValues): string
    {
        return strtoupper(trim($inputValues->query('vehicle')));
    }

    /**
     * @param InputValues $inputValues A posted hold form, as the controller read it.
     *
     * @return HoldEntry What it sent.
     */
    public function posted(InputValues $inputValues): HoldEntry
    {
        $values = [];

        foreach (HoldEntry::FIELDS as $field) {
            $values[$field] = $inputValues->posted($field);
        }

        return new HoldEntry($values);
    }

    /**
     * @param Session $session The visitor's session.
     *
     * @throws UnexpectedValueException When the kept role is no role.
     *
     * @return string The signed-in member's login; empty when no one is signed in.
     */
    public function login(Session $session): string
    {
        $staffMember = $this->staffSession->member($session);

        return $staffMember instanceof StaffMember
            ? $staffMember->email
            : '';
    }
}

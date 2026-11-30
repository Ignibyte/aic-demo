<?php

declare(strict_types=1);

namespace App\Holds\Service;

use AIC\Database\Contracts\QueryException;
use AIC\Database\Contracts\Row;
use AIC\Entity\Application\EntityQuery;
use AIC\Entity\Domain\Comparison;
use App\Holds\Entity\Hold;
use App\Holds\Entity\HoldTrace;
use App\Holds\Enum\HoldStatus;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

use function date_create_immutable;
use function timezone_open;
use function trim;

/**
 * Reads a hold joined to its car (`v_`), its customer (`c_`) and who placed it (`u_`) into a `Hold` (#20), or into a
 * `HoldTrace` for a vehicle's page (#31). What the `hold_states` view worked out in SQL is worked out here (#50): the
 * car's title, the day it was placed and when it expires, 48 hours after, both in UTC as the view wrote them, and a
 * missing customer or member read as 0 and empty text.
 */
final readonly class HoldRows
{
    /**
     * A hold's time from when it was placed, in seconds: 48 hours.
     */
    private const int SPAN = 172_800;

    /**
     * An instant to the microsecond, which orders as text the way the instants do in one zone.
     */
    private const string INSTANT = 'Y-m-d H:i:s.u';

    /**
     * @param Row $row A joined row of `holds`.
     *
     * @throws QueryException When a column is missing.
     *
     * @return Hold The hold.
     */
    public function hold(Row $row): Hold
    {
        $placed = $this->placed($row);

        return new Hold(
            $row->int('id'),
            $row->int('vehicle_id'),
            $this->title($row),
            $row->string('v_vin'),
            $row->stringOrNull('c_name') ?? '',
            $row->intOrNull('placed_by') ?? 0,
            $row->stringOrNull('u_name') ?? '',
            $row->stringOrNull('u_email') ?? '',
            $row->string('note'),
            $placed->format('Y-m-d'),
            $this->expires($placed),
        );
    }

    /**
     * @param Row    $row    A joined row of `holds`.
     * @param string $cutOff The instant 48 hours before now, as `ClockDates::daysAgo(2)` gives it.
     *
     * @throws QueryException When a column is missing, or the cut-off is no instant.
     *
     * @return HoldTrace The hold as a vehicle's page shows it, its state from its status and whether its time passed.
     */
    public function trace(Row $row, string $cutOff): HoldTrace
    {
        $placed = $this->placed($row);
        $expired = $placed->format(self::INSTANT) <= $this->utc($this->instant($cutOff))->format(self::INSTANT);

        return new HoldTrace(
            $placed->format('Y-m-d'),
            $row->stringOrNull('c_name') ?? '',
            $row->stringOrNull('u_name') ?? '',
            $this->state($row->string('status'), $expired),
            $this->expires($placed),
        );
    }

    /**
     * @param EntityQuery $entityQuery Holds.
     * @param string      $cutOff      The instant 48 hours before now, as `ClockDates::daysAgo(2)` gives it.
     *
     * @throws InvalidArgumentException When the query is not over the holds.
     *
     * @return EntityQuery Those past their time: made at or before the cut-off, the comparison the old `hold_states`
     *                     view made against the database's `now()`.
     */
    public function expired(EntityQuery $entityQuery, string $cutOff): EntityQuery
    {
        return $entityQuery->where('created_at', $cutOff, Comparison::LessOrEqual);
    }

    /**
     * @param Row $row A joined row of `holds`.
     *
     * @throws QueryException When a column is missing.
     *
     * @return string Its car's year, make, model and trim, as one line.
     */
    private function title(Row $row): string
    {
        return trim($row->int('v_year') . ' ' . $row->string('v_make') . ' ' . $row->string('v_model') . ' ' . $row->string('v_trim'), ' ');
    }

    /**
     * @param DateTimeImmutable $placed When a hold was placed, in UTC.
     *
     * @return string When it expires, 48 hours after, in UTC to the minute.
     */
    private function expires(DateTimeImmutable $placed): string
    {
        return $placed->setTimestamp($placed->getTimestamp() + self::SPAN)->format('Y-m-d H:i');
    }

    /**
     * @param Row $row A joined row of `holds`.
     *
     * @throws QueryException When the column is missing or no instant.
     *
     * @return DateTimeImmutable When it was placed, in UTC.
     */
    private function placed(Row $row): DateTimeImmutable
    {
        return $this->utc($row->dateTime('created_at'));
    }

    /**
     * @param string $text An instant as `ClockDates` writes one.
     *
     * @throws QueryException When it is no instant.
     *
     * @return DateTimeImmutable It.
     */
    private function instant(string $text): DateTimeImmutable
    {
        $instant = date_create_immutable($text);

        if (!$instant instanceof DateTimeImmutable) {
            throw new QueryException('The cut-off ' . $text . ' is no instant.');
        }

        return $instant;
    }

    /**
     * @param DateTimeImmutable $dateTimeImmutable An instant.
     *
     * @throws QueryException When UTC is no time zone, which it always is.
     *
     * @return DateTimeImmutable It in UTC.
     */
    private function utc(DateTimeImmutable $dateTimeImmutable): DateTimeImmutable
    {
        $utc = timezone_open('UTC');

        if (!$utc instanceof DateTimeZone) {
            throw new QueryException('UTC is no time zone here.');
        }

        return $dateTimeImmutable->setTimezone($utc);
    }

    /**
     * @param string $status  A hold's stored status.
     * @param bool   $expired Whether its time has passed.
     *
     * @return string How staff read it: `Released`, `Sold`, `Expired` for an active hold past its time, else `Active`.
     */
    private function state(string $status, bool $expired): string
    {
        // if/return rather than a match over the cases: elephc's build of the site fails on one (AIC #64, #164).
        if ($status === HoldStatus::Released->value) {
            return 'Released';
        }

        if ($status === HoldStatus::Sold->value) {
            return 'Sold';
        }

        if ($expired) {
            return 'Expired';
        }

        return 'Active';
    }
}

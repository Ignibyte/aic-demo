<?php

declare(strict_types=1);

namespace App\Theme\Components\BarChart;

use function intdiv;
use function max;

/**
 * A chart's value axis, from old Lotline: four steps of a round size (1, 2 or 5 times a power of ten) that reach the
 * largest value, and lengths measured against their top. `BarCharts::scale()` picks the step.
 */
final readonly class ChartScale
{
    /**
     * How many steps the axis has.
     */
    public const int STEPS = 4;

    /**
     * @param int $step One step's size: 1, 2 or 5 times a power of ten (`BarCharts::scale()` works it out).
     */
    public function __construct(public int $step)
    {
    }

    /**
     * @param int $tick A step, from 0.
     *
     * @return int Its value.
     */
    public function tick(int $tick): int
    {
        return $tick * $this->step;
    }

    /**
     * @param int $value  A value.
     * @param int $length The axis's length.
     *
     * @return int The value's length on it, rounded to the nearest whole.
     */
    public function length(int $value, int $length): int
    {
        $top = $this->step * self::STEPS;

        return intdiv(max(0, $value) * $length * 2 + $top, $top * 2);
    }
}

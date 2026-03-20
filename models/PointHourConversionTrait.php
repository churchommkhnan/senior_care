<?php
declare(strict_types=1);

/**
 * Points <-> hours conversion helpers for SilverPoints economy.
 *
 * We keep conversion deterministic so the ledger and escrow calculations match
 * in state machine transitions.
 */
trait PointHourConversionTrait
{
    protected int $pointsPerHour = 50;

    public function pointsToHours(int $points): float
    {
        if ($this->pointsPerHour <= 0) {
            return 0.0;
        }
        return $points / $this->pointsPerHour;
    }

    public function hoursToPoints(float $hours): int
    {
        $h = max(0.0, $hours);
        return (int) round($h * $this->pointsPerHour);
    }
}


<?php
declare(strict_types=1);

/**
 * SilverPoints Engine
 *
 * Course requirement:
 * - Create a class to handle point deductions based on task complexity
 *   and member subscriptions.
 *
 * This engine is intentionally configurable and OO, so you can adjust rules
 * without rewriting controller/state machine logic.
 */
final class SilverPointsEngine
{
    use PointHourConversionTrait;

    /**
     * Subscription discounts reduce the amount of points deducted from seniors.
     *
     * multiplier:
     * - none: full deduction
     * - basic: 10% discount
     * - premium: 25% discount
     */
    private array $subscriptionMultipliers = [
        'none' => 1.00,
        'basic' => 0.90,
        'premium' => 0.75,
    ];

    /**
     * Complexity determines the *hours* of work held in escrow.
     * Example: complexity=2 => 2 hours of escrow holding.
     */
    public function holdHoursForComplexity(int $complexity): float
    {
        $complexity = max(1, min(5, $complexity));
        return (float) $complexity;
    }

    /**
     * Points to hold in escrow for the senior payment.
     * This applies subscription tier discounts (point-to-hour conversion happens via hoursToPoints).
     */
    public function holdPointsForSenior(int $complexity, string $subscriptionTier): int
    {
        $tier = $subscriptionTier ?: 'none';
        $mult = $this->subscriptionMultipliers[$tier] ?? 1.00;

        $hours = $this->holdHoursForComplexity($complexity);
        $basePoints = $this->hoursToPoints($hours);

        // Round to integers to keep ledger deterministic.
        return (int) round($basePoints * $mult);
    }

    /**
     * On completion, release escrow to the assigned pal.
     * For the MVP, we release the exact held points.
     */
    public function releasePointsToPal(int $holdPoints): int
    {
        return max(0, (int) $holdPoints);
    }

    // Backward-compatible aliases (used by older scaffold code).
    public function deductionForSenior(int $complexity, string $subscriptionTier): int
    {
        return $this->holdPointsForSenior($complexity, $subscriptionTier);
    }

    public function awardForPal(int $complexity, string $subscriptionTier): int
    {
        return $this->holdPointsForSenior($complexity, $subscriptionTier);
    }
}


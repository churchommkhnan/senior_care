<?php
declare(strict_types=1);

/**
 * Encapsulates escrow holding and release logic for SilverPoints.
 */
interface EscrowServiceInterface
{
    public function holdForLive(
        int $visitId,
        int $seniorUserId,
        ?int $palUserId,
        int $complexity,
        string $subscriptionTier
    ): void;

    public function releaseForCompletion(int $visitId): void;
}


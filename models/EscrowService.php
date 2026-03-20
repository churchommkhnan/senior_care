<?php
declare(strict_types=1);

/**
 * EscrowService coordinates:
 * - converting complexity into hold hours
 * - converting hold hours to points
 * - holding points (ledger deduction from senior)
 * - releasing points (ledger award to pal) on completion
 */
final class EscrowService implements EscrowServiceInterface
{
    public function __construct(
        private SilverPointsEngine $pointsEngine,
        private SilverPointsLedgerModel $ledgerModel,
        private EscrowModel $escrowModel
    ) {
    }

    public function holdForLive(
        int $visitId,
        int $seniorUserId,
        ?int $palUserId,
        int $complexity,
        string $subscriptionTier
    ): void {
        $holdPoints = $this->pointsEngine->holdPointsForSenior($complexity, $subscriptionTier);
        $holdHours = $this->pointsEngine->holdHoursForComplexity($complexity);

        // Deduct points from senior and hold them in escrow (not credited to pal yet).
        $this->ledgerModel->createEntry([
            'user_id' => $seniorUserId,
            'related_visit_id' => $visitId,
            'points_delta' => -abs($holdPoints),
            'entry_type' => 'escrow_hold',
            'reason' => 'Escrow hold for visit #' . $visitId,
            'complexity' => $complexity,
            'subscription_tier' => $subscriptionTier,
        ]);

        $this->escrowModel->createHold([
            'visit_id' => $visitId,
            'senior_user_id' => $seniorUserId,
            'pal_user_id' => $palUserId,
            'hold_points' => $holdPoints,
            'hold_hours' => $holdHours,
            'status' => 'holding',
        ]);
    }

    public function releaseForCompletion(int $visitId): void
    {
        $escrow = $this->escrowModel->findByVisitId($visitId);
        if (!$escrow) {
            // No escrow => nothing to release in scaffold.
            return;
        }

        $palUserId = (int) ($escrow['pal_user_id'] ?? 0);
        if ($palUserId <= 0) {
            return;
        }

        $holdPoints = (int) ($escrow['hold_points'] ?? 0);
        $releasePoints = $this->pointsEngine->releasePointsToPal($holdPoints);

        $this->ledgerModel->createEntry([
            'user_id' => $palUserId,
            'related_visit_id' => $visitId,
            'points_delta' => abs($releasePoints),
            'entry_type' => 'escrow_release',
            'reason' => 'Escrow release for completed visit #' . $visitId,
            // For MVP we keep complexity column optional.
            'complexity' => null,
            'subscription_tier' => null,
        ]);

        $this->escrowModel->release($visitId, $palUserId);
    }
}


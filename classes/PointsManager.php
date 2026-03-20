<?php
declare(strict_types=1);

/**
 * PointsManager
 *
 * This class centralizes all SilverPoints operations using the existing DB schema:
 * - silverpoints_ledger is append-only from the application perspective.
 * - visit_requests provides scheduling + status context.
 *
 * IMPORTANT:
 * - We cannot rely on sender_id/receiver_id columns because the current schema doesn't have them.
 * - To keep operations non-repudiable, we log sender/receiver in the `description` field.
 */
final class PointsManager
{
    private PDO $pdo;

    /**
     * Platform admin is used as the "platform" receiver for insurance levies / fees.
     */
    private ?int $platformAdminId = null;

    /**
     * Late night multiplier settings.
     */
    private int $lateNightStartHour;
    private int $lateNightEndHour;
    private float $lateNightMultiplier;

    /**
     * Holiday multiplier settings.
     * Format keys: 'Y-m-d'
     */
    private array $holidayDates;
    private float $holidayMultiplier;

    /**
     * Karma bonus amount for 5 consecutive 5-star ratings.
     */
    private int $karmaBonusAmount;

    /**
     * Immediate bonus when a single visit gets 5 stars.
     */
    private int $fiveStarBonusAmount;

    /**
     * Cash-out rules.
     */
    private int $cashOutMinPoints;
    private int $cashOutPendingHours;

    /**
     * Cancellation rules.
     */
    private float $seniorLateCancelFeePercent;

    /**
     * Platform insurance levy.
     */
    private float $insurancePercent;

    public function __construct(
        PDO $pdo,
        array $holidayDates = [],
        int $lateNightStartHour = 22,
        int $lateNightEndHour = 6,
        float $lateNightMultiplier = 1.20,
        float $holidayMultiplier = 1.30,
        int $karmaBonusAmount = 100,
        int $fiveStarBonusAmount = 25,
        int $cashOutMinPoints = 200,
        int $cashOutPendingHours = 24,
        float $seniorLateCancelFeePercent = 0.10,
        float $insurancePercent = 0.05
    ) {
        $this->pdo = $pdo;
        $this->holidayDates = $holidayDates;
        $this->lateNightStartHour = $lateNightStartHour;
        $this->lateNightEndHour = $lateNightEndHour;
        $this->lateNightMultiplier = $lateNightMultiplier;
        $this->holidayMultiplier = $holidayMultiplier;
        $this->karmaBonusAmount = $karmaBonusAmount;
        $this->fiveStarBonusAmount = $fiveStarBonusAmount;
        $this->cashOutMinPoints = $cashOutMinPoints;
        $this->cashOutPendingHours = $cashOutPendingHours;
        $this->seniorLateCancelFeePercent = $seniorLateCancelFeePercent;
        $this->insurancePercent = $insurancePercent;
    }

    /**
     * ============================
     * 1) SilverPoints Ledger Management
     * ============================
     */

    /**
     * Insert-only ledger record.
     * We never update/delete in this class: each call appends a new row.
     */
    private function insertLedgerRow(
        int $userId,
        string $transactionType,
        int $amount,
        string $reason,
        ?int $relatedVisitId = null,
        ?int $senderId = null,
        ?int $receiverId = null
    ): void {
        // transaction_type is an ENUM in the DB schema; keep it strict.
        $descParts = [$reason];
        if ($senderId !== null) $descParts[] = 'sender_id=' . $senderId;
        if ($receiverId !== null) $descParts[] = 'receiver_id=' . $receiverId;
        $description = implode(' | ', $descParts);

        $stmt = $this->pdo->prepare(
            'INSERT INTO silverpoints_ledger
             (user_id, transaction_type, amount, description, related_visit_id, created_at)
             VALUES (:uid, :tt, :amt, :desc, :vid, NOW())'
        );
        $stmt->execute([
            ':uid' => $userId,
            ':tt' => $transactionType,
            ':amt' => $amount,
            ':desc' => $description,
            ':vid' => $relatedVisitId,
        ]);
    }

    /**
     * Log a secure transfer as two ledger rows:
     * - sender: negative amount (spent/gifted/refund)
     * - receiver: positive amount (earned/gifted/refund)
     *
     * We embed sender_id/receiver_id and reason into description for auditability.
     */
    public function transferPoints(
        int $senderId,
        int $receiverId,
        int $amount,
        string $reason,
        ?int $relatedVisitId = null,
        string $senderType = 'spent',
        string $receiverType = 'earned'
    ): void {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Amount must be > 0');
        }
        if ($senderId <= 0 || $receiverId <= 0) {
            throw new InvalidArgumentException('Sender/receiver must be valid user ids');
        }
        if ($senderId === $receiverId) {
            // No-op transfers are usually bugs; keep system safe.
            throw new InvalidArgumentException('Sender and receiver must be different');
        }

        // Sender negative row.
        $this->insertLedgerRow(
            $senderId,
            $senderType,
            -$amount,
            $reason,
            $relatedVisitId,
            $senderId,
            $receiverId
        );
        // Receiver positive row.
        $this->insertLedgerRow(
            $receiverId,
            $receiverType,
            $amount,
            $reason,
            $relatedVisitId,
            $senderId,
            $receiverId
        );
    }

    /**
     * Get current balance by summing ledger amounts.
     */
    public function getBalance(int $userId): int
    {
        if ($userId <= 0) return 0;
        $stmt = $this->pdo->prepare(
            'SELECT COALESCE(SUM(amount),0) FROM silverpoints_ledger WHERE user_id=:id'
        );
        $stmt->execute([':id' => $userId]);
        return (int)$stmt->fetchColumn();
    }

    /**
     * ============================
     * 2) Tiered Point-to-Hour Conversion
     * ============================
     */

    /**
     * Calculate cost points based on service category name + estimated duration.
     *
     * Mapping (as requested):
     * - Companionship = 10 pts/hour
     * - Shopping/Tech Support = 20 pts/hour
     * - Heavy tasks = 30 pts/hour
     *
     * Multipliers:
     * - late night: hour in [lateNightStartHour..23] or [0..lateNightEndHour-1]
     * - holiday: date matches `$holidayDates` (keys 'Y-m-d')
     *
     * Returns an integer cost using ceil for safer locking.
     */
    public function calculatePointsForService(
        int $serviceCategoryId,
        float $hours,
        DateTimeInterface $when
    ): int {
        if ($serviceCategoryId <= 0) {
            throw new InvalidArgumentException('Invalid serviceCategoryId');
        }
        if ($hours <= 0) {
            throw new InvalidArgumentException('Hours must be > 0');
        }

        $stmt = $this->pdo->prepare(
            'SELECT name, base_points_cost FROM service_categories WHERE id=:id LIMIT 1'
        );
        $stmt->execute([':id' => $serviceCategoryId]);
        $cat = $stmt->fetch();
        if (!$cat) {
            throw new RuntimeException('Service category not found');
        }

        $name = mb_strtolower((string)$cat['name']);

        // Determine hourly base rate from name (best-effort, based on existing service categories).
        // Requirement mapping:
        // - Companionship = 10 points/hour
        // - Shopping/Tech Support = 20 points/hour
        // - Heavy tasks (gardening, cleaning) = 30 points/hour
        $hourlyRate = null;

        // Companionship
        if (str_contains($name, 'compan')) {
            $hourlyRate = 10;
        }

        // Heavy tasks / home maintenance
        if ($hourlyRate === null && (str_contains($name, 'home') || str_contains($name, 'maint'))) {
            $hourlyRate = 30;
        }

        // Shopping/Tech Support (fallback bucket for remaining common services)
        if ($hourlyRate === null) {
            $hourlyRate = 20;
        }

        $base = $hourlyRate * $hours;

        // Late-night multiplier.
        $hour = (int)$when->format('H');
        $isLateNight = ($hour >= $this->lateNightStartHour) || ($hour < $this->lateNightEndHour);
        $multiplier = 1.0;
        if ($isLateNight) $multiplier *= $this->lateNightMultiplier;

        // Holiday multiplier.
        $dkey = $when->format('Y-m-d');
        if (in_array($dkey, $this->holidayDates, true)) {
            $multiplier *= $this->holidayMultiplier;
        }

        $cost = (int)ceil($base * $multiplier);
        return max(1, $cost);
    }

    /**
     * ============================
     * 3) Escrow Holding Logic
     * ============================
     */

    /**
     * Check if visit_requests payment health columns exist.
     */
    private function visitPaymentColumnsExist(): bool
    {
        foreach (['points_locked', 'grace_until', 'at_risk'] as $col) {
            $stmt = $this->pdo->prepare(
                "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME='visit_requests'
                   AND COLUMN_NAME=:c"
            );
            $stmt->execute([':c' => $col]);
            if ((int)$stmt->fetchColumn() === 0) return false;
        }
        return true;
    }

    /**
     * Lock required points in escrow immediately.
     * - Always logs escrow lock in the ledger.
     * - If payment health columns exist, updates them for UI.
     */
    public function lockEscrowForVisit(
        int $seniorId,
        int $visitRequestId,
        int $requiredPoints,
        ?DateTimeInterface $scheduledAt = null,
        int $graceDays = 3
    ): void {
        if ($seniorId <= 0 || $visitRequestId <= 0) {
            throw new InvalidArgumentException('Invalid ids for escrow lock');
        }
        if ($requiredPoints <= 0) {
            throw new InvalidArgumentException('requiredPoints must be > 0');
        }

        $platformId = $this->getPlatformAdminId();

        // Lock escrow points: represent the escrow "receiver" as the platform admin.
        // This ensures sender_id and receiver_id are always present in the audit description.
        $this->insertLedgerRow(
            $seniorId,
            'spent',
            -$requiredPoints,
            'escrow_lock for visit #' . $visitRequestId,
            $visitRequestId,
            $seniorId,
            $platformId
        );

        // Optionally update visit_requests payment health columns.
        if ($this->visitPaymentColumnsExist()) {
            $balanceBefore = $this->getBalance($seniorId);
            $atRisk = $balanceBefore < $requiredPoints ? 1 : 0;
            $graceUntil = $atRisk
                ? (new DateTimeImmutable('now'))->modify('+' . $graceDays . ' days')->format('Y-m-d H:i:s')
                : null;

            $stmt = $this->pdo->prepare(
                'UPDATE visit_requests
                 SET points_required=:req, points_locked=:lock, grace_until=:grace, at_risk=:risk
                 WHERE id=:id AND senior_id=:sid'
            );
            $stmt->execute([
                ':req' => $requiredPoints,
                ':lock' => $requiredPoints,
                ':grace' => $graceUntil,
                ':risk' => $atRisk,
                ':id' => $visitRequestId,
                ':sid' => $seniorId,
            ]);
        }
    }

    /**
     * Transfer escrow points to the pal after checkout completes successfully.
     * Includes insurance levy deduction (5%) before transferring to pal.
     */
    public function checkoutEscrowToPal(
        int $visitRequestId,
        int $seniorId,
        int $palId,
        int $pointsToTransfer
    ): void {
        cn_debug_log('H5', 'classes/PointsManager.php:checkoutEscrowToPal:start', 'checkoutEscrowToPal called', [
            'visitRequestId' => $visitRequestId,
            'seniorId' => $seniorId,
            'palId' => $palId,
            'pointsToTransfer' => $pointsToTransfer,
        ]);
        if ($palId <= 0 || $seniorId <= 0) {
            throw new InvalidArgumentException('Invalid ids for checkout');
        }
        if ($pointsToTransfer <= 0) {
            throw new InvalidArgumentException('pointsToTransfer must be > 0');
        }

        $platformId = $this->getPlatformAdminId();

        // Insurance levy deducted from senior escrow before paying pal.
        $levy = (int)floor($pointsToTransfer * $this->insurancePercent);
        $palNet = $pointsToTransfer - $levy;
        if ($palNet < 0) $palNet = 0;
        cn_debug_log('H5', 'classes/PointsManager.php:checkoutEscrowToPal:calc', 'levy and palNet calculated', [
            'levy' => $levy,
            'palNet' => $palNet,
            'insurancePercent' => $this->insurancePercent,
        ]);

        // Reward pal (earned).
        $this->insertLedgerRow(
            $palId,
            'earned',
            $palNet,
            'checkout_to_pal for visit #' . $visitRequestId,
            $visitRequestId,
            $seniorId,
            $palId
        );

        // Log levy separately to platform.
        if ($levy > 0) {
            $this->insertLedgerRow(
                $platformId,
                'admin_award',
                $levy,
                'insurance_levy for visit #' . $visitRequestId,
                $visitRequestId,
                $seniorId,
                $platformId
            );
        }
        cn_debug_log('H5', 'classes/PointsManager.php:checkoutEscrowToPal:end', 'checkoutEscrowToPal finished');
    }

    /**
     * ============================
     * 4) Service Cancellation Fee Reconciler
     * ============================
     */

    /**
     * Reconcile cancellation based on timing and actor.
     *
     * Rules:
     * - Cancelled > 12 hours before visit => full refund, no penalty.
     * - Cancelled < 12 hours by Senior => small cancellation fee.
     * - Cancelled by Pal at last minute => full refund to Senior, record strike on Pal.
     */
    public function reconcileCancellation(
        int $visitRequestId,
        int $seniorId,
        int $palId,
        string $cancelledBy,
        ?DateTimeInterface $cancelledAt = null
    ): void {
        $cancelledAt = $cancelledAt ?? new DateTimeImmutable('now');
        $cancelledBy = mb_strtolower($cancelledBy);
        if (!in_array($cancelledBy, ['senior', 'pal'], true)) {
            throw new InvalidArgumentException('cancelledBy must be "senior" or "pal"');
        }

        // Load scheduled time to compute cancellation timing.
        $stmt = $this->pdo->prepare(
            'SELECT scheduled_date, scheduled_time
             FROM visit_requests
             WHERE id=:id AND senior_id=:sid LIMIT 1'
        );
        $stmt->execute([':id' => $visitRequestId, ':sid' => $seniorId]);
        $vr = $stmt->fetch();
        if (!$vr) {
            throw new RuntimeException('Visit request not found for cancellation');
        }
        $scheduledDate = (string)($vr['scheduled_date'] ?? '');
        $scheduledTime = (string)($vr['scheduled_time'] ?? '');
        if ($scheduledDate === '') {
            throw new RuntimeException('Scheduled date missing for cancellation reconciliation');
        }

        $scheduledAt = new DateTimeImmutable($scheduledDate . ' ' . ($scheduledTime !== '' ? $scheduledTime : '00:00:00'));
        $hoursUntil = (float)$cancelledAt->diff($scheduledAt)->h;
        // diff()->h only covers hour component; compute seconds instead for correctness.
        $secondsUntil = $scheduledAt->getTimestamp() - $cancelledAt->getTimestamp();
        $hoursUntil = $secondsUntil / 3600.0;

        // Determine locked points for the visit.
        $lockedPoints = $this->getLockedPointsForVisit($visitRequestId, $seniorId);
        if ($lockedPoints <= 0) {
            // Nothing to reconcile.
            return;
        }

        $refund = 0;
        $penalty = 0;
        $strikePal = false;
        $platformId = $this->getPlatformAdminId();

        if ($hoursUntil > 12) {
            $refund = $lockedPoints;
        } else {
            if ($cancelledBy === 'senior') {
                // Apply fee as percentage.
                $penalty = (int)floor($lockedPoints * $this->seniorLateCancelFeePercent);
                $refund = max(0, $lockedPoints - $penalty);
            } else {
                // Pal last minute: full refund, no penalty, but strike pal.
                $refund = $lockedPoints;
                $strikePal = true;
            }
        }

        // Refund senior (insert ledger refund row).
        if ($refund > 0) {
            $this->insertLedgerRow(
                $seniorId,
                'refund',
                $refund,
                'cancellation_refund for visit #' . $visitRequestId,
                $visitRequestId,
                $platformId,
                $seniorId
            );
        }

        // Penalty goes to platform.
        if ($penalty > 0) {
            $this->insertLedgerRow(
                $platformId,
                'admin_award',
                $penalty,
                'cancellation_fee penalty for visit #' . $visitRequestId,
                $visitRequestId,
                $seniorId,
                $platformId
            );
        }

        // Pal reliability strike logged as 0-amount ledger record (audit trail).
        if ($strikePal && $palId > 0) {
            $this->insertLedgerRow(
                $palId,
                'admin_deduct',
                0,
                'pal_reliability_strike: last-minute cancellation for visit #' . $visitRequestId,
                $visitRequestId,
                $platformId,
                $palId
            );
        }
    }

    /**
     * Helper: get locked points from ledger for a given visit/senior.
     */
    private function getLockedPointsForVisit(int $visitRequestId, int $seniorId): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT COALESCE(SUM(-amount),0)
             FROM silverpoints_ledger
             WHERE related_visit_id=:vid
               AND user_id=:sid
               AND transaction_type='spent'
               AND amount<0"
        );
        $stmt->execute([':vid' => $visitRequestId, ':sid' => $seniorId]);
        return (int)$stmt->fetchColumn();
    }

    /**
     * ============================
     * 5) Subscription-to-Points Top-up
     * ============================
     */

    /**
     * Apply monthly tier top-up to active seniors.
     *
     * Mapping:
     * - Basic = 100 (Bronze)
     * - Standard = 250 (Silver)
     * - Premium = 500 (Gold)
     *
     * We prevent duplicates by checking ledger description for the month key.
     */
    public function applyMonthlyTierTopUp(?DateTimeInterface $now = null): array
    {
        $now = $now ?? new DateTimeImmutable('now');
        $monthKey = $now->format('Y-m');

        $stmt = $this->pdo->query(
            "SELECT u.id AS user_id, sp.membership_tier
             FROM users u
             JOIN senior_profiles sp ON sp.user_id=u.id
             WHERE u.role='senior' AND u.status='active'"
        );
        $seniors = $stmt->fetchAll();

        $applied = 0;
        $skipped = 0;
        foreach ($seniors as $s) {
            $sid = (int)$s['user_id'];
            $tier = (string)($s['membership_tier'] ?? 'bronze');
            $points = 0;
            if ($tier === 'bronze') $points = 100;
            elseif ($tier === 'silver') $points = 250;
            elseif ($tier === 'gold') $points = 500;

            if ($points <= 0) continue;

            // Duplicate guard: skip if this month already applied.
            $dup = $this->pdo->prepare(
                "SELECT COUNT(*) FROM silverpoints_ledger
                 WHERE user_id=:uid
                   AND transaction_type='admin_award'
                   AND description LIKE :needle"
            );
            $dup->execute([':uid' => $sid, ':needle' => '%monthly_subscription:' . $monthKey . '%']);
            if ((int)$dup->fetchColumn() > 0) {
                $skipped++;
                continue;
            }

            // Award points from platform.
            $platformId = $this->getPlatformAdminId();
            $this->insertLedgerRow(
                $sid,
                'admin_award',
                $points,
                'monthly_subscription:' . $monthKey,
                null,
                $platformId,
                $sid
            );
            $applied++;
        }

        return ['applied' => $applied, 'skipped' => $skipped, 'month' => $monthKey];
    }

    /**
     * ============================
     * 6) Points-Based Insurance Levy
     * ============================
     */

    /**
     * Calculate insurance levy on a given points value.
     */
    public function calculateInsuranceLevy(int $points): int
    {
        if ($points <= 0) return 0;
        return (int)floor($points * $this->insurancePercent);
    }

    /**
     * ============================
     * 7) Community Karma Bonus
     * ============================
     */

    /**
     * If the pal has 5 consecutive 5-star ratings (latest 5), award karma bonus automatically.
     */
    public function awardKarmaBonusIfEligible(int $palId): void
    {
        if ($palId <= 0) return;

        $stmt = $this->pdo->prepare(
            "SELECT stars
             FROM ratings
             WHERE ratee_user_id=:pid
             ORDER BY created_at DESC
             LIMIT 5"
        );
        $stmt->execute([':pid' => $palId]);
        $rows = $stmt->fetchAll();
        if (count($rows) < 5) return;

        foreach ($rows as $r) {
            if ((int)($r['stars'] ?? 0) !== 5) {
                return;
            }
        }

        // Duplicate guard: don't spam bonuses for the same last rating timestamp.
        $latestStmt = $this->pdo->prepare(
            "SELECT created_at FROM ratings
             WHERE ratee_user_id=:pid
             ORDER BY created_at DESC
             LIMIT 1"
        );
        $latestStmt->execute([':pid' => $palId]);
        $latest = (string)($latestStmt->fetchColumn() ?: '');
        if ($latest === '') return;

        $dup = $this->pdo->prepare(
            "SELECT COUNT(*) FROM silverpoints_ledger
             WHERE user_id=:uid
               AND transaction_type='admin_award'
               AND description LIKE :needle"
        );
        $dup->execute([':uid' => $palId, ':needle' => '%karma_bonus:' . $latest . '%']);
        if ((int)$dup->fetchColumn() > 0) return;

        $platformId = $this->getPlatformAdminId();
        $this->insertLedgerRow(
            $palId,
            'admin_award',
            $this->karmaBonusAmount,
            'karma_bonus:' . $latest,
            null,
            $platformId,
            $palId
        );
    }

    /**
     * Award immediate bonus when a visit receives a 5-star rating.
     * One bonus per visit (duplicate guard).
     */
    public function awardFiveStarBonus(int $palId, int $visitId): void
    {
        if ($palId <= 0 || $visitId <= 0 || $this->fiveStarBonusAmount <= 0) return;

        $dup = $this->pdo->prepare(
            "SELECT COUNT(*) FROM silverpoints_ledger
             WHERE user_id=:uid AND related_visit_id=:vid
               AND transaction_type='admin_award'
               AND description LIKE '%five_star_bonus%'"
        );
        $dup->execute([':uid' => $palId, ':vid' => $visitId]);
        if ((int) $dup->fetchColumn() > 0) return;

        $platformId = $this->getPlatformAdminId();
        $this->insertLedgerRow(
            $palId,
            'admin_award',
            $this->fiveStarBonusAmount,
            'five_star_bonus for visit #' . $visitId,
            $visitId,
            $platformId,
            $palId
        );
    }

    /**
     * ============================
     * 8) Referral Credit Engine
     * ============================
     */

    /**
     * Apply referral reward after the new joiner completes their first successful visit.
     *
     * NOTE:
     * - Current schema doesn't provide a referral-links table, so referral tokens cannot be tracked here.
     * - This method is designed to be called by your referral onboarding flow with resolved user ids.
     */
    public function applyReferralCreditsAfterFirstCompletedVisit(
        int $referrerUserId,
        int $newJoinerUserId,
        string $newJoinerRole,
        int $rewardReferrer,
        int $rewardNewJoiner,
        string $referralToken = ''
    ): void {
        if ($referrerUserId <= 0 || $newJoinerUserId <= 0) {
            throw new InvalidArgumentException('Invalid user ids for referral');
        }
        if ($rewardReferrer <= 0 && $rewardNewJoiner <= 0) return;

        $newJoinerRole = mb_strtolower($newJoinerRole);

        // Only trigger after "first successful visit".
        // For pals, "successful visit" means visit_requests.status='completed' where pal_id matches.
        // For other roles, adapt as needed.
        $where = '';
        if ($newJoinerRole === 'pal') {
            $where = "pal_id=:uid AND status='completed'";
        } elseif ($newJoinerRole === 'senior') {
            $where = "senior_id=:uid AND status='completed'";
        } else {
            throw new InvalidArgumentException('Unsupported newJoinerRole for referral credits');
        }

        $countStmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM visit_requests WHERE $where"
        );
        $countStmt->execute([':uid' => $newJoinerUserId]);
        $completedCount = (int)$countStmt->fetchColumn();

        if ($completedCount !== 1) {
            // Only first completed visit triggers.
            return;
        }

        // Duplicate guard (token-aware if provided).
        $dup = $this->pdo->prepare(
            "SELECT COUNT(*) FROM silverpoints_ledger
             WHERE transaction_type='admin_award'
               AND description LIKE :needle"
        );
        if ($referralToken !== '') {
            $needle = '%referral_token=' . $referralToken . ':new=' . $newJoinerUserId . '%';
        } else {
            $needle = '%referral_reward:new=' . $newJoinerUserId . '%';
        }
        $dup->execute([':needle' => $needle]);
        if ((int)$dup->fetchColumn() > 0) return;

        $platformId = $this->getPlatformAdminId();

        if ($rewardReferrer > 0) {
            $this->insertLedgerRow(
                $referrerUserId,
                'admin_award',
                $rewardReferrer,
                'referral_reward' .
                    ($referralToken !== '' ? (' token=' . $referralToken) : '') .
                    ':new=' . $newJoinerUserId . ':referrer=' . $referrerUserId,
                null,
                $platformId,
                $referrerUserId
            );
        }
        if ($rewardNewJoiner > 0) {
            $this->insertLedgerRow(
                $newJoinerUserId,
                'admin_award',
                $rewardNewJoiner,
                'referral_reward' .
                    ($referralToken !== '' ? (' token=' . $referralToken) : '') .
                    ':new=' . $newJoinerUserId . ':newJoiner=true',
                null,
                $platformId,
                $newJoinerUserId
            );
        }
    }

    /**
     * ============================
     * 9) Gift-a-Visit Logic (Gift points to a specific Senior)
     * ============================
     */

    /**
     * Transfer points instantly from sender to an active senior.
     * Sends notifications to:
     * - the senior
     * - active family proxies linked to that senior
     */
    public function giftPointsToSenior(
        int $senderId,
        int $seniorId,
        int $amount,
        string $reason
    ): void {
        if ($senderId <= 0 || $seniorId <= 0) {
            throw new InvalidArgumentException('Invalid user ids for gift');
        }
        if ($amount <= 0) {
            throw new InvalidArgumentException('Gift amount must be > 0');
        }

        // Verify senior exists and active.
        $senStmt = $this->pdo->prepare(
            "SELECT id, name, status FROM users WHERE id=:id AND role='senior' LIMIT 1"
        );
        $senStmt->execute([':id' => $seniorId]);
        $sen = $senStmt->fetch();
        if (!$sen) throw new RuntimeException('Target senior not found');
        if ((string)($sen['status'] ?? '') !== 'active') {
            throw new RuntimeException('Target senior is not active');
        }

        $senderBalance = $this->getBalance($senderId);
        if ($senderBalance < $amount) {
            throw new RuntimeException('Sender does not have enough points');
        }

        // Transfer points.
        // Use gifted transaction types to match existing code conventions.
        $this->transferPoints(
            $senderId,
            $seniorId,
            $amount,
            $reason,
            null,
            'gifted',
            'gifted'
        );

        // Notifications.
        $notifSenior = $this->pdo->prepare(
            "INSERT INTO notifications (user_id, title, message, is_read, created_at)
             VALUES (:uid, :title, :msg, 0, NOW())"
        );

        $senderName = '';
        $u = $this->pdo->prepare('SELECT name FROM users WHERE id=:id LIMIT 1');
        $u->execute([':id' => $senderId]);
        $senderName = (string)($u->fetchColumn() ?: 'Someone');

        $notifSenior->execute([
            ':uid' => $seniorId,
            ':title' => 'You received a points gift',
            ':msg' => $senderName . ' sent you ' . $amount . ' points.' ,
        ]);

        $proxyStmt = $this->pdo->prepare(
            'SELECT proxy_user_id FROM proxy_senior_links
             WHERE senior_user_id=:sid AND status="active"'
        );
        $proxyStmt->execute([':sid' => $seniorId]);
        $proxyIds = $proxyStmt->fetchAll(PDO::FETCH_COLUMN);
        foreach ($proxyIds as $pid) {
            $notifSenior->execute([
                ':uid' => (int)$pid,
                ':title' => 'Points gift received',
                ':msg' => $senderName . ' sent ' . $amount . ' points to the senior.',
            ]);
        }
    }

    /**
     * ============================
     * 10) Pal Cash-Out Simulator
     * ============================
     */

    /**
     * Pal requests cash-out: points are held (deducted) immediately, and the request is pending for 24h.
     * We implement pending/resolution status by describing ledger rows with a UUID token.
     *
     * Returns the request UUID to be used by admin approve/reject.
     */
    public function requestCashOut(int $palId, int $pointsAmount): string
    {
        if ($palId <= 0) throw new InvalidArgumentException('Invalid palId');
        if ($pointsAmount <= 0) throw new InvalidArgumentException('pointsAmount must be > 0');
        if ($pointsAmount < $this->cashOutMinPoints) {
            throw new RuntimeException('Cash-out minimum threshold is not met');
        }

        // Cash-out should typically be based on earned points only.
        $earnedStmt = $this->pdo->prepare(
            "SELECT COALESCE(SUM(amount),0)
             FROM silverpoints_ledger
             WHERE user_id=:uid AND transaction_type='earned'"
        );
        $earnedStmt->execute([':uid' => $palId]);
        $earned = (int)$earnedStmt->fetchColumn();
        if ($earned < $pointsAmount) {
            throw new RuntimeException('Insufficient earned points for cash-out');
        }

        $uuid = bin2hex(random_bytes(16));
        $platformId = $this->getPlatformAdminId();

        // Hold points immediately by deducting from pal.
        $this->insertLedgerRow(
            $palId,
            'spent',
            -$pointsAmount,
            'cashout_pending:' . $uuid,
            null,
            $palId,
            $platformId
        );

        // Notify admin(s) via notifications table.
        $stmt = $this->pdo->prepare(
            "INSERT INTO notifications (user_id, title, message, is_read, created_at)
             VALUES (:uid, :title, :msg, 0, NOW())"
        );
        $stmt->execute([
            ':uid' => $platformId,
            ':title' => 'Cash-out request pending',
            ':msg' => 'Pal #' . $palId . ' requested cash-out of ' . $pointsAmount . ' points. Token=' . $uuid,
        ]);

        return $uuid;
    }

    /**
     * Admin approves a cash-out request (if still within pending window).
     * We don't update the ledger row; we append a resolution row with amount=0.
     */
    public function adminApproveCashOut(int $adminId, string $cashOutToken): void
    {
        $platformId = $this->getPlatformAdminId();
        if ($platformId !== $adminId) {
            // If multiple admins exist, adapt. Current app uses a single admin.
            throw new RuntimeException('Only platform admin can approve cash-out');
        }

        $pending = $this->pdo->prepare(
            "SELECT id, user_id, amount, created_at, description
             FROM silverpoints_ledger
             WHERE transaction_type='spent'
               AND description LIKE :needle
             ORDER BY created_at DESC, id DESC
             LIMIT 1"
        );
        $pending->execute([':needle' => '%cashout_pending:' . $cashOutToken . '%']);
        $row = $pending->fetch();
        if (!$row) throw new RuntimeException('Cash-out pending request not found');

        $createdAt = (string)($row['created_at'] ?? '');
        $createdTs = $createdAt !== '' ? strtotime($createdAt) : false;
        if (!$createdTs) throw new RuntimeException('Pending created_at invalid');

        $ageHours = (time() - $createdTs) / 3600.0;
        if ($ageHours > $this->cashOutPendingHours) {
            throw new RuntimeException('Cash-out request expired (pending window passed)');
        }

        // Duplicate guard: already resolved?
        $dup = $this->pdo->prepare(
            "SELECT COUNT(*) FROM silverpoints_ledger
             WHERE description LIKE :needle"
        );
        $dup->execute([':needle' => '%cashout_resolved:' . $cashOutToken . '%']);
        if ((int)$dup->fetchColumn() > 0) return;

        $palId = (int) $row['user_id'];
        $this->insertLedgerRow(
            $palId,
            'admin_award',
            0,
            'cashout_resolved:approved:' . $cashOutToken,
            null,
            $adminId,
            $palId
        );
    }

    /**
     * Admin rejects a cash-out request: refund points to the pal and append resolution row.
     */
    public function adminRejectCashOut(int $adminId, string $cashOutToken): void
    {
        $platformId = $this->getPlatformAdminId();
        if ($platformId !== $adminId) {
            throw new RuntimeException('Only platform admin can reject cash-out');
        }

        $pending = $this->pdo->prepare(
            "SELECT id, user_id, amount, created_at
             FROM silverpoints_ledger
             WHERE transaction_type='spent'
               AND description LIKE :needle
             ORDER BY created_at DESC, id DESC
             LIMIT 1"
        );
        $pending->execute([':needle' => '%cashout_pending:' . $cashOutToken . '%']);
        $row = $pending->fetch();
        if (!$row) throw new RuntimeException('Cash-out pending request not found');

        $createdAt = (string)($row['created_at'] ?? '');
        $createdTs = $createdAt !== '' ? strtotime($createdAt) : false;
        if (!$createdTs) throw new RuntimeException('Pending created_at invalid');
        $ageHours = (time() - $createdTs) / 3600.0;
        if ($ageHours > $this->cashOutPendingHours) {
            throw new RuntimeException('Cash-out request expired (pending window passed)');
        }

        // Duplicate guard: already resolved?
        $dup = $this->pdo->prepare(
            "SELECT COUNT(*) FROM silverpoints_ledger
             WHERE description LIKE :needle"
        );
        $dup->execute([':needle' => '%cashout_resolved:' . $cashOutToken . '%']);
        if ((int)$dup->fetchColumn() > 0) return;

        $palId = (int)$row['user_id'];
        $heldAmount = (int)$row['amount']; // heldAmount is negative amount
        $refundAmount = (int)abs($heldAmount);

        if ($refundAmount > 0) {
            $this->insertLedgerRow(
                $palId,
                'refund',
                $refundAmount,
                'cashout_resolved:rejected_refund:' . $cashOutToken,
                null,
                $adminId,
                $palId
            );
        }

        $this->insertLedgerRow(
            $palId,
            'admin_award',
            0,
            'cashout_resolved:rejected:' . $cashOutToken,
            null,
            $adminId,
            $palId
        );
    }

    /**
     * Retrieve platform admin id (first admin).
     */
    private function getPlatformAdminId(): int
    {
        if ($this->platformAdminId !== null) return $this->platformAdminId;

        $stmt = $this->pdo->query("SELECT id FROM users WHERE role='admin' ORDER BY id ASC LIMIT 1");
        $id = $stmt->fetchColumn();
        $this->platformAdminId = $id ? (int)$id : 0;

        if ($this->platformAdminId <= 0) {
            throw new RuntimeException('Platform admin user not found');
        }
        return $this->platformAdminId;
    }
}


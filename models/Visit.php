<?php
declare(strict_types=1);

/**
 * Visit Model + Visit State Machine + lifecycle side effects.
 *
 * This file groups multiple classes to support UML generation later.
 *
 * Lifecycle:
 *   Requested -> Accepted -> Live -> Completed
 *
 * Security:
 *   - Panic Button escalation (Function 33)
 *   - Geofenced check-in (Function 15)
 *
 * Points economy:
 *   - complexity -> hold_hours -> hold_points via SilverPointsEngine
 *   - LIVE holds points in escrow (senior deduction)
 *   - COMPLETED releases escrow to pal (ledger award)
 */

final class VisitStatus
{
    public const REQUESTED = 'requested';
    public const ACCEPTED = 'accepted';
    public const LIVE = 'live';
    public const COMPLETED = 'completed';
    public const CANCELLED = 'cancelled';
}

/**
 * VisitStateMachine validates lifecycle transitions:
 * Requested -> Accepted -> Live -> Completed
 */
final class VisitStateMachine
{
    /** @var array<string,string> */
    private array $allowed = [
        VisitStatus::REQUESTED => VisitStatus::ACCEPTED,
        VisitStatus::ACCEPTED => VisitStatus::LIVE,
        VisitStatus::LIVE => VisitStatus::COMPLETED,
    ];

    public function canTransition(string $from, string $to): bool
    {
        return isset($this->allowed[$from]) && $this->allowed[$from] === $to;
    }

    /** @return array<string,string> column => NOW() marker */
    public function timestampForTransition(string $to): array
    {
        return match ($to) {
            VisitStatus::ACCEPTED => ['accepted_at' => 'NOW()'],
            VisitStatus::LIVE => ['live_at' => 'NOW()'],
            VisitStatus::COMPLETED => ['completed_at' => 'NOW()'],
            default => [],
        };
    }
}

final class VisitModel
{
    public function __construct(
        private PDO $pdo,
        private EscrowServiceInterface $escrowService
    ) {
    }

    /**
     * Create a new service request (a visit) in the Requested state.
     */
    public function create(array $data): int
    {
        $requestedBy = (int) ($data['requested_by_user_id'] ?? 0);
        $seniorUserId = (int) ($data['senior_user_id'] ?? $requestedBy);

        $serviceId = (int) ($data['service_id'] ?? 0);
        if ($serviceId <= 0) {
            throw new InvalidArgumentException('Missing service_id');
        }

        $taskType = (string) ($data['task_type'] ?? '');
        if ($taskType === '') {
            $taskType = 'general';
        }

        $details = $data['details'] ?? null;
        $complexity = (int) ($data['complexity'] ?? 2);
        $complexity = max(1, min(5, $complexity));

        $scheduledStartAt = $data['scheduled_start_at'] ?? null;

        // Geofence (Function 15)
        $centerLat = $data['geofence_center_lat'] ?? null;
        $centerLng = $data['geofence_center_lng'] ?? null;
        $radiusMeters = (int) ($data['geofence_radius_meters'] ?? 250);
        $radiusMeters = max(0, $radiusMeters);

        $stmt = $this->pdo->prepare(
            'INSERT INTO visits
              (requested_by_user_id, senior_user_id, assigned_pal_user_id,
               service_id, task_type, details, complexity, scheduled_start_at, status,
               geofence_center_lat, geofence_center_lng, geofence_radius_meters)
             VALUES
              (:requested_by_user_id, :senior_user_id, NULL,
               :service_id, :task_type, :details, :complexity, :scheduled_start_at, :status,
               :geofence_center_lat, :geofence_center_lng, :geofence_radius_meters)'
        );

        $stmt->execute([
            ':requested_by_user_id' => $requestedBy,
            ':senior_user_id' => $seniorUserId,
            ':service_id' => $serviceId,
            ':task_type' => $taskType,
            ':details' => $details,
            ':complexity' => $complexity,
            ':scheduled_start_at' => $scheduledStartAt ?: null,
            ':status' => VisitStatus::REQUESTED,
            ':geofence_center_lat' => $centerLat ?: null,
            ':geofence_center_lng' => $centerLng ?: null,
            ':geofence_radius_meters' => $radiusMeters,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /** @return array<int,array<string,mixed>> */
    public function all(): array
    {
        $stmt = $this->pdo->query(
            'SELECT
               v.*,
               sv.name AS service_name,
               s.display_name AS senior_name,
               p.display_name AS pal_name
             FROM visits v
             JOIN services sv ON sv.id=v.service_id
             JOIN users s ON s.id=v.senior_user_id
             LEFT JOIN users p ON p.id=v.assigned_pal_user_id
             ORDER BY v.id DESC'
        );
        return $stmt->fetchAll();
    }

    /** @return array<string,mixed>|null */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM visits WHERE id=:id');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Update visit details without changing lifecycle status.
     */
    public function update(int $visitId, array $data): void
    {
        $complexity = (int) ($data['complexity'] ?? 2);
        $complexity = max(1, min(5, $complexity));

        $serviceId = (int) ($data['service_id'] ?? 0);
        if ($serviceId <= 0) {
            throw new InvalidArgumentException('Missing service_id');
        }

        $taskType = (string) ($data['task_type'] ?? '');
        $details = $data['details'] ?? null;
        $scheduledStartAt = $data['scheduled_start_at'] ?? null;

        $stmt = $this->pdo->prepare(
            'UPDATE visits
             SET service_id=:service_id,
                 task_type=:task_type,
                 details=:details,
                 complexity=:complexity,
                 scheduled_start_at=:scheduled_start_at,
                 updated_at=NOW()
             WHERE id=:id'
        );
        $stmt->execute([
            ':id' => $visitId,
            ':service_id' => $serviceId,
            ':task_type' => $taskType ?: 'general',
            ':details' => $details,
            ':complexity' => $complexity,
            ':scheduled_start_at' => $scheduledStartAt ?: null,
        ]);
    }

    public function delete(int $visitId): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM visits WHERE id=:id');
        $stmt->execute([':id' => $visitId]);
    }

    /**
     * Transition visit state while enforcing lifecycle rules and actor permissions.
     *
     * Side effects:
     * - LIVE: hold points in escrow (senior deduction) using EscrowServiceInterface
     * - COMPLETED: release escrow points to pal using EscrowServiceInterface
     */
    public function transitionTo(
        int $visitId,
        string $newStatus,
        ?int $assignedPalUserId,
        int $actorUserId,
        callable $actorCanDoTransition
    ): void {
        $stmt = $this->pdo->prepare('SELECT * FROM visits WHERE id=:id');
        $stmt->execute([':id' => $visitId]);
        $visit = $stmt->fetch();
        if (!$visit) {
            throw new RuntimeException('Visit not found');
        }

        $from = (string) ($visit['status'] ?? '');
        $sm = new VisitStateMachine();
        if (!$sm->canTransition($from, $newStatus)) {
            throw new RuntimeException("Invalid visit transition: {$from} -> {$newStatus}");
        }

        if (!$actorCanDoTransition($visit, $newStatus, $actorUserId)) {
            http_response_code(403);
            throw new RuntimeException('Forbidden');
        }

        $updates = ['status' => $newStatus];
        $ts = $sm->timestampForTransition($newStatus);
        foreach ($ts as $col => $marker) {
            $updates[$col] = $marker;
        }

        if ($newStatus === VisitStatus::ACCEPTED) {
            $updates['assigned_pal_user_id'] = $assignedPalUserId;
        }

        // Apply update with NOW() markers.
        $setParts = [];
        $params = [':id' => $visitId];
        foreach ($updates as $col => $value) {
            if ($value === 'NOW()') {
                $setParts[] = "{$col}=NOW()";
            } else {
                $paramKey = ':' . $col;
                $setParts[] = "{$col}={$paramKey}";
                $params[$paramKey] = $value;
            }
        }
        $sql = 'UPDATE visits SET ' . implode(',', $setParts) . ' WHERE id=:id';
        $upd = $this->pdo->prepare($sql);
        $upd->execute($params);

        // Side effects after state update.
        $this->applySideEffectsForTransition((array) $visit, $newStatus);
    }

    private function applySideEffectsForTransition(array $visitBeforeUpdate, string $toStatus): void
    {
        $visitId = (int) ($visitBeforeUpdate['id'] ?? 0);
        $seniorUserId = (int) ($visitBeforeUpdate['senior_user_id'] ?? 0);
        $palUserId = (int) ($visitBeforeUpdate['assigned_pal_user_id'] ?? 0);
        $complexity = (int) ($visitBeforeUpdate['complexity'] ?? 2);

        // subscription tier is needed for senior hold calculation
        $stmt = $this->pdo->prepare('SELECT subscription_tier FROM users WHERE id=:id');
        $stmt->execute([':id' => $seniorUserId]);
        $subscriptionTier = (string) ($stmt->fetchColumn() ?: 'none');

        if ($toStatus === VisitStatus::LIVE) {
            $this->escrowService->holdForLive(
                $visitId,
                $seniorUserId,
                $palUserId > 0 ? $palUserId : null,
                $complexity,
                $subscriptionTier
            );
        }

        if ($toStatus === VisitStatus::COMPLETED) {
            $this->escrowService->releaseForCompletion($visitId);
        }
    }

    /**
     * Geofenced Check-in (Function 15)
     * Pal provides lat/lng; we check if within radius of stored geofence center.
     */
    public function checkInGeofence(
        int $visitId,
        int $palUserId,
        float $checkLat,
        float $checkLng,
        GeofenceCheckerInterface $checker
    ): void {
        $stmt = $this->pdo->prepare('SELECT * FROM visits WHERE id=:id');
        $stmt->execute([':id' => $visitId]);
        $visit = $stmt->fetch();
        if (!$visit) {
            throw new RuntimeException('Visit not found');
        }

        $currentPal = (int) ($visit['assigned_pal_user_id'] ?? 0);
        if ($currentPal !== $palUserId) {
            throw new RuntimeException('Forbidden: pal not assigned to this visit');
        }

        if ((string) ($visit['geofence_status'] ?? 'not_checked') === 'checked') {
            // Idempotent: already checked in successfully.
            return;
        }

        $centerLat = $visit['geofence_center_lat'];
        $centerLng = $visit['geofence_center_lng'];
        $radiusMeters = (int) ($visit['geofence_radius_meters'] ?? 250);

        if ($centerLat === null || $centerLng === null) {
            throw new RuntimeException('Geofence center not configured for this visit');
        }

        $within = $checker->isWithin(
            (float) $centerLat,
            (float) $centerLng,
            $checkLat,
            $checkLng,
            $radiusMeters
        );

        $stmt = $this->pdo->prepare(
            'UPDATE visits
             SET geofence_checkin_lat=:lat,
                 geofence_checkin_lng=:lng,
                 geofence_status=:status,
                 geofence_checked_in_at=CASE WHEN :status="checked" THEN NOW() ELSE geofence_checked_in_at END,
                 updated_at=NOW()
             WHERE id=:id'
        );

        $stmt->execute([
            ':id' => $visitId,
            ':lat' => $checkLat,
            ':lng' => $checkLng,
            ':status' => $within ? 'checked' : 'failed',
        ]);
    }

    public function isGeofenceCheckedIn(int $visitId): bool
    {
        $stmt = $this->pdo->prepare('SELECT geofence_status FROM visits WHERE id=:id');
        $stmt->execute([':id' => $visitId]);
        $status = $stmt->fetchColumn();
        return (string) $status === 'checked';
    }

    /**
     * Panic Button escalation (Function 33)
     * Escalation rule for MVP:
     * - Panic => panic_triggered_at set, escalation_status='escalated'
     */
    public function triggerPanic(int $visitId, int $actorUserId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE visits
             SET panic_triggered_at=NOW(),
                 escalation_status="escalated",
                 updated_at=NOW()
             WHERE id=:id'
        );
        $stmt->execute([':id' => $visitId]);
    }

    /**
     * Welfare Check trigger (MVP): marks escalation pending.
     */
    public function requestWelfareCheck(int $visitId, int $actorUserId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE visits
             SET welfare_check_requested_at=NOW(),
                 escalation_status=CASE
                    WHEN escalation_status="escalated" THEN escalation_status
                    ELSE "pending"
                 END,
                 updated_at=NOW()
             WHERE id=:id'
        );
        $stmt->execute([':id' => $visitId]);
    }

    public function countStats(): array
    {
        $row = $this->pdo->query(
            "SELECT
              (SELECT COUNT(*) FROM visits) AS visits_total,
              (SELECT COUNT(*) FROM visits WHERE status='requested') AS visits_requested"
        )->fetch();

        return $row ?: ['visits_total' => 0, 'visits_requested' => 0];
    }
}


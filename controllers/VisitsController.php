<?php
declare(strict_types=1);

final class VisitsController extends BaseController
{
    public function handle(string $action = 'list'): void
    {
        $pdo = DB::conn();
        $isAdmin = !empty($_SESSION['is_admin'] ?? false);
        $role = (string) ($_SESSION['user_role'] ?? ($_SESSION['role'] ?? 'guest'));
        $palIdFromSession = (int) ($_SESSION['user_id'] ?? 0);
        $isVerifiedPal = !empty($_SESSION['is_verified_pal'] ?? false);

        $isPalPerspective = !$isAdmin && $role === 'pal';
        if ($isPalPerspective && (!$isVerifiedPal || $palIdFromSession <= 0)) {
            http_response_code(403);
            echo 'Forbidden: verified pal required.';
            return;
        }

        $usersModel = new UserModel($pdo);
        $personaFactory = new MemberPersonaFactory($usersModel);

        $pointsEngine = new SilverPointsEngine();
        $ledgerModel = new SilverPointsLedgerModel($pdo);
        $escrowModel = new EscrowModel($pdo);
        $escrowService = new EscrowService($pointsEngine, $ledgerModel, $escrowModel);
        $visitModel = new VisitModel($pdo, $escrowService);

        $serviceModel = new ServiceModel($pdo);
        $services = $serviceModel->all();

        $geoChecker = new HaversineGeofenceChecker();

        // Pal perspective: block raw CRUD actions (create/update/delete) from this controller.
        if ($isPalPerspective && in_array($action, ['create', 'update', 'delete'], true)) {
            http_response_code(403);
            echo 'Forbidden';
            return;
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'create') {
            $body = $this->requestBody();

            $visitId = $visitModel->create([
                'requested_by_user_id' => (int) ($body['requested_by_user_id'] ?? 0),
                'senior_user_id' => (int) ($body['senior_user_id'] ?? 0),
                'service_id' => (int) ($body['service_id'] ?? 0),
                'task_type' => (string) ($body['task_type'] ?? 'general'),
                'details' => $body['details'] ?? null,
                'complexity' => (int) ($body['complexity'] ?? 2),
                'scheduled_start_at' => $body['scheduled_start_at'] ?? null,
                'geofence_center_lat' => $body['geofence_center_lat'] ?? null,
                'geofence_center_lng' => $body['geofence_center_lng'] ?? null,
                'geofence_radius_meters' => (int) ($body['geofence_radius_meters'] ?? 250),
            ]);

            $this->render('visits/list', [
                'title' => 'Visits',
                'message' => 'Visit created. ID=' . htmlspecialchars((string) $visitId),
                'visits' => $visitModel->all(),
                'services' => $services,
            ]);
            return;
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'update') {
            $body = $this->requestBody();
            $visitId = (int) ($body['visit_id'] ?? 0);

            if ($visitId > 0) {
                $visitModel->update($visitId, [
                    'service_id' => (int) ($body['service_id'] ?? 0),
                    'task_type' => (string) ($body['task_type'] ?? ''),
                    'details' => $body['details'] ?? null,
                    'complexity' => (int) ($body['complexity'] ?? 2),
                    'scheduled_start_at' => $body['scheduled_start_at'] ?? null,
                ]);
            }

            $this->render('visits/list', [
                'title' => 'Visits',
                'message' => 'Visit updated.',
                'visits' => $visitModel->all(),
                'services' => $services,
            ]);
            return;
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'delete') {
            $body = $this->requestBody();
            $visitId = (int) ($body['visit_id'] ?? 0);

            if ($visitId > 0) {
                $visitModel->delete($visitId);
            }

            $this->render('visits/list', [
                'title' => 'Visits',
                'message' => 'Visit deleted.',
                'visits' => $visitModel->all(),
                'services' => $services,
            ]);
            return;
        }

        // Function 15: geofenced check-in
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'geofence-checkin') {
            $body = $this->requestBody();
            $visitId = (int) ($body['visit_id'] ?? 0);
            $palId = $isPalPerspective ? $palIdFromSession : (int) ($body['pal_user_id'] ?? 0);
            $lat = (float) ($body['checkin_lat'] ?? 0);
            $lng = (float) ($body['checkin_lng'] ?? 0);

            try {
                if ($visitId <= 0 || $palId <= 0) {
                    throw new RuntimeException('Missing visit_id/pal_user_id.');
                }

                $visitModel->checkInGeofence($visitId, $palId, $lat, $lng, $geoChecker);

                $this->render('visits/list', [
                    'title' => 'Visits',
                    'message' => 'Geofence check-in stored. Status becomes `checked` if within radius.',
                    'visits' => $visitModel->all(),
                    'services' => $services,
                ]);
            } catch (Throwable $e) {
                $this->render('visits/list', [
                    'title' => 'Visits',
                    'message' => 'Error: ' . $e->getMessage(),
                    'visits' => $visitModel->all(),
                    'services' => $services,
                ]);
            }
            return;
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'accept') {
            $body = $this->requestBody();
            $visitId = (int) ($body['visit_id'] ?? 0);
            $palId = $isPalPerspective ? $palIdFromSession : (int) ($body['pal_user_id'] ?? 0);

            try {
                $actor = $usersModel->findById($palId);
                if (!$actor) {
                    throw new RuntimeException('Pal not found.');
                }

                $persona = $personaFactory->fromUser($actor);

                $visitModel->transitionTo(
                    $visitId,
                    VisitStatus::ACCEPTED,
                    $palId,
                    $palId,
                    function (array $visitBefore, string $newStatus, int $actorUserId) use ($persona, $palId): bool {
                        if ($newStatus !== VisitStatus::ACCEPTED) {
                            return false;
                        }
                        if (!$persona->canAcceptVisit()) {
                            return false;
                        }
                        return $actorUserId === $palId;
                    }
                );

                $this->render('visits/list', [
                    'title' => 'Visits',
                    'message' => 'Visit accepted. (Requested -> Accepted)',
                    'visits' => $visitModel->all(),
                    'services' => $services,
                ]);
            } catch (Throwable $e) {
                $this->render('visits/list', [
                    'title' => 'Visits',
                    'message' => 'Error: ' . $e->getMessage(),
                    'visits' => $visitModel->all(),
                    'services' => $services,
                ]);
            }
            return;
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'start-live') {
            $body = $this->requestBody();
            $visitId = (int) ($body['visit_id'] ?? 0);
            $palId = $isPalPerspective ? $palIdFromSession : (int) ($body['pal_user_id'] ?? 0);

            try {
                $actor = $usersModel->findById($palId);
                if (!$actor) {
                    throw new RuntimeException('Pal not found.');
                }
                $persona = $personaFactory->fromUser($actor);

                $visitModel->transitionTo(
                    $visitId,
                    VisitStatus::LIVE,
                    null,
                    $palId,
                    function (array $visitBefore, string $newStatus, int $actorUserId) use ($persona, $palId, $visitModel): bool {
                        if ($newStatus !== VisitStatus::LIVE) {
                            return false;
                        }
                        if (!$persona->canStartVisit()) {
                            return false;
                        }
                        if ((int) ($visitBefore['assigned_pal_user_id'] ?? 0) !== $palId) {
                            return false;
                        }
                        if ($actorUserId !== $palId) {
                            return false;
                        }
                        // Security: Function 15 requires successful geofence check-in before LIVE.
                        return $visitModel->isGeofenceCheckedIn($visitId);
                    }
                );

                $this->render('visits/list', [
                    'title' => 'Visits',
                    'message' => 'Visit started (LIVE). Escrow hold may have been recorded.',
                    'visits' => $visitModel->all(),
                    'services' => $services,
                ]);
            } catch (Throwable $e) {
                $this->render('visits/list', [
                    'title' => 'Visits',
                    'message' => 'Error: ' . $e->getMessage(),
                    'visits' => $visitModel->all(),
                    'services' => $services,
                ]);
            }
            return;
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'complete') {
            $body = $this->requestBody();
            $visitId = (int) ($body['visit_id'] ?? 0);
            $palId = $isPalPerspective ? $palIdFromSession : (int) ($body['pal_user_id'] ?? 0);

            try {
                $actor = $usersModel->findById($palId);
                if (!$actor) {
                    throw new RuntimeException('Pal not found.');
                }
                $persona = $personaFactory->fromUser($actor);

                $visitModel->transitionTo(
                    $visitId,
                    VisitStatus::COMPLETED,
                    null,
                    $palId,
                    function (array $visitBefore, string $newStatus, int $actorUserId) use ($persona, $palId): bool {
                        if ($newStatus !== VisitStatus::COMPLETED) {
                            return false;
                        }
                        if (!$persona->canCompleteVisit()) {
                            return false;
                        }
                        return (int) ($visitBefore['assigned_pal_user_id'] ?? 0) === $palId && $actorUserId === $palId;
                    }
                );

                $this->render('visits/list', [
                    'title' => 'Visits',
                    'message' => 'Visit completed. Escrow released to pal.',
                    'visits' => $visitModel->all(),
                    'services' => $services,
                ]);
            } catch (Throwable $e) {
                $this->render('visits/list', [
                    'title' => 'Visits',
                    'message' => 'Error: ' . $e->getMessage(),
                    'visits' => $visitModel->all(),
                    'services' => $services,
                ]);
            }
            return;
        }

        if ($isPalPerspective) {
            $palId = $palIdFromSession;
            $stmt = $pdo->prepare(
                'SELECT
                   v.*,
                   sv.name AS service_name,
                   s.display_name AS senior_name,
                   p.display_name AS pal_name
                 FROM visits v
                 JOIN services sv ON sv.id=v.service_id
                 JOIN users s ON s.id=v.senior_user_id
                 LEFT JOIN users p ON p.id=v.assigned_pal_user_id
                 WHERE v.status="requested" OR v.assigned_pal_user_id=:palId
                 ORDER BY v.id DESC'
            );
            $stmt->execute([':palId' => $palId]);
            $visits = $stmt->fetchAll();

            $this->render('pal/visits', [
                'title' => 'Upcoming Service Requests',
                'visits' => $visits,
                'palId' => $palId,
            ]);
            return;
        }

        $this->render('visits/list', [
            'title' => 'Visits',
            'visits' => $visitModel->all(),
            'services' => $services,
        ]);
    }
}


<?php
declare(strict_types=1);

final class ServiceRequestController extends BaseController
{
    public function handle(string $action = 'index'): void
    {
        // Role-based perspective enforcement:
        // - Seniors and Family Proxies can create service requests.
        // - Verified Pals should not see or use this feature.
        if (empty($_SESSION['is_admin'] ?? false)) {
            $role = (string) ($_SESSION['user_role'] ?? ($_SESSION['role'] ?? 'guest'));
            if ($role === 'pal') {
                http_response_code(403);
                echo 'Forbidden';
                return;
            }
        }

        $pdo = DB::conn();
        $usersModel = new UserModel($pdo);
        $pointsEngine = new SilverPointsEngine();
        $ledgerModel = new SilverPointsLedgerModel($pdo);
        $escrowModel = new EscrowModel($pdo);
        $escrowService = new EscrowService($pointsEngine, $ledgerModel, $escrowModel);
        $visitModel = new VisitModel($pdo, $escrowService);

        $serviceModel = new ServiceModel($pdo);

        $config = require __DIR__ . '/../config/config.php';
        $baseUrl = $config['app']['base_url'] ?? '';

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'create') {
            $body = $this->requestBody();

            $serviceId = (int) ($body['service_id'] ?? 0);
            $taskType = (string) ($body['task_type'] ?? '');
            $complexity = (int) ($body['complexity'] ?? 2);
            $seniorUserId = (int) ($body['senior_user_id'] ?? 0);
            $scheduledStartAt = $body['scheduled_start_at'] ?? null;
            $geofenceCenterLat = $body['geofence_center_lat'] ?? null;
            $geofenceCenterLng = $body['geofence_center_lng'] ?? null;
            $geofenceRadiusMeters = (int) ($body['geofence_radius_meters'] ?? 250);

            if ($seniorUserId <= 0) {
                $this->render('service_request/form', [
                    'title' => 'Service Request',
                    'baseUrl' => $baseUrl,
                    'message' => 'Missing or invalid Senior ID.',
                ]);
                return;
            }
            $user = $usersModel->findById($seniorUserId);
            if (!$user) {
                $this->render('service_request/form', [
                    'title' => 'Service Request',
                    'baseUrl' => $baseUrl,
                    'message' => 'Senior not found. Create a user first.',
                ]);
                return;
            }

            if ($serviceId <= 0) {
                $this->render('service_request/form', [
                    'title' => 'Service Request',
                    'baseUrl' => $baseUrl,
                    'services' => $serviceModel->allActive(),
                    'message' => 'Missing service selection.',
                ]);
                return;
            }

            // Map task_type => service_type + details field.
            $details = null;
            $taskTypeValue = $taskType;

            $detailsKeys = [
                'errand' => 'details_errand',
                'meal' => 'details_meal',
                'tech_help' => 'details_tech_help',
                'transport' => 'details_transport',
            ];

            if (isset($detailsKeys[$taskType])) {
                $details = (string) ($body[$detailsKeys[$taskType]] ?? '');
            }

            $visitId = $visitModel->create([
                'requested_by_user_id' => $seniorUserId,
                'senior_user_id' => $seniorUserId,
                'service_id' => $serviceId,
                'task_type' => $taskTypeValue,
                'details' => $details,
                'complexity' => $complexity,
                'scheduled_start_at' => $scheduledStartAt ?: null,
                'geofence_center_lat' => $geofenceCenterLat !== null ? (float) $geofenceCenterLat : null,
                'geofence_center_lng' => $geofenceCenterLng !== null ? (float) $geofenceCenterLng : null,
                'geofence_radius_meters' => $geofenceRadiusMeters,
            ]);

            $this->render('service_request/form', [
                'title' => 'Service Request',
                'message' => 'Service request created. Visit ID: ' . htmlspecialchars((string)$visitId),
                'services' => $serviceModel->allActive(),
            ]);
            return;
        }

        $this->render('service_request/form', [
            'title' => 'Service Request',
            'services' => $serviceModel->allActive(),
        ]);
    }
}


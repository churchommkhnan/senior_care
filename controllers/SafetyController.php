<?php
declare(strict_types=1);

final class SafetyController extends BaseController
{
    public function handle(string $action = 'panic'): void
    {
        $pdo = DB::conn();
        $usersModel = new UserModel($pdo);
        $personaFactory = new MemberPersonaFactory($usersModel);

        $pointsEngine = new SilverPointsEngine();
        $ledgerModel = new SilverPointsLedgerModel($pdo);
        $escrowModel = new EscrowModel($pdo);
        $escrowService = new EscrowService($pointsEngine, $ledgerModel, $escrowModel);
        $visitModel = new VisitModel($pdo, $escrowService);

        $serviceModel = new ServiceModel($pdo);
        $services = $serviceModel->all();

        $body = $this->requestBody();
        $visitId = (int) ($body['visit_id'] ?? 0);
        $actorUserId = (int) ($body['actor_user_id'] ?? 0);

        $message = null;
        if ($visitId <= 0 || $actorUserId <= 0) {
            $message = 'Missing visit_id or actor_user_id.';
        } else {
            $visit = $visitModel->findById($visitId);
            $actor = $usersModel->findById($actorUserId);

            if (!$visit) {
                $message = 'Visit not found.';
            } elseif (!$actor) {
                $message = 'Actor user not found.';
            } else {
                $persona = $personaFactory->fromUser($actor);

                try {
                    if ($action === 'panic') {
                        if (!$persona->canTriggerPanic()) {
                            throw new RuntimeException('Forbidden: persona cannot trigger panic.');
                        }
                        $visitModel->triggerPanic($visitId, $actorUserId);
                        $message = 'Panic Button triggered. Escalation status moved to escalated.';
                    } elseif ($action === 'welfare') {
                        if (!$persona->canRequestWelfareCheck()) {
                            throw new RuntimeException('Forbidden: persona cannot request welfare check.');
                        }
                        $visitModel->requestWelfareCheck($visitId, $actorUserId);
                        $message = 'Welfare Check requested. Escalation status moved to pending.';
                    } else {
                        $message = 'Unknown safety action.';
                    }
                } catch (Throwable $e) {
                    $message = 'Error: ' . $e->getMessage();
                }
            }
        }

        // Redirect-ish render list with updated data.
        $this->render('visits/list', [
            'title' => 'Visits',
            'message' => $message,
            'visits' => $visitModel->all(),
            'services' => $services,
        ]);
    }
}


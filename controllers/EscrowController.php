<?php
declare(strict_types=1);

final class EscrowController extends BaseController
{
    public function handle(string $action = 'list'): void
    {
        $pdo = DB::conn();
        $escrowModel = new EscrowModel($pdo);
        $usersModel = new UserModel($pdo);

        $visitModel = new class($pdo) {
            public function __construct(private PDO $pdo) {}
            public function allIds(): array {
                $stmt = $this->pdo->query('SELECT id FROM visits ORDER BY id DESC LIMIT 200');
                return $stmt->fetchAll();
            }
        };

        if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $body = $this->requestBody();
            $escrowModel->createHold([
                'visit_id' => (int) ($body['visit_id'] ?? 0),
                'senior_user_id' => (int) ($body['senior_user_id'] ?? 0),
                'pal_user_id' => (int) ($body['pal_user_id'] ?? 0) ?: null,
                'hold_points' => (int) ($body['hold_points'] ?? 0),
                'hold_hours' => (float) ($body['hold_hours'] ?? 0),
                'status' => (string) ($body['status'] ?? 'holding'),
            ]);

            $this->render('escrows/list', [
                'title' => 'Escrow Holds',
                'escrows' => $escrowModel->allWithNames(100),
                'users' => $usersModel->all(),
                'visits' => $visitModel->allIds(),
                'message' => 'Escrow hold created.',
                'editEscrow' => null,
            ]);
            return;
        }

        if ($action === 'edit') {
            $params = $this->routeParams();
            $id = isset($params['id']) ? (int) $params['id'] : 0;
            $escrow = $id > 0 ? $escrowModel->findById($id) : null;

            $this->render('escrows/list', [
                'title' => 'Edit Escrow Hold',
                'escrows' => $escrowModel->allWithNames(100),
                'users' => $usersModel->all(),
                'visits' => $visitModel->allIds(),
                'message' => $escrow ? null : 'Escrow not found.',
                'editEscrow' => $escrow,
            ]);
            return;
        }

        if ($action === 'update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $body = $this->requestBody();
            $id = (int) ($body['id'] ?? 0);
            if ($id > 0) {
                $escrowModel->update($id, [
                    'visit_id' => (int) ($body['visit_id'] ?? 0),
                    'senior_user_id' => (int) ($body['senior_user_id'] ?? 0),
                    'pal_user_id' => (int) ($body['pal_user_id'] ?? 0) ?: null,
                    'hold_points' => (int) ($body['hold_points'] ?? 0),
                    'hold_hours' => (float) ($body['hold_hours'] ?? 0),
                    'status' => (string) ($body['status'] ?? 'holding'),
                ]);
            }

            $this->render('escrows/list', [
                'title' => 'Escrow Holds',
                'escrows' => $escrowModel->allWithNames(100),
                'users' => $usersModel->all(),
                'visits' => $visitModel->allIds(),
                'message' => 'Escrow updated.',
                'editEscrow' => null,
            ]);
            return;
        }

        if ($action === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $body = $this->requestBody();
            $id = (int) ($body['id'] ?? 0);
            if ($id > 0) {
                $escrowModel->delete($id);
            }

            $this->render('escrows/list', [
                'title' => 'Escrow Holds',
                'escrows' => $escrowModel->allWithNames(100),
                'users' => $usersModel->all(),
                'visits' => $visitModel->allIds(),
                'message' => 'Escrow deleted.',
                'editEscrow' => null,
            ]);
            return;
        }

        $this->render('escrows/list', [
            'title' => 'Escrow Holds',
            'escrows' => $escrowModel->allWithNames(100),
            'users' => $usersModel->all(),
            'visits' => $visitModel->allIds(),
            'message' => null,
            'editEscrow' => null,
        ]);
    }
}


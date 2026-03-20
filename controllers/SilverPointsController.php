<?php
declare(strict_types=1);

final class SilverPointsController extends BaseController
{
    public function handle(string $action = 'list'): void
    {
        $pdo = DB::conn();
        $ledgerModel = new SilverPointsLedgerModel($pdo);
        $usersModel = new UserModel($pdo);
        $isAdmin = !empty($_SESSION['is_admin'] ?? false);
        $role = (string) ($_SESSION['user_role'] ?? ($_SESSION['role'] ?? 'guest'));
        $userId = (int) ($_SESSION['user_id'] ?? 0);

        // Pal (verified) and other non-admin users: show own ledger only (no CRUD UI).
        if (!$isAdmin && $userId > 0 && $role !== '') {
            $entries = $ledgerModel->entriesByUser($userId, 100);
            $balance = 0;
            foreach ($entries as $e) {
                $balance += (int) ($e['points_delta'] ?? 0);
            }

            $this->render('pal/silverpoints', [
                'title' => 'SilverPoints',
                'entries' => $entries,
                'balance' => $balance,
                'userId' => $userId,
            ]);
            return;
        }

        if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $body = $this->requestBody();
            $ledgerModel->createEntry([
                'user_id' => (int) ($body['user_id'] ?? 0),
                'related_visit_id' => $body['related_visit_id'] ?: null,
                'points_delta' => (int) ($body['points_delta'] ?? 0),
                'entry_type' => (string) ($body['entry_type'] ?? 'deduction'),
                'reason' => $body['reason'] ?? 'Manual ledger entry',
                'complexity' => $body['complexity'] ?: null,
                'subscription_tier' => $body['subscription_tier'] ?? null,
            ]);
            $userId = (int) ($body['user_id'] ?? 0);
            $this->render('silverpoints/list', [
                'title' => 'SilverPoints Ledger',
                'message' => 'Ledger entry created.',
                'entries' => $userId > 0 ? $ledgerModel->entriesByUser($userId, 100) : [],
                'users' => $usersModel->all(),
                'selectedUserId' => $userId,
                'editEntry' => null,
            ]);
            return;
        }

        if ($action === 'edit') {
            $params = $this->routeParams();
            $id = isset($params['id']) ? (int)$params['id'] : 0;
            $entry = $id > 0 ? $ledgerModel->findById($id) : null;
            $selectedUserId = (int) (($entry['user_id'] ?? 0) ?: 0);
            $this->render('silverpoints/list', [
                'title' => 'Edit SilverPoints Entry',
                'message' => $entry ? null : 'Ledger entry not found.',
                'entries' => $selectedUserId > 0 ? $ledgerModel->entriesByUser($selectedUserId, 100) : [],
                'users' => $usersModel->all(),
                'selectedUserId' => $selectedUserId,
                'editEntry' => $entry,
            ]);
            return;
        }

        if ($action === 'update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $body = $this->requestBody();
            $id = (int) ($body['id'] ?? 0);
            if ($id > 0) {
                $ledgerModel->updateEntry($id, [
                    'user_id' => (int) ($body['user_id'] ?? 0),
                    'related_visit_id' => $body['related_visit_id'] ?: null,
                    'points_delta' => (int) ($body['points_delta'] ?? 0),
                    'entry_type' => (string) ($body['entry_type'] ?? 'deduction'),
                    'reason' => $body['reason'] ?? 'Manual ledger entry',
                    'complexity' => $body['complexity'] ?: null,
                    'subscription_tier' => $body['subscription_tier'] ?? null,
                ]);
            }
            $userId = (int) ($body['user_id'] ?? 0);
            $this->render('silverpoints/list', [
                'title' => 'SilverPoints Ledger',
                'message' => 'Ledger entry updated.',
                'entries' => $userId > 0 ? $ledgerModel->entriesByUser($userId, 100) : [],
                'users' => $usersModel->all(),
                'selectedUserId' => $userId,
                'editEntry' => null,
            ]);
            return;
        }

        if ($action === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $body = $this->requestBody();
            $id = (int) ($body['id'] ?? 0);
            $userId = (int) ($body['user_id'] ?? 0);
            if ($id > 0) {
                $ledgerModel->deleteEntry($id);
            }
            $this->render('silverpoints/list', [
                'title' => 'SilverPoints Ledger',
                'message' => 'Ledger entry deleted.',
                'entries' => $userId > 0 ? $ledgerModel->entriesByUser($userId, 100) : [],
                'users' => $usersModel->all(),
                'selectedUserId' => $userId,
                'editEntry' => null,
            ]);
            return;
        }

        // Default list view
        $selectedUserId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : (int)($_GET['user_id'] ?? 0);
        $entries = $selectedUserId > 0 ? $ledgerModel->entriesByUser($selectedUserId, 100) : [];

        $this->render('silverpoints/list', [
            'title' => 'SilverPoints Ledger',
            'message' => null,
            'entries' => $entries,
            'users' => $usersModel->all(),
            'selectedUserId' => $selectedUserId,
            'editEntry' => null,
        ]);
    }
}


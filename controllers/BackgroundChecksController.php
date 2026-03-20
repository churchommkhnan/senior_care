<?php
declare(strict_types=1);

final class BackgroundChecksController extends BaseController
{
    public function handle(string $action = 'list'): void
    {
        $pdo = DB::conn();
        $model = new BackgroundCheckModel($pdo);
        $usersModel = new UserModel($pdo);
        $isAdmin = !empty($_SESSION['is_admin'] ?? false);
        $role = (string) ($_SESSION['user_role'] ?? ($_SESSION['role'] ?? 'guest'));
        $userId = (int) ($_SESSION['user_id'] ?? 0);

        // Pal (and other non-admin users): show their own background checks only, no CRUD.
        if (!$isAdmin && $role === 'pal' && $userId > 0) {
            $this->render('pal/background_check', [
                'title' => 'Background Check Status',
                'background_checks' => $model->byUser($userId),
            ]);
            return;
        }

        if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $body = $this->requestBody();
            $model->create([
                'user_id' => (int) ($body['user_id'] ?? 0),
                'status' => (string) ($body['status'] ?? 'pending'),
                'provider_reference' => $body['provider_reference'] ?? null,
                'completed_at' => $body['completed_at'] ?: null,
            ]);

            $this->render('background_checks/list', [
                'title' => 'Background Checks',
                'background_checks' => $model->all(),
                'users' => $usersModel->all(),
                'message' => 'Background check created.',
            ]);
            return;
        }

        if ($action === 'edit') {
            $params = $this->routeParams();
            $id = isset($params['id']) ? (int)$params['id'] : 0;
            $bg = $id > 0 ? $model->findById($id) : null;
            $this->render('background_checks/edit', [
                'title' => 'Edit Background Check',
                'background_check' => $bg,
                'users' => $usersModel->all(),
                'message' => $bg ? null : 'Background check not found.',
            ]);
            return;
        }

        if ($action === 'update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $body = $this->requestBody();
            $id = (int) ($body['id'] ?? 0);
            if ($id > 0) {
                $model->update($id, [
                    'status' => (string) ($body['status'] ?? 'pending'),
                    'provider_reference' => $body['provider_reference'] ?? null,
                    'completed_at' => $body['completed_at'] ?: null,
                ]);
            }
            $this->render('background_checks/list', [
                'title' => 'Background Checks',
                'background_checks' => $model->all(),
                'users' => $usersModel->all(),
                'message' => 'Background check updated.',
            ]);
            return;
        }

        if ($action === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $body = $this->requestBody();
            $id = (int) ($body['id'] ?? 0);
            if ($id > 0) {
                $model->delete($id);
            }
            $this->render('background_checks/list', [
                'title' => 'Background Checks',
                'background_checks' => $model->all(),
                'users' => $usersModel->all(),
                'message' => 'Background check deleted.',
            ]);
            return;
        }

        $this->render('background_checks/list', [
            'title' => 'Background Checks',
            'background_checks' => $model->all(),
            'users' => $usersModel->all(),
        ]);
    }
}


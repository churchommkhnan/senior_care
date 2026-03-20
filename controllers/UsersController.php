<?php
declare(strict_types=1);

final class UsersController extends BaseController
{
    public function handle(string $action = 'list'): void
    {
        // Only admin can manage users (create/edit/delete).
        if (empty($_SESSION['is_admin'] ?? false)) {
            http_response_code(403);
            echo 'Forbidden';
            return;
        }

        $pdo = DB::conn();
        $model = new UserModel($pdo);

        if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $body = $this->requestBody();
            $id = $model->create([
                'display_name' => $body['display_name'] ?? '',
                'role' => $body['role'] ?? 'senior',
                'kyc_status' => $body['kyc_status'] ?? 'pending',
                'subscription_tier' => $body['subscription_tier'] ?? 'none',
                'email' => $body['email'] ?? '',
                'password' => $body['password'] ?? '',
            ]);

            $this->render('users/list', [
                'title' => 'Users',
                'message' => 'User created. ID=' . htmlspecialchars((string)$id),
                'users' => $model->all(),
            ]);
            return;
        }

        if ($action === 'edit') {
            $params = $this->routeParams();
            $id = isset($params['id']) ? (int) $params['id'] : 0;
            $user = $id > 0 ? $model->findById($id) : null;

            $this->render('users/edit', [
                'title' => 'Edit User',
                'user' => $user,
                'message' => $user ? null : 'User not found.',
            ]);
            return;
        }

        if ($action === 'update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $body = $this->requestBody();
            $id = (int) ($body['id'] ?? 0);
            if ($id <= 0) {
                $this->render('users/edit', [
                    'title' => 'Edit User',
                    'message' => 'Missing user ID.',
                    'user' => [],
                ]);
                return;
            }

            $model->update($id, [
                'display_name' => $body['display_name'] ?? '',
                'role' => $body['role'] ?? 'senior',
                'kyc_status' => $body['kyc_status'] ?? 'pending',
                'subscription_tier' => $body['subscription_tier'] ?? 'none',
                'email' => $body['email'] ?? '',
                'password' => $body['password'] ?? '',
            ]);

            $this->render('users/list', [
                'title' => 'Users',
                'message' => 'User updated.',
                'users' => $model->all(),
            ]);
            return;
        }

        if ($action === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $body = $this->requestBody();
            $id = (int) ($body['id'] ?? 0);
            if ($id > 0) {
                $model->delete($id);
            }
            $this->render('users/list', [
                'title' => 'Users',
                'message' => 'User deleted.',
                'users' => $model->all(),
            ]);
            return;
        }

        $this->render('users/list', [
            'title' => 'Users',
            'users' => $model->all(),
        ]);
    }
}


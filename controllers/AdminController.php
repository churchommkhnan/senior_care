<?php
declare(strict_types=1);

final class AdminController extends BaseController
{
    private function baseUrl(): string
    {
        static $baseUrl = null;
        if ($baseUrl !== null) {
            return $baseUrl;
        }

        $config = require __DIR__ . '/../config/config.php';
        $baseUrl = (string) ($config['app']['base_url'] ?? '');
        return $baseUrl;
    }

    private function redirect(string $pathOrUrl): void
    {
        header('Location: ' . $pathOrUrl);
        exit;
    }

    public function pending(string $action = 'index'): void
    {
        if (empty($_SESSION['is_admin'] ?? false)) {
            http_response_code(403);
            echo 'Forbidden';
            return;
        }

        $pdo = DB::conn();
        $model = new UserModel($pdo);

        if (in_array($action, ['approve', 'reject'], true) && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $body = $this->requestBody();
            $id = (int) ($body['id'] ?? 0);

            if ($id > 0) {
                $status = $action === 'approve' ? 'verified' : 'rejected';
                $model->setKycStatus($id, $status);
            }

            $this->redirect(rtrim($this->baseUrl(), '/') . '/?r=admin-pending');
            return;
        }

        $users = $model->pendingUsers();

        $this->render('admin/pending', [
            'title' => 'Admin Pending',
            'users' => $users,
        ]);
    }
}


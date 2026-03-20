<?php
declare(strict_types=1);

final class ServicesController extends BaseController
{
    public function handle(string $action = 'list'): void
    {
        $pdo = DB::conn();
        $model = new ServiceModel($pdo);

        if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $body = $this->requestBody();
            $id = $model->create([
                'name' => (string) ($body['name'] ?? ''),
                'description' => $body['description'] ?? null,
                'is_active' => (int) ($body['is_active'] ?? 1),
            ]);

            $this->render('services/list', [
                'title' => 'Services',
                'services' => $model->all(),
                'message' => 'Service created. ID=' . htmlspecialchars((string) $id),
            ]);
            return;
        }

        if ($action === 'edit') {
            $params = $this->routeParams();
            $id = isset($params['id']) ? (int) $params['id'] : 0;
            $service = $id > 0 ? $model->findById($id) : null;

            $this->render('services/edit', [
                'title' => 'Edit Service',
                'service' => $service,
                'message' => $service ? null : 'Service not found.',
            ]);
            return;
        }

        if ($action === 'update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $body = $this->requestBody();
            $id = (int) ($body['id'] ?? 0);
            if ($id > 0) {
                $model->update($id, [
                    'name' => (string) ($body['name'] ?? ''),
                    'description' => $body['description'] ?? null,
                    'is_active' => (int) ($body['is_active'] ?? 1),
                ]);
            }

            $this->render('services/list', [
                'title' => 'Services',
                'services' => $model->all(),
                'message' => 'Service updated.',
            ]);
            return;
        }

        if ($action === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $body = $this->requestBody();
            $id = (int) ($body['id'] ?? 0);
            if ($id > 0) {
                $model->delete($id);
            }

            $this->render('services/list', [
                'title' => 'Services',
                'services' => $model->all(),
                'message' => 'Service deleted.',
            ]);
            return;
        }

        $this->render('services/list', [
            'title' => 'Services',
            'services' => $model->all(),
        ]);
    }
}


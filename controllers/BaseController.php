<?php
declare(strict_types=1);

/**
 * Base controller: shared rendering + JSON + request parsing helpers.
 *
 * Designed for CS251 "pure PHP OOP + MVC" (no Laravel/Symfony).
 */
abstract class BaseController
{
    /**
     * App base URL for views/assets.
     */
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

    /**
     * Render a view inside the shared layout.
     *
     * @param string $view Path-like view name (e.g. 'dashboard/index').
     * @param array<string,mixed> $data Data to expose to the view.
     */
    protected function render(string $view, array $data = []): void
    {
        $layout = __DIR__ . '/../views/layout.php';
        $viewFile = __DIR__ . '/../views/' . $view . '.php';

        if (!is_file($layout)) {
            http_response_code(500);
            echo 'Missing layout.php';
            return;
        }
        if (!is_file($viewFile)) {
            http_response_code(404);
            echo 'Missing view: ' . htmlspecialchars($view);
            return;
        }

        $contentView = $viewFile;
        $baseUrl = $this->baseUrl();
        $data['baseUrl'] = $baseUrl;
        extract($data, EXTR_SKIP);

        require $layout;
    }

    /**
     * Send JSON response with correct headers.
     *
     * @param mixed $payload
     */
    protected function json($payload, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Read request payload from either JSON body or form fields.
     *
     * @return array<string,mixed>
     */
    protected function requestBody(): array
    {
        $contentType = $_SERVER['CONTENT_TYPE'] ?? ($_SERVER['HTTP_CONTENT_TYPE'] ?? '');
        $raw = file_get_contents('php://input') ?: '';

        // JSON request
        if (stripos($contentType, 'application/json') !== false) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        // Fallback to form fields
        return array_merge($_GET, $_POST);
    }

    /**
     * Convenience: route parameters from query string (e.g. ?id=123).
     *
     * @return array<string,string|null>
     */
    protected function routeParams(): array
    {
        return [
            'id' => isset($_GET['id']) ? (string) $_GET['id'] : null,
            'action' => isset($_GET['action']) ? (string) $_GET['action'] : null,
        ];
    }

    /**
     * Enforces authentication/role checks.
     *
     * For CS251 scaffolding we do not implement full session auth yet.
     * Instead, controllers can require a role via `X-Role` header for JSON flows.
     *
     * @throws RuntimeException when unauthorized.
     */
    protected function requireRole(string $requiredRole): void
    {
        $role = $_SERVER['HTTP_X_ROLE'] ?? null;
        if ($role === null) {
            // Non-JSON browser flows: allow if a `role` query param is provided.
            $role = $_GET['role'] ?? null;
        }

        if ($role !== $requiredRole) {
            http_response_code(403);
            $this->json(['error' => 'Forbidden: role mismatch'], 403);
            exit;
        }
    }
}


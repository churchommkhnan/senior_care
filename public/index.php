<?php
declare(strict_types=1);

// Hide non-fatal warnings/notices from the UI (but keep error_reporting).
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/../config/autoload.php';

$config = require __DIR__ . '/../config/config.php';
$baseUrl = $config['app']['base_url'];
date_default_timezone_set($config['app']['timezone'] ?? 'UTC');

// Simple route switch (course scaffold).
$route = isset($_GET['r']) ? (string) $_GET['r'] : 'dashboard';
$action = isset($_GET['action']) ? (string) $_GET['action'] : 'index';

// Controllers
$controller = null;
switch ($route) {
    case 'dashboard':
        $controller = new DashboardController();
        $controller->index($action);
        break;
    case 'home':
        // Admin sees pending approvals on Home.
        if (!empty($_SESSION['is_admin'] ?? false)) {
            $controller = new AdminController();
            $controller->pending($action);
        } else {
            $controller = new HomeController();
            $controller->index($action);
        }
        break;
    case 'service-request':
        $controller = new ServiceRequestController();
        $controller->handle($action);
        break;
    case 'pal-discovery':
        $controller = new PalDiscoveryController();
        $controller->index();
        break;
    case 'users':
        $controller = new UsersController();
        $controller->handle($action);
        break;
    case 'visits':
        $controller = new VisitsController();
        $controller->handle($action);
        break;
    case 'safety':
        $controller = new SafetyController();
        $controller->handle($action);
        break;
    case 'badges':
        $controller = new SkillBadgesController();
        $controller->handle($action);
        break;
    case 'background-checks':
        $controller = new BackgroundChecksController();
        $controller->handle($action);
        break;
    case 'silverpoints':
        $controller = new SilverPointsController();
        $controller->handle($action);
        break;
    case 'services':
        $controller = new ServicesController();
        $controller->handle($action);
        break;
    case 'escrows':
        $controller = new EscrowController();
        $controller->handle($action);
        break;
    case 'login':
        $controller = new AuthController();
        $controller->handleLogin();
        break;
    case 'logout':
        $controller = new AuthController();
        $controller->logout();
        break;
    case 'register':
        $controller = new AuthController();
        $controller->handleRegister();
        break;
    case 'admin-pending':
        $controller = new AdminController();
        $controller->pending($action);
        break;
    case 'about':
        $controller = new PagesController();
        $controller->about();
        break;
    case 'safety-info':
        $controller = new PagesController();
        $controller->safetyInfo();
        break;
    default:
        http_response_code(404);
        echo 'Unknown route: ' . htmlspecialchars($route);
        break;
}


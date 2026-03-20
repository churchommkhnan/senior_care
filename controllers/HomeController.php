<?php
declare(strict_types=1);

final class HomeController extends BaseController
{
    public function index(string $action = 'index'): void
    {
        $pdo = DB::conn();

        // Prefer session context (real website), fallback to query params (older pages).
        $sessionUserId = (int) ($_SESSION['user_id'] ?? 0);
        $sessionRole = (string) ($_SESSION['user_role'] ?? ($_SESSION['role'] ?? ''));

        $userId = $sessionUserId > 0 ? $sessionUserId : (int) ($_GET['user_id'] ?? 0);
        $roleFromParam = (string) ($_GET['role'] ?? '');

        $role = $sessionRole !== '' ? $sessionRole : ($roleFromParam ?: 'senior');
        if ($userId > 0 && $sessionRole === '') {
            $stmt = $pdo->prepare('SELECT role FROM users WHERE id=:id');
            $stmt->execute([':id' => $userId]);
            $role = (string) ($stmt->fetchColumn() ?: $role);
        }

        $mode = $role === 'pal' ? 'pal' : 'senior';

        // Dashboard-style stats
        $stats = ['visits_total' => 0, 'visits_requested' => 0, 'ledger_entries' => 0];
        if ($mode === 'senior') {
            if ($userId > 0) {
                $stmt = $pdo->prepare(
                    "SELECT
                      (SELECT COUNT(*) FROM visits WHERE senior_user_id=:uid) AS visits_total,
                      (SELECT COUNT(*) FROM visits WHERE senior_user_id=:uid AND status='requested') AS visits_requested,
                      (SELECT COUNT(*) FROM silver_points_ledger WHERE user_id=:uid) AS ledger_entries"
                );
                $stmt->execute([':uid' => $userId]);
                $stats = $stmt->fetch() ?: $stats;
            } else {
                $stats = $pdo->query(
                    "SELECT
                      (SELECT COUNT(*) FROM visits) AS visits_total,
                      (SELECT COUNT(*) FROM visits WHERE status='requested') AS visits_requested,
                      (SELECT COUNT(*) FROM silver_points_ledger) AS ledger_entries"
                )->fetch() ?: $stats;
            }
        } else {
            if ($userId > 0) {
                $stmt = $pdo->prepare(
                    "SELECT
                      (SELECT COUNT(*) FROM visits WHERE assigned_pal_user_id=:uid) AS visits_total,
                      (SELECT COUNT(*) FROM visits WHERE assigned_pal_user_id=:uid AND status IN ('accepted','live')) AS visits_requested,
                      (SELECT COUNT(*) FROM silver_points_ledger WHERE user_id=:uid AND entry_type='escrow_release') AS ledger_entries"
                );
                $stmt->execute([':uid' => $userId]);
                $stats = $stmt->fetch() ?: $stats;
            } else {
                $stats = $pdo->query(
                    "SELECT
                      (SELECT COUNT(*) FROM visits) AS visits_total,
                      (SELECT COUNT(*) FROM visits WHERE status IN ('accepted','live')) AS visits_requested,
                      (SELECT COUNT(*) FROM silver_points_ledger) AS ledger_entries"
                )->fetch() ?: $stats;
            }
        }

        $serviceModel = new ServiceModel($pdo);
        $services = $serviceModel->allActive();

        $this->render('home/index', [
            'title' => 'Home',
            'mode' => $mode,
            'stats' => $stats,
            'user_id' => $userId,
            'role' => $role,
            'services' => $services,
        ]);
    }
}


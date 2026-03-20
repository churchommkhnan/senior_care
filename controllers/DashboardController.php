<?php
declare(strict_types=1);

final class DashboardController extends BaseController
{
    public function index(string $action = 'index'): void
    {
        $pdo = DB::conn();

        $userId = (int) ($_GET['user_id'] ?? 0);
        $roleFromParam = (string) ($_GET['role'] ?? '');

        $role = $roleFromParam ?: 'senior';
        if ($userId > 0) {
            $stmt = $pdo->prepare('SELECT role FROM users WHERE id=:id');
            $stmt->execute([':id' => $userId]);
            $role = (string) ($stmt->fetchColumn() ?: $role);
        }

        $dashboardMode = $role === 'pal' ? 'pal' : 'senior';

        $stats = ['visits_total' => 0, 'visits_requested' => 0, 'ledger_entries' => 0];
        if ($dashboardMode === 'senior') {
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
            // Pal dashboard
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

        $this->render('dashboard/index', [
            'title' => $dashboardMode === 'pal' ? 'Pal Dashboard' : 'Senior Dashboard',
            'dashboard_mode' => $dashboardMode,
            'stats' => $stats,
            'user_id' => $userId,
            'role' => $role,
        ]);
    }
}


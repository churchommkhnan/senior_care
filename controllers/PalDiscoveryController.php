<?php
declare(strict_types=1);

final class PalDiscoveryController extends BaseController
{
    public function index(): void
    {
        // Role-based perspective enforcement:
        // - Seniors and Family Proxies can browse verified pals.
        // - Pals should not access Pal Discovery.
        if (empty($_SESSION['is_admin'] ?? false)) {
            $role = (string) ($_SESSION['user_role'] ?? ($_SESSION['role'] ?? 'guest'));
            if ($role === 'pal') {
                http_response_code(403);
                echo 'Forbidden';
                return;
            }
        }

        $pdo = DB::conn();
        $usersModel = new UserModel($pdo);
        $badgesModel = new SkillBadgeModel($pdo);

        $selectedBadgeId = isset($_GET['skill_badge_id']) ? (int) $_GET['skill_badge_id'] : 0;
        $seniorUserId = isset($_GET['senior_user_id']) ? (int) $_GET['senior_user_id'] : 1;

        $badges = $badgesModel->allBadges();

        $senior = $usersModel->findById($seniorUserId);
        if (!$senior) {
            $this->render('pal_discovery/index', [
                'title' => 'Pal Discovery',
                'message' => 'Senior not found. Create a user first.',
                'badges' => $badges,
                'selectedBadgeId' => $selectedBadgeId,
                'seniorUserId' => $seniorUserId,
                'pals' => [],
            ]);
            return;
        }

        // Fetch candidate pals (kyc verified). Then enforce Background check in PHP.
        $stmt = $pdo->prepare(
            "SELECT * FROM users WHERE role='pal' AND kyc_status='verified' ORDER BY id DESC"
        );
        $stmt->execute();
        $palRows = $stmt->fetchAll();

        $pals = [];
        foreach ($palRows as $pal) {
            $palId = (int) ($pal['id'] ?? 0);
            if ($palId <= 0) {
                continue;
            }
            if (!$usersModel->isVerifiedPal($palId)) {
                continue;
            }

            $palBadges = $badgesModel->badgesForUser($palId);
            if ($selectedBadgeId > 0) {
                $has = false;
                foreach ($palBadges as $b) {
                    if ((int) $b['badge_id'] === $selectedBadgeId) {
                        $has = true;
                        break;
                    }
                }
                if (!$has) {
                    continue;
                }
            }

            $affinity = $badgesModel->affinityScore($seniorUserId, $palId);

            $pals[] = [
                'id' => $palId,
                'display_name' => $pal['display_name'] ?? ('Pal #' . $palId),
                'affinity_score' => $affinity,
                'badges' => $palBadges,
            ];
        }

        // Sort by affinity descending.
        usort($pals, function ($a, $b) {
            return (int) ($b['affinity_score'] ?? 0) <=> (int) ($a['affinity_score'] ?? 0);
        });

        $this->render('pal_discovery/index', [
            'title' => 'Pal Discovery',
            'message' => empty($pals) ? null : 'Showing verified pals by skill overlap.',
            'badges' => $badges,
            'selectedBadgeId' => $selectedBadgeId,
            'seniorUserId' => $seniorUserId,
            'pals' => $pals,
        ]);
    }
}


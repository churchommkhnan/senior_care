<?php
declare(strict_types=1);

final class SkillBadgesController extends BaseController
{
    public function handle(string $action = 'list'): void
    {
        $pdo = DB::conn();
        $badgeModel = new SkillBadgeModel($pdo);
        $userModel = new UserModel($pdo);

        if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $body = $this->requestBody();
            $id = $badgeModel->createBadge([
                'name' => $body['name'] ?? '',
                'description' => $body['description'] ?? null,
            ]);

            $this->render('badges/list', [
                'title' => 'Skill Badges',
                'badges' => $badgeModel->allBadges(),
                'users' => $userModel->all(),
                'message' => 'Badge created. ID=' . htmlspecialchars((string)$id),
            ]);
            return;
        }

        if ($action === 'edit') {
            $params = $this->routeParams();
            $id = isset($params['id']) ? (int)$params['id'] : 0;
            $badge = $id > 0 ? $badgeModel->findBadgeById($id) : null;
            $this->render('badges/edit', [
                'title' => 'Edit Skill Badge',
                'badge' => $badge,
                'message' => $badge ? null : 'Badge not found.',
            ]);
            return;
        }

        if ($action === 'update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $body = $this->requestBody();
            $id = (int) ($body['id'] ?? 0);
            if ($id > 0) {
                $badgeModel->updateBadge($id, [
                    'name' => $body['name'] ?? '',
                    'description' => $body['description'] ?? null,
                ]);
            }

            $this->render('badges/list', [
                'title' => 'Skill Badges',
                'badges' => $badgeModel->allBadges(),
                'users' => $userModel->all(),
                'message' => 'Badge updated.',
            ]);
            return;
        }

        if ($action === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $body = $this->requestBody();
            $id = (int) ($body['id'] ?? 0);
            if ($id > 0) {
                $badgeModel->deleteBadge($id);
            }
            $this->render('badges/list', [
                'title' => 'Skill Badges',
                'badges' => $badgeModel->allBadges(),
                'users' => $userModel->all(),
                'message' => 'Badge deleted.',
            ]);
            return;
        }

        if ($action === 'assign' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $body = $this->requestBody();
            $userId = (int) ($body['user_id'] ?? 0);
            $badgeId = (int) ($body['badge_id'] ?? 0);
            $level = (string) ($body['level'] ?? 'basic');
            if ($userId > 0 && $badgeId > 0) {
                $badgeModel->assignToUser($userId, $badgeId, $level);
            }
            $this->render('badges/list', [
                'title' => 'Skill Badges',
                'badges' => $badgeModel->allBadges(),
                'users' => $userModel->all(),
                'message' => 'Badge assigned to user.',
            ]);
            return;
        }

        if ($action === 'unassign' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $body = $this->requestBody();
            $userId = (int) ($body['user_id'] ?? 0);
            $badgeId = (int) ($body['badge_id'] ?? 0);
            if ($userId > 0 && $badgeId > 0) {
                $badgeModel->removeFromUser($userId, $badgeId);
            }
            $this->render('badges/list', [
                'title' => 'Skill Badges',
                'badges' => $badgeModel->allBadges(),
                'users' => $userModel->all(),
                'message' => 'Badge removed from user.',
            ]);
            return;
        }

        $this->render('badges/list', [
            'title' => 'Skill Badges',
            'badges' => $badgeModel->allBadges(),
            'users' => $userModel->all(),
        ]);
    }
}


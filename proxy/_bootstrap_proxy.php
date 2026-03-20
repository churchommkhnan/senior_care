<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

requireRole('proxy');
redirectIfNotActive();

$pdo = DB::conn();

$linkStmt = $pdo->prepare(
    'SELECT psl.senior_user_id, u.name AS senior_name, u.email AS senior_email
     FROM proxy_senior_links psl
     JOIN users u ON u.id = psl.senior_user_id
     WHERE psl.proxy_user_id = :pid AND psl.status = "active"
     LIMIT 1'
);
$linkStmt->execute([':pid' => currentUserId()]);
$linkedSenior = $linkStmt->fetch();

if (!$linkedSenior) {
    flash_set('error', 'No active senior linked to this proxy account.');
    header('Location: /senior_care_system/pending.php');
    exit;
}

// Shared variables for proxy pages
$seniorId = (int) $linkedSenior['senior_user_id'];
$seniorName = (string) $linkedSenior['senior_name'];
$seniorEmail = (string) $linkedSenior['senior_email'];


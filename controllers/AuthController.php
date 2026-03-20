<?php
declare(strict_types=1);

final class AuthController extends BaseController
{
    // Simple redirect helper to keep logic readable.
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

    public function handleLogin(): void
    {
        // session_start() is already done in public/index.php.

        $error = null;
        $success = null;
        $pdo = DB::conn();

        if (!empty($_GET['registered'])) {
            $success = 'Account created. Please wait for admin approval.';
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $body = $this->requestBody();
            $email = trim((string) ($body['email'] ?? ''));
            $password = (string) ($body['password'] ?? '');

            if ($email === '' || $password === '') {
                $error = 'Please enter email and password.';
            } else {
                // 1) Try admin login from `admins` table.
                $stmt = $pdo->prepare(
                    'SELECT id, email, password_hash
                     FROM admins
                     WHERE email=:email
                     LIMIT 1'
                );
                $stmt->execute([':email' => $email]);
                $admin = $stmt->fetch();

                $adminOk = false;
                if ($admin && isset($admin['password_hash'])) {
                    $adminOk = password_verify($password, (string) $admin['password_hash']);
                }

                if ($adminOk) {
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = 0;
                    $_SESSION['role'] = 'admin';
                    $_SESSION['user_role'] = 'admin';
                    $_SESSION['email'] = (string) $admin['email'];
                    $_SESSION['is_admin'] = true;
                    $_SESSION['is_verified_pal'] = false;

                    $target = rtrim($this->baseUrl(), '/') . '/?r=home';
                    $this->redirect($target);
                }

                // 2) Fallback: normal user from `users` table.
                $stmt = $pdo->prepare(
                    'SELECT id, role, email, password_hash, kyc_status
                     FROM users
                     WHERE email=:email
                     LIMIT 1'
                );
                $stmt->execute([':email' => $email]);
                $user = $stmt->fetch();

                $ok = false;
                if ($user && isset($user['password_hash'])) {
                    $ok = password_verify($password, (string) $user['password_hash']);
                }

                if (!$ok) {
                    $error = 'Invalid credentials.';
                } else {
                    $kycStatus = (string) ($user['kyc_status'] ?? 'pending');

                    if ($kycStatus !== 'verified') {
                        $error = 'Your account is pending admin approval.';
                    } else {
                        session_regenerate_id(true);
                        $_SESSION['user_id'] = (int) $user['id'];
                        $_SESSION['role'] = (string) $user['role'];
                        $_SESSION['user_role'] = (string) $user['role'];
                        $_SESSION['email'] = (string) $user['email'];
                        $_SESSION['is_admin'] = false;

                        // Store verified-pal status for navigation perspective.
                        $_SESSION['is_verified_pal'] = false;
                        if ((string) $user['role'] === 'pal') {
                            $usersModel = new UserModel($pdo);
                            $_SESSION['is_verified_pal'] = $usersModel->isVerifiedPal((int) $user['id']);
                        }

                        $target = rtrim($this->baseUrl(), '/') . '/?r=home'
                            . '&user_id=' . urlencode((string) $_SESSION['user_id'])
                            . '&role=' . urlencode((string) $_SESSION['role']);
                        $this->redirect($target);
                    }
                }
            }
        }

        $this->render('auth/login', [
            'title' => 'Login',
            'error' => $error,
            'success' => $success,
        ]);
    }

    public function handleRegister(): void
    {
        $error = null;
        $success = null;
        $pdo = DB::conn();
        $model = new UserModel($pdo);

        $allowedRoles = ['senior', 'family_proxy', 'pal'];
        $allowedTiers = ['none', 'basic', 'premium'];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $body = $this->requestBody();
            $displayName = trim((string) ($body['display_name'] ?? ''));
            $role = (string) ($body['role'] ?? 'senior');
            $tier = (string) ($body['subscription_tier'] ?? 'none');
            $email = trim((string) ($body['email'] ?? ''));
            $password = (string) ($body['password'] ?? '');
            $confirmPassword = (string) ($body['confirm_password'] ?? '');

            if ($displayName === '' || mb_strlen($displayName) < 2) {
                $error = 'Please enter a valid display name.';
            } elseif (!in_array($role, $allowedRoles, true)) {
                $error = 'Invalid role.';
            } elseif (!in_array($tier, $allowedTiers, true)) {
                $error = 'Invalid subscription tier.';
            } elseif ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = 'Please enter a valid email.';
            } elseif ($confirmPassword !== $password) {
                $error = 'Passwords do not match.';
            } elseif ($password === '' || mb_strlen($password) < 6) {
                $error = 'Password must be at least 6 characters.';
            } else {
                try {
                    $model->create([
                        'display_name' => $displayName,
                        'role' => $role,
                        'kyc_status' => 'pending',
                        'subscription_tier' => $tier,
                        'email' => $email,
                        'password' => $password,
                    ]);

                    $success = 'Account created. Please wait for admin approval.';
                    $this->redirect(rtrim($this->baseUrl(), '/') . '/?r=login&registered=1');
                    return;
                } catch (PDOException $e) {
                    $msg = strtolower($e->getMessage());
                    if (str_contains($msg, 'duplicate') || str_contains($msg, 'uq_users_email')) {
                        $error = 'Email already exists.';
                    } else {
                        $error = 'Registration failed. Please try again.';
                    }
                }
            }
        }

        $this->render('auth/register', [
            'title' => 'Register',
            'error' => $error,
            'success' => $success,
        ]);
    }

    public function logout(): void
    {
        // session_start() is already done in public/index.php.
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], (bool) $params['secure'], (bool) $params['httponly']);
        }
        session_destroy();

        $this->redirect(rtrim($this->baseUrl(), '/') . '/?r=login');
    }
}


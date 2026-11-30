<?php

function current_user(): ?array
{
    static $cached = false;
    if ($cached !== false) return $cached ?: null;
    if (empty($_SESSION['user_id'])) {
        $cached = null;
        return null;
    }
    $stmt = db()->prepare('SELECT * FROM users WHERE id=? LIMIT 1');
    $stmt->execute([(int)$_SESSION['user_id']]);
    $user = $stmt->fetch();
    $cached = $user ?: null;
    return $cached;
}

function require_login(): void
{
    $user = current_user();
    if (!$user || $user['status'] !== 'active') {
        unset($_SESSION['user_id']);
        flash('warning', 'Please sign in to continue.');
        redirect('auth/login.php');
    }

    if ((int)$user['must_change_password'] === 1 && !str_ends_with($_SERVER['SCRIPT_NAME'] ?? '', '/change_password.php')) {
        redirect('auth/change_password.php');
    }
}

function require_role(string|array $roles): void
{
    require_login();
    $roles = (array)$roles;
    $user = current_user();
    if (!$user || !in_array($user['role'], $roles, true)) {
        http_response_code(403);
        die('Access denied.');
    }
}

function role_home(string $role): string
{
    return match ($role) {
        'director' => 'director/dashboard.php',
        'accountant' => 'accountant/dashboard.php',
        'student' => 'student/dashboard.php',
        default => 'auth/login.php',
    };
}

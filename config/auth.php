<?php
if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/sipklvhatzer/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function require_role(array $allowedRoles): void {
    if (empty($_SESSION['user']) || !in_array($_SESSION['user']['role'], $allowedRoles, true)) {
        header('Location: /sipklvhatzer/login.php');
        exit;
    }
}

function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(): void {
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        http_response_code(403);
        exit('Token CSRF tidak valid.');
    }
}

function huruf_nilai(float $n): string {
    if ($n >= 85) return 'A';
    if ($n >= 75) return 'B';
    if ($n >= 65) return 'C';
    if ($n >= 55) return 'D';
    return 'E';
}
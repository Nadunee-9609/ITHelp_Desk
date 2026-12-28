<?php
// includes/auth_check.php — Authentication Guard
require_once __DIR__ . '/helpers.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in
if (empty($_SESSION['user_id']) || empty($_SESSION['user_role'])) {
    if (is_api_request()) {
        send_json([
            'status'  => 'failed',
            'message' => 'Authentication required. Please log in first.'
        ], 401);
    }
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
    $loginUrl  = (strpos($scriptDir, '/ITHelp_Desk') !== false) ? '/ITHelp_Desk/auth/login.php' : '/auth/login.php';
    header("Location: $loginUrl");
    exit;
}

$currentUser = [
    'id'        => (int)$_SESSION['user_id'],
    'full_name' => $_SESSION['full_name'] ?? 'User',
    'email'     => $_SESSION['user_email'] ?? '',
    'role'      => $_SESSION['user_role'] ?? 'user',
    'role_id'   => (int)($_SESSION['role_id'] ?? 3),
];

if ($currentUser['role'] === 'engineer') {
    $scriptPath = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $allowedPaths = ['/dashboard/index.php', '/tickets/view.php'];
    $isAllowed = false;

    foreach ($allowedPaths as $allowedPath) {
        if (substr($scriptPath, -strlen($allowedPath)) === $allowedPath) {
            $isAllowed = true;
            break;
        }
    }

    if (!$isAllowed) {
        if (is_api_request()) {
            send_json([
                'status'  => 'failed',
                'message' => 'Access denied for Engineer role on this endpoint.'
            ], 403);
        }
        header('Location: /ITHelp_Desk/dashboard/index.php');
        exit;
    }
}

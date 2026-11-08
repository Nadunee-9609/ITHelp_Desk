<?php
// index.php — Application entry point
session_start();

if (!empty($_SESSION['user_id']) && !empty($_SESSION['user_role'])) {
    header('Location: dashboard/index.php');
    exit;
}

header('Location: auth/login.php');
exit;

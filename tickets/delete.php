<?php
// tickets/delete.php — Delete a Ticket
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/db.php';

// Only Admin or IT Staff can delete tickets.
$userRole = $currentUser['role'] ?? 'user';
if (!in_array($userRole, ['admin', 'it_staff'])) {
    header('Location: list.php?error=unauthorized');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: list.php?error=invalid_request');
    exit;
}

$sessionToken = $_SESSION['ticket_delete_token'] ?? '';
$postedToken = $_POST['csrf_token'] ?? '';
if (
    !is_string($sessionToken) || $sessionToken === '' ||
    !is_string($postedToken) || !hash_equals($sessionToken, $postedToken)
) {
    header('Location: list.php?error=csrf');
    exit;
}

$ticketId = filter_var($_POST['ticket_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($ticketId === false) {
    header('Location: list.php?error=invalid_ticket');
    exit;
}

try {
    $pdo->beginTransaction();

    $findStmt = $pdo->prepare("SELECT attachment FROM tickets WHERE ticket_id = :id FOR UPDATE");
    $findStmt->execute([':id' => $ticketId]);
    $ticket = $findStmt->fetch();

    if (!$ticket) {
        $pdo->rollBack();
        header('Location: list.php?error=not_found');
        exit;
    }

    $delStmt = $pdo->prepare("DELETE FROM tickets WHERE ticket_id = :id");
    $delStmt->execute([':id' => $ticketId]);
    if ($delStmt->rowCount() !== 1) {
        $pdo->rollBack();
        header('Location: list.php?error=not_found');
        exit;
    }

    $pdo->commit();
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Ticket deletion failed for ticket ' . $ticketId . ': ' . $e->getMessage());
    header('Location: list.php?error=delete_failed');
    exit;
}

$cleanupFailed = false;
$attachment = (string)($ticket['attachment'] ?? '');
if ($attachment !== '') {
    if (basename($attachment) !== $attachment) {
        $cleanupFailed = true;
        error_log('Ticket attachment path rejected during deletion for ticket ' . $ticketId);
    } else {
        $filePath = __DIR__ . '/../uploads/' . $attachment;
        if (is_file($filePath) && !@unlink($filePath)) {
            $cleanupFailed = true;
            error_log('Failed to remove ticket attachment for ticket ' . $ticketId);
        }
    }
}

header('Location: list.php?deleted=1' . ($cleanupFailed ? '&cleanup=failed' : ''));
exit;

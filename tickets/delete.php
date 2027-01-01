<?php
// tickets/delete.php — Delete a Ticket
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/db.php';

$isApi = is_api_request();

// Only Admin or IT Staff can delete tickets.
$userRole = $currentUser['role'] ?? 'user';
if (!in_array($userRole, ['admin', 'it_staff'])) {
    if ($isApi) {
        send_json(['status' => 'failed', 'message' => 'Access Denied: Only Admin or IT Staff are permitted to delete tickets.'], 403);
    }
    header('Location: list.php?error=unauthorized');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    if ($isApi) {
        send_json(['status' => 'failed', 'message' => 'Invalid request method. Use POST.'], 405);
    }
    header('Location: list.php?error=invalid_request');
    exit;
}

$input        = is_json_body() ? read_json_input() : $_POST;
$sessionToken = $_SESSION['ticket_delete_token'] ?? '';
$postedToken  = $input['csrf_token'] ?? '';
if (
    !is_string($sessionToken) || $sessionToken === '' ||
    !is_string($postedToken) || !hash_equals($sessionToken, trim($postedToken))
) {
    if ($isApi) {
        send_json(['status' => 'failed', 'message' => 'Your session expired or the CSRF token could not be verified. Run GET tickets/list.php first.'], 403);
    }
    header('Location: list.php?error=csrf');
    exit;
}

$rawTicketId = $input['ticket_id'] ?? null;
if (is_string($rawTicketId)) {
    $rawTicketId = trim($rawTicketId);
}
$ticketId = filter_var($rawTicketId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($ticketId === false) {
    if ($isApi) {
        send_json(['status' => 'failed', 'message' => 'Please provide a valid numeric ticket_id in the request body (e.g. 1028).'], 400);
    }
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
        if ($isApi) {
            send_json(['status' => 'failed', 'message' => 'The ticket was not found or has already been deleted.'], 404);
        }
        header('Location: list.php?error=not_found');
        exit;
    }

    $delStmt = $pdo->prepare("DELETE FROM tickets WHERE ticket_id = :id");
    $delStmt->execute([':id' => $ticketId]);
    if ($delStmt->rowCount() !== 1) {
        $pdo->rollBack();
        if ($isApi) {
            send_json(['status' => 'failed', 'message' => 'The ticket was not found or has already been deleted.'], 404);
        }
        header('Location: list.php?error=not_found');
        exit;
    }

    $pdo->commit();
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Ticket deletion failed for ticket ' . $ticketId . ': ' . $e->getMessage());
    if ($isApi) {
        send_json(['status' => 'failed', 'message' => 'The ticket could not be deleted.'], 500);
    }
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

if ($isApi) {
    $ticketCode = format_ticket_code((int)$ticketId);
    send_json([
        'status'             => 'success',
        'message'            => $cleanupFailed
            ? "Ticket {$ticketCode} deleted, but its attachment could not be removed."
            : "Ticket {$ticketCode} has been successfully deleted.",
        'deleted_ticket_id'  => (int)$ticketId,
        'attachment_cleanup' => !$cleanupFailed,
    ], 200);
}

header('Location: list.php?deleted=1' . ($cleanupFailed ? '&cleanup=failed' : ''));
exit;

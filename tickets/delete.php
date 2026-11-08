<?php
// tickets/delete.php — Delete a Ticket
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/db.php';

// Only Admin or IT Staff can delete tickets
$userRole = $currentUser['role'] ?? 'user';
if (!in_array($userRole, ['admin', 'it_staff'])) {
    header('Location: list.php?error=unauthorized');
    exit;
}

$ticketId = (int)($_GET['id'] ?? 0);
if ($ticketId > 0) {
    try {
        // Find existing attachment if any
        $findStmt = $pdo->prepare("SELECT attachment FROM tickets WHERE ticket_id = :id");
        $findStmt->execute([':id' => $ticketId]);
        $ticket = $findStmt->fetch();

        if ($ticket && !empty($ticket['attachment'])) {
            $filePath = __DIR__ . '/../uploads/' . $ticket['attachment'];
            if (file_exists($filePath)) {
                @unlink($filePath);
            }
        }

        $delStmt = $pdo->prepare("DELETE FROM tickets WHERE ticket_id = :id");
        $delStmt->execute([':id' => $ticketId]);
    } catch (PDOException $e) {}
}

header('Location: list.php?deleted=1');
exit;

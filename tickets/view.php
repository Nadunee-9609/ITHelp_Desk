<?php
// tickets/view.php — Ticket Details Page
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/db.php';

$userId   = (int)$currentUser['id'];
$fullName = $currentUser['full_name'];
$userRole = $currentUser['role'] ?? 'user';
$isApi    = is_api_request();

$alertSuccess = '';
$alertError   = '';
$commentTextValue = '';

if (isset($_GET['comment']) && $_GET['comment'] === 'posted') {
    $alertSuccess = 'Your comment was posted successfully.';
} elseif (isset($_GET['status']) && $_GET['status'] === 'updated') {
    $alertSuccess = 'Ticket status updated successfully.';
}

// 1. Resolve Ticket ID
$ticketId = (int)($_GET['id'] ?? 0);
if ($ticketId <= 0 && !empty($_SESSION['last_viewed_ticket'])) {
    $ticketId = (int)$_SESSION['last_viewed_ticket'];
}

// If still no ticket ID specified, find the user's latest ticket or overall latest
if ($ticketId <= 0) {
    try {
        if ($userRole === 'user') {
            $latestStmt = $pdo->prepare("SELECT ticket_id FROM tickets WHERE user_id = :uid ORDER BY ticket_id DESC LIMIT 1");
            $latestStmt->execute([':uid' => $userId]);
            $ticketId = (int)$latestStmt->fetchColumn();
        } elseif (in_array($userRole, ['it_staff', 'engineer'])) {
            $latestStmt = $pdo->prepare("SELECT ticket_id FROM tickets WHERE staff_id = :uid ORDER BY ticket_id DESC LIMIT 1");
            $latestStmt->execute([':uid' => $userId]);
            $ticketId = (int)$latestStmt->fetchColumn();
            if ($ticketId <= 0 && $userRole === 'it_staff') {
                $latestStmt = $pdo->query("SELECT ticket_id FROM tickets ORDER BY ticket_id DESC LIMIT 1");
                $ticketId = (int)$latestStmt->fetchColumn();
            }
        } else {
            $latestStmt = $pdo->query("SELECT ticket_id FROM tickets ORDER BY ticket_id DESC LIMIT 1");
            $ticketId = (int)$latestStmt->fetchColumn();
        }
    } catch (PDOException $e) {
        $ticketId = 0;
    }
}

if ($ticketId <= 0) {
    if ($isApi) {
        send_json(['status' => 'failed', 'message' => 'Ticket not found.'], 404);
    }
    if ($userRole === 'user') {
        header('Location: my_tickets.php');
    } elseif ($userRole === 'engineer') {
        header('Location: ../dashboard/index.php');
    } elseif ($userRole === 'it_staff') {
        header('Location: assigned.php');
    } else {
        header('Location: list.php');
    }
    exit;
}

// 2. Fetch Ticket Details
$stmt = $pdo->prepare(
    "SELECT 
        t.*,
        COALESCE(u.full_name, 'Unknown') AS caller_name,
        COALESCE(u.email, '') AS caller_email,
        COALESCE(c.category_name, 'General') AS category_name,
        COALESCE(s.full_name, 'Unassigned') AS assignee_name
     FROM tickets t
     LEFT JOIN users u ON u.user_id = t.user_id
     LEFT JOIN categories c ON c.category_id = t.category_id
     LEFT JOIN users s ON s.user_id = t.staff_id
     WHERE t.ticket_id = :id
     LIMIT 1"
);
$stmt->execute([':id' => $ticketId]);
$ticket = $stmt->fetch();

if (!$ticket) {
    if ($isApi) {
        send_json(['status' => 'failed', 'message' => 'Ticket not found.'], 404);
    }
    if ($userRole === 'user') {
        header('Location: my_tickets.php');
    } elseif ($userRole === 'engineer') {
        header('Location: ../dashboard/index.php');
    } elseif ($userRole === 'it_staff') {
        header('Location: assigned.php');
    } else {
        header('Location: list.php');
    }
    exit;
}

// Access check: normal users can only view their own tickets
if ($userRole === 'user' && (int)$ticket['user_id'] !== $userId) {
    if ($isApi) {
        send_json(['status' => 'failed', 'message' => 'Access denied: you can only view your own tickets.'], 403);
    }
    header('Location: my_tickets.php');
    exit;
}

if ($userRole === 'engineer' && (int)$ticket['staff_id'] !== $userId) {
    if ($isApi) {
        send_json(['status' => 'failed', 'message' => 'Access denied: this ticket is not assigned to you.'], 403);
    }
    header('Location: ../dashboard/index.php');
    exit;
}

// Mark clicked notification as read (for both API and browser requests)
$notificationMarkedRead = false;
if (!empty($_GET['notif_id'])) {
    try {
        $markStmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE notification_id = :nid AND user_id = :uid");
        $markStmt->execute([
            ':nid' => (int)$_GET['notif_id'],
            ':uid' => $userId
        ]);
        $notificationMarkedRead = ($markStmt->rowCount() > 0);
    } catch (PDOException $e) {}
}

// Save as last viewed ticket in session
$_SESSION['last_viewed_ticket'] = $ticketId;
$postInput = ($_SERVER['REQUEST_METHOD'] === 'POST' && is_json_body()) ? read_json_input() : $_POST;

if (in_array($userRole, ['user', 'it_staff', 'admin'], true)) {
    $commentTokenKey = ($userRole === 'user') ? 'user_comment_token' : 'staff_comment_token';
    if (empty($_SESSION[$commentTokenKey])) {
        $_SESSION[$commentTokenKey] = bin2hex(random_bytes(32));
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $postedToken = $postInput['csrf_token'] ?? '';
        $action = $postInput['action'] ?? '';
        $commentInput = $postInput['comment_text'] ?? '';

        if (!is_string($postedToken) || !hash_equals($_SESSION[$commentTokenKey], $postedToken)) {
            $alertError = 'Your session expired. Refresh the page and try again.';
        } elseif ($action === 'update_status' && $userRole === 'user') {
            $newStatus = $postInput['new_status'] ?? '';
            $allowedStatuses = ['Open', 'Assigned', 'In Progress', 'Resolved', 'Closed'];
            $oldStatus = (string)$ticket['status'];

            if (!is_string($newStatus) || !in_array($newStatus, $allowedStatuses, true)) {
                $alertError = 'Please select a valid ticket status.';
            } elseif ($oldStatus === 'Closed') {
                $alertError = 'Closed tickets cannot be updated.';
            } elseif ($newStatus === $oldStatus) {
                $alertError = 'The ticket status is already ' . $newStatus . '.';
            } elseif ($newStatus === 'Closed' && $oldStatus !== 'Resolved') {
                $alertError = 'Only resolved tickets can be closed.';
            } else {
                try {
                    $pdo->beginTransaction();
                    $resolvedStatuses = ['Resolved', 'Closed'];
                    if (in_array($newStatus, $resolvedStatuses, true)) {
                        $statusStmt = $pdo->prepare(
                            "UPDATE tickets
                             SET status = :status, resolved_date = COALESCE(resolved_date, NOW())
                             WHERE ticket_id = :id AND user_id = :user_id AND status = :old_status"
                        );
                    } else {
                        $statusStmt = $pdo->prepare(
                            "UPDATE tickets
                             SET status = :status, resolved_date = NULL
                             WHERE ticket_id = :id AND user_id = :user_id AND status = :old_status"
                        );
                    }
                    $statusStmt->execute([
                        ':status'     => $newStatus,
                        ':id'         => $ticketId,
                        ':user_id'    => $userId,
                        ':old_status' => $oldStatus
                    ]);

                    if ($statusStmt->rowCount() !== 1) {
                        $pdo->rollBack();
                        $alertError = 'The ticket status changed. Refresh the page and try again.';
                    } else {
                        $historyStmt = $pdo->prepare(
                            "INSERT INTO ticket_history (ticket_id, old_status, new_status, changed_by, changed_date, notes)
                             VALUES (:ticket_id, :old_status, :new_status, :changed_by, NOW(), :notes)"
                        );
                        $historyStmt->execute([
                            ':ticket_id'  => $ticketId,
                            ':old_status' => $oldStatus,
                            ':new_status' => $newStatus,
                            ':changed_by' => $userId,
                            ':notes'      => "Status changed from {$oldStatus} to {$newStatus} by {$fullName} (Caller)"
                        ]);

                        $pdo->commit();
                        if ($isApi) {
                            send_json(['status' => 'success', 'message' => 'Ticket status updated successfully.', 'new_status' => $newStatus], 200);
                        }
                        header('Location: view.php?id=' . $ticketId . '&status=updated');
                        exit;
                    }
                } catch (PDOException $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log('User ticket status update failed: ' . $e->getMessage());
                    $alertError = 'Unable to update ticket status right now.';
                }
            }
        } elseif ($action !== 'add_comment') {
            $alertError = 'Please submit a valid comment.';
        } elseif (!is_string($commentInput) || trim($commentInput) === '') {
            $alertError = 'Please enter a comment before posting.';
        } elseif (mb_strlen(trim($commentInput)) > 5000) {
            $commentTextValue = trim($commentInput);
            $alertError = 'Comments must be 5,000 characters or fewer.';
        } elseif (in_array($userRole, ['it_staff', 'admin'], true)
            && (!is_string($postInput['comment_type'] ?? 'public')
                || !in_array($postInput['comment_type'] ?? 'public', ['public', 'internal'], true))) {
            $alertError = 'Please select a valid comment type.';
        } else {
            $commentTextValue = trim($commentInput);
            $isInternal = in_array($userRole, ['it_staff', 'admin'], true)
                && ($postInput['comment_type'] ?? 'public') === 'internal' ? 1 : 0;
            $attachmentFilename = null;
            $attachmentPath = null;
            $upload = $_FILES['comment_attachment'] ?? null;

            if ($upload !== null) {
                if (!is_array($upload) || !isset($upload['error']) || !is_int($upload['error'])) {
                    $alertError = 'The attachment could not be uploaded. Please try again.';
                } elseif ($upload['error'] !== UPLOAD_ERR_NO_FILE) {
                    $maxFileSize = 5 * 1024 * 1024;
                    $uploadName = $upload['name'] ?? '';
                    $uploadTmpName = $upload['tmp_name'] ?? '';
                    $uploadSize = $upload['size'] ?? 0;
                    $fileExtension = is_string($uploadName)
                        ? strtolower(pathinfo(basename($uploadName), PATHINFO_EXTENSION))
                        : '';
                    $allowedMimeTypes = [
                        'jpg'  => ['image/jpeg'],
                        'jpeg' => ['image/jpeg'],
                        'png'  => ['image/png'],
                        'pdf'  => ['application/pdf'],
                        'txt'  => ['text/plain'],
                        'log'  => ['text/plain']
                    ];

                    if ($upload['error'] !== UPLOAD_ERR_OK) {
                        $alertError = 'The attachment could not be uploaded. Please select a smaller file and try again.';
                    } elseif (!is_string($uploadTmpName) || !is_uploaded_file($uploadTmpName)) {
                        $alertError = 'The selected attachment is invalid.';
                    } elseif (!is_int($uploadSize) || $uploadSize <= 0 || $uploadSize > $maxFileSize) {
                        $alertError = 'Attachments must be 5 MB or smaller.';
                    } elseif (!isset($allowedMimeTypes[$fileExtension])) {
                        $alertError = 'Attach a JPG, PNG, PDF, TXT, or LOG file.';
                    } else {
                        $fileInfo = new finfo(FILEINFO_MIME_TYPE);
                        $mimeType = $fileInfo->file($uploadTmpName);

                        if (!is_string($mimeType) || !in_array($mimeType, $allowedMimeTypes[$fileExtension], true)) {
                            $alertError = 'The attachment type does not match the selected file.';
                        } else {
                            $uploadDirectory = __DIR__ . '/../uploads/comment_attachments';
                            if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
                                $alertError = 'Unable to save the attachment right now.';
                            } else {
                                $attachmentFilename = 'comment_' . $ticketId . '_' . bin2hex(random_bytes(8)) . '.' . $fileExtension;
                                $attachmentPath = $uploadDirectory . DIRECTORY_SEPARATOR . $attachmentFilename;

                                if (!move_uploaded_file($uploadTmpName, $attachmentPath)) {
                                    $attachmentFilename = null;
                                    $attachmentPath = null;
                                    $alertError = 'Unable to save the attachment right now.';
                                }
                            }
                        }
                    }
                }
            }

            if ($alertError === '') {
                try {
                    $pdo->beginTransaction();
                    $commentStmt = $pdo->prepare(
                        "INSERT INTO comments (ticket_id, user_id, comment_text, attachment, is_internal, comment_date)
                         VALUES (:ticket_id, :user_id, :comment_text, :attachment, :is_internal, NOW())"
                    );
                    $commentStmt->execute([
                        ':ticket_id'    => $ticketId,
                        ':user_id'      => $userId,
                        ':comment_text' => $commentTextValue,
                        ':attachment'   => $attachmentFilename,
                        ':is_internal'  => $isInternal
                    ]);

                    $notificationRecipients = [];
                    if (in_array($userRole, ['it_staff', 'admin'], true)) {
                        $ticketCode = format_ticket_code($ticketId);
                        $counterpartRole = ($userRole === 'admin') ? 'it_staff' : 'admin';
                        $recipientStmt = $pdo->prepare(
                            "SELECT u.user_id
                             FROM users u
                             JOIN roles r ON r.role_id = u.role_id
                             WHERE r.role_name = :role_name
                               AND u.status = 'Active'
                               AND u.user_id <> :author_id"
                        );
                        $recipientStmt->execute([
                            ':role_name' => $counterpartRole,
                            ':author_id' => $userId
                        ]);
                        $staffNotificationMessage = ($isInternal === 1 ? 'New internal note' : 'New comment')
                            . " from {$fullName} on ticket {$ticketCode}.";
                        foreach ($recipientStmt->fetchAll(PDO::FETCH_COLUMN) as $recipientId) {
                            $notificationRecipients[(int)$recipientId] = $staffNotificationMessage;
                        }

                        if ($isInternal === 0
                            && !empty($ticket['user_id'])
                            && (int)$ticket['user_id'] !== $userId
                            && !isset($notificationRecipients[(int)$ticket['user_id']])) {
                            $notificationRecipients[(int)$ticket['user_id']]
                                = "IT support added a comment to your ticket {$ticketCode}.";
                        }
                    }

                    if (!empty($notificationRecipients)) {
                        $notificationStmt = $pdo->prepare(
                            "INSERT INTO notifications (user_id, ticket_id, message, is_read, created_at)
                             VALUES (:user_id, :ticket_id, :message, 0, NOW())"
                        );
                        foreach ($notificationRecipients as $recipientId => $message) {
                            $notificationStmt->execute([
                                ':user_id'   => $recipientId,
                                ':ticket_id' => $ticketId,
                                ':message'   => $message
                            ]);
                        }
                    }

                    $pdo->commit();
                    if ($isApi) {
                        send_json(['status' => 'success', 'message' => 'Your comment was posted successfully.'], 201);
                    }
                    header('Location: view.php?id=' . $ticketId . '&comment=posted');
                    exit;
                } catch (PDOException $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    if ($attachmentPath !== null && is_file($attachmentPath) && !unlink($attachmentPath)) {
                        error_log('Unable to remove orphaned comment attachment: ' . $attachmentPath);
                    }
                    error_log('Ticket comment/notification save failed: ' . $e->getMessage());
                    $alertError = 'Unable to post your comment right now.';
                }
            }
        }
    }
}

if ($userRole === 'engineer') {
    if (empty($_SESSION['engineer_comment_token'])) {
        $_SESSION['engineer_comment_token'] = bin2hex(random_bytes(32));
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $postedToken = $postInput['csrf_token'] ?? '';
        $action      = $postInput['action'] ?? 'add_comment';

        if (!is_string($postedToken) || !hash_equals($_SESSION['engineer_comment_token'], $postedToken)) {
            $alertError = 'Your session expired. Refresh the page and try again.';
        } elseif ($action === 'update_status') {
            $newStatus       = trim((string)($postInput['new_status'] ?? ''));
            $allowedStatuses = ['Open', 'Assigned', 'In Progress', 'Resolved', 'Closed'];
            $oldStatus       = (string)$ticket['status'];

            if ($oldStatus === 'Closed') {
                $alertError = 'Closed tickets cannot be updated.';
            } elseif (!in_array($newStatus, $allowedStatuses, true)) {
                $alertError = 'Please select a valid ticket status.';
            } elseif ($newStatus === $oldStatus) {
                $alertError = 'The ticket status is already ' . $newStatus . '.';
            } elseif ($newStatus === 'Closed' && $oldStatus !== 'Resolved') {
                $alertError = 'Only resolved tickets can be closed.';
            } else {
                try {
                    $pdo->beginTransaction();

                    if (in_array($newStatus, ['Resolved', 'Closed'], true)) {
                        $upStmt = $pdo->prepare(
                            "UPDATE tickets
                             SET status = :status, resolved_date = COALESCE(resolved_date, NOW())
                             WHERE ticket_id = :id AND staff_id = :staff_id"
                        );
                    } else {
                        $upStmt = $pdo->prepare(
                            "UPDATE tickets
                             SET status = :status, resolved_date = NULL
                             WHERE ticket_id = :id AND staff_id = :staff_id"
                        );
                    }
                    $upStmt->execute([
                        ':status'   => $newStatus,
                        ':id'       => $ticketId,
                        ':staff_id' => $userId
                    ]);

                    $histStmt = $pdo->prepare(
                        "INSERT INTO ticket_history (ticket_id, old_status, new_status, changed_by, changed_date, notes)
                         VALUES (:tid, :old_st, :new_st, :uid, NOW(), :notes)"
                    );
                    $histStmt->execute([
                        ':tid'    => $ticketId,
                        ':old_st' => $oldStatus,
                        ':new_st' => $newStatus,
                        ':uid'    => $userId,
                        ':notes'  => "Status changed from {$oldStatus} to {$newStatus} by {$fullName} (Engineer)"
                    ]);

                    if (!empty($ticket['user_id']) && (int)$ticket['user_id'] !== $userId) {
                        $ticketCode = format_ticket_code($ticketId);
                        $notifStmt = $pdo->prepare(
                            "INSERT INTO notifications (user_id, ticket_id, message, is_read, created_at)
                             VALUES (:uid, :tid, :msg, 0, NOW())"
                        );
                        $notifStmt->execute([
                            ':uid' => (int)$ticket['user_id'],
                            ':tid' => $ticketId,
                            ':msg' => "Your ticket {$ticketCode} status has been updated to {$newStatus}."
                        ]);
                    }

                    $pdo->commit();
                    if ($isApi) {
                        send_json(['status' => 'success', 'message' => 'Ticket status updated successfully.', 'new_status' => $newStatus], 200);
                    }
                    header('Location: view.php?id=' . $ticketId . '&status=updated');
                    exit;
                } catch (PDOException $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log('Engineer status update failed: ' . $e->getMessage());
                    $alertError = 'Unable to update ticket status right now.';
                }
            }
        } else {
            $commentTextValue = trim((string)($postInput['comment_text'] ?? ''));

            if ($commentTextValue === '') {
                $alertError = 'Please enter a comment before posting.';
            } elseif (mb_strlen($commentTextValue) > 5000) {
                $alertError = 'Comments must be 5,000 characters or fewer.';
            } else {
                try {
                    $commentStmt = $pdo->prepare(
                        "INSERT INTO comments (ticket_id, user_id, comment_text, is_internal, comment_date)
                         VALUES (:ticket_id, :user_id, :comment_text, 0, NOW())"
                    );
                    $commentStmt->execute([
                        ':ticket_id'    => $ticketId,
                        ':user_id'      => $userId,
                        ':comment_text' => $commentTextValue
                    ]);
                    if ($isApi) {
                        send_json(['status' => 'success', 'message' => 'Your comment was posted successfully.'], 201);
                    }
                    header('Location: view.php?id=' . $ticketId . '&comment=posted');
                    exit;
                } catch (PDOException $e) {
                    error_log('Engineer comment insert failed: ' . $e->getMessage());
                    $alertError = 'Unable to post your comment right now.';
                }
            }
        }
    }
}

// Refresh ticket data
$stmt->execute([':id' => $ticketId]);
$ticket = $stmt->fetch();

// Fetch Staff list for Reassign / Status UI (read-only display)
$staffList = [];
if (in_array($userRole, ['it_staff', 'admin'])) {
    try {
        $stListStmt = $pdo->query(
            "SELECT u.user_id, u.full_name, u.designation, r.role_name
             FROM users u
             JOIN roles r ON r.role_id = u.role_id
             WHERE r.role_name IN ('it_staff', 'admin', 'engineer') AND u.status = 'Active'
             ORDER BY u.full_name ASC"
        );
        $staffList = $stListStmt->fetchAll();
    } catch (PDOException $e) {
        $staffList = [];
    }
}

// Fetch Resolution History (read-only display)
$history = [];
try {
    $histQuery = $pdo->prepare(
        "SELECT h.*, COALESCE(u.full_name, 'System') AS changer_name, r.role_name
         FROM ticket_history h
         LEFT JOIN users u ON u.user_id = h.changed_by
         LEFT JOIN roles r ON r.role_id = u.role_id
         WHERE h.ticket_id = :id
         ORDER BY h.changed_date ASC"
    );
    $histQuery->execute([':id' => $ticketId]);
    $history = $histQuery->fetchAll();
} catch (PDOException $e) {
    $history = [];
}

// Synthesize timeline if no history yet
if (empty($history)) {
    $history[] = [
        'old_status'   => null,
        'new_status'   => 'Open',
        'changer_name' => $ticket['caller_name'],
        'changed_date' => $ticket['created_date'],
        'notes'        => 'Ticket created and submitted'
    ];
    if (!empty($ticket['staff_id']) && $ticket['status'] !== 'Open') {
        $history[] = [
            'old_status'   => 'Open',
            'new_status'   => 'Assigned',
            'changer_name' => 'IT Help Desk',
            'changed_date' => date('Y-m-d H:i:s', strtotime($ticket['created_date'] . ' +15 minutes')),
            'notes'        => 'Assigned to ' . $ticket['assignee_name']
        ];
    }
    if (in_array($ticket['status'], ['In Progress', 'Resolved', 'Closed'])) {
        $history[] = [
            'old_status'   => 'Assigned',
            'new_status'   => $ticket['status'],
            'changer_name' => $ticket['assignee_name'],
            'changed_date' => !empty($ticket['resolved_date']) ? $ticket['resolved_date'] : date('Y-m-d H:i:s', strtotime($ticket['created_date'] . ' +1 hour')),
            'notes'        => 'Status transitioned to ' . $ticket['status']
        ];
    }
}

// Fetch comments (read-only display)
$comments = [];
try {
    if (in_array($userRole, ['user', 'engineer'])) {
        $commQuery = $pdo->prepare(
            "SELECT c.*, u.full_name, r.role_name
             FROM comments c
             JOIN users u ON u.user_id = c.user_id
             JOIN roles r ON r.role_id = u.role_id
             WHERE c.ticket_id = :id AND (c.is_internal = 0 OR c.is_internal IS NULL)
             ORDER BY c.comment_date ASC"
        );
    } else {
        $commQuery = $pdo->prepare(
            "SELECT c.*, u.full_name, r.role_name
             FROM comments c
             JOIN users u ON u.user_id = c.user_id
             JOIN roles r ON r.role_id = u.role_id
             WHERE c.ticket_id = :id
             ORDER BY c.comment_date ASC"
        );
    }
    $commQuery->execute([':id' => $ticketId]);
    $comments = $commQuery->fetchAll();
} catch (PDOException $e) {
    $comments = [];
}

$formattedId = format_ticket_code((int)$ticket['ticket_id']);
$pageTitle   = $formattedId . ' - ' . $ticket['subject'];
$activePage  = 'ticket_details';

$statusText   = $ticket['status'];
$statusSlug   = strtolower(str_replace(' ', '-', $statusText));
$prioritySlug = strtolower($ticket['priority']);

if ($isApi) {
    if ($alertError !== '') {
        send_json(['status' => 'failed', 'message' => $alertError], 400);
    }

    $unreadNotifCount = 0;
    try {
        $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = :uid AND (is_read = 0 OR is_read IS NULL)");
        $cntStmt->execute([':uid' => $userId]);
        $unreadNotifCount = (int)$cntStmt->fetchColumn();
    } catch (PDOException $e) {}

    $historyData = array_map(static function (array $h): array {
        return [
            'old_status'   => $h['old_status'] ?? null,
            'new_status'   => $h['new_status'],
            'changed_by'   => $h['changer_name'] ?? 'System',
            'changed_date' => $h['changed_date'],
            'notes'        => $h['notes'] ?? null,
        ];
    }, $history);

    $commentsData = array_map(static function (array $c): array {
        return [
            'comment_id'   => (int)$c['comment_id'],
            'author'       => $c['full_name'],
            'role'         => $c['role_name'],
            'comment_text' => $c['comment_text'],
            'attachment'   => $c['attachment'] ?? null,
            'is_internal'  => !empty($c['is_internal']) && (int)$c['is_internal'] === 1,
            'comment_date' => $c['comment_date'],
        ];
    }, $comments);

    $activeTokenKey = ($userRole === 'engineer')
        ? 'engineer_comment_token'
        : (($userRole === 'user') ? 'user_comment_token' : 'staff_comment_token');

    $response = [
        'status'               => 'success',
        'csrf_token'           => $_SESSION[$activeTokenKey] ?? '',
        'ticket'               => [
            'ticket_id'     => (int)$ticket['ticket_id'],
            'ticket_code'   => $formattedId,
            'subject'       => $ticket['subject'],
            'description'   => $ticket['description'],
            'category'      => $ticket['category_name'],
            'priority'      => $ticket['priority'],
            'status'        => $ticket['status'],
            'caller_name'   => $ticket['caller_name'],
            'caller_email'  => $ticket['caller_email'],
            'assignee_name' => $ticket['assignee_name'],
            'attachment'    => $ticket['attachment'] ?: null,
            'created_date'  => $ticket['created_date'],
            'resolved_date' => $ticket['resolved_date'] ?: null,
        ],
        'resolution_history'   => $historyData,
        'comments'             => $commentsData,
        'notifications_unread' => $unreadNotifCount,
    ];
    if (!empty($_GET['notif_id'])) {
        $response['notification_id']          = (int)$_GET['notif_id'];
        $response['notification_marked_read'] = $notificationMarkedRead;
    }

    send_json($response, 200);
}

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Back navigation link -->
<div class="mb-3 d-flex justify-content-between align-items-center">
  <div>
    <?php if ($userRole === 'user'): ?>
      <a href="my_tickets.php" class="text-decoration-none text-muted small fw-semibold">
        &larr; Back to My Tickets
      </a>
    <?php elseif ($userRole === 'engineer'): ?>
      <a href="../dashboard/index.php" class="text-decoration-none text-muted small fw-semibold">
        &larr; Back to Engineer Dashboard
      </a>
    <?php elseif ($userRole === 'it_staff'): ?>
      <a href="assigned.php" class="text-decoration-none text-muted small fw-semibold me-3">
        &larr; Back to My Assigned Tickets
      </a>
      <a href="pending.php" class="text-decoration-none text-muted small fw-semibold">
        &larr; Pending Tickets Queue
      </a>
    <?php else: ?>
      <a href="list.php" class="text-decoration-none text-muted small fw-semibold">
        &larr; Back to All Tickets
      </a>
    <?php endif; ?>
  </div>
  <div class="text-muted small">
    Created: <strong><?= date('M d, Y', strtotime($ticket['created_date'])) . '&nbsp;&nbsp;' . date('h:i A', strtotime($ticket['created_date'])) ?></strong>
  </div>
</div>

<!-- Alert Messages -->
<?php if (!empty($alertSuccess)): ?>
  <div class="alert alert-success alert-dismissible fade show shadow-sm mb-4" role="alert">
    <i class="bi bi-check-circle-fill me-2"></i>
    <?= htmlspecialchars($alertSuccess) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
  </div>
<?php endif; ?>

<?php if (!empty($alertError)): ?>
  <div class="alert alert-danger alert-dismissible fade show shadow-sm mb-4" role="alert">
    <i class="bi bi-exclamation-triangle-fill me-2"></i>
    <?= htmlspecialchars($alertError) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
  </div>
<?php endif; ?>

<!-- ══════════════════════════════════════════
     1. HEADER: Ticket ID, Status, Assignee
     (+ caller status controls)
══════════════════════════════════════════ -->
<div class="dashboard-card mb-4 p-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
      <div class="d-flex align-items-center gap-3 mb-1">
        <h1 class="page-title mb-0 fs-3"><?= htmlspecialchars($formattedId) ?></h1>
        <span class="status-badge status-<?= htmlspecialchars($statusSlug) ?>" style="font-size: 0.85rem; padding: 4px 12px;">
          <?= htmlspecialchars($statusText) ?>
        </span>
      </div>
      <div class="text-muted small">
        <i class="bi bi-person me-1"></i> Caller: <strong><?= htmlspecialchars($ticket['caller_name']) ?></strong> (<?= htmlspecialchars($ticket['caller_email']) ?>)
        <span class="mx-2 text-secondary">&bull;</span>
        <i class="bi bi-person-badge me-1"></i> Assignee: 
        <strong class="<?= ($ticket['assignee_name'] === 'Unassigned') ? 'text-muted' : 'text-primary' ?>">
          <?= htmlspecialchars($ticket['assignee_name']) ?>
        </strong>
        <span class="mx-2 text-secondary">&bull;</span>
        <i class="bi bi-tag me-1"></i> Category: <strong><?= htmlspecialchars($ticket['category_name']) ?></strong>
        <span class="mx-2 text-secondary">&bull;</span>
        <i class="bi bi-flag me-1"></i> Priority: 
        <span class="priority-badge priority-<?= htmlspecialchars($prioritySlug) ?>" style="font-size: 0.72rem;">
          <?= htmlspecialchars($ticket['priority']) ?>
        </span>
      </div>
    </div>

    <?php if ($userRole === 'user'): ?>
      <div class="ticket-user-status-wrap">
        <?php if ($ticket['status'] === 'Closed'): ?>
          <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2">
            <i class="bi bi-check2-circle me-1"></i> Closed
          </span>
        <?php else: ?>
          <form method="POST" action="view.php?id=<?= (int)$ticketId ?>" class="ticket-user-status-form">
            <input type="hidden" name="action" value="update_status" />
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['user_comment_token']) ?>" />
            <label class="form-label mb-0 fw-semibold text-dark" for="user_ticket_status">Status:</label>
            <select name="new_status" id="user_ticket_status" class="form-select form-select-sm" required>
              <option value="Open" <?= ($ticket['status'] === 'Open') ? 'selected' : '' ?>>Open</option>
              <option value="Assigned" <?= ($ticket['status'] === 'Assigned') ? 'selected' : '' ?>>Assigned</option>
              <option value="In Progress" <?= ($ticket['status'] === 'In Progress') ? 'selected' : '' ?>>In Progress</option>
              <option value="Resolved" <?= ($ticket['status'] === 'Resolved') ? 'selected' : '' ?>>Resolved</option>
              <option value="Closed" <?= ($ticket['status'] === 'Closed') ? 'selected' : '' ?>>Closed</option>
            </select>
            <button type="submit" class="btn btn-primary fw-bold px-3 py-2 shadow-sm">
              <i class="bi bi-check2-circle me-1"></i> Update Status
            </button>
          </form>
        <?php endif; ?>
      </div>
    <?php elseif ($ticket['status'] === 'Resolved' && $userRole !== 'engineer'): ?>
      <div>
        <form onsubmit="return false;">
          <button type="button" class="btn btn-success fw-bold px-4 py-2 shadow-sm" onclick="alert('Close Ticket functionality coming soon.')">
            <i class="bi bi-check2-circle me-1"></i> Close Ticket
          </button>
        </form>
      </div>
    <?php endif; ?>
  </div>
</div>

<!-- ══════════════════════════════════════════
     IT STAFF / ADMIN ACTION CONTROLS PANEL
     (Change Status dropdown: Assigned → In Progress → Resolved & Reassign option)
══════════════════════════════════════════ -->
<?php if (in_array($userRole, ['it_staff', 'admin'])): ?>
  <div class="card border-0 shadow-sm rounded-3 mb-4 p-4" style="background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%); border-left: 4px solid #2563eb !important;">
    <div class="d-flex align-items-center justify-content-between mb-3">
      <div class="d-flex align-items-center gap-2">
        <i class="bi bi-shield-shaded text-primary fs-5"></i>
        <h3 class="fs-6 fw-bold text-dark mb-0">Staff Controls & Lifecycle Management</h3>
      </div>
      <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
        <?= ($userRole === 'admin') ? 'Admin Operations' : 'IT Staff Operations' ?>
      </span>
    </div>

    <div class="row g-3">
      <!-- 1. Change Status Dropdown (Assigned → In Progress → Resolved) -->
      <div class="col-12 col-md-6">
        <div class="p-3 bg-white rounded border h-100">
          <label class="form-label small fw-bold text-dark mb-2">
            <i class="bi bi-arrow-repeat text-primary me-1"></i> Change Ticket Status
          </label>
          <form onsubmit="return false;" class="d-flex gap-2 align-items-center">
            <select name="new_status" class="form-select form-select-sm">
              <option value="Assigned" <?= ($ticket['status'] === 'Assigned') ? 'selected' : '' ?>>Assigned</option>
              <option value="In Progress" <?= ($ticket['status'] === 'In Progress') ? 'selected' : '' ?>>In Progress</option>
              <option value="Resolved" <?= ($ticket['status'] === 'Resolved') ? 'selected' : '' ?>>Resolved</option>
              <option value="Closed" <?= ($ticket['status'] === 'Closed') ? 'selected' : '' ?>>Closed</option>
            </select>
            <button type="button" class="btn btn-primary btn-sm px-3 fw-semibold text-nowrap" onclick="alert('Update Status functionality coming soon.')">
              Update Status
            </button>
          </form>
          <div class="text-muted small mt-2" style="font-size: 0.76rem;">
            Moving to <strong>Resolved</strong> timestamps the ticket and allows the caller to close it.
          </div>
        </div>
      </div>

      <!-- 2. Reassign Option -->
      <div class="col-12 col-md-6">
        <div class="p-3 bg-white rounded border h-100">
          <label class="form-label small fw-bold text-dark mb-2">
            <i class="bi bi-person-gear text-primary me-1"></i> Reassign Ticket
          </label>
          <form onsubmit="return false;" class="d-flex gap-2 align-items-center">
            <select name="reassign_staff_id" class="form-select form-select-sm">
              <option value="">Select Technician...</option>
              <?php foreach ($staffList as $stMember): ?>
                <?php
                  $assigneeLabel = $stMember['full_name'];
                  if ($stMember['role_name'] === 'engineer') {
                      if (!empty($stMember['designation'])) {
                          $designationLabel = 'Engineer(' . $stMember['designation'] . ')';
                          $assigneeLabel = ($stMember['full_name'] === $designationLabel)
                              ? $designationLabel
                              : $stMember['full_name'] . ' — ' . $designationLabel;
                      } else {
                          $assigneeLabel .= ' (Engineer)';
                      }
                  } else {
                      $assigneeLabel .= ($stMember['role_name'] === 'admin') ? ' (Admin)' : ' (IT Staff)';
                  }
                ?>
                <option value="<?= $stMember['user_id'] ?>" <?= ((int)$ticket['staff_id'] === (int)$stMember['user_id']) ? 'selected' : '' ?>>
                  <?= htmlspecialchars($assigneeLabel) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <button type="button" class="btn btn-outline-primary btn-sm px-3 fw-semibold text-nowrap" onclick="alert('Reassign functionality coming soon.')">
              Reassign
            </button>
          </form>
          <div class="text-muted small mt-2" style="font-size: 0.76rem;">
            Assignee will instantly receive a notification and ticket will appear in their queue.
          </div>
        </div>
      </div>
    </div>
  </div>
<?php elseif ($userRole === 'engineer'): ?>
  <div class="card border-0 shadow-sm rounded-3 mb-4 p-4" style="background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%); border-left: 4px solid #2563eb !important;">
    <div class="d-flex align-items-center justify-content-between mb-3">
      <div class="d-flex align-items-center gap-2">
        <i class="bi bi-arrow-repeat text-primary fs-5"></i>
        <h3 class="fs-6 fw-bold text-dark mb-0">Update Ticket Status</h3>
      </div>
      <span class="badge bg-primary-subtle text-primary border border-primary-subtle">Engineer Actions</span>
    </div>

    <div class="p-3 bg-white rounded border">
      <?php if ($ticket['status'] === 'Closed'): ?>
        <div class="text-muted small mb-0">
          <i class="bi bi-lock-fill me-1"></i> This ticket has already been <strong>Closed</strong>.
        </div>
      <?php else: ?>
        <form method="POST" action="view.php?id=<?= (int)$ticketId ?>" class="d-flex flex-wrap gap-2 align-items-center">
          <input type="hidden" name="action" value="update_status" />
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['engineer_comment_token']) ?>" />
          <label class="form-label small fw-bold text-dark mb-0 me-2" for="engineer_new_status">Status:</label>
          <select name="new_status" id="engineer_new_status" class="form-select form-select-sm" style="max-width: 220px;" required>
            <option value="Open" <?= ($ticket['status'] === 'Open') ? 'selected' : '' ?>>Open</option>
            <option value="Assigned" <?= ($ticket['status'] === 'Assigned') ? 'selected' : '' ?>>Assigned</option>
            <option value="In Progress" <?= ($ticket['status'] === 'In Progress') ? 'selected' : '' ?>>In Progress</option>
            <option value="Resolved" <?= ($ticket['status'] === 'Resolved') ? 'selected' : '' ?>>Resolved</option>
            <option value="Closed" <?= ($ticket['status'] === 'Closed') ? 'selected' : '' ?>>Closed</option>
          </select>
          <button type="submit" class="btn btn-primary btn-sm px-3 fw-semibold text-nowrap">
            Update Status
          </button>
        </form>
        <div class="text-muted small mt-2" style="font-size: 0.78rem;">
          Select <strong>Resolved</strong> once you have fixed the issue, then add a comment below if needed.
        </div>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<!-- ══════════════════════════════════════════
     2. BODY: Subject, Description, Attachments
══════════════════════════════════════════ -->
<div class="dashboard-card mb-4 p-4">
  <h2 class="fs-5 fw-bold text-dark mb-3"><?= htmlspecialchars($ticket['subject']) ?></h2>

  <div class="p-3 bg-light rounded border text-secondary mb-3" style="white-space: pre-wrap; line-height: 1.65; font-size: 0.95rem;">
    <?= htmlspecialchars($ticket['description']) ?>
  </div>

  <!-- Attachments section -->
  <div class="pt-2">
    <label class="form-group-label mb-2"><i class="bi bi-paperclip me-1 text-primary"></i> Attachment</label>
    <?php if (!empty($ticket['attachment'])): ?>
      <?php
        $attachName = basename($ticket['attachment']);
        $attachExt  = strtolower(pathinfo($attachName, PATHINFO_EXTENSION));
        $attachUrl  = '../uploads/' . rawurlencode($attachName);
      ?>
      <?php if (in_array($attachExt, ['jpg', 'jpeg', 'png'], true)): ?>
        <div class="mt-1">
          <a href="<?= htmlspecialchars($attachUrl) ?>" target="_blank" title="Click to open full image">
            <img
              src="<?= htmlspecialchars($attachUrl) ?>"
              alt="<?= htmlspecialchars($attachName) ?>"
              class="img-fluid rounded border shadow-sm"
              style="max-height: 420px; object-fit: contain; background: #f8fafc;"
            />
          </a>
          <div class="mt-2">
            <a href="<?= htmlspecialchars($attachUrl) ?>" class="btn btn-sm btn-light border px-3 py-1 text-primary fw-semibold" target="_blank" download>
              <i class="bi bi-download me-1"></i> <?= htmlspecialchars($attachName) ?>
            </a>
          </div>
        </div>
      <?php else: ?>
        <div>
          <a href="../uploads/<?= htmlspecialchars($ticket['attachment']) ?>" class="btn btn-sm btn-light border px-3 py-2 text-primary fw-semibold" target="_blank" download>
            <i class="bi bi-download me-1"></i> <?= htmlspecialchars($ticket['attachment']) ?>
          </a>
        </div>
      <?php endif; ?>
    <?php else: ?>
      <div class="text-muted small fst-italic">No attachments uploaded for this ticket.</div>
    <?php endif; ?>
  </div>
</div>

<!-- ══════════════════════════════════════════
     3. RESOLUTION HISTORY: Timeline of Status Changes
══════════════════════════════════════════ -->
<div class="dashboard-card mb-4 p-4">
  <h3 class="section-heading mb-3 fs-5">
    <i class="bi bi-clock-history text-primary me-2"></i>Resolution History
  </h3>

  <div class="timeline-wrapper">
    <?php foreach ($history as $idx => $h): ?>
      <?php
        $st = $h['new_status'];
        $stSlug = strtolower(str_replace(' ', '-', $st));
        $isLast = ($idx === count($history) - 1);
      ?>
      <div class="timeline-item d-flex gap-3 position-relative pb-3">
        <!-- Timeline Icon Marker -->
        <div class="timeline-marker-wrap d-flex flex-column align-items-center">
          <div class="timeline-circle bg-primary text-white d-flex align-items-center justify-content-center">
            <?php if ($st === 'Closed'): ?>
              <i class="bi bi-check-all"></i>
            <?php elseif ($st === 'Resolved'): ?>
              <i class="bi bi-check2"></i>
            <?php elseif ($st === 'In Progress'): ?>
              <i class="bi bi-gear-wide-connected"></i>
            <?php elseif ($st === 'Assigned'): ?>
              <i class="bi bi-person-check"></i>
            <?php else: ?>
              <i class="bi bi-plus-circle"></i>
            <?php endif; ?>
          </div>
          <?php if (!$isLast): ?>
            <div class="timeline-line flex-grow-1 bg-secondary-subtle" style="width: 2px; min-height: 24px;"></div>
          <?php endif; ?>
        </div>

        <!-- Timeline Content -->
        <div class="timeline-content pb-2">
          <div class="d-flex align-items-center gap-2">
            <span class="status-badge status-<?= htmlspecialchars($stSlug) ?>" style="font-size: 0.75rem;">
              <?= htmlspecialchars($st) ?>
            </span>
            <span class="small text-muted">
              <?= date('M d, Y', strtotime($h['changed_date'])) . '&nbsp;&nbsp;' . date('h:i A', strtotime($h['changed_date'])) ?>
            </span>
          </div>
          <div class="small text-secondary mt-1">
            <strong><?= htmlspecialchars($h['changer_name'] ?? 'System') ?></strong>: 
            <?= htmlspecialchars($h['notes'] ?? ('Status updated to ' . $st)) ?>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<!-- ══════════════════════════════════════════
     4. CONVERSATION SECTION:
        Comments between user and IT staff, with Add Comment box & Internal Notes
══════════════════════════════════════════ -->
<div class="dashboard-card mb-4 p-4">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h3 class="section-heading mb-0 fs-5">
      <i class="bi bi-chat-dots text-primary me-2"></i>Conversation & Activity
    </h3>
    <?php if (in_array($userRole, ['it_staff', 'admin'])): ?>
      <span class="small text-muted">
        <i class="bi bi-lock-fill text-warning me-1"></i> Internal notes are hidden from caller
      </span>
    <?php endif; ?>
  </div>

  <!-- Comments Stream -->
  <div class="comments-stream mb-4">
    <?php if (empty($comments)): ?>
      <div class="text-center py-4 bg-light rounded border text-muted">
        <i class="bi bi-chat-square-text fs-3 d-block mb-1"></i>
        No messages or comments yet. Add a message below to communicate regarding this ticket.
      </div>
    <?php else: ?>
      <?php foreach ($comments as $c): ?>
        <?php
          $cRole = strtolower($c['role_name'] ?? 'user');
          $isStaff = in_array($cRole, ['admin', 'it_staff', 'engineer']);
          $isInternalNote = !empty($c['is_internal']) && (int)$c['is_internal'] === 1;

          if ($isInternalNote) {
              $cardBg    = '#fefce8'; // warm light yellow
              $borderCol = '#fde047';
              $badgeText = 'Internal Note (Staff Only)';
              $badgeClass = 'bg-warning text-dark border border-warning';
          } elseif ($isStaff) {
              $cardBg    = '#f0f7ff';
              $borderCol = '#bfdbfe';
              $badgeText = ($cRole === 'admin') ? 'Administrator' : (($cRole === 'engineer') ? 'Engineer' : 'IT Staff');
              $badgeClass = 'bg-primary text-white';
          } else {
              $cardBg    = '#ffffff';
              $borderCol = '#e2e8f0';
              $badgeText = 'Caller';
              $badgeClass = 'bg-secondary-subtle text-dark border';
          }
        ?>
        <div class="comment-item p-3 mb-3 rounded" style="background: <?= $cardBg ?>; border: 1px solid <?= $borderCol ?>;">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <div class="d-flex align-items-center gap-2">
              <div class="rounded-circle d-flex align-items-center justify-content-center text-white fw-bold" style="width: 32px; height: 32px; background: <?= $isInternalNote ? '#d97706' : ($isStaff ? '#2563eb' : '#64748b') ?>; font-size: 0.8rem;">
                <?= $isInternalNote ? '<i class="bi bi-lock-fill"></i>' : strtoupper(substr($c['full_name'], 0, 1)) ?>
              </div>
              <strong class="text-dark"><?= htmlspecialchars($c['full_name']) ?></strong>
              <span class="badge <?= $badgeClass ?>" style="font-size: 0.68rem; letter-spacing: 0.3px;">
                <?php if ($isInternalNote): ?>
                  <i class="bi bi-lock-fill me-1"></i>
                <?php endif; ?>
                <?= $badgeText ?>
              </span>
            </div>
            <span class="small text-muted">
              <?= date('M d, Y', strtotime($c['comment_date'])) . '&nbsp;&nbsp;' . date('h:i A', strtotime($c['comment_date'])) ?>
            </span>
          </div>
          <div class="text-secondary ps-4" style="white-space: pre-wrap; font-size: 0.92rem; line-height: 1.55;">
            <?= htmlspecialchars($c['comment_text']) ?>
          </div>
          <?php if (!empty($c['attachment'])): ?>
            <div class="ps-4 mt-2">
              <a href="../uploads/comment_attachments/<?= rawurlencode(basename($c['attachment'])) ?>" class="btn btn-sm btn-light border text-primary fw-semibold" target="_blank" rel="noopener" download>
                <i class="bi bi-paperclip me-1"></i> Download attached file
              </a>
            </div>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <!-- Add Comment / Internal Note Box -->
  <div class="add-comment-box pt-3 border-top">
    <h4 class="fs-6 fw-bold text-dark mb-2"><?= in_array($userRole, ['user', 'engineer'], true) ? 'Add a Comment' : 'Add Response or Note' ?></h4>
    <form method="POST" action="view.php?id=<?= (int)$ticketId ?>" enctype="multipart/form-data" novalidate>
      <?php if ($userRole === 'engineer'): ?>
        <input type="hidden" name="action" value="add_comment" />
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['engineer_comment_token']) ?>" />
      <?php elseif ($userRole === 'user'): ?>
        <input type="hidden" name="action" value="add_comment" />
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['user_comment_token']) ?>" />
      <?php elseif (in_array($userRole, ['it_staff', 'admin'], true)): ?>
        <input type="hidden" name="action" value="add_comment" />
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['staff_comment_token']) ?>" />
      <?php endif; ?>

      <!-- Staff Option: Public Comment vs Internal Note -->
      <?php if (in_array($userRole, ['it_staff', 'admin'])): ?>
        <div class="mb-3 d-flex flex-wrap gap-4 p-2 bg-light rounded border">
          <div class="form-check mb-0">
            <input class="form-check-input" type="radio" name="comment_type" id="typePublic" value="public" checked />
            <label class="form-check-label small fw-semibold text-dark" for="typePublic">
              <i class="bi bi-chat-text text-primary me-1"></i> Public Comment (Visible to caller & IT staff)
            </label>
          </div>
          <div class="form-check mb-0">
            <input class="form-check-input" type="radio" name="comment_type" id="typeInternal" value="internal" />
            <label class="form-check-label small fw-semibold text-warning-emphasis" for="typeInternal">
              <i class="bi bi-lock-fill text-warning me-1"></i> Internal Note (Only visible to IT staff & Admin)
            </label>
          </div>
        </div>
      <?php endif; ?>

      <div class="mb-3">
        <textarea
          class="form-control"
          id="comment_text"
          name="comment_text"
          rows="3"
          placeholder="<?= ($userRole === 'engineer') ? 'Describe the fix or add a ticket update...' : (($userRole === 'user') ? 'Write a comment about this ticket...' : 'Write your comment or internal staff update...') ?>"
          required
        ><?= htmlspecialchars($commentTextValue) ?></textarea>
      </div>

      <?php if ($userRole !== 'engineer'): ?>
      <!-- Optional Attachment for Response / Note -->
      <div class="mb-3">
        <label class="form-label small fw-semibold text-muted mb-1" for="comment_attachment">
          <i class="bi bi-paperclip text-primary me-1"></i> Attach File <span class="fw-normal">(Optional, max 5 MB)</span>
        </label>
        <div class="attachment-box" id="commentAttachmentBox">
          <i class="bi bi-paperclip fs-5 text-primary"></i>
          <span class="attachment-text" id="commentAttachmentText">Attach a JPG, PNG, PDF, TXT, or LOG file</span>
          <input type="file" class="attachment-file-input" id="comment_attachment" name="comment_attachment" accept=".jpg,.jpeg,.png,.pdf,.txt,.log" />
        </div>
        <div id="commentFileSelected" class="small text-muted mt-2 fw-semibold d-none d-flex align-items-center justify-content-between">
          <span>
            <i class="bi bi-file-earmark-check text-success me-1"></i> Selected file: <span id="commentFileName"></span>
          </span>
          <button type="button" class="btn btn-sm btn-link text-danger text-decoration-none p-0" id="clearCommentAttachment">
            <i class="bi bi-x-circle me-1"></i>Remove
          </button>
        </div>
      </div>
      <?php endif; ?>

      <div class="d-flex justify-content-end">
        <button type="submit" class="btn btn-primary fw-semibold px-4">
          <i class="bi bi-send me-1"></i> <?= in_array($userRole, ['it_staff', 'admin'], true) ? 'Post Update' : 'Post Comment' ?>
        </button>
      </div>
    </form>
  </div>
</div>

<script>
  document.addEventListener('DOMContentLoaded', () => {
    const commentFileInput = document.getElementById('comment_attachment');
    const commentFileWrap  = document.getElementById('commentFileSelected');
    const commentFileName  = document.getElementById('commentFileName');
    const clearAttachBtn   = document.getElementById('clearCommentAttachment');

    if (commentFileInput && commentFileWrap && commentFileName) {
      commentFileInput.addEventListener('change', () => {
        if (commentFileInput.files && commentFileInput.files.length > 0) {
          commentFileName.textContent = commentFileInput.files[0].name;
          commentFileWrap.classList.remove('d-none');
        } else {
          commentFileWrap.classList.add('d-none');
        }
      });
    }

    if (clearAttachBtn && commentFileInput && commentFileWrap) {
      clearAttachBtn.addEventListener('click', () => {
        commentFileInput.value = '';
        commentFileWrap.classList.add('d-none');
      });
    }
  });
</script>

<style>
  .ticket-user-status-form {
    display: flex;
    flex-wrap: nowrap;
    align-items: center;
    gap: 0.5rem;
  }
  .ticket-user-status-form label {
    white-space: nowrap;
  }
  .ticket-user-status-form select {
    width: 220px;
    min-width: 0;
  }
  .ticket-user-status-form button {
    white-space: nowrap;
  }

  @media (max-width: 575.98px) {
    .ticket-user-status-wrap {
      flex: 1 0 100%;
    }
    .ticket-user-status-form {
      display: grid;
      grid-template-columns: auto minmax(0, 1fr);
      width: 100%;
      gap: 0.5rem;
    }
    .ticket-user-status-form select {
      width: 100%;
    }
    .ticket-user-status-form button {
      grid-column: 1 / -1;
      width: 100%;
    }
  }

  .timeline-circle {
    width: 28px;
    height: 28px;
    border-radius: 50%;
    font-size: 0.8rem;
    box-shadow: 0 2px 6px rgba(37, 99, 235, 0.25);
  }
</style>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

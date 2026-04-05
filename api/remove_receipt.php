<?php
session_start();
require_once '../config/database.php';
require_once '../includes/functions.php';

header('Content-Type: application/json');

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

try {
    // Get user info
    $user = getUserById($db, $_SESSION['user_id']);
    if (!$user) {
        throw new Exception('User not found');
    }

    // Get receipt ID
    $receipt_id = (int)($_POST['receipt_id'] ?? 0);
    if (!$receipt_id) {
        throw new Exception('Receipt ID is required');
    }

    // Get receipt info
    $stmt = $db->prepare("
        SELECT r.*, e.created_by, e.is_draft, e.status 
        FROM receipt_numbers r 
        JOIN expenses e ON r.expense_id = e.id 
        WHERE r.id = ?
    ");
    $stmt->execute([$receipt_id]);
    $receipt = $stmt->fetch();

    if (!$receipt) {
        throw new Exception('Receipt not found');
    }

    // Check permissions
    $can_edit = false;
    if ($user['role'] === 'administrator') {
        $can_edit = true;
    } elseif ($user['role'] === 'data_entry' && $receipt['created_by'] == $user['id'] && $receipt['is_draft'] == 1) {
        $can_edit = true;
    } elseif ($user['role'] === 'checker' && $receipt['status'] === 'open' && $receipt['is_draft'] == 0) {
        $can_edit = true;
    }

    if (!$can_edit) {
        throw new Exception('You do not have permission to remove this receipt');
    }

    // Remove receipt image file if exists
    if (!empty($receipt['receipt_image'])) {
        $image_path = '../uploads/receipts/' . $receipt['receipt_image'];
        if (file_exists($image_path)) {
            unlink($image_path);
        }
    }

    // Remove associated deductions first
    $stmt = $db->prepare("DELETE FROM receipt_deductions WHERE receipt_number_id = ?");
    $stmt->execute([$receipt_id]);

    // Remove receipt
    $stmt = $db->prepare("DELETE FROM receipt_numbers WHERE id = ?");
    $stmt->execute([$receipt_id]);

    // Log activity
    logActivity(
        $db,
        $user['id'],
        'remove_receipt',
        'receipt_numbers',
        $receipt_id,
        "Removed receipt #{$receipt['receipt_number']} from expense {$receipt['expense_id']}",
        $_SERVER['REMOTE_ADDR'],
        $_SERVER['HTTP_USER_AGENT']
    );

    echo json_encode([
        'success' => true,
        'message' => 'Receipt removed successfully'
    ]);

} catch (Exception $e) {
    error_log('Remove receipt error: ' . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?>

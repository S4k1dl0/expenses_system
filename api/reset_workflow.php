<?php
session_start();
require_once '../config/database.php';
require_once '../includes/functions.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'administrator') {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized - Admin access required']);
    exit();
}

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit();
}

try {
    $database = new Database();
    $db = $database->getConnection();
    
    $user_id = $_SESSION['user_id'];
    $expense_id = $_POST['expense_id'] ?? null;
    $comment = trim($_POST['comment'] ?? 'Admin: Reset workflow to Open status');

    // Validate input
    if (!$expense_id) {
        throw new Exception('Expense ID is required');
    }
    
    // Get expense details
    $stmt = $db->prepare("SELECT * FROM expenses WHERE id = ?");
    $stmt->execute([$expense_id]);
    $expense = $stmt->fetch();
    
    if (!$expense) {
        throw new Exception('Expense not found');
    }
    
    $current_status = $expense['status'];
    
    // Reset expense to open status and clear all workflow fields
    $stmt = $db->prepare("
        UPDATE expenses 
        SET status = 'open',
            checker_reviewed_by = NULL,
            checker_reviewed_at = NULL,
            checker_comment = NULL,
            verification_by = NULL,
            verification_date = NULL,
            verification_amount = NULL,
            verification_transfer_no = NULL,
            verification_slip_image = NULL,
            reviewer_by = NULL,
            reviewer_date = NULL,
            reviewer_amount = NULL,
            reviewer_transfer_no = NULL,
            reviewer_slip_image = NULL,
            batch_verification_id = NULL,
            batch_review_id = NULL,
            updated_at = NOW()
        WHERE id = ?
    ");
    $stmt->execute([$expense_id]);
    
    // Log the activity
    $activity_description = "Admin reset workflow: Changed status from '{$current_status}' to 'open' and cleared all workflow data";
    if (!empty($comment)) {
        $activity_description .= ". Comment: " . $comment;
    }
    
    logActivity(
        $db,
        $user_id,
        'admin_reset_workflow',
        'expenses',
        $expense_id,
        $activity_description,
        $_SERVER['REMOTE_ADDR'],
        $_SERVER['HTTP_USER_AGENT']
    );
    
    echo json_encode([
        'success' => true,
        'message' => 'Workflow reset successfully',
        'data' => [
            'expense_id' => $expense_id,
            'old_status' => $current_status,
            'new_status' => 'open',
            'reset_at' => date('Y-m-d H:i:s')
        ]
    ]);
    
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>

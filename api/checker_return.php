<?php
session_start();
require_once '../config/database.php';
require_once '../includes/functions.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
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
    $user_role = $_SESSION['role'];
    $expense_id = $_POST['expense_id'] ?? null;
    $comment = trim($_POST['comment'] ?? '');

    // Validate input
    if (!$expense_id) {
        throw new Exception('Expense ID is required');
    }
    
    if (empty($comment)) {
        throw new Exception('Comment is required when returning expense for correction');
    }
    
    // Check if user has checker role
    if ($user_role !== 'checker' && $user_role !== 'administrator') {
        throw new Exception('You do not have permission to perform this action');
    }
    
    // Get expense details
    $stmt = $db->prepare("SELECT * FROM expenses WHERE id = ?");
    $stmt->execute([$expense_id]);
    $expense = $stmt->fetch();
    
    if (!$expense) {
        throw new Exception('Expense not found');
    }
    
    // Validate expense status
    if ($expense['status'] !== 'open' || $expense['is_draft'] != 0) {
        throw new Exception('Expense must be in submitted (non-draft) open status');
    }

    // Check if already reviewed by another checker (for non-administrator users)
    if ($user_role !== 'administrator' && !empty($expense['checker_reviewed_by'])) {
        throw new Exception('Expense has already been reviewed by another checker');
    }

    // Return expense to draft mode for correction
    $stmt = $db->prepare("
        UPDATE expenses 
        SET is_draft = 1, 
            checker_reviewed_by = ?, 
            checker_reviewed_at = NOW(), 
            checker_comment = ?,
            updated_at = NOW()
        WHERE id = ?
    ");
    $stmt->execute([$user_id, $comment, $expense_id]);
    
    // Log the activity
    logActivity(
        $db,
        $user_id,
        'checker_return',
        'expenses',
        $expense_id,
        "Checker returned expense {$expense['exno']} for correction. Comment: " . $comment,
        $_SERVER['REMOTE_ADDR'],
        $_SERVER['HTTP_USER_AGENT']
    );
    
    echo json_encode([
        'success' => true,
        'message' => 'Expense returned for correction successfully',
        'data' => [
            'expense_id' => $expense_id,
            'new_status' => 'open',
            'is_draft' => 1,
            'reviewed_at' => date('Y-m-d H:i:s'),
            'comment' => $comment
        ]
    ]);
    
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>

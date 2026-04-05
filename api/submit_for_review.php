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



    // Validate CSRF token
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        throw new Exception('Invalid CSRF token');
    }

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
    
    // Check if user can submit this expense
    if (!canSubmitExpense($expense, $user_role, $user_id)) {
        throw new Exception('You do not have permission to submit this expense');
    }
    
    // Validate that expense is in draft mode
    if ($expense['is_draft'] != 1) {
        throw new Exception('Expense is not in draft mode');
    }
    
    if ($expense['status'] !== 'open') {
        throw new Exception('Expense must be in open status to submit');
    }
    
    // Check if expense has required data (receipts, etc.)
    $stmt = $db->prepare("SELECT COUNT(*) as receipt_count FROM receipt_numbers WHERE expense_id = ?");
    $stmt->execute([$expense_id]);
    $receipt_count = $stmt->fetch()['receipt_count'];
    
    if ($receipt_count == 0) {
        throw new Exception('Expense must have at least one receipt to submit');
    }
    
    // Update expense to submitted status
    $stmt = $db->prepare("
        UPDATE expenses 
        SET is_draft = 0, submitted_at = NOW(), updated_at = NOW()
        WHERE id = ?
    ");
    $stmt->execute([$expense_id]);
    
    // Log the activity
    logActivity(
        $db,
        $user_id,
        'submit',
        'expenses',
        $expense_id,
        "Submitted expense {$expense['exno']} for checker review",
        $_SERVER['REMOTE_ADDR'],
        $_SERVER['HTTP_USER_AGENT']
    );
    
    echo json_encode([
        'success' => true,
        'message' => 'Expense submitted for review successfully',
        'data' => [
            'expense_id' => $expense_id,
            'submitted_at' => date('Y-m-d H:i:s')
        ]
    ]);
    
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>

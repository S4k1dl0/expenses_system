<?php
session_start();
require_once '../config/database.php';
require_once '../includes/functions.php';

// Check if user is logged in and has checker role
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['checker', 'administrator'])) {
    header('Location: ../login.php');
    exit();
}

$database = new Database();
$db = $database->getConnection();
$user = [
    'id' => $_SESSION['user_id'],
    'role' => $_SESSION['role'],
    'full_name' => $_SESSION['full_name']
];

// Get pending expenses for checker review
$stmt = $db->prepare("
    SELECT 
        e.*,
        i.name as item_name,
        c.name as customer_name,
        d.name as driver_name,
        u.full_name as created_by_name,
        DATEDIFF(NOW(), e.submitted_at) as days_pending
    FROM expenses e
    LEFT JOIN items i ON e.item_id = i.id
    LEFT JOIN customers c ON e.customer_id = c.id
    LEFT JOIN drivers d ON e.driver_id = d.id
    LEFT JOIN users u ON e.created_by = u.id
    WHERE e.status = 'open' 
      AND e.is_draft = 0 
      AND e.checker_reviewed_by IS NULL
    ORDER BY e.submitted_at ASC
");
$stmt->execute();
$pending_expenses = $stmt->fetchAll();

// Get statistics
$stats = [
    'pending_count' => count($pending_expenses),
    'today_submitted' => 0,
    'overdue_count' => 0
];

foreach ($pending_expenses as $expense) {
    if ($expense['submitted_at'] && date('Y-m-d', strtotime($expense['submitted_at'])) === date('Y-m-d')) {
        $stats['today_submitted']++;
    }
    if ($expense['days_pending'] > 2) { // Consider overdue after 2 days
        $stats['overdue_count']++;
    }
}

// Get recent checker activity
$stmt = $db->prepare("
    SELECT 
        e.exno,
        e.status,
        e.checker_reviewed_at,
        e.checker_comment,
        u.full_name as created_by_name
    FROM expenses e
    LEFT JOIN users u ON e.created_by = u.id
    WHERE e.checker_reviewed_by = ?
    ORDER BY e.checker_reviewed_at DESC
    LIMIT 10
");
$stmt->execute([$user['id']]);
$recent_activity = $stmt->fetchAll();

$page_title = 'Checker Dashboard';
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?> - Expense Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .stat-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 20px;
        }
        .stat-card.warning {
            background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
        }
        .stat-card.success {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
        }
        .expense-card {
            border-left: 4px solid #007bff;
            transition: all 0.3s ease;
        }
        .expense-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        .overdue {
            border-left-color: #dc3545 !important;
        }
        .priority-high {
            border-left-color: #ffc107 !important;
        }
    </style>
</head>
<body>
    <?php include '../includes/navbar.php'; ?>
    
    <div class="container-fluid mt-4">
        <div class="row">
            <div class="col-12">
                <h1><i class="fas fa-user-edit text-warning"></i> Checker Dashboard</h1>
                <p class="text-muted">Review and approve submitted expenses</p>
            </div>
        </div>

        <!-- Statistics Cards -->
        <div class="row">
            <div class="col-md-3">
                <div class="stat-card">
                    <h3><?php echo $stats['pending_count']; ?></h3>
                    <p><i class="fas fa-clock"></i> Pending Review</p>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card success">
                    <h3><?php echo $stats['today_submitted']; ?></h3>
                    <p><i class="fas fa-calendar-day"></i> Submitted Today</p>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card warning">
                    <h3><?php echo $stats['overdue_count']; ?></h3>
                    <p><i class="fas fa-exclamation-triangle"></i> Overdue (>2 days)</p>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <h3><?php echo count($recent_activity); ?></h3>
                    <p><i class="fas fa-check-circle"></i> Recent Reviews</p>
                </div>
            </div>
        </div>

        <!-- Pending Expenses -->
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-list"></i> Expenses Pending Review</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($pending_expenses)): ?>
                            <div class="text-center py-4">
                                <i class="fas fa-check-circle text-success" style="font-size: 3rem;"></i>
                                <h4 class="mt-3">All caught up!</h4>
                                <p class="text-muted">No expenses pending review at the moment.</p>
                            </div>
                        <?php else: ?>
                            <div class="row">
                                <?php foreach ($pending_expenses as $expense): ?>
                                    <div class="col-md-6 col-lg-4 mb-3">
                                        <div class="card expense-card <?php echo $expense['days_pending'] > 2 ? 'overdue' : ($expense['days_pending'] > 1 ? 'priority-high' : ''); ?>">
                                            <div class="card-body">
                                                <h6 class="card-title">
                                                    <strong><?php echo htmlspecialchars($expense['exno']); ?></strong>
                                                    <?php if ($expense['days_pending'] > 2): ?>
                                                        <span class="badge bg-danger">Overdue</span>
                                                    <?php elseif ($expense['days_pending'] > 1): ?>
                                                        <span class="badge bg-warning">Priority</span>
                                                    <?php endif; ?>
                                                </h6>
                                                <p class="card-text">
                                                    <small class="text-muted">
                                                        <i class="fas fa-user"></i> <?php echo htmlspecialchars($expense['created_by_name']); ?><br>
                                                        <i class="fas fa-calendar"></i> <?php echo date('d/m/Y', strtotime($expense['submitted_at'])); ?><br>
                                                        <i class="fas fa-money-bill"></i> ฿<?php echo number_format($expense['total_amount'], 2); ?>
                                                    </small>
                                                </p>
                                                <div class="d-grid gap-2">
                                                    <a href="../expenses/view.php?id=<?php echo $expense['id']; ?>" class="btn btn-primary btn-sm">
                                                        <i class="fas fa-eye"></i> Review
                                                    </a>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

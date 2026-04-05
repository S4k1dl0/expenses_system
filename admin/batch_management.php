<?php
session_start();
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/BatchOperations.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'administrator') {
    header('Location: ../login.php');
    exit();
}

$database = new Database();
$db = $database->getConnection();
$batchOps = new BatchOperations($db);

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];

// Get filter parameters
$operation_type = $_GET['type'] ?? '';
$status_filter = $_GET['status'] ?? '';
$user_filter = $_GET['user'] ?? '';
$date_from = $_GET['date_from'] ?? date('Y-m-01');
$date_to = $_GET['date_to'] ?? date('Y-m-d');

// Build query conditions
$where_conditions = [];
$params = [];

if (!empty($operation_type)) {
    $where_conditions[] = 'bo.operation_type = ?';
    $params[] = $operation_type;
}

if (!empty($status_filter)) {
    $where_conditions[] = 'bo.status = ?';
    $params[] = $status_filter;
}

if (!empty($user_filter)) {
    $where_conditions[] = 'bo.user_id = ?';
    $params[] = $user_filter;
}

if (!empty($date_from)) {
    $where_conditions[] = 'DATE(bo.created_at) >= ?';
    $params[] = $date_from;
}

if (!empty($date_to)) {
    $where_conditions[] = 'DATE(bo.created_at) <= ?';
    $params[] = $date_to;
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// Get batch operations with pending expenses count (รวม legacy batches)
$stmt = $db->prepare("
    SELECT
        bo.*,
        u.full_name as user_name,
        COALESCE(COUNT(bi.id), 0) as batch_items_count,
        SUM(CASE WHEN bi.status = 'completed' THEN 1 ELSE 0 END) as completed_items,
        SUM(CASE WHEN bi.status = 'failed' THEN 1 ELSE 0 END) as failed_items,
        -- Count pending expenses from both new (batch_items) and legacy (expenses only) systems
        (
            -- Count from batch_items (new system)
            SELECT COUNT(*) FROM batch_items bi2
            INNER JOIN expenses e2 ON bi2.expense_id = e2.id
            WHERE bi2.batch_id = bo.batch_id AND e2.status = 'pending'
        ) + (
            -- Count from expenses only (legacy system)
            SELECT COUNT(*) FROM expenses e3
            LEFT JOIN batch_items bi3 ON e3.id = bi3.expense_id
            WHERE (
                (bo.operation_type = 'verification' AND e3.batch_verification_id = bo.batch_id) OR
                (bo.operation_type = 'review' AND e3.batch_review_id = bo.batch_id)
            )
            AND e3.status = 'pending'
            AND bi3.expense_id IS NULL  -- ไม่มีใน batch_items (legacy only)
        ) as pending_expenses_count
    FROM batch_operations bo
    LEFT JOIN users u ON bo.user_id = u.id
    LEFT JOIN batch_items bi ON bo.batch_id = bi.batch_id
    LEFT JOIN expenses e ON bi.expense_id = e.id
    $where_clause
    GROUP BY bo.id
    ORDER BY bo.created_at DESC
");

$stmt->execute($params);
$batch_operations = $stmt->fetchAll();

// Get ALL pending expenses for reset functionality
// รวมทั้งรายการใหม่ (ใน batch_items) และรายการเก่า (ใน expenses เท่านั้น) และรายการที่ยังไม่ได้ batch

// 1. รายการใหม่ที่มีใน batch_items (ทุกสถานะ batch)
$new_expenses_stmt = $db->prepare("
    SELECT
        e.id,
        e.exno,
        e.status,
        e.transfer_amount,
        e.batch_verification_id,
        e.batch_review_id,
        i.name as item_name,
        c.name as customer_name,
        bo.batch_id,
        bo.operation_type,
        bo.status as batch_status,
        bo.created_at as batch_created_at,
        u.full_name as batch_created_by,
        bi.processed_at as batch_item_processed_at,
        'new' as batch_type
    FROM batch_items bi
    INNER JOIN batch_operations bo ON bi.batch_id = bo.batch_id
    INNER JOIN expenses e ON bi.expense_id = e.id
    LEFT JOIN items i ON e.item_id = i.id
    LEFT JOIN customers c ON e.customer_id = c.id
    LEFT JOIN users u ON bo.user_id = u.id
    WHERE e.status = 'pending'
");
$new_expenses_stmt->execute();
$new_expenses = $new_expenses_stmt->fetchAll();

// 2. รายการเก่าที่มีแค่ใน expenses (ไม่มีใน batch_items)
$old_expenses_stmt = $db->prepare("
    SELECT
        e.id,
        e.exno,
        e.status,
        e.transfer_amount,
        e.batch_verification_id,
        e.batch_review_id,
        i.name as item_name,
        c.name as customer_name,
        COALESCE(e.batch_verification_id, e.batch_review_id) as batch_id,
        CASE
            WHEN e.batch_verification_id IS NOT NULL THEN 'verification'
            WHEN e.batch_review_id IS NOT NULL THEN 'review'
            ELSE 'unknown'
        END as operation_type,
        'legacy' as batch_status,
        e.updated_at as batch_created_at,
        'System' as batch_created_by,
        NULL as batch_item_processed_at,
        'legacy' as batch_type
    FROM expenses e
    LEFT JOIN items i ON e.item_id = i.id
    LEFT JOIN customers c ON e.customer_id = c.id
    LEFT JOIN batch_items bi ON e.id = bi.expense_id
    WHERE e.status = 'pending'
    AND (e.batch_verification_id IS NOT NULL OR e.batch_review_id IS NOT NULL)
    AND bi.expense_id IS NULL  -- ไม่มีใน batch_items (รายการเก่า)
");
$old_expenses_stmt->execute();
$old_expenses = $old_expenses_stmt->fetchAll();

// 3. รายการ pending ที่ยังไม่ได้ทำ batch เลย (ไม่อยู่ใน batch_items)
$no_batch_expenses_stmt = $db->prepare("
    SELECT
        e.id,
        e.exno,
        e.status,
        e.transfer_amount,
        e.batch_verification_id,
        e.batch_review_id,
        i.name as item_name,
        c.name as customer_name,
        NULL as batch_id,
        'none' as operation_type,
        'no_batch' as batch_status,
        e.created_at as batch_created_at,
        'No Batch' as batch_created_by,
        NULL as batch_item_processed_at,
        'no_batch' as batch_type
    FROM expenses e
    LEFT JOIN items i ON e.item_id = i.id
    LEFT JOIN customers c ON e.customer_id = c.id
    LEFT JOIN batch_items bi ON e.id = bi.expense_id
    WHERE e.status = 'pending'
    AND e.batch_verification_id IS NULL
    AND e.batch_review_id IS NULL
    AND bi.expense_id IS NULL  -- ไม่อยู่ใน batch_items (ป้องกันการซ้ำ)
");
$no_batch_expenses_stmt->execute();
$no_batch_expenses = $no_batch_expenses_stmt->fetchAll();

// รวมรายการทั้งหมด
$pending_expenses = array_merge($new_expenses, $old_expenses, $no_batch_expenses);

// เรียงลำดับตาม batch_created_at และ exno
usort($pending_expenses, function($a, $b) {
    $time_a = strtotime($a['batch_created_at']);
    $time_b = strtotime($b['batch_created_at']);
    if ($time_a == $time_b) {
        return strcmp($a['exno'], $b['exno']);
    }
    return $time_b - $time_a; // ใหม่ก่อน
});

// จำกัดจำนวน (เพิ่มจาก 100 เป็น 500 เพื่อแสดงข้อมูลให้ครบ)
$pending_expenses = array_slice($pending_expenses, 0, 500);

// Get summary statistics with reset tracking
$summary_stmt = $db->prepare("
    SELECT
        COUNT(*) as total_batches,
        SUM(CASE WHEN operation_type = 'verification' THEN 1 ELSE 0 END) as verification_count,
        SUM(CASE WHEN operation_type = 'review' THEN 1 ELSE 0 END) as review_count,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_count,
        SUM(CASE WHEN status = 'processing' THEN 1 ELSE 0 END) as processing_count,
        SUM(CASE WHEN status = 'completed' AND (is_reset = 0 OR is_reset IS NULL) THEN 1 ELSE 0 END) as completed_count,
        SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed_count,
        -- Reset statistics
        SUM(CASE WHEN is_reset = 1 THEN 1 ELSE 0 END) as reset_batches_count,
        COALESCE(SUM(reset_count), 0) as total_reset_items,
        COALESCE(SUM(total_amount), 0) as original_total_amount,
        -- Active statistics (excluding fully reset batches)
        SUM(CASE WHEN is_reset = 0 OR (is_reset = 1 AND reset_count < item_count) THEN 1 ELSE 0 END) as active_batches_count,
        SUM(CASE WHEN is_reset = 0 THEN
            CASE WHEN operation_type = 'verification' THEN 1 ELSE 0 END
            WHEN is_reset = 1 AND reset_count < item_count THEN
            CASE WHEN operation_type = 'verification' THEN 1 ELSE 0 END
            ELSE 0 END) as active_verification_count,
        SUM(CASE WHEN is_reset = 0 THEN
            CASE WHEN operation_type = 'review' THEN 1 ELSE 0 END
            WHEN is_reset = 1 AND reset_count < item_count THEN
            CASE WHEN operation_type = 'review' THEN 1 ELSE 0 END
            ELSE 0 END) as active_review_count,
        -- Calculate reset amount
        COALESCE(SUM(CASE WHEN is_reset = 1 THEN
            (total_amount * reset_count / GREATEST(item_count, 1))
            ELSE 0 END), 0) as reset_total_amount
    FROM batch_operations bo
    $where_clause
");

try {
    $summary_stmt->execute($params);
    $summary = $summary_stmt->fetch();
} catch (PDOException $e) {
    error_log("Summary query error: " . $e->getMessage());
    // Fallback to basic summary without reset tracking
    $basic_summary_stmt = $db->prepare("
        SELECT
            COUNT(*) as total_batches,
            SUM(CASE WHEN operation_type = 'verification' THEN 1 ELSE 0 END) as verification_count,
            SUM(CASE WHEN operation_type = 'review' THEN 1 ELSE 0 END) as review_count,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_count,
            SUM(CASE WHEN status = 'processing' THEN 1 ELSE 0 END) as processing_count,
            SUM(CASE WHEN status = 'completed' AND (is_reset = 0 OR is_reset IS NULL) THEN 1 ELSE 0 END) as completed_count,
            SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed_count,
            0 as reset_batches_count,
            0 as total_reset_items,
            COALESCE(SUM(total_amount), 0) as original_total_amount,
            COUNT(*) as active_batches_count,
            SUM(CASE WHEN operation_type = 'verification' THEN 1 ELSE 0 END) as active_verification_count,
            SUM(CASE WHEN operation_type = 'review' THEN 1 ELSE 0 END) as active_review_count,
            0 as reset_total_amount
        FROM batch_operations bo
        $where_clause
    ");
    $basic_summary_stmt->execute($params);
    $summary = $basic_summary_stmt->fetch();
}

// Note: $total_pending_expenses variable removed as we now show all pending expenses
// count($pending_expenses) represents the actual total count displayed

// Get users for filter
$users_stmt = $db->query("SELECT id, full_name FROM users WHERE is_active = 1 ORDER BY full_name");
$users = $users_stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Batch Management - Admin Panel</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
    <style>
        .batch-card {
            transition: transform 0.2s;
        }
        .batch-card:hover {
            transform: translateY(-2px);
        }
        .status-badge {
            font-size: 0.8em;
        }
        .progress-mini {
            height: 8px;
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary">
        <div class="container-fluid">
            <a class="navbar-brand" href="../dashboard.php">
                <i class="fas fa-receipt me-2"></i>Expenses System
            </a>
            
            <div class="navbar-nav ms-auto">
                <a class="nav-link" href="index.php">
                    <i class="fas fa-arrow-left me-1"></i>Back to Admin
                </a>
            </div>
        </div>
    </nav>

    <div class="container-fluid mt-4">
        <div class="row">
            <div class="col-12">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h1><i class="fas fa-tasks me-2"></i>Batch Operations Management</h1>
                    <div class="d-flex gap-2">
                        <a href="../expenses/multi_verification.php" class="btn btn-primary">
                            <i class="fas fa-plus me-1"></i>New Verification Batch
                        </a>
                        <a href="../expenses/multi_review.php" class="btn btn-success">
                            <i class="fas fa-plus me-1"></i>New Review Batch
                        </a>
                    </div>
                </div>

                <!-- Filters -->
                <div class="search-filter-bar">
                    <form method="GET" class="row g-3">
                        <div class="col-md-2">
                            <label for="type" class="form-label">Operation Type</label>
                            <select class="form-select" id="type" name="type">
                                <option value="">All Types</option>
                                <option value="verification" <?php echo $operation_type === 'verification' ? 'selected' : ''; ?>>Verification</option>
                                <option value="review" <?php echo $operation_type === 'review' ? 'selected' : ''; ?>>Review</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label for="status" class="form-label">Status</label>
                            <select class="form-select" id="status" name="status">
                                <option value="">All Status</option>
                                <option value="pending" <?php echo $status_filter === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                <option value="processing" <?php echo $status_filter === 'processing' ? 'selected' : ''; ?>>Processing</option>
                                <option value="completed" <?php echo $status_filter === 'completed' ? 'selected' : ''; ?>>Completed</option>
                                <option value="failed" <?php echo $status_filter === 'failed' ? 'selected' : ''; ?>>Failed</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label for="user" class="form-label">Created By</label>
                            <select class="form-select" id="user" name="user">
                                <option value="">All Users</option>
                                <?php foreach ($users as $user): ?>
                                    <option value="<?php echo $user['id']; ?>" 
                                            <?php echo $user_filter == $user['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($user['full_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label for="date_from" class="form-label">Date From</label>
                            <input type="date" class="form-control" id="date_from" name="date_from" 
                                   value="<?php echo htmlspecialchars($date_from); ?>">
                        </div>
                        <div class="col-md-2">
                            <label for="date_to" class="form-label">Date To</label>
                            <input type="date" class="form-control" id="date_to" name="date_to" 
                                   value="<?php echo htmlspecialchars($date_to); ?>">
                        </div>
                        <div class="col-md-1">
                            <label class="form-label">&nbsp;</label>
                            <div class="d-grid">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-search"></i>
                                </button>
                            </div>
                        </div>
                        <div class="col-md-1">
                            <label class="form-label">&nbsp;</label>
                            <div class="d-grid">
                                <a href="batch_management.php" class="btn btn-outline-warning" title="Reset">
                                    <i class="fas fa-undo"></i>
                                </a>
                            </div>
                        </div>
                    </form>
                </div>

                <!-- Summary Statistics -->
                <div class="row mb-4">
                    <!-- Active Batches Statistics -->
                    <div class="col-md-2">
                        <div class="card bg-primary text-white">
                            <div class="card-body text-center">
                                <h4><?php echo $summary['active_batches_count']; ?></h4>
                                <small>Active Batches</small>
                                <div class="mt-1">
                                    <small class="opacity-75">
                                        Total: <?php echo $summary['total_batches']; ?>
                                    </small>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="card bg-info text-white">
                            <div class="card-body text-center">
                                <h4><?php echo $summary['active_verification_count']; ?></h4>
                                <small>Active Verification</small>
                                <div class="mt-1">
                                    <small class="opacity-75">
                                        Total: <?php echo $summary['verification_count']; ?>
                                    </small>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="card bg-success text-white">
                            <div class="card-body text-center">
                                <h4><?php echo $summary['active_review_count']; ?></h4>
                                <small>Active Review</small>
                                <div class="mt-1">
                                    <small class="opacity-75">
                                        Total: <?php echo $summary['review_count']; ?>
                                    </small>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="card bg-warning text-white">
                            <div class="card-body text-center">
                                <h4><?php echo $summary['pending_count']; ?></h4>
                                <small>Pending</small>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="card bg-success text-white">
                            <div class="card-body text-center">
                                <h4><?php echo $summary['completed_count']; ?></h4>
                                <small>Completed</small>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="card bg-danger text-white">
                            <div class="card-body text-center">
                                <h4><?php echo $summary['failed_count']; ?></h4>
                                <small>Failed</small>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Reset Statistics Row -->
                <?php if ($summary['reset_batches_count'] > 0): ?>
                <div class="row mb-4">
                    <div class="col-md-3">
                        <div class="card bg-warning text-dark border-warning">
                            <div class="card-body text-center">
                                <h4>
                                    <i class="fas fa-undo me-2"></i><?php echo $summary['reset_batches_count']; ?>
                                </h4>
                                <small>Reset Batches</small>
                                <div class="mt-1">
                                    <small class="opacity-75">
                                        <?php echo round(($summary['reset_batches_count'] / $summary['total_batches']) * 100, 1); ?>% of total
                                    </small>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card bg-warning text-dark border-warning">
                            <div class="card-body text-center">
                                <h4><?php echo number_format($summary['total_reset_items']); ?></h4>
                                <small>Reset Items</small>
                                <div class="mt-1">
                                    <small class="opacity-75">
                                        Items that were reset
                                    </small>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card bg-warning text-dark border-warning">
                            <div class="card-body text-center">
                                <h4>฿<?php echo number_format($summary['reset_total_amount'], 2); ?></h4>
                                <small>Reset Amount</small>
                                <div class="mt-1">
                                    <small class="opacity-75">
                                        Amount that was reset
                                    </small>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card bg-warning text-dark border-warning">
                            <div class="card-body text-center">
                                <h4>
                                    <?php
                                    $reset_percentage = $summary['original_total_amount'] > 0
                                        ? round(($summary['reset_total_amount'] / $summary['original_total_amount']) * 100, 1)
                                        : 0;
                                    echo $reset_percentage;
                                    ?>%
                                </h4>
                                <small>Reset Impact</small>
                                <div class="mt-1">
                                    <small class="opacity-75">
                                        Of total amount
                                    </small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Pending Expenses Reset Section -->
                <?php if (!empty($pending_expenses)): ?>
                <div class="card mb-4">
                    <div class="card-header bg-warning text-dark">
                        <h5 class="mb-0">
                            <i class="fas fa-exclamation-triangle me-2"></i>Pending Expenses Reset Section
                            <span class="badge bg-primary"><?php echo count($pending_expenses); ?> รายการ</span>
                        </h5>
                        <small>รายการที่มีสถานะ pending - สามารถ reset เพื่อเปลี่ยนสถานะเป็น checked และทำ batch ใหม่ได้</small>
                    </div>
                    <div class="card-body">
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <button class="btn btn-warning" onclick="resetAllPendingExpenses()">
                                    <i class="fas fa-undo me-1"></i>Reset All to Checked Status
                                </button>
                            </div>
                            <div class="col-md-6 text-end">
                                <small class="text-muted">
                                    Total Amount: <strong>฿<?php echo number_format(array_sum(array_column($pending_expenses, 'transfer_amount')), 2); ?></strong>
                                </small>
                            </div>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-sm table-hover">
                                <thead class="table-light">
                                    <tr>
                                        <th width="5%">
                                            <input type="checkbox" id="selectAllPending" class="form-check-input">
                                        </th>
                                        <th>Expense No.</th>
                                        <th>Item</th>
                                        <th>Customer</th>
                                        <th>Amount</th>
                                        <th>Batch Info</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($pending_expenses as $expense): ?>
                                    <tr>
                                        <td>
                                            <input type="checkbox" class="form-check-input pending-expense-checkbox"
                                                   value="<?php echo $expense['id']; ?>">
                                        </td>
                                        <td>
                                            <strong><?php echo htmlspecialchars($expense['exno']); ?></strong>
                                            <br><span class="badge bg-warning">pending</span>
                                        </td>
                                        <td><?php echo htmlspecialchars($expense['item_name'] ?? 'N/A'); ?></td>
                                        <td><?php echo htmlspecialchars($expense['customer_name'] ?? 'N/A'); ?></td>
                                        <td class="text-end">
                                            <strong>฿<?php echo number_format($expense['transfer_amount'], 2); ?></strong>
                                        </td>
                                        <td>
                                            <small>
                                                <strong>Batch:</strong> <?php echo htmlspecialchars($expense['batch_id'] ?? 'No Batch'); ?><br>
                                                <strong>Type:</strong>
                                                <span class="badge bg-<?php echo $expense['operation_type'] === 'verification' ? 'primary' : 'success'; ?>">
                                                    <?php echo ucfirst($expense['operation_type']); ?>
                                                </span>
                                                <?php if (isset($expense['batch_type'])): ?>
                                                    <span class="badge bg-<?php
                                                        echo $expense['batch_type'] === 'legacy' ? 'secondary' :
                                                             ($expense['batch_type'] === 'no_batch' ? 'warning' : 'info');
                                                    ?> ms-1">
                                                        <?php
                                                        echo $expense['batch_type'] === 'legacy' ? 'Legacy' :
                                                             ($expense['batch_type'] === 'no_batch' ? 'No Batch' : 'New');
                                                        ?>
                                                    </span>
                                                <?php endif; ?><br>
                                                <strong>By:</strong> <?php echo htmlspecialchars($expense['batch_created_by'] ?? 'System'); ?>
                                                <?php if ($expense['batch_type'] === 'legacy'): ?>
                                                    <br><small class="text-muted">⚠️ Legacy batch (not in batch_items)</small>
                                                <?php endif; ?>
                                            </small>
                                        </td>
                                        <td>
                                            <button class="btn btn-sm btn-outline-warning"
                                                    onclick="resetSingleExpense(<?php echo $expense['id']; ?>, '<?php echo htmlspecialchars($expense['exno']); ?>')">
                                                <i class="fas fa-undo me-1"></i>Reset
                                            </button>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="row mt-3">
                            <div class="col-md-6">
                                <button class="btn btn-warning" onclick="resetSelectedExpenses()">
                                    <i class="fas fa-undo me-1"></i>Reset Selected
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Batch Operations List -->
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-list me-2"></i>Batch Operations
                            <span class="badge bg-secondary"><?php echo count($batch_operations); ?> records</span>
                        </h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($batch_operations)): ?>
                            <div class="text-center py-5">
                                <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                                <h5 class="text-muted">No Batch Operations Found</h5>
                                <p class="text-muted">No batch operations match your current filters.</p>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead class="table-dark">
                                        <tr>
                                            <th>Batch ID</th>
                                            <th>Type</th>
                                            <th>Created By</th>
                                            <th>Items</th>
                                            <th>Total Amount</th>
                                            <th>Progress</th>
                                            <th>Status</th>
                                            <th>Created</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($batch_operations as $batch): ?>
                                            <tr>
                                                <td>
                                                    <strong><?php echo htmlspecialchars($batch['batch_id']); ?></strong>

                                                    <?php if ($batch['is_reset'] == 1): ?>
                                                        <br><div class="badge bg-warning text-dark me-1">
                                                            <i class="fas fa-undo me-1"></i>Reset Batch
                                                        </div>
                                                        <?php if ($batch['reset_count'] > 0): ?>
                                                            <br><small class="text-warning">
                                                                <i class="fas fa-info-circle me-1"></i>
                                                                <?php echo $batch['reset_count']; ?> items reset
                                                                <?php if ($batch['last_reset_at']): ?>
                                                                    <br>Last reset: <?php echo date('M j, H:i', strtotime($batch['last_reset_at'])); ?>
                                                                <?php endif; ?>
                                                            </small>
                                                        <?php endif; ?>
                                                    <?php endif; ?>

                                                    <?php if ($batch['pending_expenses_count'] > 0): ?>
                                                        <br><small class="text-warning">
                                                            <i class="fas fa-exclamation-triangle me-1"></i>
                                                            <?php echo $batch['pending_expenses_count']; ?> pending items
                                                        </small>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <span class="badge bg-<?php echo $batch['operation_type'] === 'verification' ? 'primary' : 'success'; ?>">
                                                        <i class="fas fa-<?php echo $batch['operation_type'] === 'verification' ? 'check-double' : 'clipboard-check'; ?> me-1"></i>
                                                        <?php echo ucfirst($batch['operation_type']); ?>
                                                    </span>
                                                </td>
                                                <td><?php echo htmlspecialchars($batch['user_name'] ?? 'Unknown'); ?></td>
                                                <td>
                                                    <span class="fw-bold"><?php echo $batch['item_count']; ?></span> items

                                                    <?php if ($batch['is_reset'] == 1 && $batch['reset_count'] > 0): ?>
                                                        <div class="mt-1">
                                                            <small class="text-warning">
                                                                <i class="fas fa-undo me-1"></i>
                                                                <?php echo $batch['reset_count']; ?> reset
                                                                <?php
                                                                $remaining_items = $batch['item_count'] - $batch['reset_count'];
                                                                if ($remaining_items > 0): ?>
                                                                    (<?php echo $remaining_items; ?> remaining)
                                                                <?php else: ?>
                                                                    (fully reset)
                                                                <?php endif; ?>
                                                            </small>
                                                        </div>
                                                    <?php endif; ?>

                                                    <?php if ($batch['item_count'] > 0): ?>
                                                        <div class="progress progress-mini mt-1">
                                                            <?php
                                                            $progress = $batch['completed_items'] > 0 ? ($batch['completed_items'] / $batch['item_count']) * 100 : 0;
                                                            $failed_progress = $batch['failed_items'] > 0 ? ($batch['failed_items'] / $batch['item_count']) * 100 : 0;
                                                            $reset_progress = $batch['is_reset'] == 1 && $batch['reset_count'] > 0 ? ($batch['reset_count'] / $batch['item_count']) * 100 : 0;
                                                            ?>
                                                            <div class="progress-bar bg-success" style="width: <?php echo $progress; ?>%"></div>
                                                            <div class="progress-bar bg-danger" style="width: <?php echo $failed_progress; ?>%"></div>
                                                            <?php if ($reset_progress > 0): ?>
                                                                <div class="progress-bar bg-warning" style="width: <?php echo $reset_progress; ?>%"></div>
                                                            <?php endif; ?>
                                                        </div>
                                                        <small class="text-muted">
                                                            <?php echo $batch['completed_items'] ?: 0; ?> completed,
                                                            <?php echo $batch['failed_items'] ?: 0; ?> failed
                                                            <?php if ($batch['is_reset'] == 1 && $batch['reset_count'] > 0): ?>
                                                                , <?php echo $batch['reset_count']; ?> reset
                                                            <?php endif; ?>
                                                        </small>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-end">
                                                    <strong><?php echo number_format($batch['total_amount'], 2); ?></strong>
                                                    <small class="text-muted d-block">บาท</small>
                                                </td>
                                                <td>
                                                    <?php if ($batch['item_count'] > 0): ?>
                                                        <?php $progress_percent = $batch['completed_items'] > 0 ? round(($batch['completed_items'] / $batch['item_count']) * 100) : 0; ?>
                                                        <div class="progress" style="height: 20px;">
                                                            <div class="progress-bar" style="width: <?php echo $progress_percent; ?>%">
                                                                <?php echo $progress_percent; ?>%
                                                            </div>
                                                        </div>
                                                    <?php else: ?>
                                                        <span class="text-muted">No items</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php if ($batch['is_reset'] == 1): ?>
                                                        <!-- Show Reset status for reset batches -->
                                                        <span class="badge bg-warning text-dark status-badge">
                                                            <i class="fas fa-undo me-1"></i>Reset
                                                        </span>
                                                        <?php if ($batch['last_reset_at']): ?>
                                                            <br><small class="text-warning">
                                                                <?php echo date('M j, H:i', strtotime($batch['last_reset_at'])); ?>
                                                            </small>
                                                        <?php endif; ?>
                                                    <?php else: ?>
                                                        <!-- Show original status for non-reset batches -->
                                                        <?php
                                                        $status_colors = [
                                                            'pending' => 'warning',
                                                            'processing' => 'info',
                                                            'completed' => 'success',
                                                            'failed' => 'danger',
                                                            'cancelled' => 'secondary'
                                                        ];
                                                        $color = $status_colors[$batch['status']] ?? 'secondary';
                                                        ?>
                                                        <span class="badge bg-<?php echo $color; ?> status-badge">
                                                            <?php echo ucfirst($batch['status']); ?>
                                                        </span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <div><?php echo date('M d, Y', strtotime($batch['created_at'])); ?></div>
                                                    <small class="text-muted"><?php echo date('H:i', strtotime($batch['created_at'])); ?></small>
                                                </td>
                                                <td>
                                                    <div class="btn-group btn-group-sm">
                                                        <a href="../expenses/batch_process.php?batch_id=<?php echo urlencode($batch['batch_id']); ?>&type=<?php echo $batch['operation_type']; ?>" 
                                                           class="btn btn-outline-primary" title="View Details">
                                                            <i class="fas fa-eye"></i>
                                                        </a>
                                                        <?php if ($batch['status'] === 'failed'): ?>
                                                            <button class="btn btn-outline-warning" 
                                                                    onclick="retryBatch('<?php echo $batch['batch_id']; ?>')" 
                                                                    title="Retry Batch">
                                                                <i class="fas fa-redo"></i>
                                                            </button>
                                                        <?php endif; ?>
                                                        <?php if (in_array($batch['status'], ['pending', 'failed'])): ?>
                                                            <button class="btn btn-outline-danger"
                                                                    onclick="cancelBatch('<?php echo $batch['batch_id']; ?>')"
                                                                    title="Cancel Batch">
                                                                <i class="fas fa-times"></i>
                                                            </button>
                                                        <?php endif; ?>
                                                        <?php if ($batch['pending_expenses_count'] > 0): ?>
                                                            <button class="btn btn-outline-warning"
                                                                    onclick="resetBatchExpenses('<?php echo $batch['batch_id']; ?>', <?php echo $batch['pending_expenses_count']; ?>)"
                                                                    title="Reset Pending Expenses">
                                                                <i class="fas fa-undo"></i>
                                                            </button>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        // Select all pending expenses checkbox
        $('#selectAllPending').change(function() {
            $('.pending-expense-checkbox').prop('checked', this.checked);
        });

        // Reset single expense
        function resetSingleExpense(expenseId, expenseNo) {
            if (confirm(`Are you sure you want to reset expense ${expenseNo} from 'pending' to 'checked' status?\n\nThis will allow the expense to be included in new batches.`)) {
                $.ajax({
                    url: '../api/reset_batch_status.php',
                    method: 'POST',
                    data: {
                        action: 'reset_single_expense',
                        expense_id: expenseId
                    },
                    success: function(response) {
                        if (response.success) {
                            alert(response.message);
                            location.reload();
                        } else {
                            alert('Error: ' + response.error);
                        }
                    },
                    error: function(xhr) {
                        const response = xhr.responseJSON || {};
                        alert('Error: ' + (response.error || 'Unknown error occurred'));
                    }
                });
            }
        }

        // Reset selected expenses
        function resetSelectedExpenses() {
            const selectedIds = $('.pending-expense-checkbox:checked').map(function() {
                return this.value;
            }).get();

            if (selectedIds.length === 0) {
                alert('Please select at least one expense to reset.');
                return;
            }

            if (confirm(`Are you sure you want to reset ${selectedIds.length} selected expenses from 'pending' to 'checked' status?`)) {
                // Use bulk reset API for better batch tracking
                $.ajax({
                    url: '../api/reset_batch_status.php',
                    method: 'POST',
                    data: {
                        action: 'reset_multiple_expenses',
                        expense_ids: selectedIds
                    },
                    success: function(response) {
                        if (response.success) {
                            alert(`Reset completed: ${response.reset_count} expenses reset successfully`);
                            if (response.batch_updates && response.batch_updates.length > 0) {
                                console.log('Batch tracking updated for:', response.batch_updates);
                            }
                            location.reload();
                        } else {
                            alert('Error: ' + response.error);
                        }
                    },
                    error: function(xhr) {
                        const response = xhr.responseJSON || {};
                        alert('Error: ' + (response.error || 'Unknown error occurred'));
                    }
                });
            }
        }

        // Reset all pending expenses
        function resetAllPendingExpenses() {
            const totalCount = $('.pending-expense-checkbox').length;
            if (confirm(`Are you sure you want to reset ALL ${totalCount} pending expenses to 'checked' status?\n\nThis action will allow all these expenses to be included in new batches.`)) {
                $('.pending-expense-checkbox').prop('checked', true);
                resetSelectedExpenses();
            }
        }

        // Reset batch expenses
        function resetBatchExpenses(batchId, pendingCount) {
            if (confirm(`Are you sure you want to reset all ${pendingCount} pending expenses from batch ${batchId}?\n\nThis will change their status from 'pending' to 'checked' and allow them to be included in new batches.`)) {
                $.ajax({
                    url: '../api/reset_batch_status.php',
                    method: 'POST',
                    data: {
                        action: 'reset_batch_expenses',
                        batch_id: batchId
                    },
                    success: function(response) {
                        if (response.success) {
                            alert(response.message);
                            location.reload();
                        } else {
                            alert('Error: ' + response.error);
                        }
                    },
                    error: function(xhr) {
                        const response = xhr.responseJSON || {};
                        alert('Error: ' + (response.error || 'Unknown error occurred'));
                    }
                });
            }
        }

        function retryBatch(batchId) {
            if (confirm('Are you sure you want to retry this batch operation?\n\nThis will reset the batch status and allow reprocessing.')) {
                $.ajax({
                    url: '../api/batch_retry.php',
                    method: 'POST',
                    contentType: 'application/json',
                    data: JSON.stringify({
                        batch_id: batchId
                    }),
                    success: function(response) {
                        if (response.success) {
                            alert('Batch reset successfully! Redirecting to batch process page...');
                            // Redirect to batch process page
                            window.location.href = `../expenses/batch_process.php?batch_id=${batchId}&type=verification`;
                        } else {
                            alert('Error: ' + response.error);
                        }
                    },
                    error: function(xhr) {
                        const response = xhr.responseJSON || {};
                        alert('Error: ' + (response.error || 'Unknown error occurred'));
                    }
                });
            }
        }

        function cancelBatch(batchId) {
            if (confirm('Are you sure you want to cancel this batch operation?\n\nThis action cannot be undone.')) {
                $.ajax({
                    url: '../api/batch_cancel.php',
                    method: 'POST',
                    contentType: 'application/json',
                    data: JSON.stringify({
                        batch_id: batchId
                    }),
                    success: function(response) {
                        if (response.success) {
                            alert('Batch cancelled successfully!');
                            location.reload();
                        } else {
                            alert('Error: ' + response.error);
                        }
                    },
                    error: function(xhr) {
                        const response = xhr.responseJSON || {};
                        alert('Error: ' + (response.error || 'Unknown error occurred'));
                    }
                });
            }
        }
    </script>
</body>
</html>

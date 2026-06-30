<?php
session_start();
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/report_access_control.php';

// Check access
enforceReportAccess();

$database = new Database();
$db = $database->getConnection();

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];

// Get filter parameters
$search = $_GET['search'] ?? '';
$date_from = $_GET['date_from'] ?? date('Y-m-01'); // First day of current month
$date_to = $_GET['date_to'] ?? date('Y-m-d'); // Today
$status_filter = $_GET['status'] ?? '';
$user_filter = $_GET['user'] ?? '';
$export = $_GET['export'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = 50;

// Build query based on user role and filters
$where_conditions = [];
$params = [];

// Role-based access
if ($user_role === 'data_entry') {
    $where_conditions[] = 'e.created_by = ?';
    $params[] = $user_id;
}
// report_viewer, verification, reviewer, and administrator can see all data

// Search filter
if (!empty($search)) {
    $where_conditions[] = '(e.exno LIKE ? OR e.bookingno LIKE ? OR i.name LIKE ? OR c.name LIKE ? OR d.name LIKE ?)';
    $search_param = '%' . $search . '%';
    $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param, $search_param]);
}

// Date filters
if (!empty($date_from)) {
    $where_conditions[] = 'e.job_open_date >= ?';
    $params[] = $date_from;
}

if (!empty($date_to)) {
    $where_conditions[] = 'e.job_open_date <= ?';
    $params[] = $date_to;
}

// Status filter
if (!empty($status_filter)) {
    $where_conditions[] = 'e.status = ?';
    $params[] = $status_filter;
}

// User filter (only for admin and higher roles)
if (!empty($user_filter) && $user_role !== 'data_entry') {
    $where_conditions[] = 'e.created_by = ?';
    $params[] = $user_filter;
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// Get total count for pagination
$count_stmt = $db->prepare("
    SELECT COUNT(*) as total
    FROM expenses e
    LEFT JOIN items i ON e.item_id = i.id
    LEFT JOIN customers c ON e.customer_id = c.id
    LEFT JOIN drivers d ON e.driver_id = d.id
    LEFT JOIN users u ON e.created_by = u.id
    $where_clause
");
$count_stmt->execute($params);
$total_records = $count_stmt->fetch()['total'];

$pagination = paginate($total_records, $per_page, $page);

// Get expenses data
$stmt = $db->prepare("
    SELECT
        e.*,
        i.name as item_name,
        c.name as customer_name,
        d.name as driver_name,
        u.full_name as created_by_name,
        vbi.batch_id as verification_batch_id,
        vb.user_id as verification_batch_created_by,
        vu.full_name as verification_batch_user,
        vb.status as verification_batch_status
    FROM expenses e
    LEFT JOIN items i ON e.item_id = i.id
    LEFT JOIN customers c ON e.customer_id = c.id
    LEFT JOIN drivers d ON e.driver_id = d.id
    LEFT JOIN users u ON e.created_by = u.id
    LEFT JOIN batch_items vbi ON e.id = vbi.expense_id
    LEFT JOIN batch_operations vb ON vbi.batch_id = vb.batch_id AND vb.operation_type = 'verification'
    LEFT JOIN users vu ON vb.user_id = vu.id
    $where_clause
    ORDER BY e.created_at ASC
    LIMIT {$per_page} OFFSET {$pagination['offset']}
");

$stmt->execute($params);
$expenses = $stmt->fetchAll();

// Get summary statistics
$summary_stmt = $db->prepare("
    SELECT
        COUNT(*) as total_count,
        SUM(CASE WHEN e.status = 'open' THEN 1 ELSE 0 END) as open_count,
        SUM(CASE WHEN e.status = 'pending' THEN 1 ELSE 0 END) as pending_count,
        SUM(CASE WHEN e.status = 'success' THEN 1 ELSE 0 END) as success_count,
        SUM(CASE WHEN e.status = 'rejected' THEN 1 ELSE 0 END) as rejected_count,
        SUM(CASE WHEN e.status = 'checked' THEN 1 ELSE 0 END) as check_count
    FROM expenses e
    LEFT JOIN items i ON e.item_id = i.id
    LEFT JOIN customers c ON e.customer_id = c.id
    LEFT JOIN drivers d ON e.driver_id = d.id
    LEFT JOIN users u ON e.created_by = u.id
    $where_clause
");

$summary_stmt->execute($params);
$summary = $summary_stmt->fetch();

// Export to CSV if requested
if ($export === 'csv') {
    $filename = 'expenses_report_' . date('Y-m-d') . '.csv';
    
    $headers = [
        'Expense No', 'Booking No', 'Job Open Date', 'Item', 'Customer', 'Container No',
        'Driver', 'Vehicle Plate', 'Requester', 'Receiver', 'Payer', 'Withdrawal Date',
        'Transfer No', 'Status', 'Created By', 'Created At'
    ];
    
    $data = [];
    foreach ($expenses as $expense) {
        $data[] = [
            $expense['exno'],
            $expense['bookingno'],
            $expense['job_open_date'],
            $expense['item_name'],
            $expense['customer_name'],
            $expense['containerno'],
            $expense['driver_name'],
            $expense['vehicle_plate'],
            $expense['requester'],
            $expense['receiver'],
            $expense['payer'],
            $expense['withdrawal_date'],
            $expense['transfer_no'],
            ucfirst($expense['status']),
            $expense['created_by_name'],
            $expense['created_at']
        ];
    }
    
    exportToCSV($data, $filename, $headers);
}

// Get users for filter (admin only)
$users = [];
if ($user_role !== 'data_entry') {
    $users_stmt = $db->query("SELECT id, full_name FROM users WHERE is_active = 1 ORDER BY full_name");
    $users = $users_stmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports - Expenses Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body>
    <!-- Navigation -->
    <?php include '../includes/navbar.php'; ?>

    <div class="container-fluid mt-4">
        <div class="row">
            <div class="col-12">
                <h1 class="mb-4"><i class="fas fa-chart-bar me-2"></i>Expenses Report</h1>

                <!-- Filters -->
                <div class="search-filter-bar">
                    <form method="GET" class="row g-3">
                        <div class="col-md-4">
                            <label for="search" class="form-label">Search</label>
                            <input type="text" class="form-control" id="search" name="search"
                                   placeholder="Search by expense no, booking no, item, customer, or driver..."
                                   value="<?php echo htmlspecialchars($search ?? ''); ?>">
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
                        <div class="col-md-2">
                            <label for="status" class="form-label">Status</label>
                            <select class="form-select" id="status" name="status">
                                <option value="">All Statuses</option>
                                <option value="open" <?php echo $status_filter === 'open' ? 'selected' : ''; ?>>Open</option>
                                <option value="checker" <?php echo $status_filter === 'checker' ? 'selected' : ''; ?>>Checker</option>
                                <option value="checked" <?php echo $status_filter === 'checked' ? 'selected' : ''; ?>>Checked</option>
                                <option value="pending" <?php echo $status_filter === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                <option value="success" <?php echo $status_filter === 'success' ? 'selected' : ''; ?>>Approved</option>
                                <option value="rejected" <?php echo $status_filter === 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                                <option value="returned" <?php echo $status_filter === 'returned' ? 'selected' : ''; ?>>Returned</option>
                            </select>
                        </div>
                        <?php if ($user_role !== 'data_entry'): ?>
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
                        <?php endif; ?>
                        <div class="col-md-1">
                            <label class="form-label">&nbsp;</label>
                            <div class="d-grid">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-search me-1"></i>Filter
                                </button>
                            </div>
                        </div>
                        <div class="col-md-1">
                            <label class="form-label">&nbsp;</label>
                            <div class="d-grid">
                                <a href="index.php" class="btn btn-outline-warning" title="Reset Filters">
                                    <i class="fas fa-undo"></i>
                                </a>
                            </div>
                        </div>
                    </form>
                </div>

                <!-- Quick Reports -->
                <div class="row mb-4">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header">
                                <h6 class="card-title mb-0">Quick Reports</h6>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-4">
                                        <a href="receipt_summary.php" class="btn btn-outline-info w-100 mb-2">
                                            <i class="fas fa-receipt"></i> Receipt Summary Report
                                        </a>
                                    </div>
                                    <div class="col-md-4">
                                        <a href="../api/export_csv.php?<?php echo http_build_query($_GET); ?>" class="btn btn-outline-success w-100 mb-2">
                                            <i class="fas fa-download"></i> Export to CSV
                                        </a>
                                    </div>
                                    <div class="col-md-4">
                                        <a href="../api/export_excel_phpspreadsheet.php?<?php echo http_build_query($_GET); ?>" class="btn btn-success w-100 mb-2">
                                            <i class="fas fa-file-excel"></i> Export to Excel
                                        </a>
                                    </div>
                                    <div class="col-md-4">
                                        <button class="btn btn-outline-primary w-100 mb-2" onclick="window.print()">
                                            <i class="fas fa-print"></i> Print Report
                                        </button>
                                    </div>
                                </div>

                                <!-- Export Options -->
                                <div class="row">
                                    <div class="col-md-3">
                                        <a href="../api/export_csv.php?<?php echo http_build_query($_GET); ?>" class="btn btn-outline-success w-100 mb-2">
                                            <i class="fas fa-download"></i> CSV (Regular)
                                        </a>
                                    </div>
                                    <div class="col-md-3">
                                        <a href="../api/export_excel_phpspreadsheet.php?<?php echo http_build_query($_GET); ?>" class="btn btn-success w-100 mb-2">
                                            <i class="fas fa-file-excel"></i> Excel (Regular)
                                        </a>
                                    </div>
                                    <div class="col-md-3">
                                        <a href="../api/export_csv_per_receipt.php?<?php echo http_build_query($_GET); ?>" class="btn btn-outline-info w-100 mb-2">
                                            <i class="fas fa-list"></i> CSV (Per Receipt)
                                        </a>
                                    </div>
                                    <div class="col-md-3">
                                        <a href="../api/export_excel_per_receipt_phpspreadsheet.php?<?php echo http_build_query($_GET); ?>" class="btn btn-info w-100 mb-2">
                                            <i class="fas fa-file-excel"></i> Excel (Per Receipt)
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Summary Statistics -->
                <div class="row mb-4">
                    <div class="col-md-3">
                        <div class="card bg-primary text-white">
                            <div class="card-body">
                                <div class="d-flex justify-content-between">
                                    <div>
                                        <h4 class="card-title">Total</h4>
                                        <h2><?php echo $summary['total_count']; ?></h2>
                                    </div>
                                    <div class="align-self-center">
                                        <i class="fas fa-receipt fa-2x"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card bg-info text-white">
                            <div class="card-body">
                                <div class="d-flex justify-content-between">
                                    <div>
                                        <h4 class="card-title">Open</h4>
                                        <h2><?php echo $summary['open_count']; ?></h2>
                                    </div>
                                    <div class="align-self-center">
                                        <i class="fas fa-folder-open fa-2x"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card bg-warning text-white">
                            <div class="card-body">
                                <div class="d-flex justify-content-between">
                                    <div>
                                        <h4 class="card-title">Pending</h4>
                                        <h2><?php echo $summary['pending_count']; ?></h2>
                                    </div>
                                    <div class="align-self-center">
                                        <i class="fas fa-clock fa-2x"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card bg-success text-white">
                            <div class="card-body">
                                <div class="d-flex justify-content-between">
                                    <div>
                                        <h4 class="card-title">Approved</h4>
                                        <h2><?php echo $summary['success_count']; ?></h2>
                                    </div>
                                    <div class="align-self-center">
                                        <i class="fas fa-check fa-2x"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Second Row of Status Cards -->
                <div class="row mb-4">
                    <div class="col-md-6">
                        <div class="card bg-danger text-white">
                            <div class="card-body">
                                <div class="d-flex justify-content-between">
                                    <div>
                                        <h4 class="card-title">Rejected</h4>
                                        <h2><?php echo $summary['rejected_count']; ?></h2>
                                    </div>
                                    <div class="align-self-center">
                                        <i class="fas fa-times-circle fa-2x"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card bg-primary text-white">
                            <div class="card-body">
                                <div class="d-flex justify-content-between">
                                    <div>
                                        <h4 class="card-title">Check Count</h4>
                                        <h2><?php echo $summary['check_count']; ?></h2>
                                    </div>
                                    <div class="align-self-center">
                                        <i class="fas fa-check fa-2x"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Export Options -->
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5>Expenses List (<?php echo count($expenses); ?> records) <small>
                            Showing <?php echo number_format($pagination['offset'] + 1); ?> -
                            <?php echo number_format(min($pagination['offset'] + $per_page, $total_records)); ?>
                            of <?php echo number_format($total_records); ?> expenses
                        </small></h5>
                    <div>
                        <div class="btn-group me-2" role="group">
                            <a href="../api/export_csv.php?<?php echo http_build_query($_GET); ?>"
                               class="btn btn-outline-success btn-sm">
                                <i class="fas fa-download me-1"></i>CSV
                            </a>
                            <a href="../api/export_excel_phpspreadsheet.php?<?php echo http_build_query($_GET); ?>"
                               class="btn btn-success btn-sm">
                                <i class="fas fa-file-excel me-1"></i>Excel
                            </a>
                            <a href="../api/export_csv_per_receipt.php?<?php echo http_build_query($_GET); ?>"
                               class="btn btn-outline-info btn-sm">
                                <i class="fas fa-align-left me-1"></i>CSV (Per Receipt)
                            </a>
                            <a href="../api/export_excel_per_receipt_phpspreadsheet.php?<?php echo http_build_query($_GET); ?>"
                               class="btn btn-info btn-sm">
                                <i class="fas fa-file-excel me-1"></i>Excel (Per Receipt)
                            </a>
                        </div>
                        <button class="btn btn-outline-secondary btn-sm" onclick="window.print()">
                            <i class="fas fa-print me-1"></i>Print
                        </button>
                    </div>
                </div>

                <!-- Expenses Table -->
                <div class="card">
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped table-hover">
                                <thead>
                                    <tr>
                                        <th>Expense No.</th>
                                        <th>Date</th>
                                        <th>Item</th>
                                        <th>Driver</th>
                                        <th>Transfer Amount</th>
                                        <th>Payment</th>
                                        <th>Receipt Numbers</th>
                                        <th>Withdrawal Date</th>
                                        <th>Status & Batches</th>
                                        <th>Created By</th>
                                        <th class="no-print">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($expenses)): ?>
                                        <tr>
                                            <td colspan="11" class="text-center">No expenses found for the selected criteria</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($expenses as $expense): ?>
                                            <tr>
                                                <td><strong><?php echo htmlspecialchars($expense['exno']); ?></strong></td>
                                                <td><?php echo formatDate($expense['job_open_date']); ?></td>
                                                <td><?php echo htmlspecialchars($expense['item_name'] ?: '-'); ?></td>
                                                <td><?php echo htmlspecialchars($expense['driver_name'] ?: '-'); ?></td>
                                                <td class="text-end">
                                                    <?php if (isset($expense['transfer_amount']) && $expense['transfer_amount'] > 0): ?>
                                                        <span class="text-primary fw-bold"><?php echo number_format($expense['transfer_amount'], 2); ?></span>
                                                        <small class="text-muted d-block">บาท</small>
                                                    <?php else: ?>
                                                        <span class="text-muted">-</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-center">
                                                    <?php if (isset($expense['is_paid']) && $expense['is_paid'] !== null): ?>
                                                        <?php if ($expense['is_paid'] == 1): ?>
                                                            <span class="badge bg-success"><i class="fas fa-check-circle me-1"></i>จ่ายแล้ว</span>
                                                        <?php else: ?>
                                                            <span class="badge bg-warning text-dark"><i class="fas fa-clock me-1"></i>ยังไม่จ่าย</span>
                                                        <?php endif; ?>
                                                    <?php else: ?>
                                                        <span class="text-muted">-</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td style="max-width: 200px;">
                                                    <?php
                                                    // Get receipt numbers with deductions for this expense
                                                    $stmt = $db->prepare("
                                                        SELECT
                                                            rn.receipt_number,
                                                            rn.amount,
                                                            rn.gross_amount,
                                                            rn.has_deductions,
                                                            COALESCE(SUM(rd.amount), 0) as total_deductions
                                                        FROM receipt_numbers rn
                                                        LEFT JOIN receipt_deductions rd ON rn.id = rd.receipt_number_id
                                                        WHERE rn.expense_id = ?
                                                        GROUP BY rn.id, rn.receipt_number, rn.amount, rn.gross_amount, rn.has_deductions
                                                        ORDER BY rn.id
                                                    ");
                                                    $stmt->execute([$expense['id']]);
                                                    $receipts = $stmt->fetchAll();

                                                    if (!empty($receipts)):
                                                        $total_receipt_amount = 0;
                                                        $total_gross_amount = 0;
                                                        $total_deductions = 0;

                                                        foreach ($receipts as $receipt):
                                                            // Use gross_amount if available, otherwise use amount
                                                            $gross_amount = $receipt['gross_amount'] > 0 ? $receipt['gross_amount'] : $receipt['amount'];
                                                            $deductions = $receipt['total_deductions'];
                                                            $net_amount = $gross_amount - $deductions;

                                                            $total_gross_amount += $gross_amount;
                                                            $total_deductions += $deductions;
                                                            $total_receipt_amount += $net_amount;
                                                    ?>
                                                        <div class="badge bg-light text-dark me-1 mb-1">
                                                            <?php echo htmlspecialchars($receipt['receipt_number']); ?>
                                                            <small class="text-success">
                                                                (<?php echo number_format($net_amount, 2); ?>
                                                                <?php if ($deductions > 0): ?>
                                                                    <span class="text-warning" title="ยอดก่อนหัก: <?php echo number_format($gross_amount, 2); ?> บาท, หัก: <?php echo number_format($deductions, 2); ?> บาท">
                                                                        -<?php echo number_format($deductions, 2); ?>
                                                                    </span>
                                                                <?php endif; ?>)
                                                            </small>
                                                        </div>
                                                    <?php endforeach; ?>
                                                        <div class="mt-1">
                                                            <small class="text-muted">
                                                                <?php if ($total_deductions > 0): ?>
                                                                    ยอดรวม (ก่อนหัก): <span class="text-info"><?php echo number_format($total_gross_amount, 2); ?> บาท</span><br>
                                                                    หักรวม: <span class="text-warning"><?php echo number_format($total_deductions, 2); ?> บาท</span><br>
                                                                <?php endif; ?>
                                                                ยอดสุทธิ: <span class="text-success fw-bold"><?php echo number_format($total_receipt_amount, 2); ?> บาท</span>
                                                                <?php if (isset($expense['transfer_amount']) && abs($expense['transfer_amount'] - $total_receipt_amount) > 0.01): ?>
                                                                    <span class="text-warning">
                                                                        <i class="fas fa-exclamation-triangle"></i> Mismatch
                                                                    </span>
                                                                <?php endif; ?>
                                                            </small>
                                                        </div>
                                                    <?php else: ?>
                                                        <span class="text-muted">No receipts</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php if (!empty($expense['withdrawal_date'])): ?>
                                                        <?php echo formatDate($expense['withdrawal_date']); ?>
                                                    <?php else: ?>
                                                        <span class="text-muted">-</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <div>
                                                        <?php echo getStatusBadge($expense['status']); ?>

                                                        <?php if (!empty($expense['verification_batch_id'])): ?>
                                                            <br><small class="text-info">
                                                                <i class="fas fa-check-circle me-1"></i>
                                                                Verification Batch: #<?php echo $expense['verification_batch_id']; ?>
                                                                <?php if (!empty($expense['verification_batch_user'])): ?>
                                                                    <br><span class="text-muted">by <?php echo htmlspecialchars($expense['verification_batch_user']); ?></span>
                                                                <?php endif; ?>
                                                                <?php if (!empty($expense['verification_batch_status'])): ?>
                                                                    <br><span class="badge badge-sm bg-<?php echo $expense['verification_batch_status'] === 'completed' ? 'success' : ($expense['verification_batch_status'] === 'pending' ? 'warning' : 'secondary'); ?>">
                                                                        <?php echo ucfirst($expense['verification_batch_status']); ?>
                                                                    </span>
                                                                <?php endif; ?>
                                                            </small>
                                                        <?php endif; ?>


                                                    </div>
                                                </td>
                                                <td><?php echo htmlspecialchars($expense['created_by_name']); ?></td>
                                                <td class="no-print">
                                                    <div class="btn-group btn-group-sm">
                                                        <a href="../expenses/view.php?id=<?php echo $expense['id']; ?>" 
                                                           class="btn btn-outline-primary" title="View">
                                                            <i class="fas fa-eye"></i>
                                                        </a>
                                                        <?php if (canEditExpense($expense, $user_id, $user_role)): ?>
                                                            <a href="../expenses/edit.php?id=<?php echo $expense['id']; ?>" 
                                                               class="btn btn-outline-secondary" title="Edit">
                                                                <i class="fas fa-edit"></i>
                                                            </a>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Pagination -->
                <?php if ($pagination['total_pages'] > 1): ?>
                    <nav aria-label="Reports pagination" class="mt-4">
                        <ul class="pagination justify-content-center">
                            <?php if ($pagination['has_previous']): ?>
                                <li class="page-item">
                                    <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $pagination['current_page'] - 1])); ?>">
                                        <i class="fas fa-chevron-left"></i>
                                    </a>
                                </li>
                            <?php endif; ?>

                            <?php
                            // Calculate page range to display
                            $start_page = max(1, $pagination['current_page'] - 2);
                            $end_page = min($pagination['total_pages'], $pagination['current_page'] + 2);

                            for ($i = $start_page; $i <= $end_page; $i++):
                            ?>
                                <li class="page-item <?php echo $i === $pagination['current_page'] ? 'active' : ''; ?>">
                                    <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $i])); ?>">
                                        <?php echo $i; ?>
                                    </a>
                                </li>
                            <?php endfor; ?>

                            <?php if ($pagination['has_next']): ?>
                                <li class="page-item">
                                    <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $pagination['current_page'] + 1])); ?>">
                                        <i class="fas fa-chevron-right"></i>
                                    </a>
                                </li>
                            <?php endif; ?>
                        </ul>
                    </nav>

                    
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

    <!-- Duplicate Check Modal -->
    <div class="modal fade" id="duplicateWarningModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title"><i class="fas fa-exclamation-triangle me-2"></i>พบรายการซ้ำ - ไม่สามารถดาวน์โหลดได้</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-danger">
                        <strong>⚠️ ไม่สามารถดาวน์โหลดได้!</strong><br>
                        พบ receipt_number หรือ transfer_no ที่ตรงกับ Expense No. รายการอื่น
                    </div>
                    <div id="duplicateList" class="table-responsive">
                        <!-- Duplicate list will be populated here -->
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ปิด</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Status Warning Modal (Not Checker) -->
    <div class="modal fade" id="statusWarningModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-warning">
                    <h5 class="modal-title"><i class="fas fa-info-circle me-2"></i>แจ้งเตือน</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-warning mb-3">
                        <strong>⚠️ คุณไม่ได้เลือก Status เป็น "Checker"</strong><br>
                        รายงานที่ดาวน์โหลดอาจรวมข้อมูลที่ยังไม่ผ่านการตรวจสอบ
                    </div>
                    <p>คุณต้องการดาวน์โหลดต่อหรือไม่?</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                    <button type="button" class="btn btn-primary" id="confirmDownloadBtn">
                        <i class="fas fa-download me-1"></i>ดาวน์โหลดต่อ
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Date Range Warning Modal for Excel Per Receipt -->
    <div class="modal fade" id="dateRangeWarningModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-warning text-dark">
                    <h5 class="modal-title"><i class="fas fa-calendar-alt me-2"></i>กรุณาเลือกช่วงวันที่</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        <strong>การ Export Excel (Per Receipt) ต้องเลือกช่วงวันที่ไม่เกิน 31 วัน</strong>
                    </div>
                    <p>เพื่อป้องกันปัญหา timeout กรุณา:</p>
                    <ul>
                        <li>เลือก <strong>Date From</strong> และ <strong>Date To</strong></li>
                        <li>ช่วงวันที่ไม่เกิน <strong>31 วัน</strong></li>
                    </ul>
                    <p id="dateRangeMessage" class="text-danger"></p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ปิด</button>
                </div>
            </div>
        </div>
    </div>

    <script>
    $(document).ready(function() {
        let pendingDownloadUrl = null;

        // Intercept all export links for Report Viewer
        const userRole = '<?php echo $user_role; ?>';

        // Excel Per Receipt validation - apply to ALL roles
        $(document).on('click', 'a[href*="export_excel_per_receipt"]', function(e) {
            e.preventDefault();
            const downloadUrl = $(this).attr('href');

            // Check date range
            const dateFrom = $('#date_from').val();
            const dateTo = $('#date_to').val();

            if (!dateFrom || !dateTo) {
                $('#dateRangeMessage').text('กรุณาเลือกวันที่เริ่มต้นและสิ้นสุด');
                $('#dateRangeWarningModal').modal('show');
                return;
            }

            // Calculate days difference
            const fromDate = new Date(dateFrom);
            const toDate = new Date(dateTo);
            const diffTime = Math.abs(toDate - fromDate);
            const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24));

            if (diffDays > 31) {
                $('#dateRangeMessage').text('ช่วงวันที่ที่เลือก (' + diffDays + ' วัน) เกิน 31 วัน กรุณาลดช่วงวันที่');
                $('#dateRangeWarningModal').modal('show');
                return;
            }

            // Date range OK - check if report_viewer needs additional validation
            if (userRole === 'report_viewer') {
                validateBeforeDownload(downloadUrl);
            } else {
                window.location.href = downloadUrl;
            }
        });

        // Only apply duplicate/status validation for report_viewer role
        if (userRole === 'report_viewer') {
            // Intercept export links (except excel_per_receipt which is handled above)
            $(document).on('click', 'a[href*="export_csv"], a[href*="export_excel"]:not([href*="export_excel_per_receipt"])', function(e) {
                e.preventDefault();
                const downloadUrl = $(this).attr('href');
                validateBeforeDownload(downloadUrl);
            });
        }

        function validateBeforeDownload(url) {
            // Get current filter parameters
            const currentParams = new URLSearchParams(window.location.search);
            const apiUrl = '../api/check_report_duplicates.php?' + currentParams.toString();

            // Show loading
            const $btn = event.target.closest('a');
            const originalHtml = $btn.innerHTML;
            $btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';

            $.ajax({
                url: apiUrl,
                method: 'GET',
                dataType: 'json',
                success: function(response) {
                    $btn.innerHTML = originalHtml;

                    if (!response.success) {
                        alert('เกิดข้อผิดพลาด: ' + response.error);
                        return;
                    }

                    // Check 1: If BLOCKING duplicates found - BLOCK download
                    // (duplicates where NEITHER source NOR matched has status = 'rejected')
                    if (response.hasBlockingDuplicates) {
                        showDuplicateWarning(response.blockingDuplicates);
                        return;
                    }

                    // Check 2: If status is not 'checker' - Show warning but allow download
                    if (!response.isCheckerStatus) {
                        pendingDownloadUrl = url;
                        $('#statusWarningModal').modal('show');
                        return;
                    }

                    // All checks passed - proceed with download
                    window.location.href = url;
                },
                error: function(xhr, status, error) {
                    $btn.innerHTML = originalHtml;
                    alert('เกิดข้อผิดพลาดในการตรวจสอบ: ' + error);
                }
            });
        }

        function showDuplicateWarning(duplicates) {
            let tableHtml = '<table class="table table-striped table-sm">';
            tableHtml += '<thead><tr><th>Expense No.</th><th>Status</th><th>ประเภท</th><th>ค่าที่ซ้ำ</th><th>ตรงกับ Expense No.</th><th>Status (Matched)</th></tr></thead>';
            tableHtml += '<tbody>';

            duplicates.forEach(function(dup) {
                tableHtml += '<tr>';
                tableHtml += '<td><strong>' + dup.source_exno + '</strong></td>';
                tableHtml += '<td>' + getStatusBadge(dup.source_status) + '</td>';
                tableHtml += '<td><span class="badge bg-' + (dup.duplicate_type === 'receipt_number' ? 'info' : 'warning') + '">' + dup.duplicate_type + '</span></td>';
                tableHtml += '<td>' + dup.duplicate_value + '</td>';
                tableHtml += '<td><span class="text-danger">' + dup.matched_exno + '</span></td>';
                tableHtml += '<td>' + getStatusBadge(dup.matched_status) + '</td>';
                tableHtml += '</tr>';
            });

            tableHtml += '</tbody></table>';
            tableHtml += '<div class="alert alert-info mt-2"><strong>วิธีแก้ไข:</strong> กรุณาตรวจสอบและแก้ไขรายการที่มี receipt_number หรือ transfer_no ซ้ำกับ Expense No. อื่นก่อนดาวน์โหลด</div>';
            tableHtml += '<div class="alert alert-secondary mt-2"><strong>หมายเหตุ:</strong> ถ้ารายการใดรายการหนึ่งมี Status เป็น "Rejected" จะสามารถดาวน์โหลดได้</div>';

            $('#duplicateList').html(tableHtml);
            $('#duplicateWarningModal').modal('show');
        }

        function getStatusBadge(status) {
            const statusMap = {
                'open': '<span class="badge bg-info">Open</span>',
                'checker': '<span class="badge bg-secondary">Checker</span>',
                'checked': '<span class="badge bg-primary">Checked</span>',
                'pending': '<span class="badge bg-warning">Pending</span>',
                'success': '<span class="badge bg-success">Approved</span>',
                'rejected': '<span class="badge bg-danger">Rejected</span>',
                'returned': '<span class="badge bg-dark">Returned</span>'
            };
            return statusMap[status] || '<span class="badge bg-secondary">' + status + '</span>';
        }

        // Handle confirm download button
        $('#confirmDownloadBtn').on('click', function() {
            $('#statusWarningModal').modal('hide');
            if (pendingDownloadUrl) {
                window.location.href = pendingDownloadUrl;
                pendingDownloadUrl = null;
            }
        });
    });
    </script>
</body>
</html>

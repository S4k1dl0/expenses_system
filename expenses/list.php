<?php
session_start();
require_once '../config/database.php';
require_once '../includes/functions.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit();
}

$database = new Database();
$db = $database->getConnection();

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];

// Get filter parameters
$search = $_GET['search'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';
$status_filter = $_GET['status'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = 20;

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
    $where_conditions[] = 'DATE(e.job_open_date) >= ?';
    $params[] = $date_from;
}

if (!empty($date_to)) {
    $where_conditions[] = 'DATE(e.job_open_date) <= ?';
    $params[] = $date_to;
}

// Status filter
if (!empty($status_filter)) {
    $where_conditions[] = 'e.status = ?';
    $params[] = $status_filter;
}

// Draft filter (from URL parameter)
$is_draft_filter = $_GET['is_draft'] ?? '';
if ($is_draft_filter !== '') {
    $where_conditions[] = 'e.is_draft = ?';
    $params[] = (int)$is_draft_filter;
}

// Role-based draft filtering
if ($user_role === 'data_entry') {
    // Data entry sees all their own expenses (drafts and submitted)
    // No additional filter needed
} elseif ($user_role === 'checker') {
    // Checker sees ALL expenses (no filter) so they can find expenses they returned
    // No additional filter needed - they can see everything
} elseif ($user_role === 'verification') {
    // Verification sees expenses in 'checker' status (already approved by checker)
    if (empty($status_filter)) {
        $where_conditions[] = 'e.status = ?';
        $params[] = 'checker';
    }
} elseif ($user_role === 'reviewer') {
    // Reviewer sees expenses in 'pending' status
    if (empty($status_filter)) {
        $where_conditions[] = 'e.status = ?';
        $params[] = 'pending';
    }
}
// Administrator, report_viewer, and checker see everything by default

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// Get total count for pagination
$count_stmt = $db->prepare("
    SELECT COUNT(*) as total
    FROM expenses e
    LEFT JOIN items i ON e.item_id = i.id
    LEFT JOIN customers c ON e.customer_id = c.id
    LEFT JOIN drivers d ON e.driver_id = d.id
    $where_clause
");
$count_stmt->execute($params);
$total_records = $count_stmt->fetch()['total'];

$pagination = paginate($total_records, $per_page, $page);

// Get expenses
$stmt = $db->prepare("
    SELECT
        e.*,
        i.name as item_name,
        c.name as customer_name,
        d.name as driver_name,
        u.full_name as created_by_name,
        cu.full_name as checker_name,
        vbi.batch_id as verification_batch_id,
        vb.user_id as verification_batch_created_by,
        vu.full_name as verification_batch_user,
        vb.status as verification_batch_status
    FROM expenses e
    LEFT JOIN items i ON e.item_id = i.id
    LEFT JOIN customers c ON e.customer_id = c.id
    LEFT JOIN drivers d ON e.driver_id = d.id
    LEFT JOIN users u ON e.created_by = u.id
    LEFT JOIN users cu ON e.checker_reviewed_by = cu.id
    LEFT JOIN batch_items vbi ON e.id = vbi.expense_id
    LEFT JOIN batch_operations vb ON vbi.batch_id = vb.batch_id AND vb.operation_type = 'verification'
    LEFT JOIN users vu ON vb.user_id = vu.id
    $where_clause
    ORDER BY e.created_at ASC
    LIMIT {$per_page} OFFSET {$pagination['offset']}
");

$stmt->execute($params);
$expenses = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Expenses List - Expenses Management System</title>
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
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h1><i class="fas fa-list me-2"></i>Expenses List</h1>
                    <a href="create.php" class="btn btn-primary">
                        <i class="fas fa-plus me-1"></i>New Expense
                    </a>
                </div>

                <!-- Search and Filter -->
                <div class="search-filter-bar">
                    <form method="GET" class="row g-3">
                        <div class="col-md-3">
                            <label for="search" class="form-label">Search</label>
                            <input type="text" class="form-control" id="search" name="search"
                                   placeholder="Search by expense no, booking no, item, customer, or driver..."
                                   value="<?php echo htmlspecialchars($search); ?>">
                        </div>
                        <div class="col-md-2">
                            <label for="date_from" class="form-label">Date From</label>
                            <input type="date" class="form-control" id="date_from" name="date_from"
                                   value="<?php echo htmlspecialchars($date_from ?? ''); ?>">
                        </div>
                        <div class="col-md-2">
                            <label for="date_to" class="form-label">Date To</label>
                            <input type="date" class="form-control" id="date_to" name="date_to"
                                   value="<?php echo htmlspecialchars($date_to ?? ''); ?>">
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
                                <a href="list.php" class="btn btn-outline-warning">
                                    <i class="fas fa-undo me-1"></i>Reset
                                </a>
                            </div>
                        </div>
                        <div class="col-md-1">
                            <label class="form-label">&nbsp;</label>
                            <div class="d-grid">
                                <a href="../reports/index.php" class="btn btn-outline-info" title="Reports">
                                    <i class="fas fa-chart-bar"></i>
                                </a>
                            </div>
                        </div>
                    </form>
                </div>

                <!-- Results Info -->
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5>
                        <?php echo number_format($total_records); ?> expense(s) found
                        <?php if (!empty($search) || !empty($status_filter)): ?>
                            <small class="text-muted">
                                (filtered
                                <?php if (!empty($search)): ?>
                                    by "<?php echo htmlspecialchars($search); ?>"
                                <?php endif; ?>
                                <?php if (!empty($status_filter)): ?>
                                    status: <?php echo ucfirst($status_filter); ?>
                                <?php endif; ?>
                                )
                            </small>
                        <?php endif; ?>
                    </h5>
                    <?php if ($total_records > 0): ?>
                        <div class="d-flex align-items-center gap-3">
                            <div>
                                Showing <?php echo number_format($pagination['offset'] + 1); ?> -
                                <?php echo number_format(min($pagination['offset'] + $per_page, $total_records)); ?>
                                of <?php echo number_format($total_records); ?>
                            </div>
                            <div class="btn-group" role="group">
                                <a href="../api/export_csv.php?<?php echo http_build_query($_GET); ?>"
                                   class="btn btn-outline-success btn-sm">
                                    <i class="fas fa-download me-1"></i>Export CSV
                                </a>
                                <a href="../api/export_excel_phpspreadsheet.php?<?php echo http_build_query($_GET); ?>"
                                   class="btn btn-success btn-sm">
                                    <i class="fas fa-file-excel me-1"></i>Export Excel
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
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Expenses Table -->
                <div class="card">
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped table-hover">
                                <thead>
                                    <tr>
                                        <th>Expense No.</th>
                                        <th>Job Date</th>
                                        <th>Item</th>
                                        <th>Driver</th>
                                        <th>Transfer Amount</th>
                                        <th>Payment</th>
                                        <th>Receipt Numbers</th>
                                        <th>Withdrawal Date</th>
                                        <th>Status & Batches</th>
                                        <th>Created By</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($expenses)): ?>
                                        <tr>
                                            <td colspan="11" class="text-center py-4">
                                                <div class="text-muted">
                                                    <i class="fas fa-inbox fa-3x mb-3"></i>
                                                    <p>No expenses found</p>
                                                    <?php if (empty($search) && empty($status_filter)): ?>
                                                        <a href="create.php" class="btn btn-primary">
                                                            <i class="fas fa-plus me-1"></i>Create First Expense
                                                        </a>
                                                    <?php else: ?>
                                                        <a href="list.php" class="btn btn-outline-secondary">
                                                            <i class="fas fa-times me-1"></i>Clear Filters
                                                        </a>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($expenses as $expense): ?>
                                            <tr>
                                                <td>
                                                    <strong><?php echo htmlspecialchars($expense['exno']); ?></strong>
                                                    <?php if (!empty($expense['bookingno'])): ?>
                                                        <br><small class="text-muted">Booking: <?php echo htmlspecialchars($expense['bookingno']); ?></small>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?php echo formatDate($expense['job_open_date']); ?></td>
                                                <td><?php echo htmlspecialchars($expense['item_name'] ?: '-'); ?></td>
                                                <td>
                                                    <?php echo htmlspecialchars($expense['driver_name'] ?: '-'); ?>
                                                    <?php if (!empty($expense['vehicle_plate'])): ?>
                                                        <br><small class="text-muted"><?php echo htmlspecialchars($expense['vehicle_plate']); ?></small>
                                                    <?php endif; ?>
                                                </td>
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
                                                        <?php if ($expense['is_draft'] == 1): ?>
                                                            <br><span class="badge bg-secondary">
                                                                <i class="fas fa-edit me-1"></i>Draft
                                                            </span>
                                                        <?php endif; ?>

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

                                                        <?php if (!empty($expense['checker_name'])): ?>
                                                            <br><small class="text-success">
                                                                <i class="fas fa-user-edit me-1"></i>
                                                                Checked by: <?php echo htmlspecialchars($expense['checker_name']); ?>
                                                                <?php if (!empty($expense['checker_reviewed_at'])): ?>
                                                                    <br><span class="text-muted"><?php echo date('d/m/Y H:i', strtotime($expense['checker_reviewed_at'])); ?></span>
                                                                <?php endif; ?>
                                                            </small>
                                                        <?php endif; ?>

                                                    </div>
                                                </td>
                                                <td><?php echo htmlspecialchars($expense['created_by_name']); ?></td>
                                                <td>
                                                    <div class="btn-group btn-group-sm">
                                                        <?php
                                                        // Build URL with current search parameters
                                                        $view_params = [
                                                            'id' => $expense['id'],
                                                            'search' => $search,
                                                            'status' => $status_filter,
                                                            'page' => $page
                                                        ];
                                                        $view_url = 'view.php?' . http_build_query(array_filter($view_params));
                                                        ?>
                                                        <a href="<?php echo htmlspecialchars($view_url); ?>"
                                                           class="btn btn-outline-primary" title="View">
                                                            <i class="fas fa-eye"></i>
                                                        </a>
                                                        <?php if (canEditExpense($expense, $user_role, $user_id)): ?>
                                                            <a href="edit.php?id=<?php echo $expense['id']; ?>"
                                                               class="btn btn-outline-secondary" title="Edit">
                                                                <i class="fas fa-edit"></i>
                                                            </a>
                                                        <?php endif; ?>
                                                        <?php if ($user_role === 'administrator'): ?>
                                                            <button class="btn btn-outline-danger" 
                                                                    onclick="deleteExpense(<?php echo $expense['id']; ?>)" 
                                                                    title="Delete">
                                                                <i class="fas fa-trash"></i>
                                                            </button>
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
                    <nav aria-label="Expenses pagination" class="mt-4">
                        <ul class="pagination justify-content-center">
                            <?php if ($pagination['has_previous']): ?>
                                <li class="page-item">
                                    <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $pagination['current_page'] - 1])); ?>">
                                        <i class="fas fa-chevron-left"></i>
                                    </a>
                                </li>
                            <?php endif; ?>
                            
                            <?php
                            $start_page = max(1, $pagination['current_page'] - 2);
                            $end_page = min($pagination['total_pages'], $pagination['current_page'] + 2);
                            ?>
                            
                            <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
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
    <script>
        function deleteExpense(id) {
            if (confirm('Are you sure you want to delete this expense? This action cannot be undone.')) {
                $.ajax({
                    url: '../api/delete_expense.php',
                    method: 'POST',
                    contentType: 'application/json',
                    data: JSON.stringify({ expense_id: id }),
                    success: function(response) {
                        if (response.success) {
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

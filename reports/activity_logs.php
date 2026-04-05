<?php
session_start();
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/report_access_control.php';

// Check access
enforceReportAccess();

$database = new Database();
$db = $database->getConnection();

// Get user info
$stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch();

if (!$user || !$user['is_active']) {
    session_destroy();
    header('Location: ../login.php');
    exit();
}

// Pagination settings
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 20;
$offset = ($page - 1) * $limit;

// Filter settings
$user_filter = $_GET['user_filter'] ?? '';
$action_filter = $_GET['action_filter'] ?? '';
$table_filter = $_GET['table_filter'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';

// Build WHERE clause
$where_conditions = [];
$params = [];

// User filter - only show own activities for non-admin users
if ($user['role'] !== 'administrator') {
    $where_conditions[] = "al.user_id = ?";
    $params[] = $user['id'];
} elseif ($user_filter) {
    $where_conditions[] = "al.user_id = ?";
    $params[] = $user_filter;
}

if ($action_filter) {
    $where_conditions[] = "al.action_type = ?";
    $params[] = $action_filter;
}

if ($table_filter) {
    $where_conditions[] = "al.table_name = ?";
    $params[] = $table_filter;
}

if ($date_from) {
    $where_conditions[] = "DATE(al.created_at) >= ?";
    $params[] = $date_from;
}

if ($date_to) {
    $where_conditions[] = "DATE(al.created_at) <= ?";
    $params[] = $date_to;
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// Get total count
$count_sql = "
    SELECT COUNT(*) as total 
    FROM activity_logs al 
    LEFT JOIN users u ON al.user_id = u.id 
    $where_clause
";
$stmt = $db->prepare($count_sql);
$stmt->execute($params);
$total_records = $stmt->fetch()['total'];
$total_pages = ceil($total_records / $limit);

// Get activity logs
$sql = "
    SELECT 
        al.*,
        u.username,
        u.full_name
    FROM activity_logs al
    LEFT JOIN users u ON al.user_id = u.id
    $where_clause
    ORDER BY al.created_at DESC
    LIMIT $limit OFFSET $offset
";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$activities = $stmt->fetchAll();

// Get filter options (only for admin)
$users = [];
$actions = [];
$tables = [];

if ($user['role'] === 'administrator') {
    // Get all users
    $stmt = $db->query("SELECT id, username, full_name FROM users WHERE is_active = 1 ORDER BY full_name");
    $users = $stmt->fetchAll();
    
    // Get distinct actions
    $stmt = $db->query("SELECT DISTINCT action_type FROM activity_logs ORDER BY action_type");
    $actions = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    // Get distinct tables
    $stmt = $db->query("SELECT DISTINCT table_name FROM activity_logs ORDER BY table_name");
    $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php if ($user['role'] === 'administrator'): ?>
        <title>Activity Logs (All Users) - Expense Management System</title>
    <?php else: ?>
        <title>My Activity Logs - Expense Management System</title>
    <?php endif; ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body>
    <!-- Navigation -->
    <?php include '../includes/navbar.php'; ?>


    <div class="container-fluid mt-4">
        <!-- Page Header -->
        <div class="row mb-4">
            <div class="col">
                <?php if ($user['role'] === 'administrator'): ?>
                    <h2><i class="fas fa-history me-2"></i>Activity Logs (All Users)</h2>
                    <p class="text-muted">
                        System-wide activity tracking and audit trail for all users
                    </p>
                <?php else: ?>
                    <h2><i class="fas fa-history me-2"></i>My Activity Logs</h2>
                    <p class="text-muted">
                        Your personal activity history and actions
                    </p>
                <?php endif; ?>
            </div>
        </div>

        <!-- Filters -->
        <?php if ($user['role'] === 'administrator'): ?>
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-filter me-2"></i>Filters</h5>
            </div>
            <div class="card-body">
                <form method="GET" class="row g-3">
                    <div class="col-md-3">
                        <label for="user_filter" class="form-label">User</label>
                        <select class="form-select" id="user_filter" name="user_filter">
                            <option value="">All Users</option>
                            <?php foreach ($users as $u): ?>
                                <option value="<?php echo $u['id']; ?>" <?php echo $user_filter == $u['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($u['full_name'] . ' (' . $u['username'] . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="col-md-2">
                        <label for="action_filter" class="form-label">Action</label>
                        <select class="form-select" id="action_filter" name="action_filter">
                            <option value="">All Actions</option>
                            <optgroup label="Export Actions">
                                <option value="export_csv" <?php echo $action_filter === 'export_csv' ? 'selected' : ''; ?>>📄 CSV Export</option>
                                <option value="export_excel" <?php echo $action_filter === 'export_excel' ? 'selected' : ''; ?>>📊 Excel Export</option>
                                <option value="export_csv_per_receipt" <?php echo $action_filter === 'export_csv_per_receipt' ? 'selected' : ''; ?>>🧾 CSV Per Receipt</option>
                                <option value="export_excel_per_receipt" <?php echo $action_filter === 'export_excel_per_receipt' ? 'selected' : ''; ?>>📋 Excel Per Receipt</option>
                            </optgroup>
                            <optgroup label="Other Actions">
                                <?php foreach ($actions as $action): ?>
                                    <?php if (!in_array($action, ['export_csv', 'export_excel', 'export_csv_per_receipt', 'export_excel_per_receipt'])): ?>
                                        <option value="<?php echo $action; ?>" <?php echo $action_filter === $action ? 'selected' : ''; ?>>
                                            <?php echo ucfirst(str_replace('_', ' ', $action)); ?>
                                        </option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </optgroup>
                        </select>
                    </div>
                    
                    <div class="col-md-2">
                        <label for="table_filter" class="form-label">Table</label>
                        <select class="form-select" id="table_filter" name="table_filter">
                            <option value="">All Tables</option>
                            <?php foreach ($tables as $table): ?>
                                <option value="<?php echo $table; ?>" <?php echo $table_filter === $table ? 'selected' : ''; ?>>
                                    <?php echo ucfirst($table); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="col-md-2">
                        <label for="date_from" class="form-label">From Date</label>
                        <input type="date" class="form-control" id="date_from" name="date_from" value="<?php echo $date_from; ?>">
                    </div>
                    
                    <div class="col-md-2">
                        <label for="date_to" class="form-label">To Date</label>
                        <input type="date" class="form-control" id="date_to" name="date_to" value="<?php echo $date_to; ?>">
                    </div>
                    
                    <div class="col-md-1">
                        <label class="form-label">&nbsp;</label>
                        <div class="d-grid">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-search"></i>
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
        <?php endif; ?>

        <!-- Activity Logs Table -->
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0">
                    <?php if ($user['role'] === 'administrator'): ?>
                        <i class="fas fa-list me-2"></i>Activity History (All Users)
                    <?php else: ?>
                        <i class="fas fa-list me-2"></i>My Activity History
                    <?php endif; ?>
                    <span class="badge bg-secondary"><?php echo number_format($total_records); ?> records</span>
                </h5>
                
                <div>
                    <?php if ($user['role'] === 'administrator'): ?>
                        <a href="?action_filter=export_csv" class="btn btn-outline-primary btn-sm me-1" title="Show CSV Exports">
                            <i class="fas fa-file-csv me-1"></i>CSV
                        </a>
                        <a href="?action_filter=export_excel" class="btn btn-outline-success btn-sm me-1" title="Show Excel Exports">
                            <i class="fas fa-file-excel me-1"></i>Excel
                        </a>
                        <a href="?" class="btn btn-outline-info btn-sm me-2" title="Show All Export Activities">
                            <i class="fas fa-download me-1"></i>All Exports
                        </a>
                    <?php endif; ?>
                    <a href="index.php" class="btn btn-outline-secondary btn-sm">
                        <i class="fas fa-arrow-left me-1"></i>Back to Reports
                    </a>
                </div>
            </div>
            <div class="card-body p-0">
                <?php if (empty($activities)): ?>
                    <div class="text-center py-5">
                        <i class="fas fa-history fa-3x text-muted mb-3"></i>
                        <?php if ($user['role'] === 'administrator'): ?>
                            <h5 class="text-muted">No Activity Found</h5>
                            <p class="text-muted">No activities match your current filters.</p>
                        <?php else: ?>
                            <h5 class="text-muted">No Activity Found</h5>
                            <p class="text-muted">You haven't performed any actions that match the current filters.</p>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-dark">
                                <tr>
                                    <th>Date & Time</th>
                                    <?php if ($user['role'] === 'administrator'): ?>
                                    <th>User</th>
                                    <?php endif; ?>
                                    <th>Action</th>
                                    <th>Table</th>
                                    <th>Description</th>
                                    <th>IP Address</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($activities as $activity): ?>
                                    <tr>
                                        <td>
                                            <div class="fw-bold"><?php echo date('M d, Y', strtotime($activity['created_at'])); ?></div>
                                            <small class="text-muted"><?php echo date('H:i:s', strtotime($activity['created_at'])); ?></small>
                                        </td>

                                        <?php if ($user['role'] === 'administrator'): ?>
                                        <td>
                                            <div class="fw-bold"><?php echo htmlspecialchars($activity['full_name'] ?? 'Unknown'); ?></div>
                                            <small class="text-muted"><?php echo htmlspecialchars($activity['username'] ?? 'N/A'); ?></small>
                                        </td>
                                        <?php endif; ?>

                                        <td>
                                            <?php
                                            // Determine badge color and icon based on action type
                                            $badge_color = 'info';
                                            $icon = 'info';

                                            switch($activity['action_type']) {
                                                case 'create':
                                                case 'create_draft':
                                                case 'submit':
                                                    $badge_color = 'success';
                                                    $icon = 'plus';
                                                    break;
                                                case 'update':
                                                case 'status_change':
                                                    $badge_color = 'warning';
                                                    $icon = 'edit';
                                                    break;
                                                case 'delete':
                                                    $badge_color = 'danger';
                                                    $icon = 'trash';
                                                    break;
                                                case 'export_csv':
                                                    $badge_color = 'primary';
                                                    $icon = 'file-csv';
                                                    break;
                                                case 'export_excel':
                                                    $badge_color = 'success';
                                                    $icon = 'file-excel';
                                                    break;
                                                case 'export_csv_per_receipt':
                                                    $badge_color = 'info';
                                                    $icon = 'receipt';
                                                    break;
                                                case 'export_excel_per_receipt':
                                                    $badge_color = 'dark';
                                                    $icon = 'file-invoice';
                                                    break;
                                                case 'login':
                                                    $badge_color = 'secondary';
                                                    $icon = 'sign-in-alt';
                                                    break;
                                                case 'logout':
                                                    $badge_color = 'secondary';
                                                    $icon = 'sign-out-alt';
                                                    break;
                                                case 'checker_approve':
                                                case 'checker_return':
                                                    $badge_color = 'warning';
                                                    $icon = 'check-circle';
                                                    break;
                                                case 'batch_verification':
                                                case 'batch_review':
                                                    $badge_color = 'info';
                                                    $icon = 'tasks';
                                                    break;
                                                default:
                                                    $badge_color = 'secondary';
                                                    $icon = 'info';
                                            }
                                            ?>
                                            <span class="badge bg-<?php echo $badge_color; ?>">
                                                <i class="fas fa-<?php echo $icon; ?> me-1"></i>
                                                <?php echo ucfirst(str_replace('_', ' ', $activity['action_type'])); ?>
                                            </span>
                                        </td>

                                        <td>
                                            <span class="badge bg-secondary">
                                                <?php echo htmlspecialchars($activity['table_name'] ?? 'N/A'); ?>
                                            </span>
                                        </td>

                                        <td>
                                            <?php if (strpos($activity['action_type'], 'export_') === 0 && !empty($activity['new_values'])): ?>
                                                <?php
                                                $export_details = json_decode($activity['new_values'], true);
                                                ?>
                                                <div class="mb-1">
                                                    <strong><?php echo htmlspecialchars($activity['description'] ?? 'Export'); ?></strong>
                                                </div>
                                                <?php if ($export_details): ?>
                                                <div class="small text-muted">
                                                    <?php if (isset($export_details['filename'])): ?>
                                                        <div><i class="fas fa-file me-1"></i><?php echo htmlspecialchars($export_details['filename']); ?></div>
                                                    <?php endif; ?>

                                                    <?php if (isset($export_details['record_count'])): ?>
                                                        <div><i class="fas fa-database me-1"></i><?php echo number_format($export_details['record_count']); ?> records</div>
                                                    <?php endif; ?>

                                                    <?php if (isset($export_details['expense_count'])): ?>
                                                        <div><i class="fas fa-money-bill me-1"></i><?php echo number_format($export_details['expense_count']); ?> expenses</div>
                                                    <?php endif; ?>

                                                    <?php if (isset($export_details['receipt_count'])): ?>
                                                        <div><i class="fas fa-receipt me-1"></i><?php echo number_format($export_details['receipt_count']); ?> receipts</div>
                                                    <?php endif; ?>

                                                    <?php if (isset($export_details['filters']) && !empty(array_filter($export_details['filters']))): ?>
                                                        <?php
                                                        $active_filters = array_filter($export_details['filters']);
                                                        if (!empty($active_filters)): ?>
                                                            <div class="mt-1">
                                                                <i class="fas fa-filter me-1"></i>
                                                                <small class="badge bg-light text-dark">
                                                                    <?php
                                                                    $filter_strings = [];
                                                                    foreach ($active_filters as $key => $value) {
                                                                        if (!empty($value)) {
                                                                            $filter_strings[] = ucfirst($key) . ': ' . $value;
                                                                        }
                                                                    }
                                                                    echo htmlspecialchars(implode(', ', $filter_strings));
                                                                    ?>
                                                                </small>
                                                            </div>
                                                        <?php endif; ?>
                                                    <?php endif; ?>
                                                </div>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <div class="text-truncate" style="max-width: 300px;" title="<?php echo htmlspecialchars($activity['description'] ?? 'N/A'); ?>">
                                                    <?php echo htmlspecialchars($activity['description'] ?? 'N/A'); ?>
                                                </div>
                                            <?php endif; ?>
                                        </td>

                                        <td>
                                            <small class="text-muted font-monospace">
                                                <?php echo htmlspecialchars($activity['ip_address'] ?? 'N/A'); ?>
                                            </small>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
            <div class="card-footer">
                <nav aria-label="Activity logs pagination">
                    <ul class="pagination pagination-sm mb-0 justify-content-center">
                        <!-- Previous Page -->
                        <?php if ($page > 1): ?>
                            <li class="page-item">
                                <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page - 1])); ?>">
                                    <i class="fas fa-chevron-left"></i>
                                </a>
                            </li>
                        <?php else: ?>
                            <li class="page-item disabled">
                                <span class="page-link"><i class="fas fa-chevron-left"></i></span>
                            </li>
                        <?php endif; ?>

                        <!-- Page Numbers -->
                        <?php
                        $start_page = max(1, $page - 2);
                        $end_page = min($total_pages, $page + 2);

                        if ($start_page > 1): ?>
                            <li class="page-item">
                                <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => 1])); ?>">1</a>
                            </li>
                            <?php if ($start_page > 2): ?>
                                <li class="page-item disabled"><span class="page-link">...</span></li>
                            <?php endif; ?>
                        <?php endif; ?>

                        <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
                            <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>">
                                <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $i])); ?>">
                                    <?php echo $i; ?>
                                </a>
                            </li>
                        <?php endfor; ?>

                        <?php if ($end_page < $total_pages): ?>
                            <?php if ($end_page < $total_pages - 1): ?>
                                <li class="page-item disabled"><span class="page-link">...</span></li>
                            <?php endif; ?>
                            <li class="page-item">
                                <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $total_pages])); ?>">
                                    <?php echo $total_pages; ?>
                                </a>
                            </li>
                        <?php endif; ?>

                        <!-- Next Page -->
                        <?php if ($page < $total_pages): ?>
                            <li class="page-item">
                                <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page + 1])); ?>">
                                    <i class="fas fa-chevron-right"></i>
                                </a>
                            </li>
                        <?php else: ?>
                            <li class="page-item disabled">
                                <span class="page-link"><i class="fas fa-chevron-right"></i></span>
                            </li>
                        <?php endif; ?>
                    </ul>
                </nav>

                <div class="text-center mt-2">
                    <small class="text-muted">
                        Showing <?php echo number_format($offset + 1); ?> to <?php echo number_format(min($offset + $limit, $total_records)); ?>
                        of <?php echo number_format($total_records); ?> records
                        (Page <?php echo $page; ?> of <?php echo $total_pages; ?>)
                    </small>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Auto-submit form when filters change (for better UX)
        document.querySelectorAll('select[name], input[name="date_from"], input[name="date_to"]').forEach(element => {
            element.addEventListener('change', function() {
                // Optional: Auto-submit on change
                // this.form.submit();
            });
        });

        // Clear all filters
        function clearFilters() {
            window.location.href = 'activity_logs.php';
        }

        // Add clear filters button if any filters are active
        <?php if ($user_filter || $action_filter || $table_filter || $date_from || $date_to): ?>
        document.addEventListener('DOMContentLoaded', function() {
            const cardHeader = document.querySelector('.card .card-header');
            if (cardHeader) {
                const clearBtn = document.createElement('button');
                clearBtn.className = 'btn btn-outline-secondary btn-sm ms-2';
                clearBtn.innerHTML = '<i class="fas fa-times me-1"></i>Clear Filters';
                clearBtn.onclick = clearFilters;
                cardHeader.querySelector('h5').appendChild(clearBtn);
            }
        });
        <?php endif; ?>
    </script>
</body>
</html>

<?php
session_start();
require_once '../config/database.php';
require_once '../includes/functions.php';

// Check if user is logged in and has admin access
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['administrator', 'checker', 'verification', 'reviewer'])) {
    header('Location: ../login.php');
    exit();
}

$database = new Database();
$db = $database->getConnection();
$user_role = $_SESSION['role'];

// Get filter parameters
$action_filter = $_GET['action'] ?? '';
$user_filter = $_GET['user'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = 50;

// Build query
$where_conditions = [];
$params = [];

// Filter by action type
if (!empty($action_filter)) {
    $where_conditions[] = 'al.action_type = ?';
    $params[] = $action_filter;
}

// Filter by user
if (!empty($user_filter)) {
    $where_conditions[] = 'al.user_id = ?';
    $params[] = $user_filter;
}

// Date filters
if (!empty($date_from)) {
    $where_conditions[] = 'DATE(al.created_at) >= ?';
    $params[] = $date_from;
}

if (!empty($date_to)) {
    $where_conditions[] = 'DATE(al.created_at) <= ?';
    $params[] = $date_to;
}

// Role-based filtering
if ($user_role === 'checker') {
    $where_conditions[] = 'al.action_type IN (?, ?, ?, ?, ?, ?, ?, ?)';
    $params = array_merge($params, ['create_draft', 'submit', 'checker_approve', 'checker_return', 'export_csv', 'export_excel', 'export_csv_per_receipt', 'export_excel_per_receipt']);
} elseif ($user_role === 'verification') {
    $where_conditions[] = 'al.action_type IN (?, ?, ?, ?, ?, ?, ?, ?, ?)';
    $params = array_merge($params, ['checker_approve', 'status_change', 'batch_verification', 'update', 'create', 'export_csv', 'export_excel', 'export_csv_per_receipt', 'export_excel_per_receipt']);
} elseif ($user_role === 'reviewer') {
    $where_conditions[] = 'al.action_type IN (?, ?, ?, ?, ?, ?, ?, ?)';
    $params = array_merge($params, ['batch_review', 'status_change', 'update', 'create', 'export_csv', 'export_excel', 'export_csv_per_receipt', 'export_excel_per_receipt']);
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// Get total count
$count_stmt = $db->prepare("
    SELECT COUNT(*) as total
    FROM activity_logs al
    $where_clause
");
$count_stmt->execute($params);
$total_records = $count_stmt->fetch()['total'];

$pagination = paginate($total_records, $per_page, $page);

// Calculate LIMIT and OFFSET
$limit = (int)$per_page;
$offset = (int)(($page - 1) * $per_page);

// Get activity logs
$stmt = $db->prepare("
    SELECT
        al.*,
        u.full_name as user_name,
        u.role as user_role
    FROM activity_logs al
    LEFT JOIN users u ON al.user_id = u.id
    $where_clause
    ORDER BY al.created_at DESC
    LIMIT $limit OFFSET $offset
");

$stmt->execute($params);
$logs = $stmt->fetchAll();

// Get users for filter dropdown
$users = $db->query("SELECT id, full_name, role FROM users WHERE is_active = 1 ORDER BY full_name")->fetchAll();

$page_title = 'Activity Logs';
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
        .action-badge {
            font-size: 0.75rem;
        }
        .log-description {
            max-width: 400px;
            word-wrap: break-word;
        }
    </style>
</head>
<body>
    <?php include '../includes/navbar.php'; ?>
    
    <div class="container-fluid mt-4">
        <div class="row">
            <div class="col-12">
                <h1><i class="fas fa-history me-2"></i>Activity Logs</h1>
                <p class="text-muted">System activity and audit trail</p>
            </div>
        </div>

        <!-- Filters -->
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-filter me-2"></i>Filters</h5>
            </div>
            <div class="card-body">
                <form method="GET" class="row g-3">
                    <div class="col-md-3">
                        <label for="action" class="form-label">Action Type</label>
                        <select class="form-select" id="action" name="action">
                            <option value="">All Actions</option>
                            <option value="create_draft" <?php echo $action_filter === 'create_draft' ? 'selected' : ''; ?>>Create Draft</option>
                            <option value="submit" <?php echo $action_filter === 'submit' ? 'selected' : ''; ?>>Submit for Review</option>
                            <option value="checker_approve" <?php echo $action_filter === 'checker_approve' ? 'selected' : ''; ?>>Checker Approve</option>
                            <option value="checker_return" <?php echo $action_filter === 'checker_return' ? 'selected' : ''; ?>>Checker Return</option>
                            <option value="edit_draft" <?php echo $action_filter === 'edit_draft' ? 'selected' : ''; ?>>Edit Draft</option>
                            <option value="status_change" <?php echo $action_filter === 'status_change' ? 'selected' : ''; ?>>Status Change</option>
                            <option value="batch_verification" <?php echo $action_filter === 'batch_verification' ? 'selected' : ''; ?>>Batch Verification</option>
                            <option value="batch_review" <?php echo $action_filter === 'batch_review' ? 'selected' : ''; ?>>Batch Review</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label for="user" class="form-label">User</label>
                        <select class="form-select" id="user" name="user">
                            <option value="">All Users</option>
                            <?php foreach ($users as $user): ?>
                            <option value="<?php echo $user['id']; ?>" <?php echo $user_filter == $user['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($user['full_name']); ?> (<?php echo $user['role']; ?>)
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label for="date_from" class="form-label">From Date</label>
                        <input type="date" class="form-control" id="date_from" name="date_from" value="<?php echo htmlspecialchars($date_from); ?>">
                    </div>
                    <div class="col-md-2">
                        <label for="date_to" class="form-label">To Date</label>
                        <input type="date" class="form-control" id="date_to" name="date_to" value="<?php echo htmlspecialchars($date_to); ?>">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">&nbsp;</label>
                        <div class="d-grid">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-search me-1"></i>Filter
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Results -->
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0">
                    <i class="fas fa-list me-2"></i>Activity Logs
                    <span class="badge bg-secondary"><?php echo number_format($total_records); ?> records</span>
                </h5>
            </div>
            <div class="card-body p-0">
                <?php if (empty($logs)): ?>
                <div class="text-center py-5">
                    <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                    <p class="text-muted">No activity logs found</p>
                </div>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Date/Time</th>
                                <th>User</th>
                                <th>Action</th>
                                <th>Description</th>
                                <th>Record</th>
                                <th>IP Address</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($logs as $log): ?>
                            <tr>
                                <td>
                                    <small class="text-muted">
                                        <?php echo date('d/m/Y', strtotime($log['created_at'])); ?><br>
                                        <?php echo date('H:i:s', strtotime($log['created_at'])); ?>
                                    </small>
                                </td>
                                <td>
                                    <div>
                                        <strong><?php echo htmlspecialchars($log['user_name'] ?? 'Unknown'); ?></strong>
                                        <br><small class="text-muted"><?php echo htmlspecialchars($log['user_role'] ?? ''); ?></small>
                                    </div>
                                </td>
                                <td>
                                    <?php
                                    $action_colors = [
                                        'create_draft' => 'secondary',
                                        'submit' => 'info',
                                        'checker_approve' => 'success',
                                        'checker_return' => 'warning',
                                        'edit_draft' => 'primary',
                                        'status_change' => 'info',
                                        'batch_verification' => 'success',
                                        'batch_review' => 'success',
                                        'create' => 'primary',
                                        'update' => 'warning',
                                        'delete' => 'danger'
                                    ];
                                    $color = $action_colors[$log['action_type']] ?? 'secondary';
                                    ?>
                                    <span class="badge bg-<?php echo $color; ?> action-badge">
                                        <?php echo str_replace('_', ' ', ucfirst($log['action_type'])); ?>
                                    </span>
                                </td>
                                <td class="log-description">
                                    <small><?php echo htmlspecialchars($log['description']); ?></small>
                                </td>
                                <td>
                                    <?php if (!empty($log['table_name']) && !empty($log['record_id'])): ?>
                                        <small class="text-muted">
                                            <?php echo htmlspecialchars($log['table_name']); ?>#<?php echo $log['record_id']; ?>
                                        </small>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <small class="text-muted"><?php echo htmlspecialchars($log['ip_address'] ?? ''); ?></small>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Pagination -->
        <?php if ($pagination['total_pages'] > 1): ?>
        <nav aria-label="Activity logs pagination" class="mt-4">
            <ul class="pagination justify-content-center">
                <?php if ($pagination['current_page'] > 1): ?>
                <li class="page-item">
                    <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $pagination['current_page'] - 1])); ?>">
                        <i class="fas fa-chevron-left"></i>
                    </a>
                </li>
                <?php endif; ?>

                <?php for ($i = max(1, $pagination['current_page'] - 2); $i <= min($pagination['total_pages'], $pagination['current_page'] + 2); $i++): ?>
                <li class="page-item <?php echo $i === $pagination['current_page'] ? 'active' : ''; ?>">
                    <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $i])); ?>">
                        <?php echo $i; ?>
                    </a>
                </li>
                <?php endfor; ?>

                <?php if ($pagination['current_page'] < $pagination['total_pages']): ?>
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

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

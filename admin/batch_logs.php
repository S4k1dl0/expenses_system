<?php
session_start();
require_once '../config/database.php';
require_once '../includes/functions.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'administrator') {
    header('Location: ../login.php');
    exit();
}

$user_id = $_SESSION['user_id'];

// Get filter parameters
$batch_id_filter = $_GET['batch_id'] ?? '';
$operation_type_filter = $_GET['operation_type'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';
$page = max(1, intval($_GET['page'] ?? 1));
$limit = 50;
$offset = ($page - 1) * $limit;

try {
    // Build WHERE clause
    $where_conditions = [];
    $params = [];

    if (!empty($batch_id_filter)) {
        $where_conditions[] = 'bol.batch_id LIKE ?';
        $params[] = '%' . $batch_id_filter . '%';
    }

    if (!empty($operation_type_filter)) {
        if ($operation_type_filter === 'reset') {
            $where_conditions[] = 'al.action_type LIKE ?';
            $params[] = '%reset%';
        } else {
            $where_conditions[] = 'bol.operation_type = ?';
            $params[] = $operation_type_filter;
        }
    }

    if (!empty($date_from)) {
        $where_conditions[] = 'DATE(bol.created_at) >= ?';
        $params[] = $date_from;
    }

    if (!empty($date_to)) {
        $where_conditions[] = 'DATE(bol.created_at) <= ?';
        $params[] = $date_to;
    }

    $where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

    // Get total count
    $count_sql = "
        SELECT COUNT(*) as total
        FROM batch_operations_logs bol
        {$where_clause}
    ";
    $stmt = $db->prepare($count_sql);
    $stmt->execute($params);
    $total_records = $stmt->fetch()['total'];
    $total_pages = ceil($total_records / $limit);

    // Get logs data
    $sql = "
        SELECT 
            bol.*,
            bo.operation_type as batch_operation_type,
            bo.status as batch_status,
            u.username,
            u.full_name,
            e.exno
        FROM batch_operations_logs bol
        LEFT JOIN batch_operations bo ON bol.batch_id = bo.batch_id
        LEFT JOIN users u ON bol.user_id = u.id
        LEFT JOIN expenses e ON bol.expense_id = e.id
        {$where_clause}
        ORDER BY bol.created_at DESC
        LIMIT {$limit} OFFSET {$offset}
    ";

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $logs = $stmt->fetchAll();

} catch (Exception $e) {
    $error_message = $e->getMessage();
    $logs = [];
    $total_records = 0;
    $total_pages = 0;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Batch Operations Logs - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body>
    <?php include '../includes/navbar.php'; ?>

    <div class="container-fluid mt-4">
        <!-- Page Header -->
        <div class="row mb-4">
            <div class="col">
                <h2><i class="fas fa-list-alt me-2"></i>Batch Operations Logs</h2>
                <p class="text-muted">Monitor and analyze batch processing activities</p>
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
                        <label for="batch_id" class="form-label">Batch ID</label>
                        <input type="text" class="form-control" id="batch_id" name="batch_id" 
                               value="<?php echo htmlspecialchars($batch_id_filter); ?>" placeholder="Search batch ID...">
                    </div>
                    <div class="col-md-2">
                        <label for="operation_type" class="form-label">Operation Type</label>
                        <select class="form-select" id="operation_type" name="operation_type">
                            <option value="">All Types</option>
                            <option value="CREATE" <?php echo $operation_type_filter === 'CREATE' ? 'selected' : ''; ?>>CREATE</option>
                            <option value="PROCESS" <?php echo $operation_type_filter === 'PROCESS' ? 'selected' : ''; ?>>PROCESS</option>
                            <option value="COMPLETE" <?php echo $operation_type_filter === 'COMPLETE' ? 'selected' : ''; ?>>COMPLETE</option>
                            <option value="CANCEL" <?php echo $operation_type_filter === 'CANCEL' ? 'selected' : ''; ?>>CANCEL</option>
                            <option value="ERROR" <?php echo $operation_type_filter === 'ERROR' ? 'selected' : ''; ?>>ERROR</option>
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
                    <div class="col-md-3 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary me-2">
                            <i class="fas fa-search me-1"></i>Filter
                        </button>
                        <a href="batch_logs.php" class="btn btn-outline-secondary">
                            <i class="fas fa-times me-1"></i>Clear
                        </a>
                    </div>
                </form>
            </div>
        </div>

        <!-- Summary Stats -->
        <div class="row mb-4">
            <div class="col-md-12">
                <div class="card">
                    <div class="card-body">
                        <div class="row text-center">
                            <div class="col-md-2">
                                <h5 class="text-primary"><?php echo number_format($total_records); ?></h5>
                                <small class="text-muted">Total Logs</small>
                            </div>
                            <div class="col-md-2">
                                <h5 class="text-success">
                                    <?php 
                                    $create_count = array_filter($logs, fn($log) => $log['operation_type'] === 'CREATE');
                                    echo count($create_count);
                                    ?>
                                </h5>
                                <small class="text-muted">CREATE</small>
                            </div>
                            <div class="col-md-2">
                                <h5 class="text-info">
                                    <?php 
                                    $process_count = array_filter($logs, fn($log) => $log['operation_type'] === 'PROCESS');
                                    echo count($process_count);
                                    ?>
                                </h5>
                                <small class="text-muted">PROCESS</small>
                            </div>
                            <div class="col-md-2">
                                <h5 class="text-success">
                                    <?php 
                                    $complete_count = array_filter($logs, fn($log) => $log['operation_type'] === 'COMPLETE');
                                    echo count($complete_count);
                                    ?>
                                </h5>
                                <small class="text-muted">COMPLETE</small>
                            </div>
                            <div class="col-md-2">
                                <h5 class="text-warning">
                                    <?php 
                                    $cancel_count = array_filter($logs, fn($log) => $log['operation_type'] === 'CANCEL');
                                    echo count($cancel_count);
                                    ?>
                                </h5>
                                <small class="text-muted">CANCEL</small>
                            </div>
                            <div class="col-md-2">
                                <h5 class="text-danger">
                                    <?php 
                                    $error_count = array_filter($logs, fn($log) => $log['operation_type'] === 'ERROR');
                                    echo count($error_count);
                                    ?>
                                </h5>
                                <small class="text-muted">ERROR</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Logs Table -->
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0">Batch Operations Logs</h5>
                <span class="badge bg-secondary"><?php echo number_format($total_records); ?> total records</span>
            </div>
            <div class="card-body p-0">
                <?php if (empty($logs)): ?>
                <div class="text-center py-5">
                    <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                    <h5 class="text-muted">No logs found</h5>
                    <p class="text-muted">Try adjusting your filters or check back later.</p>
                </div>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>ID</th>
                                <th>Batch ID</th>
                                <th>Operation</th>
                                <th>Expense</th>
                                <th>User</th>
                                <th>Details</th>
                                <th>Performance</th>
                                <th>Created At</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($logs as $log): ?>
                            <tr>
                                <td><?php echo $log['id']; ?></td>
                                <td>
                                    <code class="text-primary"><?php echo htmlspecialchars($log['batch_id']); ?></code>
                                    <?php if ($log['batch_status']): ?>
                                    <br><small class="badge bg-<?php echo $log['batch_status'] === 'completed' ? 'success' : ($log['batch_status'] === 'failed' ? 'danger' : 'warning'); ?>">
                                        <?php echo ucfirst($log['batch_status']); ?>
                                    </small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge bg-<?php 
                                        echo match($log['operation_type']) {
                                            'CREATE' => 'success',
                                            'PROCESS' => 'info', 
                                            'COMPLETE' => 'success',
                                            'CANCEL' => 'warning',
                                            'ERROR' => 'danger',
                                            default => 'secondary'
                                        };
                                    ?>">
                                        <?php echo $log['operation_type']; ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($log['expense_id']): ?>
                                    <a href="../expenses/view.php?id=<?php echo $log['expense_id']; ?>" class="text-decoration-none">
                                        <?php echo htmlspecialchars($log['exno'] ?? 'EXP-' . $log['expense_id']); ?>
                                    </a>
                                    <?php else: ?>
                                    <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong><?php echo htmlspecialchars($log['full_name'] ?? $log['username']); ?></strong>
                                    <br><small class="text-muted"><?php echo htmlspecialchars($log['username']); ?></small>
                                </td>
                                <td>
                                    <?php if ($log['details']): ?>
                                    <button class="btn btn-sm btn-outline-info" onclick="showDetails(<?php echo htmlspecialchars($log['details']); ?>)">
                                        <i class="fas fa-eye"></i> View
                                    </button>
                                    <?php else: ?>
                                    <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($log['processing_time_ms'] || $log['memory_usage_mb']): ?>
                                    <small>
                                        <?php if ($log['processing_time_ms']): ?>
                                        <i class="fas fa-clock text-info"></i> <?php echo $log['processing_time_ms']; ?>ms<br>
                                        <?php endif; ?>
                                        <?php if ($log['memory_usage_mb']): ?>
                                        <i class="fas fa-memory text-warning"></i> <?php echo $log['memory_usage_mb']; ?>MB
                                        <?php endif; ?>
                                    </small>
                                    <?php else: ?>
                                    <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <small>
                                        <?php echo date('d/m/Y H:i:s', strtotime($log['created_at'])); ?>
                                    </small>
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
        <?php if ($total_pages > 1): ?>
        <nav aria-label="Logs pagination" class="mt-4">
            <ul class="pagination justify-content-center">
                <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                    <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page - 1])); ?>">Previous</a>
                </li>
                
                <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>">
                    <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $i])); ?>"><?php echo $i; ?></a>
                </li>
                <?php endfor; ?>
                
                <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                    <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page + 1])); ?>">Next</a>
                </li>
            </ul>
        </nav>
        <?php endif; ?>
    </div>

    <!-- Details Modal -->
    <div class="modal fade" id="detailsModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Log Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <pre id="detailsContent" class="bg-light p-3 rounded"></pre>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function showDetails(details) {
            document.getElementById('detailsContent').textContent = JSON.stringify(details, null, 2);
            new bootstrap.Modal(document.getElementById('detailsModal')).show();
        }
    </script>
</body>
</html>

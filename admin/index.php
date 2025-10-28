<?php
session_start();
require_once '../config/database.php';
require_once '../includes/functions.php';

// Check if user is logged in and is administrator
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'administrator') {
    header('Location: ../login.php');
    exit();
}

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

// Get statistics
$stats = [];

// Items count
$stmt = $db->query("SELECT COUNT(*) as total, SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active FROM items");
$stats['items'] = $stmt->fetch();

// Customers count
$stmt = $db->query("SELECT COUNT(*) as total, SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active FROM customers");
$stats['customers'] = $stmt->fetch();

// Drivers count
$stmt = $db->query("SELECT COUNT(*) as total, SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active FROM drivers");
$stats['drivers'] = $stmt->fetch();

// Users count
$stmt = $db->query("SELECT COUNT(*) as total, SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active FROM users");
$stats['users'] = $stmt->fetch();

// Recent activities
$stmt = $db->prepare("
    SELECT a.*, u.full_name 
    FROM activity_logs a 
    LEFT JOIN users u ON a.user_id = u.id 
    ORDER BY a.created_at DESC 
    LIMIT 10
");
$stmt->execute();
$recent_activities = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Expenses Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body>
    <!-- Navigation -->
    <?php include 'includes/admin_nav.php'; ?>

    <div class="container-fluid mt-4">
        <div class="row">
            <div class="col-12">
                <h1><i class="fas fa-cogs me-2"></i>Admin Dashboard</h1>
                <p class="text-muted">Manage master data and system settings</p>
            </div>
        </div>

        <!-- Statistics Cards -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="card bg-primary text-white">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h5 class="card-title">Items</h5>
                                <h3><?php echo $stats['items']['active']; ?> / <?php echo $stats['items']['total']; ?></h3>
                                <small>Active / Total</small>
                            </div>
                            <div class="align-self-center">
                                <i class="fas fa-boxes fa-2x"></i>
                            </div>
                        </div>
                    </div>
                    <div class="card-footer">
                        <a href="items.php" class="text-white text-decoration-none">
                            <i class="fas fa-arrow-right me-1"></i>Manage Items
                        </a>
                    </div>
                </div>
            </div>

            <div class="col-md-3">
                <div class="card bg-success text-white">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h5 class="card-title">Customers</h5>
                                <h3><?php echo $stats['customers']['active']; ?> / <?php echo $stats['customers']['total']; ?></h3>
                                <small>Active / Total</small>
                            </div>
                            <div class="align-self-center">
                                <i class="fas fa-users fa-2x"></i>
                            </div>
                        </div>
                    </div>
                    <div class="card-footer">
                        <a href="customers.php" class="text-white text-decoration-none">
                            <i class="fas fa-arrow-right me-1"></i>Manage Customers
                        </a>
                    </div>
                </div>
            </div>

            <div class="col-md-3">
                <div class="card bg-warning text-white">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h5 class="card-title">Drivers</h5>
                                <h3><?php echo $stats['drivers']['active']; ?> / <?php echo $stats['drivers']['total']; ?></h3>
                                <small>Active / Total</small>
                            </div>
                            <div class="align-self-center">
                                <i class="fas fa-id-card fa-2x"></i>
                            </div>
                        </div>
                    </div>
                    <div class="card-footer">
                        <a href="drivers.php" class="text-white text-decoration-none">
                            <i class="fas fa-arrow-right me-1"></i>Manage Drivers
                        </a>
                    </div>
                </div>
            </div>

            <div class="col-md-3">
                <div class="card bg-info text-white">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h5 class="card-title">Users</h5>
                                <h3><?php echo $stats['users']['active']; ?> / <?php echo $stats['users']['total']; ?></h3>
                                <small>Active / Total</small>
                            </div>
                            <div class="align-self-center">
                                <i class="fas fa-user-cog fa-2x"></i>
                            </div>
                        </div>
                    </div>
                    <div class="card-footer">
                        <a href="users.php" class="text-white text-decoration-none">
                            <i class="fas fa-arrow-right me-1"></i>Manage Users
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-bolt me-2"></i>Quick Actions</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-3">
                                <a href="items.php" class="btn btn-outline-primary w-100 mb-2">
                                    <i class="fas fa-plus me-1"></i>Add New Item
                                </a>
                            </div>
                            <div class="col-md-3">
                                <a href="customers.php" class="btn btn-outline-success w-100 mb-2">
                                    <i class="fas fa-plus me-1"></i>Add New Customer
                                </a>
                            </div>
                            <div class="col-md-3">
                                <a href="drivers.php" class="btn btn-outline-warning w-100 mb-2">
                                    <i class="fas fa-plus me-1"></i>Add New Driver
                                </a>
                            </div>
                            <div class="col-md-3">
                                <a href="batch_management.php" class="btn btn-outline-info w-100 mb-2">
                                    <i class="fas fa-tasks me-1"></i>Manage Batches
                                </a>
                            </div>
                        </div>
                        <div class="row mt-2">
                            <div class="col-md-6">
                                <a href="logs.php" class="btn btn-outline-secondary w-100 mb-2">
                                    <i class="fas fa-clipboard-list me-1"></i>View Activity Logs
                                </a>
                            </div>
                            <div class="col-md-6">
                                <a href="cleanup.php" class="btn btn-outline-danger w-100 mb-2">
                                    <i class="fas fa-broom me-1"></i>Data Cleanup Tool
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Recent Activities -->
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5><i class="fas fa-history me-2"></i>Recent Activities</h5>
                        <a href="logs.php" class="btn btn-sm btn-outline-primary">View All</a>
                    </div>
                    <div class="card-body">
                        <?php if (empty($recent_activities)): ?>
                            <p class="text-muted text-center">No recent activities</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-sm">
                                    <thead>
                                        <tr>
                                            <th>User</th>
                                            <th>Action</th>
                                            <th>Table</th>
                                            <th>Description</th>
                                            <th>Time</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($recent_activities as $activity): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($activity['full_name'] ?? 'Unknown'); ?></td>
                                                <td>
                                                    <span class="badge bg-<?php
                                                        echo ($activity['action_type'] ?? '') === 'create' ? 'success' :
                                                            (($activity['action_type'] ?? '') === 'update' ? 'warning' :
                                                            (($activity['action_type'] ?? '') === 'delete' ? 'danger' : 'info'));
                                                    ?>">
                                                        <?php echo ucfirst(str_replace('_', ' ', $activity['action_type'] ?? 'unknown')); ?>
                                                    </span>
                                                </td>
                                                <td><?php echo htmlspecialchars($activity['table_name'] ?? '-'); ?></td>
                                                <td><?php echo htmlspecialchars($activity['description'] ?? '-'); ?></td>
                                                <td><?php echo date('M j, Y H:i', strtotime($activity['created_at'])); ?></td>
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
</body>
</html>

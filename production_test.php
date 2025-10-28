<?php
/**
 * Production Environment Test
 * Test database connection and basic functionality
 * DELETE THIS FILE AFTER TESTING
 */

// Prevent running if already in production
if (file_exists('.production_setup_complete')) {
    echo "<h1>⚠️ Production Test</h1>";
    echo "<p>This is a production environment. Delete this file for security.</p>";
    echo "<p><a href='index.php'>Go to Application</a></p>";
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Production Test - Expenses System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    <div class="container mt-5">
        <div class="row justify-content-center">
            <div class="col-md-10">
                <div class="card shadow">
                    <div class="card-header bg-info text-white">
                        <h3><i class="fas fa-vial me-2"></i>Production Environment Test</h3>
                        <p class="mb-0">Testing PHP 8.1.33 + MariaDB 5.5.68 Compatibility</p>
                    </div>
                    <div class="card-body">
                        
<?php
echo "<h4>🔍 Environment Check</h4>";

// PHP Version
echo "<p><strong>PHP Version:</strong> " . PHP_VERSION . "</p>";

// Check required extensions
$required_extensions = ['pdo', 'pdo_mysql', 'gd', 'json', 'mbstring', 'fileinfo'];
echo "<h5>📦 PHP Extensions:</h5>";
foreach ($required_extensions as $ext) {
    if (extension_loaded($ext)) {
        echo "<p>✅ {$ext}</p>";
    } else {
        echo "<p>❌ {$ext} - Missing</p>";
    }
}

// Database Connection Test
echo "<h4>🗄️ Database Connection</h4>";
try {
    require_once 'config/database.php';
    $database = new Database();
    $db = $database->getConnection();
    
    echo "<p>✅ Database connection successful</p>";
    
    // Get database version
    $stmt = $db->query("SELECT VERSION() as version");
    $version = $stmt->fetch()['version'];
    echo "<p><strong>Database Version:</strong> {$version}</p>";
    
    // Check if MariaDB
    $is_mariadb = stripos($version, 'mariadb') !== false;
    echo "<p><strong>Database Type:</strong> " . ($is_mariadb ? 'MariaDB' : 'MySQL') . "</p>";
    
} catch (Exception $e) {
    echo "<p>❌ Database connection failed: " . $e->getMessage() . "</p>";
}

// Check Tables
echo "<h4>📋 Database Tables</h4>";
try {
    $required_tables = [
        'users', 'items', 'customers', 'drivers', 'expenses',
        'activity_logs', 'receipt_numbers', 'batch_operations',
        'batch_items', 'batch_documents', 'batch_performance_logs'
    ];
    
    $existing_tables = [];
    $missing_tables = [];
    
    foreach ($required_tables as $table) {
        $stmt = $db->prepare("SHOW TABLES LIKE ?");
        $stmt->execute([$table]);
        
        if ($stmt->rowCount() > 0) {
            $existing_tables[] = $table;
            echo "<p>✅ {$table}</p>";
        } else {
            $missing_tables[] = $table;
            echo "<p>❌ {$table} - Missing</p>";
        }
    }
    
    echo "<p><strong>Tables Found:</strong> " . count($existing_tables) . "/" . count($required_tables) . "</p>";
    
} catch (Exception $e) {
    echo "<p>❌ Table check failed: " . $e->getMessage() . "</p>";
}

// Check Procedures
echo "<h4>⚙️ Stored Procedures</h4>";
try {
    $stmt = $db->query("SHOW PROCEDURE STATUS WHERE Db = 'expenses_system'");
    $procedures = $stmt->fetchAll();
    
    if (count($procedures) > 0) {
        foreach ($procedures as $proc) {
            echo "<p>✅ {$proc['Name']}</p>";
        }
    } else {
        echo "<p>⚠️ No stored procedures found</p>";
    }
    
} catch (Exception $e) {
    echo "<p>❌ Procedure check failed: " . $e->getMessage() . "</p>";
}

// Check Directories
echo "<h4>📁 Directory Structure</h4>";
$required_dirs = [
    'uploads/receipts',
    'uploads/transfer_slips', 
    'uploads/verification_slips',
    'uploads/review_slips',
    'uploads/batch_documents',
    'uploads/bulk_operations',
    'backups'
];

foreach ($required_dirs as $dir) {
    if (is_dir($dir) && is_writable($dir)) {
        echo "<p>✅ {$dir} - Exists and writable</p>";
    } elseif (is_dir($dir)) {
        echo "<p>⚠️ {$dir} - Exists but not writable</p>";
    } else {
        echo "<p>❌ {$dir} - Missing</p>";
    }
}

// Test Sample Data
echo "<h4>📊 Sample Data</h4>";
try {
    $tables_to_check = ['users', 'customers', 'drivers', 'items'];
    
    foreach ($tables_to_check as $table) {
        if (in_array($table, $existing_tables)) {
            $stmt = $db->query("SELECT COUNT(*) as count FROM {$table}");
            $count = $stmt->fetch()['count'];
            echo "<p>✅ {$table}: {$count} records</p>";
        }
    }
    
} catch (Exception $e) {
    echo "<p>❌ Sample data check failed: " . $e->getMessage() . "</p>";
}

echo "<hr>";
echo "<div class='alert alert-warning'>";
echo "<h5><i class='fas fa-exclamation-triangle me-2'></i>Security Notice</h5>";
echo "<p><strong>DELETE THIS FILE (production_test.php) AFTER TESTING!</strong></p>";
echo "<p>This file contains sensitive information and should not be accessible in production.</p>";
echo "</div>";

echo "<div class='text-center mt-4'>";
echo "<a href='index.php' class='btn btn-primary btn-lg'>";
echo "<i class='fas fa-home me-2'></i>Go to Application";
echo "</a>";
echo "</div>";
?>

                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>

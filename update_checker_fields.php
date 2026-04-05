<?php
/**
 * Update Checker Fields in Expenses Table
 * This script adds the necessary checker fields to the expenses table if they don't exist
 */

require_once 'config/database.php';

try {
    $database = new Database();
    $db = $database->getConnection();
    
    echo "<h1>🔧 Updating Checker Fields in Expenses Table</h1>";
    echo "<p>Database: expenses_system_test</p>";
    echo "<p>URL: localhost:82/expenses_system/</p>";
    echo "<hr>";
    
    // Check and add checker_reviewed_by field
    $stmt = $db->prepare("
        SELECT COUNT(*) as count
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE table_name = 'expenses'
        AND table_schema = DATABASE()
        AND column_name = 'checker_reviewed_by'
    ");
    $stmt->execute();
    $result = $stmt->fetch();
    
    if ($result['count'] == 0) {
        $db->exec("ALTER TABLE expenses ADD COLUMN checker_reviewed_by INT NULL AFTER created_by");
        echo "<p style='color: green;'>✅ Added checker_reviewed_by column</p>";
    } else {
        echo "<p style='color: orange;'>⚠️ checker_reviewed_by column already exists</p>";
    }
    
    // Check and add checker_reviewed_at field
    $stmt = $db->prepare("
        SELECT COUNT(*) as count
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE table_name = 'expenses'
        AND table_schema = DATABASE()
        AND column_name = 'checker_reviewed_at'
    ");
    $stmt->execute();
    $result = $stmt->fetch();
    
    if ($result['count'] == 0) {
        $db->exec("ALTER TABLE expenses ADD COLUMN checker_reviewed_at TIMESTAMP NULL AFTER checker_reviewed_by");
        echo "<p style='color: green;'>✅ Added checker_reviewed_at column</p>";
    } else {
        echo "<p style='color: orange;'>⚠️ checker_reviewed_at column already exists</p>";
    }
    
    // Check and add checker_comment field
    $stmt = $db->prepare("
        SELECT COUNT(*) as count
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE table_name = 'expenses'
        AND table_schema = DATABASE()
        AND column_name = 'checker_comment'
    ");
    $stmt->execute();
    $result = $stmt->fetch();
    
    if ($result['count'] == 0) {
        $db->exec("ALTER TABLE expenses ADD COLUMN checker_comment TEXT NULL AFTER checker_reviewed_at");
        echo "<p style='color: green;'>✅ Added checker_comment column</p>";
    } else {
        echo "<p style='color: orange;'>⚠️ checker_comment column already exists</p>";
    }
    
    // Check if 'checker' role exists in users table
    $stmt = $db->prepare("
        SELECT COUNT(*) as count
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE table_name = 'users'
        AND table_schema = DATABASE()
        AND column_name = 'role'
    ");
    $stmt->execute();
    $result = $stmt->fetch();
    
    if ($result['count'] > 0) {
        // Check current ENUM values
        $stmt = $db->prepare("
            SELECT COLUMN_TYPE
            FROM INFORMATION_SCHEMA.COLUMNS
            WHERE table_name = 'users'
            AND table_schema = DATABASE()
            AND column_name = 'role'
        ");
        $stmt->execute();
        $result = $stmt->fetch();
        
        if ($result && strpos($result['COLUMN_TYPE'], 'checker') === false) {
            // Add 'checker' to the ENUM if it doesn't exist
            $db->exec("ALTER TABLE users MODIFY COLUMN role ENUM('data_entry', 'checker', 'verification', 'reviewer', 'report_viewer', 'administrator') NOT NULL DEFAULT 'data_entry'");
            echo "<p style='color: green;'>✅ Added 'checker' role to users table</p>";
        } else {
            echo "<p style='color: orange;'>⚠️ 'checker' role already exists in users table</p>";
        }
    }
    
    // Verify the structure
    echo "<h2>📋 Current Expenses Table Structure (Checker Fields)</h2>";
    $stmt = $db->prepare("
        SELECT COLUMN_NAME, DATA_TYPE, IS_NULLABLE, COLUMN_DEFAULT
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE table_name = 'expenses'
        AND table_schema = DATABASE()
        AND column_name IN ('checker_reviewed_by', 'checker_reviewed_at', 'checker_comment', 'is_draft', 'status', 'created_by')
        ORDER BY ORDINAL_POSITION
    ");
    $stmt->execute();
    $columns = $stmt->fetchAll();
    
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>Column Name</th><th>Data Type</th><th>Nullable</th><th>Default</th></tr>";
    foreach ($columns as $column) {
        echo "<tr>";
        echo "<td>" . htmlspecialchars($column['COLUMN_NAME']) . "</td>";
        echo "<td>" . htmlspecialchars($column['DATA_TYPE']) . "</td>";
        echo "<td>" . htmlspecialchars($column['IS_NULLABLE']) . "</td>";
        echo "<td>" . htmlspecialchars($column['COLUMN_DEFAULT'] ?? 'NULL') . "</td>";
        echo "</tr>";
    }
    echo "</table>";
    
    echo "<h2>✅ Update Complete!</h2>";
    echo "<p>All necessary checker fields have been verified/added to the expenses table.</p>";
    echo "<p><strong>Next Steps:</strong></p>";
    echo "<ul>";
    echo "<li>✅ Checker Return Process - Already implemented in api/checker_return.php</li>";
    echo "<li>✅ Data Entry Edit Process - Already implemented in expenses/edit.php</li>";
    echo "<li>✅ Permission Functions - Already implemented in includes/functions.php</li>";
    echo "<li>✅ Activity Logging - Already implemented</li>";
    echo "</ul>";
    
} catch (Exception $e) {
    echo "<p style='color: red;'>❌ Error: " . htmlspecialchars($e->getMessage()) . "</p>";
}
?>

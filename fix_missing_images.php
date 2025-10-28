<?php
require_once 'config/database.php';

echo "<h2>Fix Missing Images Tool</h2>";

$database = new Database();
$db = $database->getConnection();

// Check for expenses with missing transfer slip images
$stmt = $db->prepare("
    SELECT id, exno, transfer_slip_image, created_at 
    FROM expenses 
    WHERE transfer_slip_image IS NOT NULL 
    AND transfer_slip_image != ''
    ORDER BY created_at DESC
    LIMIT 20
");
$stmt->execute();
$expenses = $stmt->fetchAll();

echo "<h3>Recent Expenses with Transfer Slip Images:</h3>";
echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
echo "<tr><th>ID</th><th>Expense No</th><th>Image Filename</th><th>File Exists</th><th>Created At</th><th>Action</th></tr>";

$missing_files = [];
$existing_files = [];

foreach ($expenses as $expense) {
    $file_path = 'uploads/transfer_slips/' . $expense['transfer_slip_image'];
    $file_exists = file_exists($file_path);
    
    echo "<tr>";
    echo "<td>" . $expense['id'] . "</td>";
    echo "<td>" . $expense['exno'] . "</td>";
    echo "<td>" . $expense['transfer_slip_image'] . "</td>";
    echo "<td style='color: " . ($file_exists ? 'green' : 'red') . "'>" . ($file_exists ? 'YES' : 'NO') . "</td>";
    echo "<td>" . $expense['created_at'] . "</td>";
    
    if (!$file_exists) {
        $missing_files[] = $expense;
        echo "<td><a href='?fix_id=" . $expense['id'] . "'>Try to Fix</a></td>";
    } else {
        $existing_files[] = $expense;
        echo "<td>OK</td>";
    }
    echo "</tr>";
}
echo "</table>";

// Handle fix request
if (isset($_GET['fix_id'])) {
    $fix_id = (int)$_GET['fix_id'];
    echo "<h3>Attempting to Fix Expense ID: $fix_id</h3>";
    
    // Get expense details
    $stmt = $db->prepare("SELECT * FROM expenses WHERE id = ?");
    $stmt->execute([$fix_id]);
    $expense = $stmt->fetch();
    
    if ($expense) {
        $created_time = strtotime($expense['created_at']);
        $date_range_start = $created_time - 3600; // 1 hour before
        $date_range_end = $created_time + 3600;   // 1 hour after
        
        echo "<p>Looking for files created around: " . date('Y-m-d H:i:s', $created_time) . "</p>";
        
        // Get all files in transfer_slips directory
        $files = glob('uploads/transfer_slips/transfer_*.{jpg,jpeg,png}', GLOB_BRACE);
        $candidate_files = [];
        
        foreach ($files as $file) {
            $file_time = filemtime($file);
            if ($file_time >= $date_range_start && $file_time <= $date_range_end) {
                $candidate_files[] = [
                    'path' => $file,
                    'filename' => basename($file),
                    'time' => $file_time,
                    'time_diff' => abs($file_time - $created_time)
                ];
            }
        }
        
        // Sort by time difference
        usort($candidate_files, function($a, $b) {
            return $a['time_diff'] - $b['time_diff'];
        });
        
        if ($candidate_files) {
            echo "<h4>Candidate Files (within 1 hour):</h4>";
            echo "<ul>";
            foreach ($candidate_files as $i => $file) {
                $time_diff_min = round($file['time_diff'] / 60);
                echo "<li>";
                echo "<a href='?fix_id=$fix_id&use_file=" . urlencode($file['filename']) . "'>";
                echo $file['filename'] . "</a>";
                echo " (time diff: {$time_diff_min} minutes)";
                echo " - <a href='api/view_file.php?file=" . urlencode($file['filename']) . "&type=transfer_slip' target='_blank'>Preview</a>";
                echo "</li>";
            }
            echo "</ul>";
        } else {
            echo "<p>No candidate files found within 1 hour of creation time.</p>";
        }
    }
}

// Handle file assignment
if (isset($_GET['fix_id']) && isset($_GET['use_file'])) {
    $fix_id = (int)$_GET['fix_id'];
    $new_filename = $_GET['use_file'];
    
    // Verify file exists
    if (file_exists('uploads/transfer_slips/' . $new_filename)) {
        $stmt = $db->prepare("UPDATE expenses SET transfer_slip_image = ? WHERE id = ?");
        if ($stmt->execute([$new_filename, $fix_id])) {
            echo "<div style='background: #d4edda; border: 1px solid #c3e6cb; padding: 10px; margin: 10px 0; border-radius: 5px;'>";
            echo "<strong>Success!</strong> Updated expense ID $fix_id to use file: $new_filename";
            echo "<br><a href='expenses/view.php?id=$fix_id'>View Updated Expense</a>";
            echo "</div>";
        } else {
            echo "<div style='background: #f8d7da; border: 1px solid #f5c6cb; padding: 10px; margin: 10px 0; border-radius: 5px;'>";
            echo "<strong>Error!</strong> Failed to update database.";
            echo "</div>";
        }
    } else {
        echo "<div style='background: #f8d7da; border: 1px solid #f5c6cb; padding: 10px; margin: 10px 0; border-radius: 5px;'>";
        echo "<strong>Error!</strong> File does not exist: $new_filename";
        echo "</div>";
    }
}

echo "<h3>Available Files in Transfer Slips Directory:</h3>";
$all_files = glob('uploads/transfer_slips/transfer_*.{jpg,jpeg,png}', GLOB_BRACE);
usort($all_files, function($a, $b) {
    return filemtime($b) - filemtime($a);
});

echo "<ul>";
foreach (array_slice($all_files, 0, 10) as $file) {
    $filename = basename($file);
    $file_time = filemtime($file);
    echo "<li>";
    echo "$filename (modified: " . date('Y-m-d H:i:s', $file_time) . ")";
    echo " - <a href='api/view_file.php?file=" . urlencode($filename) . "&type=transfer_slip' target='_blank'>Preview</a>";
    echo "</li>";
}
echo "</ul>";
?>

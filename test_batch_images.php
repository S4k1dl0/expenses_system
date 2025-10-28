<?php
/**
 * Test Batch Document Images
 * ทดสอบการแสดงรูป batch document ใน view.php
 * ลบไฟล์นี้หลังจากทดสอบเสร็จแล้ว
 */
session_start();
require_once 'config/database.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}

try {
    $database = new Database();
    $db = $database->getConnection();
    
    // Get batch documents
    $stmt = $db->prepare("
        SELECT bd.*, bo.operation_type, bo.created_at as batch_created
        FROM batch_documents bd
        JOIN batch_operations bo ON bd.batch_id = bo.batch_id
        WHERE bd.file_path IS NOT NULL
        ORDER BY bo.created_at DESC
        LIMIT 20
    ");
    $stmt->execute();
    $batch_docs = $stmt->fetchAll();
    
    // Get expenses with verification/review slips
    $stmt = $db->prepare("
        SELECT id, exno, verification_slip_image, reviewer_slip_image
        FROM expenses 
        WHERE verification_slip_image IS NOT NULL OR reviewer_slip_image IS NOT NULL
        ORDER BY created_at DESC
        LIMIT 10
    ");
    $stmt->execute();
    $expenses = $stmt->fetchAll();
    
} catch (Exception $e) {
    $error = $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Test Batch Images - Expenses System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .test-image { max-width: 150px; max-height: 100px; margin: 5px; }
        .status-ok { color: #28a745; }
        .status-error { color: #dc3545; }
        .status-warning { color: #ffc107; }
    </style>
</head>
<body class="bg-light">
    <div class="container mt-4">
        <div class="row justify-content-center">
            <div class="col-md-12">
                <div class="card shadow">
                    <div class="card-header bg-warning text-dark">
                        <h3><i class="fas fa-images me-2"></i>Test Batch Document Images</h3>
                        <p class="mb-0">ทดสอบการแสดงรูป Verification และ Review Slips</p>
                    </div>
                    <div class="card-body">
                        
                        <?php if (isset($error)): ?>
                            <div class="alert alert-danger">
                                <i class="fas fa-exclamation-triangle me-2"></i>
                                Error: <?php echo htmlspecialchars($error); ?>
                            </div>
                        <?php endif; ?>

                        <h4><i class="fas fa-folder me-2"></i>1. Batch Directory Check</h4>
                        <?php
                        $batch_dirs = [
                            'uploads/batch_documents/',
                            'uploads/batch_documents/verification/',
                            'uploads/batch_documents/review/',
                            'uploads/verification_slips/',
                            'uploads/review_slips/'
                        ];
                        
                        foreach ($batch_dirs as $dir) {
                            echo "<div class='mb-2'>";
                            if (is_dir($dir)) {
                                if (is_writable($dir)) {
                                    echo "<span class='status-ok'><i class='fas fa-check'></i></span> {$dir} - OK";
                                    
                                    // Count files
                                    $files = glob($dir . '*');
                                    echo " (" . count($files) . " files)";
                                    
                                    // Show some file examples
                                    if (count($files) > 0) {
                                        echo "<br><small class='text-muted ms-4'>Examples: ";
                                        $examples = array_slice($files, 0, 3);
                                        foreach ($examples as $file) {
                                            echo basename($file) . " ";
                                        }
                                        if (count($files) > 3) echo "...";
                                        echo "</small>";
                                    }
                                } else {
                                    echo "<span class='status-error'><i class='fas fa-times'></i></span> {$dir} - Not writable";
                                }
                            } else {
                                echo "<span class='status-error'><i class='fas fa-times'></i></span> {$dir} - Missing";
                            }
                            echo "</div>";
                        }
                        ?>

                        <hr>
                        <h4><i class="fas fa-layer-group me-2"></i>2. Batch Documents Test</h4>
                        
                        <?php if (empty($batch_docs)): ?>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle me-2"></i>
                                ไม่พบข้อมูล batch documents
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-striped table-sm">
                                    <thead>
                                        <tr>
                                            <th>Batch ID</th>
                                            <th>Type</th>
                                            <th>File Path</th>
                                            <th>File Status</th>
                                            <th>API Test</th>
                                            <th>Direct Test</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($batch_docs as $doc): ?>
                                            <tr>
                                                <td><code><?php echo htmlspecialchars($doc['batch_id']); ?></code></td>
                                                <td><?php echo htmlspecialchars($doc['operation_type']); ?></td>
                                                <td>
                                                    <small><code><?php echo htmlspecialchars($doc['file_path']); ?></code></small>
                                                </td>
                                                <td>
                                                    <?php
                                                    $possible_paths = [
                                                        $doc['file_path'],
                                                        'uploads/' . $doc['file_path'],
                                                        'uploads/batch_documents/' . basename($doc['file_path']),
                                                        'uploads/batch_documents/verification/' . basename($doc['file_path']),
                                                        'uploads/batch_documents/review/' . basename($doc['file_path'])
                                                    ];
                                                    
                                                    $found_path = null;
                                                    foreach ($possible_paths as $path) {
                                                        if (file_exists($path)) {
                                                            $found_path = $path;
                                                            break;
                                                        }
                                                    }
                                                    
                                                    if ($found_path) {
                                                        echo "<span class='status-ok'><i class='fas fa-check'></i> Found</span>";
                                                        echo "<br><small>Path: " . htmlspecialchars($found_path) . "</small>";
                                                        echo "<br><small>" . number_format(filesize($found_path) / 1024, 1) . " KB</small>";
                                                    } else {
                                                        echo "<span class='status-error'><i class='fas fa-times'></i> Missing</span>";
                                                    }
                                                    ?>
                                                </td>
                                                <td>
                                                    <a href="api/view_file.php?file=<?php echo urlencode(basename($doc['file_path'])); ?>&type=batch_document" 
                                                       target="_blank" class="btn btn-sm btn-outline-primary">
                                                        <i class="fas fa-external-link-alt"></i> API
                                                    </a>
                                                </td>
                                                <td>
                                                    <?php if ($found_path): ?>
                                                        <a href="<?php echo htmlspecialchars($found_path); ?>" 
                                                           target="_blank" class="btn btn-sm btn-outline-secondary">
                                                            <i class="fas fa-file"></i> Direct
                                                        </a>
                                                    <?php else: ?>
                                                        <span class="text-muted">N/A</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>

                        <hr>
                        <h4><i class="fas fa-receipt me-2"></i>3. Individual Expense Slips Test</h4>
                        
                        <?php if (empty($expenses)): ?>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle me-2"></i>
                                ไม่พบข้อมูล verification/review slips
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-striped table-sm">
                                    <thead>
                                        <tr>
                                            <th>Expense No</th>
                                            <th>Verification Slip</th>
                                            <th>Review Slip</th>
                                            <th>View Page</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($expenses as $expense): ?>
                                            <tr>
                                                <td>
                                                    <strong><?php echo htmlspecialchars($expense['exno']); ?></strong>
                                                </td>
                                                <td>
                                                    <?php if ($expense['verification_slip_image']): ?>
                                                        <?php
                                                        $v_file = $expense['verification_slip_image'];
                                                        $v_paths = [
                                                            'uploads/verification_slips/' . $v_file,
                                                            'uploads/batch_documents/verification/' . $v_file,
                                                            'uploads/batch_documents/' . $v_file
                                                        ];
                                                        $v_found = false;
                                                        foreach ($v_paths as $path) {
                                                            if (file_exists($path)) {
                                                                $v_found = true;
                                                                break;
                                                            }
                                                        }
                                                        ?>
                                                        <small><code><?php echo htmlspecialchars($v_file); ?></code></small><br>
                                                        <?php if ($v_found): ?>
                                                            <span class='status-ok'><i class='fas fa-check'></i> Found</span>
                                                            <a href="api/view_file.php?file=<?php echo urlencode($v_file); ?>&type=verification_slip" 
                                                               target="_blank" class="btn btn-xs btn-outline-primary ms-1">
                                                                <i class="fas fa-eye"></i>
                                                            </a>
                                                        <?php else: ?>
                                                            <span class='status-error'><i class='fas fa-times'></i> Missing</span>
                                                        <?php endif; ?>
                                                    <?php else: ?>
                                                        <span class="text-muted">None</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php if ($expense['reviewer_slip_image']): ?>
                                                        <?php
                                                        $r_file = $expense['reviewer_slip_image'];
                                                        $r_paths = [
                                                            'uploads/review_slips/' . $r_file,
                                                            'uploads/batch_documents/review/' . $r_file,
                                                            'uploads/batch_documents/' . $r_file
                                                        ];
                                                        $r_found = false;
                                                        foreach ($r_paths as $path) {
                                                            if (file_exists($path)) {
                                                                $r_found = true;
                                                                break;
                                                            }
                                                        }
                                                        ?>
                                                        <small><code><?php echo htmlspecialchars($r_file); ?></code></small><br>
                                                        <?php if ($r_found): ?>
                                                            <span class='status-ok'><i class='fas fa-check'></i> Found</span>
                                                            <a href="api/view_file.php?file=<?php echo urlencode($r_file); ?>&type=reviewer_slip" 
                                                               target="_blank" class="btn btn-xs btn-outline-primary ms-1">
                                                                <i class="fas fa-eye"></i>
                                                            </a>
                                                        <?php else: ?>
                                                            <span class='status-error'><i class='fas fa-times'></i> Missing</span>
                                                        <?php endif; ?>
                                                    <?php else: ?>
                                                        <span class="text-muted">None</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <a href="expenses/view.php?id=<?php echo $expense['id']; ?>" 
                                                       target="_blank" class="btn btn-sm btn-outline-success">
                                                        <i class="fas fa-eye me-1"></i>View
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>

                        <div class="alert alert-warning mt-3">
                            <h6><i class="fas fa-shield-alt me-2"></i>Security Notice</h6>
                            <p><strong>ลบไฟล์นี้ (test_batch_images.php) หลังจากทดสอบเสร็จแล้ว!</strong></p>
                        </div>

                        <div class="text-center mt-4">
                            <a href="expenses/" class="btn btn-primary me-3">
                                <i class="fas fa-list me-2"></i>Expenses List
                            </a>
                            <a href="test_image_display.php" class="btn btn-secondary me-3">
                                <i class="fas fa-image me-2"></i>Receipt Test
                            </a>
                            <button onclick="window.location.reload()" class="btn btn-outline-secondary">
                                <i class="fas fa-sync me-2"></i>Refresh
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>

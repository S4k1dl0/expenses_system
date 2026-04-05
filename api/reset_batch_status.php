<?php
/**
 * Reset Batch Status API
 * สำหรับ Admin ในการเปลี่ยนสถานะรายการจาก pending กลับเป็น checked
 * เพื่อให้สามารถทำ batch ใหม่ได้
 */

session_start();
require_once '../config/database.php';
require_once '../includes/functions.php';

header('Content-Type: application/json');

try {
    // ตรวจสอบการ login และสิทธิ์ admin
    if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'administrator') {
        http_response_code(403);
        echo json_encode(['error' => 'Access denied. Administrator role required.']);
        exit();
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        exit();
    }

    $database = new Database();
    $db = $database->getConnection();
    
    $user_id = $_SESSION['user_id'];
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'reset_single_expense':
            $expense_id = $_POST['expense_id'] ?? '';
            
            if (empty($expense_id)) {
                throw new Exception('Expense ID is required');
            }
            
            // ตรวจสอบสถานะปัจจุบันและดึงข้อมูล batch ที่เกี่ยวข้อง
            $stmt = $db->prepare("
                SELECT e.id, e.exno, e.status, e.batch_verification_id, e.batch_review_id,
                       bo_ver.batch_id as ver_batch_id, bo_ver.operation_type as ver_operation,
                       bo_ver.status as ver_batch_status, bo_ver.created_at as ver_batch_created,
                       bo_rev.batch_id as rev_batch_id, bo_rev.operation_type as rev_operation,
                       bo_rev.status as rev_batch_status, bo_rev.created_at as rev_batch_created,
                       bi_ver.processed_at as ver_item_processed,
                       bi_rev.processed_at as rev_item_processed
                FROM expenses e
                LEFT JOIN batch_operations bo_ver ON e.batch_verification_id = bo_ver.batch_id
                LEFT JOIN batch_operations bo_rev ON e.batch_review_id = bo_rev.batch_id
                LEFT JOIN batch_items bi_ver ON (e.id = bi_ver.expense_id AND bi_ver.batch_id = e.batch_verification_id)
                LEFT JOIN batch_items bi_rev ON (e.id = bi_rev.expense_id AND bi_rev.batch_id = e.batch_review_id)
                WHERE e.id = ?
            ");
            $stmt->execute([$expense_id]);
            $expense = $stmt->fetch();

            if (!$expense) {
                throw new Exception('Expense not found');
            }

            if ($expense['status'] !== 'pending') {
                throw new Exception("Cannot reset expense with status '{$expense['status']}'. Only 'pending' expenses can be reset to 'checked'.");
            }

            // สำหรับรายการที่ยังไม่ได้ batch - เปลี่ยนจาก pending เป็น checked
            $is_no_batch = empty($expense['batch_verification_id']) && empty($expense['batch_review_id']);

            if ($is_no_batch) {
                // รายการที่ยังไม่ได้ batch - เปลี่ยนสถานะเป็น checked
                $action_description = "Admin reset: Changed status from 'pending' to 'checked' for expense not in any batch";
            } else {
                // รายการที่อยู่ใน batch - reset จาก batch
                $action_description = "Admin reset: Removed from batch and changed status from 'pending' to 'checked'";
            }

            // เปลี่ยนสถานะเป็น checked และลบ batch reference และ clear verification/review fields
            $stmt = $db->prepare("
                UPDATE expenses
                SET status = 'checked',
                    batch_verification_id = NULL,
                    batch_review_id = NULL,
                    verification_by = NULL,
                    verification_date = NULL,
                    verification_amount = NULL,
                    reviewer_by = NULL,
                    reviewer_date = NULL,
                    reviewer_amount = NULL,
                    updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$expense_id]);

            // Update batch tracking if expense was in a batch
            if (!$is_no_batch) {
                // Update batch_operations reset tracking
                if ($expense['batch_verification_id']) {
                    $stmt = $db->prepare("
                        UPDATE batch_operations
                        SET is_reset = TRUE,
                            reset_count = reset_count + 1,
                            last_reset_at = NOW(),
                            last_reset_by = ?
                        WHERE batch_id = ?
                    ");
                    $stmt->execute([$user_id, $expense['batch_verification_id']]);

                    // Update batch_items reset tracking
                    $stmt = $db->prepare("
                        UPDATE batch_items
                        SET is_reset = TRUE,
                            reset_at = NOW(),
                            reset_by = ?
                        WHERE batch_id = ? AND expense_id = ?
                    ");
                    $stmt->execute([$user_id, $expense['batch_verification_id'], $expense_id]);
                }

                if ($expense['batch_review_id']) {
                    $stmt = $db->prepare("
                        UPDATE batch_operations
                        SET is_reset = TRUE,
                            reset_count = reset_count + 1,
                            last_reset_at = NOW(),
                            last_reset_by = ?
                        WHERE batch_id = ?
                    ");
                    $stmt->execute([$user_id, $expense['batch_review_id']]);

                    // Update batch_items reset tracking
                    $stmt = $db->prepare("
                        UPDATE batch_items
                        SET is_reset = TRUE,
                            reset_at = NOW(),
                            reset_by = ?
                        WHERE batch_id = ? AND expense_id = ?
                    ");
                    $stmt->execute([$user_id, $expense['batch_review_id'], $expense_id]);
                }
            }

            // สร้าง detailed log message
            $batch_info = [];

            if ($is_no_batch) {
                $log_details = "Admin reset expense {$expense['exno']} from pending to checked (was not in any batch). Expense is now available for batching.";
            } else {
                $log_details = "Admin reset expense {$expense['exno']} from pending to checked. ";

                if ($expense['batch_verification_id']) {
                    $log_details .= "Removed from verification batch: {$expense['batch_verification_id']} (status: {$expense['ver_batch_status']}). ";
                    $batch_info['verification_batch'] = [
                        'batch_id' => $expense['batch_verification_id'],
                        'status' => $expense['ver_batch_status'],
                        'created_at' => $expense['ver_batch_created']
                    ];
                }

                if ($expense['batch_review_id']) {
                    $log_details .= "Removed from review batch: {$expense['batch_review_id']} (status: {$expense['rev_batch_status']}). ";
                    $batch_info['review_batch'] = [
                        'batch_id' => $expense['batch_review_id'],
                        'status' => $expense['rev_batch_status'],
                        'created_at' => $expense['rev_batch_created']
                    ];
                }

                $log_details .= "Expense is now available for re-batching.";
            }

            // Log main activity
            logActivity(
                $db,
                $user_id,
                'admin_reset_batch_status',
                'expenses',
                $expense_id,
                $log_details,
                $_SERVER['REMOTE_ADDR'],
                $_SERVER['HTTP_USER_AGENT']
            );

            // Log batch-specific activities
            if ($expense['batch_verification_id']) {
                logActivity(
                    $db,
                    $user_id,
                    'admin_remove_from_batch',
                    'batch_operations',
                    $expense['batch_verification_id'],
                    "Admin removed expense {$expense['exno']} from verification batch {$expense['batch_verification_id']}",
                    $_SERVER['REMOTE_ADDR'],
                    $_SERVER['HTTP_USER_AGENT']
                );
            }

            if ($expense['batch_review_id']) {
                logActivity(
                    $db,
                    $user_id,
                    'admin_remove_from_batch',
                    'batch_operations',
                    $expense['batch_review_id'],
                    "Admin removed expense {$expense['exno']} from review batch {$expense['batch_review_id']}",
                    $_SERVER['REMOTE_ADDR'],
                    $_SERVER['HTTP_USER_AGENT']
                );
            }

            echo json_encode([
                'success' => true,
                'message' => "Expense {$expense['exno']} status reset to 'checked' successfully",
                'expense_id' => $expense_id,
                'expense_no' => $expense['exno'],
                'previous_status' => 'pending',
                'new_status' => 'checked',
                'removed_from_batches' => $batch_info,
                'timestamp' => date('Y-m-d H:i:s')
            ]);
            break;

        case 'reset_multiple_expenses':
            $expense_ids = $_POST['expense_ids'] ?? [];

            if (empty($expense_ids) || !is_array($expense_ids)) {
                throw new Exception('Expense IDs array is required');
            }

            $db->beginTransaction();

            try {
                $reset_count = 0;
                $batch_updates = [];
                $affected_batches = [];
                $total_amount = 0;
                $non_batch_count = 0; // Count expenses not in any batch

                // Process each expense
                foreach ($expense_ids as $expense_id) {
                    // Get expense details
                    $stmt = $db->prepare("
                        SELECT id, exno, status, transfer_amount, batch_verification_id, batch_review_id
                        FROM expenses
                        WHERE id = ? AND status = 'pending'
                    ");
                    $stmt->execute([$expense_id]);
                    $expense = $stmt->fetch();

                    if (!$expense) {
                        continue; // Skip if not found or not pending
                    }

                    // Track affected batches
                    $has_batch = false;
                    if ($expense['batch_verification_id']) {
                        $affected_batches[$expense['batch_verification_id']] = 'verification';
                        $has_batch = true;
                    }
                    if ($expense['batch_review_id']) {
                        $affected_batches[$expense['batch_review_id']] = 'review';
                        $has_batch = true;
                    }

                    // Count non-batch expenses
                    if (!$has_batch) {
                        $non_batch_count++;
                    }

                    // Reset the expense
                    $stmt = $db->prepare("
                        UPDATE expenses
                        SET status = 'checked',
                            batch_verification_id = NULL,
                            batch_review_id = NULL,
                            verification_by = NULL,
                            verification_date = NULL,
                            verification_amount = NULL,
                            reviewer_by = NULL,
                            reviewer_date = NULL,
                            reviewer_amount = NULL,
                            updated_at = NOW()
                        WHERE id = ?
                    ");
                    $stmt->execute([$expense_id]);

                    if ($stmt->rowCount() > 0) {
                        $reset_count++;
                        $total_amount += $expense['transfer_amount'];

                        // Log individual expense reset
                        logActivity(
                            $db,
                            $user_id,
                            'admin_reset',
                            'expenses',
                            $expense_id,
                            "Admin reset expense {$expense['exno']} from pending to checked (bulk operation)",
                            $_SERVER['REMOTE_ADDR'],
                            $_SERVER['HTTP_USER_AGENT']
                        );
                    }
                }

                // Update batch tracking for affected batches
                foreach ($affected_batches as $batch_id => $batch_type) {
                    // Count reset items in this batch
                    $batch_field = ($batch_type === 'verification') ? 'batch_verification_id' : 'batch_review_id';

                    // Count total items that were reset from this batch (including legacy expenses)
                    $stmt = $db->prepare("
                        SELECT COUNT(*) as reset_items_count
                        FROM expenses e
                        WHERE e.status = 'checked'
                        AND e.{$batch_field} IS NULL
                        AND (
                            -- Count from batch_items (new system)
                            e.id IN (
                                SELECT bi.expense_id
                                FROM batch_items bi
                                WHERE bi.batch_id = ?
                            )
                            OR
                            -- Count from legacy system (expenses only)
                            (e.{$batch_field} = ? AND e.id NOT IN (
                                SELECT bi2.expense_id
                                FROM batch_items bi2
                                WHERE bi2.batch_id = ?
                            ))
                        )
                    ");
                    $stmt->execute([$batch_id, $batch_id, $batch_id]);
                    $batch_reset_count = $stmt->fetchColumn();

                    // Get batch info
                    $stmt = $db->prepare("
                        SELECT item_count, is_reset, reset_count
                        FROM batch_operations
                        WHERE batch_id = ?
                    ");
                    $stmt->execute([$batch_id]);
                    $batch_info = $stmt->fetch();

                    if ($batch_info && $batch_reset_count > 0) {
                        // Update batch_operations reset tracking
                        $stmt = $db->prepare("
                            UPDATE batch_operations
                            SET is_reset = TRUE,
                                reset_count = ?,
                                last_reset_at = NOW(),
                                last_reset_by = ?
                            WHERE batch_id = ?
                        ");
                        $stmt->execute([$batch_reset_count, $user_id, $batch_id]);

                        // Update batch_items reset tracking for reset items (existing batch_items)
                        // Mark all batch_items in this batch where the expense is now 'checked' as reset
                        $stmt = $db->prepare("
                            UPDATE batch_items bi
                            INNER JOIN expenses e ON bi.expense_id = e.id
                            SET bi.is_reset = TRUE,
                                bi.reset_at = NOW(),
                                bi.reset_by = ?
                            WHERE bi.batch_id = ?
                            AND e.status = 'checked'
                            AND (e.{$batch_field} IS NULL OR e.{$batch_field} != ?)
                        ");
                        $stmt->execute([$user_id, $batch_id, $batch_id]);

                        // Create batch_items records for legacy expenses that were reset
                        $stmt = $db->prepare("
                            INSERT INTO batch_items (batch_id, expense_id, status, processed_at, is_reset, reset_at, reset_by)
                            SELECT ?, e.id, 'completed', NOW(), TRUE, NOW(), ?
                            FROM expenses e
                            WHERE e.status = 'checked'
                            AND e.{$batch_field} IS NULL
                            AND e.id NOT IN (
                                SELECT bi2.expense_id
                                FROM batch_items bi2
                                WHERE bi2.batch_id = ?
                            )
                            AND EXISTS (
                                SELECT 1 FROM batch_operations bo
                                WHERE bo.batch_id = ?
                                AND bo.operation_type = ?
                            )
                        ");
                        $stmt->execute([$batch_id, $user_id, $batch_id, $batch_id, $batch_type]);

                        $batch_updates[] = [
                            'batch_id' => $batch_id,
                            'batch_type' => $batch_type,
                            'reset_count' => $batch_reset_count,
                            'total_items' => $batch_info['item_count']
                        ];

                        // Log batch-level activity
                        logActivity(
                            $db,
                            $user_id,
                            'admin_reset',
                            'batch_operations',
                            $batch_id,
                            "Admin bulk reset updated batch {$batch_id} tracking - {$batch_reset_count} items reset",
                            $_SERVER['REMOTE_ADDR'],
                            $_SERVER['HTTP_USER_AGENT']
                        );
                    }
                }

                $db->commit();

                // Calculate total batch items reset
                $total_batch_items_reset = array_sum(array_column($batch_updates, 'reset_count'));

                echo json_encode([
                    'success' => true,
                    'message' => "Successfully reset {$reset_count} expenses to 'checked' status",
                    'reset_count' => $reset_count,
                    'total_amount' => $total_amount,
                    'batch_updates' => $batch_updates,
                    'affected_batches_count' => count($affected_batches),
                    'batch_items_reset' => $total_batch_items_reset,
                    'non_batch_items_reset' => $non_batch_count,
                    'breakdown' => [
                        'total_reset' => $reset_count,
                        'in_batches' => $total_batch_items_reset,
                        'not_in_batches' => $non_batch_count,
                        'affected_batches' => count($affected_batches)
                    ],
                    'timestamp' => date('Y-m-d H:i:s')
                ]);

            } catch (Exception $e) {
                $db->rollback();
                throw $e;
            }
            break;

        case 'reset_batch_expenses':
            $batch_id = $_POST['batch_id'] ?? '';
            
            if (empty($batch_id)) {
                throw new Exception('Batch ID is required');
            }
            
            // ตรวจสอบ batch
            $stmt = $db->prepare("
                SELECT batch_id, operation_type, status, item_count
                FROM batch_operations 
                WHERE batch_id = ?
            ");
            $stmt->execute([$batch_id]);
            $batch = $stmt->fetch();
            
            if (!$batch) {
                throw new Exception('Batch not found');
            }
            
            // ดึงรายการ expenses ใน batch ที่มีสถานะ pending พร้อมข้อมูลเพิ่มเติม
            $stmt = $db->prepare("
                SELECT e.id, e.exno, e.status, e.batch_verification_id, e.batch_review_id,
                       e.transfer_amount, bi.processed_at as batch_item_processed,
                       i.name as item_name, c.name as customer_name
                FROM batch_items bi
                INNER JOIN expenses e ON bi.expense_id = e.id
                LEFT JOIN items i ON e.item_id = i.id
                LEFT JOIN customers c ON e.customer_id = c.id
                WHERE bi.batch_id = ? AND e.status = 'pending'
                ORDER BY e.exno
            ");
            $stmt->execute([$batch_id]);
            $expenses = $stmt->fetchAll();
            
            if (empty($expenses)) {
                throw new Exception('No pending expenses found in this batch');
            }
            
            $db->beginTransaction();
            
            try {
                $reset_count = 0;
                $batch_field = $batch['operation_type'] === 'verification' ? 'batch_verification_id' : 'batch_review_id';
                
                $expense_list = [];
                $total_amount = 0;

                foreach ($expenses as $expense) {
                    // เปลี่ยนสถานะเป็น checked และลบ batch reference และ clear verification/review fields
                    $stmt = $db->prepare("
                        UPDATE expenses
                        SET status = 'checked',
                            {$batch_field} = NULL,
                            verification_by = NULL,
                            verification_date = NULL,
                            verification_amount = NULL,
                            reviewer_by = NULL,
                            reviewer_date = NULL,
                            reviewer_amount = NULL,
                            updated_at = NOW()
                        WHERE id = ?
                    ");
                    $stmt->execute([$expense['id']]);

                    // เก็บข้อมูลสำหรับ log
                    $expense_list[] = [
                        'id' => $expense['id'],
                        'exno' => $expense['exno'],
                        'amount' => $expense['transfer_amount'],
                        'item' => $expense['item_name'],
                        'customer' => $expense['customer_name']
                    ];
                    $total_amount += $expense['transfer_amount'];

                    // Log activity สำหรับแต่ละ expense
                    logActivity(
                        $db,
                        $user_id,
                        'admin_reset_batch_status',
                        'expenses',
                        $expense['id'],
                        "Admin reset expense {$expense['exno']} from batch {$batch_id} ({$batch['operation_type']}) - pending → checked. Amount: ฿" . number_format($expense['transfer_amount'], 2),
                        $_SERVER['REMOTE_ADDR'],
                        $_SERVER['HTTP_USER_AGENT']
                    );

                    $reset_count++;
                }

                // Update batch_operations reset tracking
                $stmt = $db->prepare("
                    UPDATE batch_operations
                    SET is_reset = TRUE,
                        reset_count = reset_count + ?,
                        last_reset_at = NOW(),
                        last_reset_by = ?
                    WHERE batch_id = ?
                ");
                $stmt->execute([$reset_count, $user_id, $batch_id]);

                // Update batch_items reset tracking for reset items
                $stmt = $db->prepare("
                    UPDATE batch_items bi
                    INNER JOIN expenses e ON bi.expense_id = e.id
                    SET bi.is_reset = TRUE,
                        bi.reset_at = NOW(),
                        bi.reset_by = ?
                    WHERE bi.batch_id = ?
                    AND e.{$batch_field} IS NULL
                ");
                $stmt->execute([$user_id, $batch_id]);

                // Log batch-level activity with new action_type
                $batch_log_message = "Admin reset entire batch {$batch_id} ({$batch['operation_type']}) - {$reset_count} expenses reset from pending to checked. Total amount: ฿" . number_format($total_amount, 2);
                logActivity(
                    $db,
                    $user_id,
                    'admin_reset',
                    'batch_operations',
                    $batch_id,
                    $batch_log_message,
                    $_SERVER['REMOTE_ADDR'],
                    $_SERVER['HTTP_USER_AGENT']
                );

                $db->commit();

                echo json_encode([
                    'success' => true,
                    'message' => "Successfully reset {$reset_count} expenses from batch {$batch_id} to 'checked' status",
                    'batch_id' => $batch_id,
                    'batch_type' => $batch['operation_type'],
                    'reset_count' => $reset_count,
                    'total_amount' => $total_amount,
                    'expenses' => $expense_list,
                    'timestamp' => date('Y-m-d H:i:s')
                ]);
                
            } catch (Exception $e) {
                $db->rollback();
                throw $e;
            }
            break;
            
        case 'reset_batch_expenses':
            // Reset all pending expenses in a specific batch
            $batch_id = $_POST['batch_id'] ?? '';

            if (empty($batch_id)) {
                throw new Exception('Batch ID is required');
            }

            // ดึงรายการ pending expenses ในแต่ละ batch
            $stmt = $db->prepare("
                SELECT e.id, e.exno, e.status, e.batch_verification_id, e.batch_review_id
                FROM expenses e
                WHERE e.status = 'pending'
                AND (
                    e.batch_verification_id = ? OR
                    e.batch_review_id = ?
                )
            ");
            $stmt->execute([$batch_id, $batch_id]);
            $expenses = $stmt->fetchAll();

            if (empty($expenses)) {
                throw new Exception("No pending expenses found in batch {$batch_id}");
            }

            $reset_count = 0;
            $errors = [];

            foreach ($expenses as $expense) {
                try {
                    // Reset แต่ละรายการ
                    $reset_stmt = $db->prepare("
                        UPDATE expenses
                        SET status = 'checked',
                            batch_verification_id = NULL,
                            batch_review_id = NULL,
                            verification_by = NULL,
                            verification_date = NULL,
                            verification_amount = NULL,
                            reviewer_by = NULL,
                            reviewer_date = NULL,
                            reviewer_amount = NULL,
                            updated_at = NOW()
                        WHERE id = ?
                    ");
                    $reset_stmt->execute([$expense['id']]);

                    // บันทึก activity log
                    $log_stmt = $db->prepare("
                        INSERT INTO activity_logs (user_id, action_type, table_name, record_id, batch_id, description, created_at)
                        VALUES (?, 'reset', 'expenses', ?, ?, ?, NOW())
                    ");

                    $description = "Admin batch reset: Expense {$expense['exno']} reset from batch {$batch_id} (pending → checked)";
                    $log_stmt->execute([$user_id, $expense['id'], $batch_id, $description]);

                    $reset_count++;

                } catch (Exception $e) {
                    $errors[] = "Failed to reset expense {$expense['exno']}: " . $e->getMessage();
                }
            }

            if ($reset_count > 0) {
                // บันทึก batch-level activity log
                $batch_log_stmt = $db->prepare("
                    INSERT INTO activity_logs (user_id, action_type, table_name, record_id, batch_id, description, created_at)
                    VALUES (?, 'batch_reset', 'batch_operations', NULL, ?, ?, NOW())
                ");

                $batch_description = "Admin reset entire batch {$batch_id}: {$reset_count} expenses reset from pending to checked";
                $batch_log_stmt->execute([$user_id, $batch_id, $batch_description]);
            }

            echo json_encode([
                'success' => true,
                'message' => "Successfully reset {$reset_count} expenses from batch {$batch_id}",
                'reset_count' => $reset_count,
                'errors' => $errors
            ]);
            break;

        default:
            throw new Exception('Invalid action');
    }
    
} catch (Exception $e) {
    error_log('Reset batch status error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>

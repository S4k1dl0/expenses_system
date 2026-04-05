<?php
/**
 * API: Check for duplicate receipt_number and transfer_no against exno
 * 
 * This API checks if any receipt_number or transfer_no in the filtered expenses
 * matches an exno of another expense record.
 * 
 * Returns:
 * - hasDuplicates: boolean - true if duplicates found
 * - duplicates: array - list of duplicate records with details
 */

session_start();
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/report_access_control.php';

header('Content-Type: application/json');

try {
    // Check access
    enforceReportAccess();

    $database = new Database();
    $db = $database->getConnection();

    $user_id = $_SESSION['user_id'];
    $user_role = $_SESSION['role'];

    // Get filter parameters (same as reports/index.php)
    $search = $_GET['search'] ?? '';
    $date_from = $_GET['date_from'] ?? date('Y-m-01');
    $date_to = $_GET['date_to'] ?? date('Y-m-d');
    $status_filter = $_GET['status'] ?? '';
    $user_filter = $_GET['user'] ?? '';

    // Build query based on user role and filters
    $where_conditions = [];
    $params = [];

    // Role-based access
    if ($user_role === 'data_entry') {
        $where_conditions[] = 'e.created_by = ?';
        $params[] = $user_id;
    }

    // Search filter
    if (!empty($search)) {
        $where_conditions[] = '(e.exno LIKE ? OR e.bookingno LIKE ?)';
        $search_param = '%' . $search . '%';
        $params = array_merge($params, [$search_param, $search_param]);
    }

    // Date filters
    if (!empty($date_from)) {
        $where_conditions[] = 'e.job_open_date >= ?';
        $params[] = $date_from;
    }

    if (!empty($date_to)) {
        $where_conditions[] = 'e.job_open_date <= ?';
        $params[] = $date_to;
    }

    // Status filter
    if (!empty($status_filter)) {
        $where_conditions[] = 'e.status = ?';
        $params[] = $status_filter;
    }

    // User filter
    if (!empty($user_filter) && $user_role !== 'data_entry') {
        $where_conditions[] = 'e.created_by = ?';
        $params[] = $user_filter;
    }

    $where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

    // Get all exno values from the system with status (for duplicate checking)
    $all_exno_stmt = $db->query("SELECT id, exno, status FROM expenses");
    $all_expenses_data = $all_exno_stmt->fetchAll();

    $exno_to_id = [];      // exno => id
    $exno_to_status = [];  // exno => status
    foreach ($all_expenses_data as $row) {
        $exno_to_id[$row['exno']] = $row['id'];
        $exno_to_status[$row['exno']] = $row['status'];
    }

    // Get expenses matching the filter (include status)
    $stmt = $db->prepare("
        SELECT e.id, e.exno, e.transfer_no, e.status
        FROM expenses e
        $where_clause
    ");
    $stmt->execute($params);
    $expenses = $stmt->fetchAll();

    $duplicates = [];
    $blocking_duplicates = []; // Only duplicates that BLOCK download

    foreach ($expenses as $expense) {
        $expense_id = $expense['id'];
        $exno = $expense['exno'];
        $transfer_no = $expense['transfer_no'];
        $source_status = $expense['status'];

        // Check 1: transfer_no matches another exno
        if (!empty($transfer_no) && isset($exno_to_id[$transfer_no])) {
            $matched_id = $exno_to_id[$transfer_no];
            $matched_status = $exno_to_status[$transfer_no] ?? '';

            if ($matched_id != $expense_id) {
                $dup_record = [
                    'source_exno' => $exno,
                    'source_status' => $source_status,
                    'duplicate_type' => 'transfer_no',
                    'duplicate_value' => $transfer_no,
                    'matched_exno' => $transfer_no,
                    'matched_status' => $matched_status,
                    'message' => "Expense No. {$exno}: transfer_no '{$transfer_no}' ตรงกับ Expense No. อื่น"
                ];

                $duplicates[] = $dup_record;

                // Only block if NEITHER source NOR matched is "rejected"
                if ($source_status !== 'rejected' && $matched_status !== 'rejected') {
                    $blocking_duplicates[] = $dup_record;
                }
            }
        }

        // Check 2: receipt_numbers match another exno
        $receipt_stmt = $db->prepare("SELECT receipt_number FROM receipt_numbers WHERE expense_id = ?");
        $receipt_stmt->execute([$expense_id]);
        $receipts = $receipt_stmt->fetchAll(PDO::FETCH_COLUMN);

        foreach ($receipts as $receipt_number) {
            if (!empty($receipt_number) && isset($exno_to_id[$receipt_number])) {
                $matched_id = $exno_to_id[$receipt_number];
                $matched_status = $exno_to_status[$receipt_number] ?? '';

                if ($matched_id != $expense_id) {
                    $dup_record = [
                        'source_exno' => $exno,
                        'source_status' => $source_status,
                        'duplicate_type' => 'receipt_number',
                        'duplicate_value' => $receipt_number,
                        'matched_exno' => $receipt_number,
                        'matched_status' => $matched_status,
                        'message' => "Expense No. {$exno}: receipt_number '{$receipt_number}' ตรงกับ Expense No. อื่น"
                    ];

                    $duplicates[] = $dup_record;

                    // Only block if NEITHER source NOR matched is "rejected"
                    if ($source_status !== 'rejected' && $matched_status !== 'rejected') {
                        $blocking_duplicates[] = $dup_record;
                    }
                }
            }
        }
    }

    echo json_encode([
        'success' => true,
        'hasDuplicates' => count($duplicates) > 0,
        'hasBlockingDuplicates' => count($blocking_duplicates) > 0,
        'duplicateCount' => count($duplicates),
        'blockingDuplicateCount' => count($blocking_duplicates),
        'duplicates' => $duplicates,
        'blockingDuplicates' => $blocking_duplicates,
        'statusFilter' => $status_filter,
        'isCheckerStatus' => ($status_filter === 'checker')
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}


<?php
// Set memory limit and error reporting for Excel generation
ini_set('memory_limit', '512M');
ini_set('max_execution_time', 600);
set_time_limit(600);

// Safe session handling
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../vendor/autoload.php';

// Initialize database connection
$database = new Database();
$db = $database->getConnection();

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit();
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];

// Validate date range to prevent timeout (max 31 days)
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';

if (empty($date_from) || empty($date_to)) {
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html><head><title>Error</title></head><body>';
    echo '<div style="max-width:600px;margin:50px auto;padding:20px;font-family:Arial,sans-serif;border:1px solid #f0ad4e;background:#fcf8e3;border-radius:5px;">';
    echo '<h3 style="color:#8a6d3b;">⚠️ กรุณาเลือกช่วงวันที่</h3>';
    echo '<p>การ Export Excel (Per Receipt) ต้องเลือก <strong>Date From</strong> และ <strong>Date To</strong> เพื่อป้องกันปัญหา timeout</p>';
    echo '<p><a href="../reports/index.php" style="color:#337ab7;">← กลับไปหน้า Reports</a></p>';
    echo '</div></body></html>';
    exit();
}

$from_date = new DateTime($date_from);
$to_date = new DateTime($date_to);
$diff_days = $from_date->diff($to_date)->days;

if ($diff_days > 31) {
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html><head><title>Error</title></head><body>';
    echo '<div style="max-width:600px;margin:50px auto;padding:20px;font-family:Arial,sans-serif;border:1px solid #f0ad4e;background:#fcf8e3;border-radius:5px;">';
    echo '<h3 style="color:#8a6d3b;">⚠️ ช่วงวันที่เกิน 31 วัน</h3>';
    echo '<p>ช่วงวันที่ที่เลือก (<strong>' . $diff_days . ' วัน</strong>) เกิน 31 วัน</p>';
    echo '<p>กรุณาลดช่วงวันที่เพื่อป้องกันปัญหา timeout</p>';
    echo '<p><a href="../reports/index.php" style="color:#337ab7;">← กลับไปหน้า Reports</a></p>';
    echo '</div></body></html>';
    exit();
}

// Helper function to parse deductions - returns arrays for separate rows
function parseDeductions($deductions_string) {
    $types = [];
    $amounts = [];
    $descriptions = [];

    if (empty($deductions_string)) {
        return [[], [], []];
    }

    $deduction_parts = explode('; ', $deductions_string);

    foreach ($deduction_parts as $part) {
        $part = trim($part);

        // Parse format: "type: amount (description)" - description can be empty
        if (preg_match('/^(.+?):\s*([0-9,]+\.?\d*)\s*\((.*?)\)$/', $part, $matches)) {
            $types[] = trim($matches[1]);
            $amounts[] = trim($matches[2]);
            $descriptions[] = trim($matches[3]); // Can be empty string
        } else if (preg_match('/^(.+?):\s*([0-9,]+\.?\d*)\s*\(\s*\)$/', $part, $matches)) {
            // Format with empty parentheses: "type: amount ()"
            $types[] = trim($matches[1]);
            $amounts[] = trim($matches[2]);
            $descriptions[] = '';
        } else if (preg_match('/^(.+?):\s*([0-9,]+\.?\d*)$/', $part, $matches)) {
            // Format without parentheses: "type: amount"
            $types[] = trim($matches[1]);
            $amounts[] = trim($matches[2]);
            $descriptions[] = '';
        } else {
            // Fallback for different formats
            $types[] = trim($part);
            $amounts[] = '';
            $descriptions[] = '';
        }
    }

    return [$types, $amounts, $descriptions];
}

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit();
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];

// Build WHERE clause based on role and filters
$where_conditions = [];
$params = [];

// Role-based access control
if ($user_role === 'data_entry') {
    $where_conditions[] = "e.created_by = ?";
    $params[] = $user_id;
}

// Date filters (support both formats)
if (!empty($_GET['start_date'])) {
    $where_conditions[] = "DATE(e.job_open_date) >= ?";
    $params[] = $_GET['start_date'];
} elseif (!empty($_GET['date_from'])) {
    $where_conditions[] = "DATE(e.job_open_date) >= ?";
    $params[] = $_GET['date_from'];
}

if (!empty($_GET['end_date'])) {
    $where_conditions[] = "DATE(e.job_open_date) <= ?";
    $params[] = $_GET['end_date'];
} elseif (!empty($_GET['date_to'])) {
    $where_conditions[] = "DATE(e.job_open_date) <= ?";
    $params[] = $_GET['date_to'];
}

// Search filter (from expenses/list.php)
if (!empty($_GET['search'])) {
    $where_conditions[] = "(e.exno LIKE ? OR e.bookingno LIKE ? OR i.name LIKE ? OR c.name LIKE ? OR d.name LIKE ?)";
    $search_param = '%' . $_GET['search'] . '%';
    $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param, $search_param]);
}

// Status filter
if (!empty($_GET['status']) && $_GET['status'] !== 'all') {
    $where_conditions[] = "e.status = ?";
    $params[] = $_GET['status'];
}

// User filter (for admin/reviewer roles)
if (!empty($_GET['user_id']) && in_array($user_role, ['administrator', 'reviewer', 'report_viewer'])) {
    $where_conditions[] = "e.created_by = ?";
    $params[] = $_GET['user_id'];
}

$where_clause = '';
if (!empty($where_conditions)) {
    $where_clause = 'WHERE ' . implode(' AND ', $where_conditions);
}

// SQL Query for expenses with batch information
$query = "
    SELECT
        e.id,
        e.exno,
        e.job_open_date,
        e.bookingno,
        i.name as item_name,
        c.name as customer_name,
        d.name as driver_name,
        e.containerno,
        e.vehicle_plate,
        e.payment_account_no,
        e.requester,
        e.receiver,
        e.payer,
        e.withdrawal_date,
        e.transfer_no,
        e.transfer_amount,
        e.is_paid,
        e.total_amount,
        e.status,
        e.additional_details,

        -- Verification fields (legacy from expenses table)
        e.verification_amount,
        e.verification_transfer_no,
        e.verification_date,
        e.verification_by,
        e.batch_verification_id,

        -- Review fields (legacy from expenses table)
        e.reviewer_amount,
        e.reviewer_transfer_no,
        e.reviewer_date,
        e.reviewer_by,
        e.batch_review_id,

        -- Batch information from batch tables (current)
        vbi.batch_id as verification_batch_id,
        vb.status as verification_batch_status,
        vb.transfer_number as verification_batch_transfer_number,
        vb.total_amount as verification_batch_total_amount,
        vb.item_count as verification_batch_item_count,
        vb.created_at as verification_batch_created_at,
        vb.completed_at as verification_batch_completed_at,
        vu.full_name as verification_batch_user,

        rbi.batch_id as review_batch_id,
        rb.status as review_batch_status,
        rb.transfer_number as review_batch_transfer_number,
        rb.total_amount as review_batch_total_amount,
        rb.item_count as review_batch_item_count,
        rb.created_at as review_batch_created_at,
        rb.completed_at as review_batch_completed_at,
        ru.full_name as review_batch_user,

        -- Rejection/Return fields
        e.rejection_reason,
        e.rejection_date,
        e.rejected_by,
        e.return_reason,
        e.return_date,
        e.returned_by,

        -- System fields
        u.full_name as created_by_name,
        e.created_at,
        e.updated_at

    FROM expenses e
    LEFT JOIN items i ON e.item_id = i.id
    LEFT JOIN customers c ON e.customer_id = c.id
    LEFT JOIN drivers d ON e.driver_id = d.id
    LEFT JOIN users u ON e.created_by = u.id

    -- Batch information JOINs
    LEFT JOIN batch_items vbi ON e.id = vbi.expense_id
    LEFT JOIN batch_operations vb ON vbi.batch_id = vb.batch_id AND vb.operation_type = 'verification'
    LEFT JOIN users vu ON vb.user_id = vu.id

    LEFT JOIN batch_items rbi ON e.id = rbi.expense_id
    LEFT JOIN batch_operations rb ON rbi.batch_id = rb.batch_id AND rb.operation_type = 'review'
    LEFT JOIN users ru ON rb.user_id = ru.id

    $where_clause
    ORDER BY e.created_at ASC
";

$stmt = $db->prepare($query);
$stmt->execute($params);
$expenses = $stmt->fetchAll();

if (empty($expenses)) {
    die('No data found to export. Please check your filters.');
}

// Step 2: Get receipts with deductions for each expense
$expense_receipts = [];
foreach ($expenses as $expense) {
    $receipt_sql = "
        SELECT
            rn.receipt_number,
            rn.amount as receipt_amount,
            rn.gross_amount,
            rn.net_amount_calculated,
            rn.has_deductions,
            rn.description as receipt_description,
            GROUP_CONCAT(
                CONCAT(rd.deduction_type, ': ', rd.amount, ' (', COALESCE(rd.description, ''), ')')
                SEPARATOR '; '
            ) as deductions
        FROM receipt_numbers rn
        LEFT JOIN receipt_deductions rd ON rn.id = rd.receipt_number_id
        WHERE rn.expense_id = ?
        GROUP BY rn.id
        ORDER BY rn.id ASC
    ";

    $stmt = $db->prepare($receipt_sql);
    $stmt->execute([$expense['id']]);
    $receipts = $stmt->fetchAll();

    $expense_receipts[$expense['id']] = $receipts;
}

// Count total receipt rows for logging
$total_receipt_rows = 0;
foreach ($expense_receipts as $receipts) {
    $total_receipt_rows += count($receipts);
}

// Log export activity
$export_details = [
    'filename' => 'expenses_per_receipt_' . date('Y-m-d_H-i-s') . '.xlsx',
    'expense_count' => count($expenses),
    'receipt_count' => $total_receipt_rows,
    'filters' => [
        'search' => $_GET['search'] ?? '',
        'status' => $_GET['status'] ?? '',
        'start_date' => $_GET['start_date'] ?? $_GET['date_from'] ?? '',
        'end_date' => $_GET['end_date'] ?? $_GET['date_to'] ?? '',
        'user_id' => $_GET['user_id'] ?? ''
    ]
];

logActivity(
    $db,
    $user_id,
    'export_excel_per_receipt',
    'expenses',
    null,
    "Excel Per Receipt Export: {$export_details['expense_count']} expenses, {$export_details['receipt_count']} receipt rows exported",
    $_SERVER['REMOTE_ADDR'] ?? '',
    $_SERVER['HTTP_USER_AGENT'] ?? '',
    null,
    $export_details
);

// Create new Spreadsheet object
$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();

// Set document properties
$spreadsheet->getProperties()
    ->setCreator('Expenses System')
    ->setLastModifiedBy('Expenses System')
    ->setTitle('รายงานแยกตามใบเสร็จ')
    ->setSubject('Expenses Per Receipt Report')
    ->setDescription('รายงานค่าใช้จ่ายแยกตามใบเสร็จจากระบบ')
    ->setKeywords('expenses receipt report excel')
    ->setCategory('Report');

// Set worksheet title
$sheet->setTitle('รายงานแยกตามใบเสร็จ');

// Headers in Thai (matching CSV per receipt format)
$headers = [
    'ลำดับ',
    'เลขที่ค่าใช้จ่าย',
    'วันที่งาน',
    'เลขที่บุ๊คกิ้ง',
    'รายการ',
    'ลูกค้า',
    'คนขับ',
    'เลขที่ตู้',
    'ทะเบียนรถ',
    'บัญชีจ่าย',
    'ผู้ขอ',
    'ผู้รับ',
    'ผู้จ่าย',
    'วันที่เบิก',
    'เลขที่โอน',
    'จำนวนเงินโอน',
    'สถานะจ่ายเงิน',
    'จำนวนเงินรวม',
    'เลขที่ใบเสร็จ',
    'จำนวนเงินใบเสร็จ',
    'รายละเอียดใบเสร็จ',
    'ประเภทหัก',
    'จำนวนเงินหัก',
    'รายละเอียดหัก',
    'รวมใบเสร็จ',
    'จำนวนเงินตรงกัน',
    'สถานะ',
    'รายละเอียดเพิ่มเติม',

    // Verification fields
    'จำนวนเงิน (ตรวจสอบ)',
    'เลขที่โอน (ตรวจสอบ)',
    'วันที่ (ตรวจสอบ)',
    'ตรวจสอบโดย',
    'รหัสชุดตรวจสอบ',

    // Review fields
    'จำนวนเงิน (อนุมัติ)',
    'เลขที่โอน (อนุมัติ)',
    'วันที่ (อนุมัติ)',
    'อนุมัติโดย',
    'รหัสชุดอนุมัติ',

    // Batch information from batch tables
    'Verification Batch ID',
    'Verification Batch Status',
    'Verification Batch Transfer Number',
    'Verification Batch Total Amount',
    'Verification Batch Item Count',
    'Verification Batch Created Date',
    'Verification Batch Completed Date',
    'Verification Batch User',

    'Review Batch ID',
    'Review Batch Status',
    'Review Batch Transfer Number',
    'Review Batch Total Amount',
    'Review Batch Item Count',
    'Review Batch Created Date',
    'Review Batch Completed Date',
    'Review Batch User',

    // Rejection/Return fields
    'เหตุผลปฏิเสธ',
    'วันที่ปฏิเสธ',
    'ปฏิเสธโดย',
    'เหตุผลส่งคืน',
    'วันที่ส่งคืน',
    'ส่งคืนโดย',

    // System fields
    'สร้างโดย',
    'วันที่สร้าง',
    'วันที่อัปเดต'
];

// Set headers
$col = 'A';
foreach ($headers as $header) {
    $sheet->setCellValue($col . '1', $header);
    $col++;
}

// Style headers
$lastColumn = Coordinate::stringFromColumnIndex(count($headers));
$headerRange = 'A1:' . $lastColumn . '1';
$sheet->getStyle($headerRange)->applyFromArray([
    'font' => [
        'bold' => true,
        'size' => 12,
        'name' => 'Tahoma'
    ],
    'alignment' => [
        'horizontal' => Alignment::HORIZONTAL_CENTER,
        'vertical' => Alignment::VERTICAL_CENTER,
    ],
    'fill' => [
        'fillType' => Fill::FILL_SOLID,
        'startColor' => ['rgb' => 'D9D9D9']
    ],
    'borders' => [
        'allBorders' => [
            'borderStyle' => Border::BORDER_THIN,
        ],
    ],
]);

// Set column widths (matching CSV per receipt format)
$columnWidths = [
    'A' => 8,   // ลำดับ
    'B' => 15,  // เลขที่ค่าใช้จ่าย
    'C' => 12,  // วันที่งาน
    'D' => 15,  // เลขที่บุ๊คกิ้ง
    'E' => 20,  // รายการ
    'F' => 20,  // ลูกค้า
    'G' => 15,  // คนขับ
    'H' => 12,  // เลขที่ตู้
    'I' => 12,  // ทะเบียนรถ
    'J' => 15,  // บัญชีจ่าย
    'K' => 12,  // ผู้ขอ
    'L' => 12,  // ผู้รับ
    'M' => 12,  // ผู้จ่าย
    'N' => 12,  // วันที่เบิก
    'O' => 15,  // เลขที่โอน
    'P' => 15,  // จำนวนเงินโอน
    'Q' => 15,  // จำนวนเงินรวม
    'R' => 20,  // เลขที่ใบเสร็จ
    'S' => 15,  // จำนวนเงินใบเสร็จ
    'T' => 25,  // รายละเอียดใบเสร็จ
    'U' => 12,  // ประเภทหัก
    'V' => 15,  // จำนวนเงินหัก
    'W' => 25,  // รายละเอียดหัก
    'X' => 15,  // รวมใบเสร็จ
    'Y' => 15,  // จำนวนเงินตรงกัน
    'Z' => 12,  // สถานะ
    'AA' => 25, // รายละเอียดเพิ่มเติม
    'AB' => 15, // จำนวนเงิน (ตรวจสอบ)
    'AC' => 15, // เลขที่โอน (ตรวจสอบ)
    'AD' => 12, // วันที่ (ตรวจสอบ)
    'AE' => 15, // ตรวจสอบโดย
    'AF' => 15, // รหัสชุดตรวจสอบ
    'AG' => 15, // จำนวนเงิน (อนุมัติ)
    'AH' => 15, // เลขที่โอน (อนุมัติ)
    'AI' => 12, // วันที่ (อนุมัติ)
    'AJ' => 15, // อนุมัติโดย
    'AK' => 15, // รหัสชุดอนุมัติ
    'AL' => 25, // เหตุผลปฏิเสธ
    'AM' => 12, // วันที่ปฏิเสธ
    'AN' => 15, // ปฏิเสธโดย
    'AO' => 25, // เหตุผลส่งคืน
    'AP' => 12, // วันที่ส่งคืน
    'AQ' => 15, // ส่งคืนโดย
    'AR' => 15, // สร้างโดย
    'AS' => 12, // วันที่สร้าง
    'AT' => 12, // วันที่อัปเดต
];

foreach ($columnWidths as $column => $width) {
    $sheet->getColumnDimension($column)->setWidth($width);
}

// Add data
$row = 2;
$sequence = 1;

foreach ($expenses as $expense) {
    // Get receipts for this expense (already fetched with deductions)
    $receipts = $expense_receipts[$expense['id']];
    
    // Status translation
    $status_thai = [
        'pending' => 'รอดำเนินการ',
        'verified' => 'ตรวจสอบแล้ว',
        'reviewed' => 'อนุมัติแล้ว',
        'rejected' => 'ปฏิเสธ',
        'returned' => 'ส่งคืน'
    ];
    
    // Calculate receipt total for this expense (considering deductions)
    $receipt_total = 0;
    $gross_total = 0;
    $net_total = 0;

    foreach ($receipts as $receipt) {
        $receipt_amount = floatval($receipt['receipt_amount'] ?? 0);
        $gross_total += $receipt_amount;

        if ($receipt['has_deductions'] && !empty($receipt['deductions'])) {
            $net_total += floatval($receipt['net_amount_calculated'] ?? $receipt_amount);
        } else {
            $net_total += $receipt_amount;
        }
    }

    $final_receipt_total = $net_total;
    $amount_match = ($expense['total_amount'] == $final_receipt_total) ? 'ตรงกัน' : 'ไม่ตรงกัน';

    if (empty($receipts)) {
        // If no receipts, show expense data with empty receipt fields
        $data = [
            $sequence,
            $expense['exno'],
            $expense['job_open_date'],
            $expense['bookingno'],
            $expense['item_name'],
            $expense['customer_name'],
            $expense['driver_name'],
            $expense['containerno'],
            $expense['vehicle_plate'],
            $expense['payment_account_no'],
            $expense['requester'],
            $expense['receiver'],
            $expense['payer'],
            $expense['withdrawal_date'],
            $expense['transfer_no'],
            number_format($expense['transfer_amount'], 2),
            isset($expense['is_paid']) && $expense['is_paid'] !== null ? ($expense['is_paid'] == 1 ? 'จ่ายแล้ว' : 'ยังไม่จ่าย') : '-',
            number_format($expense['total_amount'], 2),
            '', // receipt_number
            '', // receipt_amount
            '', // receipt_details
            '', // deduction_type
            '', // deduction_amount
            '', // deduction_notes
            number_format($final_receipt_total, 2), // receipt_total
            $amount_match, // amount_match
            $status_thai[$expense['status']] ?? $expense['status'],
            $expense['additional_details'],

            // Verification fields
            $expense['verification_amount'] ? number_format($expense['verification_amount'], 2) : '',
            $expense['verification_transfer_no'] ?? '',
            $expense['verification_date'] ?? '',
            $expense['verification_by'] ?? '',
            $expense['batch_verification_id'] ?? '',

            // Review fields
            $expense['reviewer_amount'] ? number_format($expense['reviewer_amount'], 2) : '',
            $expense['reviewer_transfer_no'] ?? '',
            $expense['reviewer_date'] ?? '',
            $expense['reviewer_by'] ?? '',
            $expense['batch_review_id'] ?? '',

            // Batch information from batch tables
            $expense['verification_batch_id'] ?? '',
            $expense['verification_batch_status'] ?? '',
            $expense['verification_batch_transfer_number'] ?? '',
            $expense['verification_batch_total_amount'] ? number_format($expense['verification_batch_total_amount'], 2) : '',
            $expense['verification_batch_item_count'] ?? '',
            $expense['verification_batch_created_at'] ?? '',
            $expense['verification_batch_completed_at'] ?? '',
            $expense['verification_batch_user'] ?? '',

            $expense['review_batch_id'] ?? '',
            $expense['review_batch_status'] ?? '',
            $expense['review_batch_transfer_number'] ?? '',
            $expense['review_batch_total_amount'] ? number_format($expense['review_batch_total_amount'], 2) : '',
            $expense['review_batch_item_count'] ?? '',
            $expense['review_batch_created_at'] ?? '',
            $expense['review_batch_completed_at'] ?? '',
            $expense['review_batch_user'] ?? '',

            // Rejection/Return fields
            $expense['rejection_reason'] ?? '',
            $expense['rejection_date'] ?? '',
            $expense['rejected_by'] ?? '',
            $expense['return_reason'] ?? '',
            $expense['return_date'] ?? '',
            $expense['returned_by'] ?? '',

            // System fields
            $expense['created_by_name'] ?? '',
            $expense['created_at'] ?? '',
            $expense['updated_at'] ?? ''
        ];

        $col = 'A';
        foreach ($data as $value) {
            $sheet->setCellValue($col . $row, $value);
            $col++;
        }
        $row++;
    } else {
        // Process each receipt with deductions
        $first_expense_row = true;
        foreach ($receipts as $receipt) {
            $receipt_amount = number_format(floatval($receipt['receipt_amount'] ?? 0), 2);

            // Check if receipt has deductions
            if ($receipt['has_deductions'] && !empty($receipt['deductions'])) {
                // Parse deductions - returns arrays directly
                list($deduction_types, $deduction_amounts, $deduction_descriptions) = parseDeductions($receipt['deductions']);

                // Create rows for each deduction
                for ($i = 0; $i < count($deduction_types); $i++) {
                    if ($first_expense_row) {
                        // First row: show all expense data
                        $data = [
                            $sequence,
                            $expense['exno'],
                            $expense['job_open_date'],
                            $expense['bookingno'],
                            $expense['item_name'],
                            $expense['customer_name'],
                            $expense['driver_name'],
                            $expense['containerno'],
                            $expense['vehicle_plate'],
                            $expense['payment_account_no'],
                            $expense['requester'],
                            $expense['receiver'],
                            $expense['payer'],
                            $expense['withdrawal_date'],
                            $expense['transfer_no'],
                            number_format($expense['transfer_amount'], 2),
                            isset($expense['is_paid']) && $expense['is_paid'] !== null ? ($expense['is_paid'] == 1 ? 'จ่ายแล้ว' : 'ยังไม่จ่าย') : '-',
                            number_format($expense['total_amount'], 2),
                            $receipt['receipt_number'] ?? '',
                            $receipt_amount,
                            $receipt['receipt_description'] ?? '',
                            $deduction_types[$i] ?? '',
                            $deduction_amounts[$i] ?? '',
                            $deduction_descriptions[$i] ?? '',
                            number_format($final_receipt_total, 2),
                            $amount_match,
                            $status_thai[$expense['status']] ?? $expense['status'],
                            $expense['additional_details'],

                            // Verification fields
                            $expense['verification_amount'] ? number_format($expense['verification_amount'], 2) : '',
                            $expense['verification_transfer_no'] ?? '',
                            $expense['verification_date'] ?? '',
                            $expense['verification_by'] ?? '',
                            $expense['batch_verification_id'] ?? '',

                            // Review fields
                            $expense['reviewer_amount'] ? number_format($expense['reviewer_amount'], 2) : '',
                            $expense['reviewer_transfer_no'] ?? '',
                            $expense['reviewer_date'] ?? '',
                            $expense['reviewer_by'] ?? '',
                            $expense['batch_review_id'] ?? '',

                            // Batch information from batch tables
                            $expense['verification_batch_id'] ?? '',
                            $expense['verification_batch_status'] ?? '',
                            $expense['verification_batch_transfer_number'] ?? '',
                            $expense['verification_batch_total_amount'] ? number_format($expense['verification_batch_total_amount'], 2) : '',
                            $expense['verification_batch_item_count'] ?? '',
                            $expense['verification_batch_created_at'] ?? '',
                            $expense['verification_batch_completed_at'] ?? '',
                            $expense['verification_batch_user'] ?? '',

                            $expense['review_batch_id'] ?? '',
                            $expense['review_batch_status'] ?? '',
                            $expense['review_batch_transfer_number'] ?? '',
                            $expense['review_batch_total_amount'] ? number_format($expense['review_batch_total_amount'], 2) : '',
                            $expense['review_batch_item_count'] ?? '',
                            $expense['review_batch_created_at'] ?? '',
                            $expense['review_batch_completed_at'] ?? '',
                            $expense['review_batch_user'] ?? '',

                            // Rejection/Return fields
                            $expense['rejection_reason'] ?? '',
                            $expense['rejection_date'] ?? '',
                            $expense['rejected_by'] ?? '',
                            $expense['return_reason'] ?? '',
                            $expense['return_date'] ?? '',
                            $expense['returned_by'] ?? '',

                            // System fields
                            $expense['created_by_name'] ?? '',
                            $expense['created_at'] ?? '',
                            $expense['updated_at'] ?? ''
                        ];
                        $first_expense_row = false;
                    } else {
                        // Subsequent rows: show only receipt and deduction data
                        $data = array_fill(0, count($headers), '');
                        $data[17] = $receipt['receipt_number'] ?? ''; // receipt_number
                        $data[18] = $receipt_amount; // receipt_amount
                        $data[19] = $receipt['receipt_description'] ?? ''; // receipt_description
                        $data[20] = $deduction_types[$i] ?? ''; // deduction_type
                        $data[21] = $deduction_amounts[$i] ?? ''; // deduction_amount
                        $data[22] = $deduction_descriptions[$i] ?? ''; // deduction_notes
                    }

                    $col = 'A';
                    foreach ($data as $value) {
                        $sheet->setCellValue($col . $row, $value);
                        $col++;
                    }
                    $row++;
                }
            } else {
                // Receipt without deductions
                if ($first_expense_row) {
                    // First row: show all expense data
                    $data = [
                        $sequence,
                        $expense['exno'],
                        $expense['job_open_date'],
                        $expense['bookingno'],
                        $expense['item_name'],
                        $expense['customer_name'],
                        $expense['driver_name'],
                        $expense['containerno'],
                        $expense['vehicle_plate'],
                        $expense['payment_account_no'],
                        $expense['requester'],
                        $expense['receiver'],
                        $expense['payer'],
                        $expense['withdrawal_date'],
                        $expense['transfer_no'],
                        number_format($expense['transfer_amount'], 2),
                        isset($expense['is_paid']) && $expense['is_paid'] !== null ? ($expense['is_paid'] == 1 ? 'จ่ายแล้ว' : 'ยังไม่จ่าย') : '-',
                        number_format($expense['total_amount'], 2),
                        $receipt['receipt_number'] ?? '',
                        $receipt_amount,
                        $receipt['receipt_description'] ?? '',
                        '', // deduction_type
                        '', // deduction_amount
                        '', // deduction_notes
                        number_format($final_receipt_total, 2),
                        $amount_match,
                        $status_thai[$expense['status']] ?? $expense['status'],
                        $expense['additional_details'],

                        // Verification fields
                        $expense['verification_amount'] ? number_format($expense['verification_amount'], 2) : '',
                        $expense['verification_transfer_no'] ?? '',
                        $expense['verification_date'] ?? '',
                        $expense['verification_by'] ?? '',
                        $expense['batch_verification_id'] ?? '',

                        // Review fields
                        $expense['reviewer_amount'] ? number_format($expense['reviewer_amount'], 2) : '',
                        $expense['reviewer_transfer_no'] ?? '',
                        $expense['reviewer_date'] ?? '',
                        $expense['reviewer_by'] ?? '',
                        $expense['batch_review_id'] ?? '',

                        // Batch information from batch tables
                        $expense['verification_batch_id'] ?? '',
                        $expense['verification_batch_status'] ?? '',
                        $expense['verification_batch_transfer_number'] ?? '',
                        $expense['verification_batch_total_amount'] ? number_format($expense['verification_batch_total_amount'], 2) : '',
                        $expense['verification_batch_item_count'] ?? '',
                        $expense['verification_batch_created_at'] ?? '',
                        $expense['verification_batch_completed_at'] ?? '',
                        $expense['verification_batch_user'] ?? '',

                        $expense['review_batch_id'] ?? '',
                        $expense['review_batch_status'] ?? '',
                        $expense['review_batch_transfer_number'] ?? '',
                        $expense['review_batch_total_amount'] ? number_format($expense['review_batch_total_amount'], 2) : '',
                        $expense['review_batch_item_count'] ?? '',
                        $expense['review_batch_created_at'] ?? '',
                        $expense['review_batch_completed_at'] ?? '',
                        $expense['review_batch_user'] ?? '',

                        // Rejection/Return fields
                        $expense['rejection_reason'] ?? '',
                        $expense['rejection_date'] ?? '',
                        $expense['rejected_by'] ?? '',
                        $expense['return_reason'] ?? '',
                        $expense['return_date'] ?? '',
                        $expense['returned_by'] ?? '',

                        // System fields
                        $expense['created_by_name'] ?? '',
                        $expense['created_at'] ?? '',
                        $expense['updated_at'] ?? ''
                    ];
                    $first_expense_row = false;
                } else {
                    // Subsequent rows: show only receipt data
                    $data = array_fill(0, count($headers), '');
                    $data[17] = $receipt['receipt_number'] ?? ''; // receipt_number
                    $data[18] = $receipt_amount; // receipt_amount
                    $data[19] = $receipt['receipt_description'] ?? ''; // receipt_description
                }

                $col = 'A';
                foreach ($data as $value) {
                    $sheet->setCellValue($col . $row, $value);
                    $col++;
                }
                $row++;
            }
        }
    }

    $sequence++;
}

// Style data rows
if ($row > 2) {
    $lastColumn = Coordinate::stringFromColumnIndex(count($headers));
    $dataRange = 'A2:' . $lastColumn . ($row - 1);
    $sheet->getStyle($dataRange)->applyFromArray([
        'font' => [
            'name' => 'Tahoma',
            'size' => 10
        ],
        'alignment' => [
            'vertical' => Alignment::VERTICAL_TOP,
            'wrapText' => true
        ],
        'borders' => [
            'allBorders' => [
                'borderStyle' => Border::BORDER_THIN,
            ],
        ],
    ]);
    
    // Number format for amount columns (shifted by 1 due to new is_paid column at Q)
    $amountColumns = ['P', 'R', 'T']; // transfer_amount, total_amount, receipt_amount
    foreach ($amountColumns as $column) {
        $sheet->getStyle($column . '2:' . $column . ($row - 1))->getNumberFormat()->setFormatCode('#,##0.00');
    }
}

// Clean output buffer to prevent corruption
if (ob_get_level()) {
    ob_end_clean();
}

// Set headers for download
$filename = 'expenses_per_receipt_' . date('Y-m-d_H-i-s') . '.xlsx';
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

// Save and output with error handling
try {
    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
} catch (Exception $e) {
    // Clear any output and show error
    if (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: text/plain');
    echo 'Error generating Excel file: ' . $e->getMessage();
}
exit();
?>

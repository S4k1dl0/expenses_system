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
$date_from = $_GET['date_from'] ?? $_GET['start_date'] ?? '';
$date_to = $_GET['date_to'] ?? $_GET['end_date'] ?? '';

if (empty($date_from) || empty($date_to)) {
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html><head><title>Error</title></head><body>';
    echo '<div style="max-width:600px;margin:50px auto;padding:20px;font-family:Arial,sans-serif;border:1px solid #f0ad4e;background:#fcf8e3;border-radius:5px;">';
    echo '<h3 style="color:#8a6d3b;">⚠️ กรุณาเลือกช่วงวันที่</h3>';
    echo '<p>การ Export Excel ต้องเลือก <strong>Date From</strong> และ <strong>Date To</strong> เพื่อป้องกันปัญหา timeout</p>';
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

// SQL Query with batch information from batch tables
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
        e.updated_at,

        -- Receipt aggregation
        GROUP_CONCAT(
            CONCAT(rn.receipt_number, ' (', COALESCE(rn.amount, 0), ')')
            ORDER BY rn.receipt_number
            SEPARATOR ', '
        ) as receipt_numbers,
        COALESCE(SUM(rn.amount), 0) as receipt_total

    FROM expenses e
    LEFT JOIN items i ON e.item_id = i.id
    LEFT JOIN customers c ON e.customer_id = c.id
    LEFT JOIN drivers d ON e.driver_id = d.id
    LEFT JOIN users u ON e.created_by = u.id
    LEFT JOIN receipt_numbers rn ON e.id = rn.expense_id

    -- Batch information JOINs
    LEFT JOIN batch_items vbi ON e.id = vbi.expense_id
    LEFT JOIN batch_operations vb ON vbi.batch_id = vb.batch_id AND vb.operation_type = 'verification'
    LEFT JOIN users vu ON vb.user_id = vu.id

    LEFT JOIN batch_items rbi ON e.id = rbi.expense_id
    LEFT JOIN batch_operations rb ON rbi.batch_id = rb.batch_id AND rb.operation_type = 'review'
    LEFT JOIN users ru ON rb.user_id = ru.id

    $where_clause
    GROUP BY e.id, vbi.batch_id, vb.id, rbi.batch_id, rb.id
    ORDER BY e.created_at ASC
";

$stmt = $db->prepare($query);
$stmt->execute($params);
$expenses = $stmt->fetchAll();

// Log export activity
$export_details = [
    'filename' => 'expenses_export_' . date('Y-m-d_H-i-s') . '.xlsx',
    'record_count' => count($expenses),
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
    'export_excel',
    'expenses',
    null,
    "Excel Export: {$export_details['record_count']} records exported",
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
    ->setTitle('รายงานค่าใช้จ่าย')
    ->setSubject('Expenses Report')
    ->setDescription('รายงานค่าใช้จ่ายจากระบบ')
    ->setKeywords('expenses report excel')
    ->setCategory('Report');

// Set worksheet title
$sheet->setTitle('รายงานค่าใช้จ่าย');

// Headers in Thai (matching CSV export exactly)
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
    'รวมใบเสร็จ',
    'หักใบเสร็จ',
    'จำนวนเงินตรงกัน',
    'สถานะ',
    'รายละเอียดเพิ่มเติม',
    'จำนวนเงิน (ตรวจสอบ)',
    'เลขที่โอน (ตรวจสอบ)',
    'วันที่ (ตรวจสอบ)',
    'ตรวจสอบโดย',
    'รหัสชุดตรวจสอบ',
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

    'เหตุผลปฏิเสธ',
    'วันที่ปฏิเสธ',
    'ปฏิเสธโดย',
    'เหตุผลส่งคืน',
    'วันที่ส่งคืน',
    'ส่งคืนโดย',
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

// Set column widths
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
    'Q' => 12,  // สถานะจ่ายเงิน
    'R' => 15,  // จำนวนเงินรวม
    'S' => 25,  // เลขที่ใบเสร็จ
    'T' => 12,  // รวมใบเสร็จ
    'U' => 25,  // หักใบเสร็จ
    'V' => 12,  // จำนวนเงินตรงกัน
    'W' => 12,  // สถานะ
    'X' => 25,  // รายละเอียดเพิ่มเติม

    // Verification fields
    'Y' => 15,  // จำนวนเงิน (ตรวจสอบ)
    'Z' => 15,  // เลขที่โอน (ตรวจสอบ)
    'AA' => 12,  // วันที่ (ตรวจสอบ)
    'AB' => 15, // ตรวจสอบโดย
    'AC' => 15, // รหัสชุดตรวจสอบ

    // Review fields
    'AD' => 15, // จำนวนเงิน (อนุมัติ)
    'AE' => 15, // เลขที่โอน (อนุมัติ)
    'AF' => 12, // วันที่ (อนุมัติ)
    'AG' => 15, // อนุมัติโดย
    'AH' => 15, // รหัสชุดอนุมัติ

    // Rejection/Return fields
    'AI' => 20, // เหตุผลปฏิเสธ
    'AJ' => 12, // วันที่ปฏิเสธ
    'AK' => 15, // ปฏิเสธโดย
    'AL' => 20, // เหตุผลส่งคืน
    'AM' => 12, // วันที่ส่งคืน
    'AN' => 15, // ส่งคืนโดย

    // System fields
    'AO' => 15, // สร้างโดย
    'AP' => 15, // วันที่สร้าง
    'AQ' => 15, // วันที่อัปเดต
];

foreach ($columnWidths as $column => $width) {
    $sheet->getColumnDimension($column)->setWidth($width);
}

// Add data
$row = 2;
$sequence = 1;
foreach ($expenses as $expense) {
    // Get receipt numbers with deductions for this expense (same logic as CSV)
    $stmt = $db->prepare("
        SELECT
            rn.receipt_number,
            rn.amount,
            rn.gross_amount,
            rn.net_amount_calculated,
            rn.has_deductions,
            rn.description,
            GROUP_CONCAT(
                CONCAT(rd.deduction_type, ': ', rd.amount, ' (', COALESCE(rd.description, ''), ')')
                SEPARATOR '; '
            ) as deductions
        FROM receipt_numbers rn
        LEFT JOIN receipt_deductions rd ON rn.id = rd.receipt_number_id
        WHERE rn.expense_id = ?
        GROUP BY rn.id
        ORDER BY rn.id
    ");
    $stmt->execute([$expense['id']]);
    $receipts = $stmt->fetchAll();

    $receipt_numbers = [];
    $receipt_total = 0;
    $gross_total = 0;
    $net_total = 0;
    $deductions_info = [];

    foreach ($receipts as $receipt) {
        $receipt_info = $receipt['receipt_number'];
        if ($receipt['has_deductions']) {
            $receipt_info .= ' (Gross: ' . number_format($receipt['gross_amount'], 2) .
                           ', Net: ' . number_format($receipt['net_amount_calculated'], 2) . ')';
            $net_total += $receipt['net_amount_calculated'];
            $gross_total += $receipt['gross_amount'];
            if ($receipt['deductions']) {
                $deductions_info[] = $receipt['receipt_number'] . ': ' . $receipt['deductions'];
            }
        } else {
            $receipt_info .= ' (' . number_format($receipt['amount'], 2) . ')';
            $receipt_total += $receipt['amount'];
        }
        $receipt_numbers[] = $receipt_info;
    }

    $final_receipt_total = $net_total > 0 ? $net_total : $receipt_total;
    $receipt_numbers_str = implode(', ', $receipt_numbers);
    $deductions_str = implode('; ', $deductions_info);
    $amount_match = (abs($expense['transfer_amount'] - $final_receipt_total) <= 0.01) ? 'Match' : 'Mismatch';

    // Status translation
    $status_thai = [
        'pending' => 'รอดำเนินการ',
        'verified' => 'ตรวจสอบแล้ว',
        'reviewed' => 'อนุมัติแล้ว',
        'rejected' => 'ปฏิเสธ',
        'returned' => 'ส่งคืน'
    ];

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
        $receipt_numbers_str,
        number_format($final_receipt_total, 2),
        $deductions_str,
        $amount_match,
        $status_thai[$expense['status']] ?? ucfirst($expense['status']),
        $expense['additional_details'],

        // Verification fields
        $expense['verification_amount'] ? number_format($expense['verification_amount'], 2) : '',
        $expense['verification_transfer_no'] ?? '',
        $expense['verification_date'] ?? '',
        $expense['verified_by_name'] ?? '',
        $expense['batch_verification_id'] ?? '',

        // Review fields
        $expense['reviewer_amount'] ? number_format($expense['reviewer_amount'], 2) : '',
        $expense['reviewer_transfer_no'] ?? '',
        $expense['reviewer_date'] ?? '',
        $expense['reviewed_by_name'] ?? '',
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
        $expense['rejected_by_name'] ?? '',
        $expense['return_reason'] ?? '',
        $expense['return_date'] ?? '',
        $expense['returned_by_name'] ?? '',

        // System fields
        $expense['created_by_name'],
        $expense['created_at'],
        $expense['updated_at']
    ];

    $col = 'A';
    foreach ($data as $value) {
        $sheet->setCellValue($col . $row, $value);
        $col++;
    }

    $row++;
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
    $amountColumns = ['P', 'R', 'T', 'Y', 'AD']; // transfer_amount, total_amount, receipt_total, verification_amount, reviewer_amount
    foreach ($amountColumns as $column) {
        $sheet->getStyle($column . '2:' . $column . ($row - 1))->getNumberFormat()->setFormatCode('#,##0.00');
    }
}

// Clean output buffer to prevent corruption
if (ob_get_level()) {
    ob_end_clean();
}

// Set headers for download
$filename = 'expenses_export_' . date('Y-m-d_H-i-s') . '.xlsx';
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

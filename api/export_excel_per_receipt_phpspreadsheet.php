<?php
session_start();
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

// Date filters
if (!empty($_GET['start_date'])) {
    $where_conditions[] = "DATE(e.created_at) >= ?";
    $params[] = $_GET['start_date'];
}

if (!empty($_GET['end_date'])) {
    $where_conditions[] = "DATE(e.created_at) <= ?";
    $params[] = $_GET['end_date'];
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

// SQL Query for expenses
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
        e.total_amount,
        e.status,
        e.additional_details,
        
        -- Verification fields
        e.verification_amount,
        e.verification_transfer_no,
        e.verification_date,
        e.verification_by,
        e.batch_verification_id,
        
        -- Review fields
        e.reviewer_amount,
        e.reviewer_transfer_no,
        e.reviewer_date,
        e.reviewer_by,
        e.batch_review_id,
        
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
    $where_clause
    ORDER BY e.created_at DESC
";

$stmt = $db->prepare($query);
$stmt->execute($params);
$expenses = $stmt->fetchAll();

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

// Headers in Thai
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
    'จำนวนเงินรวม',
    'เลขที่ใบเสร็จ',
    'จำนวนเงินใบเสร็จ',
    'สถานะ',
    'รายละเอียดเพิ่มเติม',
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
$headerRange = 'A1:' . chr(64 + count($headers)) . '1';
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
    'Q' => 15,  // จำนวนเงินรวม
    'R' => 15,  // เลขที่ใบเสร็จ
    'S' => 15,  // จำนวนเงินใบเสร็จ
    'T' => 12,  // สถานะ
    'U' => 25,  // รายละเอียดเพิ่มเติม
    'V' => 15,  // สร้างโดย
    'W' => 15,  // วันที่สร้าง
    'X' => 15,  // วันที่อัปเดต
];

foreach ($columnWidths as $column => $width) {
    $sheet->getColumnDimension($column)->setWidth($width);
}

// Add data
$row = 2;
$sequence = 1;

foreach ($expenses as $expense) {
    // Get receipts for this expense
    $receipt_query = "
        SELECT
            rn.receipt_number,
            rn.amount
        FROM receipt_numbers rn
        WHERE rn.expense_id = ?
        ORDER BY rn.receipt_number
    ";
    
    $receipt_stmt = $db->prepare($receipt_query);
    $receipt_stmt->execute([$expense['id']]);
    $receipts = $receipt_stmt->fetchAll();
    
    // Status translation
    $status_thai = [
        'pending' => 'รอดำเนินการ',
        'verified' => 'ตรวจสอบแล้ว',
        'reviewed' => 'อนุมัติแล้ว',
        'rejected' => 'ปฏิเสธ',
        'returned' => 'ส่งคืน'
    ];
    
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
            $expense['transfer_amount'],
            $expense['total_amount'],
            '', // receipt_number
            '', // receipt_amount
            $status_thai[$expense['status']] ?? $expense['status'],
            $expense['additional_details'],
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
    } else {
        // Show each receipt on separate row
        $first_receipt_row = true;
        foreach ($receipts as $receipt) {
            if ($first_receipt_row) {
                // First row contains full expense data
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
                    $expense['transfer_amount'],
                    $expense['total_amount'],
                    $receipt['receipt_number'],
                    $receipt['amount'],
                    $status_thai[$expense['status']] ?? $expense['status'],
                    $expense['additional_details'],
                    $expense['created_by_name'],
                    $expense['created_at'],
                    $expense['updated_at']
                ];
                $first_receipt_row = false;
            } else {
                // Subsequent rows show only receipt data
                $data = [
                    '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', // Empty expense fields
                    $receipt['receipt_number'],
                    $receipt['amount'],
                    '', '', '', '', '' // Empty status and other fields
                ];
            }
            
            $col = 'A';
            foreach ($data as $value) {
                $sheet->setCellValue($col . $row, $value);
                $col++;
            }
            $row++;
        }
    }
    
    $sequence++;
}

// Style data rows
if ($row > 2) {
    $dataRange = 'A2:' . chr(64 + count($headers)) . ($row - 1);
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
    
    // Number format for amount columns
    $amountColumns = ['P', 'Q', 'S']; // transfer_amount, total_amount, receipt_amount
    foreach ($amountColumns as $column) {
        $sheet->getStyle($column . '2:' . $column . ($row - 1))->getNumberFormat()->setFormatCode('#,##0.00');
    }
}

// Set headers for download
$filename = 'expenses_per_receipt_' . date('Y-m-d_H-i-s') . '.xlsx';
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: max-age=0');
header('Cache-Control: max-age=1');
header('Expires: Mon, 26 Jul 1997 05:00:00 GMT');
header('Last-Modified: ' . gmdate('D, d M Y H:i:s') . ' GMT');
header('Cache-Control: cache, must-revalidate');
header('Pragma: public');

// Save and output
$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit();
?>

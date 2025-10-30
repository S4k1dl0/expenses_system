<?php
session_start();
require_once '../config/database.php';
require_once '../includes/functions.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit();
}

$database = new Database();
$db = $database->getConnection();

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];

// Get filter parameters
$search = $_GET['search'] ?? '';
$status_filter = $_GET['status'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';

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
    $where_conditions[] = '(e.exno LIKE ? OR e.bookingno LIKE ? OR i.name LIKE ? OR c.name LIKE ? OR d.name LIKE ?)';
    $search_param = '%' . $search . '%';
    $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param, $search_param]);
}

// Status filter
if (!empty($status_filter)) {
    $where_conditions[] = 'e.status = ?';
    $params[] = $status_filter;
}

// Date range filter
if (!empty($date_from)) {
    $where_conditions[] = 'e.job_open_date >= ?';
    $params[] = $date_from;
}

if (!empty($date_to)) {
    $where_conditions[] = 'e.job_open_date <= ?';
    $params[] = $date_to;
}

// Build the main query
$where_clause = '';
if (!empty($where_conditions)) {
    $where_clause = 'WHERE ' . implode(' AND ', $where_conditions);
}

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
        e.verification_batch_id,
        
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

// Set Excel headers
$filename = 'expenses_per_receipt_' . date('Y-m-d_H-i-s') . '.xls';
header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: max-age=0');
header('Cache-Control: max-age=1');
header('Expires: Mon, 26 Jul 1997 05:00:00 GMT');
header('Last-Modified: ' . gmdate('D, d M Y H:i:s') . ' GMT');
header('Cache-Control: cache, must-revalidate');
header('Pragma: public');

// Function to properly encode Thai text for Excel
function encodeForExcel($text) {
    if (empty($text)) {
        return '';
    }
    
    // Ensure UTF-8 encoding
    if (!mb_check_encoding($text, 'UTF-8')) {
        $text = mb_convert_encoding($text, 'UTF-8', 'auto');
    }
    
    // Escape special characters for XML
    $text = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    
    return $text;
}

// Start Excel XML output
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<?mso-application progid="Excel.Sheet"?>' . "\n";
echo '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"' . "\n";
echo ' xmlns:o="urn:schemas-microsoft-com:office:office"' . "\n";
echo ' xmlns:x="urn:schemas-microsoft-com:office:excel"' . "\n";
echo ' xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet"' . "\n";
echo ' xmlns:html="http://www.w3.org/TR/REC-html40">' . "\n";

// Document Properties
echo '<DocumentProperties xmlns="urn:schemas-microsoft-com:office:office">' . "\n";
echo '<Title>รายงานค่าใช้จ่ายแยกตามใบเสร็จ</Title>' . "\n";
echo '<Subject>Expenses Per Receipt Export</Subject>' . "\n";
echo '<Author>Expenses Management System</Author>' . "\n";
echo '<Created>' . date('Y-m-d\TH:i:s\Z') . '</Created>' . "\n";
echo '</DocumentProperties>' . "\n";

// Excel Document Properties
echo '<ExcelWorkbook xmlns="urn:schemas-microsoft-com:office:excel">' . "\n";
echo '<WindowHeight>12000</WindowHeight>' . "\n";
echo '<WindowWidth>15000</WindowWidth>' . "\n";
echo '<WindowTopX>0</WindowTopX>' . "\n";
echo '<WindowTopY>0</WindowTopY>' . "\n";
echo '<ProtectStructure>False</ProtectStructure>' . "\n";
echo '<ProtectWindows>False</ProtectWindows>' . "\n";
echo '</ExcelWorkbook>' . "\n";

// Styles
echo '<Styles>' . "\n";
echo '<Style ss:ID="Default" ss:Name="Normal">' . "\n";
echo '<Alignment ss:Vertical="Bottom"/>' . "\n";
echo '<Borders/>' . "\n";
echo '<Font ss:FontName="Tahoma" x:CharSet="222" ss:Size="11"/>' . "\n";
echo '<Interior/>' . "\n";
echo '<NumberFormat/>' . "\n";
echo '<Protection/>' . "\n";
echo '</Style>' . "\n";

echo '<Style ss:ID="Header">' . "\n";
echo '<Alignment ss:Horizontal="Center" ss:Vertical="Center"/>' . "\n";
echo '<Borders>' . "\n";
echo '<Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1"/>' . "\n";
echo '<Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1"/>' . "\n";
echo '<Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1"/>' . "\n";
echo '<Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1"/>' . "\n";
echo '</Borders>' . "\n";
echo '<Font ss:FontName="Tahoma" x:CharSet="222" ss:Size="11" ss:Bold="1"/>' . "\n";
echo '<Interior ss:Color="#D9D9D9" ss:Pattern="Solid"/>' . "\n";
echo '</Style>' . "\n";

echo '<Style ss:ID="Data">' . "\n";
echo '<Alignment ss:Vertical="Top" ss:WrapText="1"/>' . "\n";
echo '<Borders>' . "\n";
echo '<Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1"/>' . "\n";
echo '<Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1"/>' . "\n";
echo '<Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1"/>' . "\n";
echo '<Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1"/>' . "\n";
echo '</Borders>' . "\n";
echo '<Font ss:FontName="Tahoma" x:CharSet="222" ss:Size="10"/>' . "\n";
echo '</Style>' . "\n";

echo '<Style ss:ID="Number">' . "\n";
echo '<Alignment ss:Horizontal="Right" ss:Vertical="Top"/>' . "\n";
echo '<Borders>' . "\n";
echo '<Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1"/>' . "\n";
echo '<Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1"/>' . "\n";
echo '<Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1"/>' . "\n";
echo '<Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1"/>' . "\n";
echo '</Borders>' . "\n";
echo '<Font ss:FontName="Tahoma" x:CharSet="222" ss:Size="10"/>' . "\n";
echo '<NumberFormat ss:Format="#,##0.00"/>' . "\n";
echo '</Style>' . "\n";
echo '</Styles>' . "\n";

// Worksheet
echo '<Worksheet ss:Name="รายงานแยกตามใบเสร็จ">' . "\n";
echo '<Table>' . "\n";

// Column widths
$column_widths = [80, 120, 100, 120, 150, 150, 120, 100, 100, 120, 120, 120, 120, 100, 120, 100, 100, 120, 100, 100, 100, 100, 100, 200];
foreach ($column_widths as $width) {
    echo '<Column ss:Width="' . $width . '"/>' . "\n";
}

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
    'จำนวนเงินหัก',
    'จำนวนเงินสุทธิ',
    'ประเภทการหัก',
    'หมายเหตุการหัก',
    'สถานะ',
    'รายละเอียดเพิ่มเติม',
    'สร้างโดย',
    'วันที่สร้าง',
    'วันที่อัปเดต'
];

// Header row
echo '<Row>' . "\n";
foreach ($headers as $header) {
    echo '<Cell ss:StyleID="Header"><Data ss:Type="String">' . encodeForExcel($header) . '</Data></Cell>' . "\n";
}
echo '</Row>' . "\n";

// Data rows
$sequence = 1;
foreach ($expenses as $expense) {
    // Get receipts for this expense
    $receipt_query = "
        SELECT
            rn.receipt_number,
            rn.amount,
            rn.deduction_amount,
            rn.deduction_type,
            rn.deduction_notes
        FROM receipt_numbers rn
        WHERE rn.expense_id = ?
        ORDER BY rn.receipt_number
    ";

    $receipt_stmt = $db->prepare($receipt_query);
    $receipt_stmt->execute([$expense['id']]);
    $receipts = $receipt_stmt->fetchAll();

    if (empty($receipts)) {
        // Expense without receipts - show expense data only
        echo '<Row>' . "\n";

        // Sequence
        echo '<Cell ss:StyleID="Number"><Data ss:Type="Number">' . $sequence++ . '</Data></Cell>' . "\n";

        // Basic expense data
        echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($expense['exno']) . '</Data></Cell>' . "\n";
        echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($expense['job_open_date']) . '</Data></Cell>' . "\n";
        echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($expense['bookingno']) . '</Data></Cell>' . "\n";
        echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($expense['item_name']) . '</Data></Cell>' . "\n";
        echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($expense['customer_name']) . '</Data></Cell>' . "\n";
        echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($expense['driver_name']) . '</Data></Cell>' . "\n";
        echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($expense['containerno']) . '</Data></Cell>' . "\n";
        echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($expense['vehicle_plate']) . '</Data></Cell>' . "\n";
        echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($expense['payment_account_no']) . '</Data></Cell>' . "\n";
        echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($expense['requester']) . '</Data></Cell>' . "\n";
        echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($expense['receiver']) . '</Data></Cell>' . "\n";
        echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($expense['payer']) . '</Data></Cell>' . "\n";
        echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($expense['withdrawal_date']) . '</Data></Cell>' . "\n";
        echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($expense['transfer_no']) . '</Data></Cell>' . "\n";

        // Amounts
        echo '<Cell ss:StyleID="Number"><Data ss:Type="Number">' . ($expense['transfer_amount'] ?: 0) . '</Data></Cell>' . "\n";
        echo '<Cell ss:StyleID="Number"><Data ss:Type="Number">' . ($expense['total_amount'] ?: 0) . '</Data></Cell>' . "\n";

        // Empty receipt fields
        echo '<Cell ss:StyleID="Data"><Data ss:Type="String">-</Data></Cell>' . "\n"; // Receipt number
        echo '<Cell ss:StyleID="Number"><Data ss:Type="Number">0</Data></Cell>' . "\n"; // Receipt amount
        echo '<Cell ss:StyleID="Number"><Data ss:Type="Number">0</Data></Cell>' . "\n"; // Deduction amount
        echo '<Cell ss:StyleID="Number"><Data ss:Type="Number">0</Data></Cell>' . "\n"; // Net amount
        echo '<Cell ss:StyleID="Data"><Data ss:Type="String">-</Data></Cell>' . "\n"; // Deduction type
        echo '<Cell ss:StyleID="Data"><Data ss:Type="String">-</Data></Cell>' . "\n"; // Deduction notes

        // Status
        $status_thai = [
            'pending' => 'รอดำเนินการ',
            'verified' => 'ตรวจสอบแล้ว',
            'reviewed' => 'อนุมัติแล้ว',
            'rejected' => 'ปฏิเสธ',
            'returned' => 'ส่งคืน'
        ];
        echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($status_thai[$expense['status']] ?? $expense['status']) . '</Data></Cell>' . "\n";

        echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($expense['additional_details']) . '</Data></Cell>' . "\n";
        echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($expense['created_by_name']) . '</Data></Cell>' . "\n";
        echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($expense['created_at']) . '</Data></Cell>' . "\n";
        echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($expense['updated_at']) . '</Data></Cell>' . "\n";

        echo '</Row>' . "\n";
    } else {
        // Expense with receipts - show expense data on first receipt row
        $first_expense_row = true;

        foreach ($receipts as $receipt) {
            echo '<Row>' . "\n";

            if ($first_expense_row) {
                // Sequence
                echo '<Cell ss:StyleID="Number"><Data ss:Type="Number">' . $sequence++ . '</Data></Cell>' . "\n";

                // Basic expense data
                echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($expense['exno']) . '</Data></Cell>' . "\n";
                echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($expense['job_open_date']) . '</Data></Cell>' . "\n";
                echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($expense['bookingno']) . '</Data></Cell>' . "\n";
                echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($expense['item_name']) . '</Data></Cell>' . "\n";
                echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($expense['customer_name']) . '</Data></Cell>' . "\n";
                echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($expense['driver_name']) . '</Data></Cell>' . "\n";
                echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($expense['containerno']) . '</Data></Cell>' . "\n";
                echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($expense['vehicle_plate']) . '</Data></Cell>' . "\n";
                echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($expense['payment_account_no']) . '</Data></Cell>' . "\n";
                echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($expense['requester']) . '</Data></Cell>' . "\n";
                echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($expense['receiver']) . '</Data></Cell>' . "\n";
                echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($expense['payer']) . '</Data></Cell>' . "\n";
                echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($expense['withdrawal_date']) . '</Data></Cell>' . "\n";
                echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($expense['transfer_no']) . '</Data></Cell>' . "\n";

                // Amounts
                echo '<Cell ss:StyleID="Number"><Data ss:Type="Number">' . ($expense['transfer_amount'] ?: 0) . '</Data></Cell>' . "\n";
                echo '<Cell ss:StyleID="Number"><Data ss:Type="Number">' . ($expense['total_amount'] ?: 0) . '</Data></Cell>' . "\n";

                $first_expense_row = false;
            } else {
                // Empty cells for subsequent receipt rows
                for ($i = 0; $i < 17; $i++) {
                    echo '<Cell ss:StyleID="Data"><Data ss:Type="String"></Data></Cell>' . "\n";
                }
            }

            // Receipt data
            echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($receipt['receipt_number']) . '</Data></Cell>' . "\n";
            echo '<Cell ss:StyleID="Number"><Data ss:Type="Number">' . ($receipt['amount'] ?: 0) . '</Data></Cell>' . "\n";
            echo '<Cell ss:StyleID="Number"><Data ss:Type="Number">' . ($receipt['deduction_amount'] ?: 0) . '</Data></Cell>' . "\n";

            // Net amount (receipt amount - deduction amount)
            $net_amount = ($receipt['amount'] ?: 0) - ($receipt['deduction_amount'] ?: 0);
            echo '<Cell ss:StyleID="Number"><Data ss:Type="Number">' . $net_amount . '</Data></Cell>' . "\n";

            echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($receipt['deduction_type']) . '</Data></Cell>' . "\n";
            echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($receipt['deduction_notes']) . '</Data></Cell>' . "\n";

            if ($first_expense_row) {
                // Status and other fields only on first row
                $status_thai = [
                    'pending' => 'รอดำเนินการ',
                    'verified' => 'ตรวจสอบแล้ว',
                    'reviewed' => 'อนุมัติแล้ว',
                    'rejected' => 'ปฏิเสธ',
                    'returned' => 'ส่งคืน'
                ];
                echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($status_thai[$expense['status']] ?? $expense['status']) . '</Data></Cell>' . "\n";

                echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($expense['additional_details']) . '</Data></Cell>' . "\n";
                echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($expense['created_by_name']) . '</Data></Cell>' . "\n";
                echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($expense['created_at']) . '</Data></Cell>' . "\n";
                echo '<Cell ss:StyleID="Data"><Data ss:Type="String">' . encodeForExcel($expense['updated_at']) . '</Data></Cell>' . "\n";
            } else {
                // Empty cells for subsequent rows
                for ($i = 0; $i < 5; $i++) {
                    echo '<Cell ss:StyleID="Data"><Data ss:Type="String"></Data></Cell>' . "\n";
                }
            }

            echo '</Row>' . "\n";
        }
    }
}

echo '</Table>' . "\n";
echo '</Worksheet>' . "\n";
echo '</Workbook>' . "\n";
?>

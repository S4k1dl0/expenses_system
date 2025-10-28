<?php
session_start();
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/ImageUploadHelper.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit();
}

// Check if user has permission to create expenses (report_viewer cannot create)
if ($_SESSION['role'] === 'report_viewer') {
    header('Location: ../dashboard.php?error=access_denied');
    exit();
}

$database = new Database();
$db = $database->getConnection();

// Get user info
$stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch();

if (!$user || !$user['is_active']) {
    session_destroy();
    header('Location: ../login.php');
    exit();
}

$error = '';
$success = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Generate expense number
        $expense_number = generateExpenseNumber($db);
        
        // Validate required fields
        $required_fields = ['job_open_date', 'withdrawal_date'];
        foreach ($required_fields as $field) {
            if (empty($_POST[$field])) {
                throw new Exception("Field '$field' is required.");
            }
        }
        
        // Validate dates
        $job_open_date = $_POST['job_open_date'];
        $withdrawal_date = $_POST['withdrawal_date'];
        
        if (!strtotime($job_open_date)) {
            throw new Exception("Invalid job open date.");
        }
        
        if (!strtotime($withdrawal_date)) {
            throw new Exception("Invalid withdrawal date.");
        }
        
        // Check withdrawal date is not more than 1 month in the past
        $one_month_ago = date('Y-m-d', strtotime('-1 month'));
        if ($withdrawal_date < $one_month_ago) {
            throw new Exception("Withdrawal date cannot be more than 1 month in the past.");
        }

        // Handle new item creation
        $item_id = $_POST['item_id'] ?? null;
        if (!empty($_POST['new_item']) && trim($_POST['new_item']) !== '') {
            $stmt = $db->prepare("INSERT INTO items (name, description, created_by) VALUES (?, ?, ?)");
            $stmt->execute([trim($_POST['new_item']), 'Added from expense form', $user['id']]);
            $item_id = $db->lastInsertId();

            logActivity(
                $db,
                $user['id'],
                'create',
                'items',
                $item_id,
                'Created new item: ' . $_POST['new_item'],
                $_SERVER['REMOTE_ADDR'] ?? '',
                $_SERVER['HTTP_USER_AGENT'] ?? ''
            );
        }

        // Handle new customer creation
        $customer_id = $_POST['customer_id'] ?? null;

        // Convert empty string to null for database compatibility
        if (empty($customer_id) || $customer_id === '') {
            $customer_id = null;
        }

        if (!empty($_POST['new_customer']) && trim($_POST['new_customer']) !== '') {
            $stmt = $db->prepare("INSERT INTO customers (name, created_by) VALUES (?, ?)");
            $stmt->execute([trim($_POST['new_customer']), $user['id']]);
            $customer_id = $db->lastInsertId();

            logActivity(
                $db,
                $user['id'],
                'create',
                'customers',
                $customer_id,
                'Created new customer: ' . $_POST['new_customer'],
                $_SERVER['REMOTE_ADDR'] ?? '',
                $_SERVER['HTTP_USER_AGENT'] ?? ''
            );
        }

        // Handle file uploads
        $transfer_slip_image = '';
        $receipt_images = [];
        
        // Upload transfer slip with compression
        if (isset($_FILES['transfer_slip']) && $_FILES['transfer_slip']['error'] === UPLOAD_ERR_OK) {
            $upload_result = ImageUploadHelper::uploadTransferSlip($_FILES['transfer_slip']);
            if ($upload_result['success']) {
                $transfer_slip_image = $upload_result['filename'];

                // Log compression results
                error_log("Transfer slip compressed: {$upload_result['filename']} - " .
                         "Original: " . ImageCompressor::formatFileSize($upload_result['original_size']) .
                         ", Compressed: " . ImageCompressor::formatFileSize($upload_result['compressed_size']) .
                         " (Saved {$upload_result['compression_ratio']}%)");
            } else {
                throw new Exception("Transfer slip upload error: " . $upload_result['error']);
            }
        }
        
        // Upload receipt images and prepare receipt data
        $receipt_data = [];
        if (isset($_FILES['receipts']) && is_array($_FILES['receipts']['tmp_name'])) {
            foreach ($_FILES['receipts']['tmp_name'] as $key => $tmp_name) {
                if ($_FILES['receipts']['error'][$key] === UPLOAD_ERR_OK && !empty($tmp_name)) {
                    $file = [
                        'tmp_name' => $tmp_name,
                        'name' => $_FILES['receipts']['name'][$key],
                        'size' => $_FILES['receipts']['size'][$key],
                        'error' => $_FILES['receipts']['error'][$key],
                        'type' => $_FILES['receipts']['type'][$key]
                    ];

                    $receipt_number = isset($_POST['receipt_numbers']) && isset($_POST['receipt_numbers'][$key]) ? trim($_POST['receipt_numbers'][$key]) : '';
                    $upload_result = ImageUploadHelper::uploadReceiptImage($file, $receipt_number);

                    if ($upload_result['success']) {
                        $receipt_amount = isset($_POST['receipt_amounts']) && isset($_POST['receipt_amounts'][$key]) ? floatval($_POST['receipt_amounts'][$key]) : 0.00;
                        $receipt_description = isset($_POST['receipt_descriptions']) && isset($_POST['receipt_descriptions'][$key]) ? trim($_POST['receipt_descriptions'][$key]) : '';

                        $receipt_data[] = [
                            'filename' => $upload_result['filename'],
                            'receipt_number' => $receipt_number,
                            'amount' => $receipt_amount,
                            'description' => $receipt_description
                        ];

                        $receipt_images[] = [
                            'filename' => $upload_result['filename'],
                            'receipt_no' => $receipt_number
                        ];

                        // Log compression results
                        error_log("Receipt compressed: {$upload_result['filename']} - " .
                                 "Original: " . ImageCompressor::formatFileSize($upload_result['original_size']) .
                                 ", Compressed: " . ImageCompressor::formatFileSize($upload_result['compressed_size']) .
                                 " (Saved {$upload_result['compression_ratio']}%)");
                    } else {
                        error_log('Receipt upload error: ' . $upload_result['error']);
                    }
                }
            }
        }

        // Calculate total amount from receipts
        $total_amount = array_sum(array_column($receipt_data, 'amount'));

        // Validate transfer amount equals receipt total
        $transfer_amount = floatval($_POST['transfer_amount'] ?? 0);
        if (abs($transfer_amount - $total_amount) > 0.01) { // Allow 0.01 difference for floating point precision
            throw new Exception("Transfer Amount (" . number_format($transfer_amount, 2) . " บาท) must equal Receipt Total (" . number_format($total_amount, 2) . " บาท). Please check your amounts.");
        }
        
        // Get driver details if driver is selected
        $vehicle_plate = $_POST['vehicle_plate'] ?? '';
        $payment_account_no = $_POST['payment_account_no'] ?? '';
        $requester = $_POST['requester'] ?? '';
        $receiver = $_POST['receiver'] ?? '';
        
        if (!empty($_POST['driver_id'])) {
            $stmt = $db->prepare("SELECT vehicle_plate, payment_account_no, name FROM drivers WHERE id = ?");
            $stmt->execute([$_POST['driver_id']]);
            $driver = $stmt->fetch();
            
            if ($driver) {
                $vehicle_plate = $driver['vehicle_plate'];
                $payment_account_no = $driver['payment_account_no'];
                $requester = $driver['name'];
                $receiver = $driver['name'];
            }
        }
        
        // Insert expense record with duplicate handling
        try {
            $stmt = $db->prepare("
                INSERT INTO expenses (
                    sequence, exno, bookingno, job_open_date, item_id, customer_id,
                    containerno, driver_id, vehicle_plate, payment_account_no,
                    additional_details, requester, receiver, payer, withdrawal_date,
                    transfer_no, transfer_amount, total_amount, transfer_slip_image, receipt_images, created_by
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $expense_number['sequence'],
                $expense_number['exno'],
                $_POST['bookingno'] ?? '',
                $job_open_date,
                $item_id,
                $customer_id,
                $_POST['containerno'] ?? '',
                !empty($_POST['driver_id']) ? $_POST['driver_id'] : null,
                $vehicle_plate,
                $payment_account_no,
                $_POST['additional_details'] ?? '',
                $requester,
                $receiver,
                $user['full_name'], // payer is the logged-in user
                $withdrawal_date,
                $_POST['transfer_no'] ?? '',
                $transfer_amount,
                $total_amount,
                $transfer_slip_image,
                json_encode($receipt_images),
                $user['id']
            ]);
        } catch (PDOException $e) {
            // If duplicate expense number, try to generate a new one
            if ($e->getCode() == 23000 && strpos($e->getMessage(), 'exno') !== false) {
                // Generate new expense number with timestamp
                $timestamp_suffix = substr(time(), -3);
                $new_sequence = $expense_number['sequence'] . $timestamp_suffix;
                $new_exno = date('Ymd') . '-' . $new_sequence;

                $stmt->execute([
                    $new_sequence,
                    $new_exno,
                    $_POST['bookingno'] ?? '',
                    $job_open_date,
                    $item_id,
                    $customer_id,
                    $_POST['containerno'] ?? '',
                    !empty($_POST['driver_id']) ? $_POST['driver_id'] : null,
                    $vehicle_plate,
                    $payment_account_no,
                    $_POST['additional_details'] ?? '',
                    $requester,
                    $receiver,
                    $user['full_name'], // payer is the logged-in user
                    $withdrawal_date,
                    $_POST['transfer_no'] ?? '',
                    $transfer_amount,
                    $total_amount,
                    $transfer_slip_image,
                    json_encode($receipt_images),
                    $user['id']
                ]);
            } else {
                throw $e; // Re-throw if it's not a duplicate exno error
            }
        }
        
        $expense_id = $db->lastInsertId();

        // Insert receipt numbers into separate table
        if (!empty($receipt_data)) {
            $stmt = $db->prepare("
                INSERT INTO receipt_numbers (expense_id, receipt_number, amount, description, receipt_image, created_by)
                VALUES (?, ?, ?, ?, ?, ?)
            ");

            foreach ($receipt_data as $receipt) {
                $stmt->execute([
                    $expense_id,
                    $receipt['receipt_number'],
                    $receipt['amount'],
                    $receipt['description'],
                    $receipt['filename'],
                    $user['id']
                ]);
            }
        }

        // Log the activity
        logActivity(
            $db,
            $user['id'],
            'create',
            'expenses',
            $expense_id,
            'Created new expense: ' . $expense_number['exno'] . ' with ' . count($receipt_data) . ' receipts, total amount: ' . number_format($total_amount, 2),
            $_SERVER['REMOTE_ADDR'],
            $_SERVER['HTTP_USER_AGENT']
        );
        
        redirectWithMessage('../expenses/view.php?id=' . $expense_id, 'Expense created successfully!', 'success');
        
    } catch (Exception $e) {
        $error = $e->getMessage();
        error_log('Expense creation error: ' . $e->getMessage());
    }
}

// Get dropdown data
$items = $db->query("SELECT id, name FROM items WHERE is_active = 1 ORDER BY name")->fetchAll();
$customers = $db->query("SELECT id, name FROM customers WHERE is_active = 1 ORDER BY name")->fetchAll();
$drivers = $db->query("SELECT id, name, vehicle_plate, payment_account_no FROM drivers WHERE is_active = 1 ORDER BY name")->fetchAll();

// Get selected names for form repopulation
$selected_item_name = '';
$selected_customer_name = '';
$selected_driver_name = '';

if (!empty($_POST['item_id'])) {
    $stmt = $db->prepare("SELECT name FROM items WHERE id = ?");
    $stmt->execute([$_POST['item_id']]);
    $item = $stmt->fetch();
    $selected_item_name = $item ? $item['name'] : '';
}

if (!empty($_POST['customer_id'])) {
    $stmt = $db->prepare("SELECT name FROM customers WHERE id = ?");
    $stmt->execute([$_POST['customer_id']]);
    $customer = $stmt->fetch();
    $selected_customer_name = $customer ? $customer['name'] : '';
}

if (!empty($_POST['driver_id'])) {
    $stmt = $db->prepare("SELECT name FROM drivers WHERE id = ?");
    $stmt->execute([$_POST['driver_id']]);
    $driver = $stmt->fetch();
    $selected_driver_name = $driver ? $driver['name'] : '';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Expense - Expenses Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
    <meta name="csrf-token" content="<?php echo generateCSRFToken(); ?>">
    <style>
        /* Receipt number and transfer number validation styling */
        .receipt-number-input.is-invalid,
        #transfer_no.is-invalid {
            border-color: #dc3545;
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 12 12' width='12' height='12' fill='none' stroke='%23dc3545'%3e%3ccircle cx='6' cy='6' r='4.5'/%3e%3cpath d='m5.8 3.6h.4L6 6.5z'/%3e%3ccircle cx='6' cy='8.2' r='.6' fill='%23dc3545' stroke='none'/%3e%3c/svg%3e");
            background-repeat: no-repeat;
            background-position: right calc(0.375em + 0.1875rem) center;
            background-size: calc(0.75em + 0.375rem) calc(0.75em + 0.375rem);
        }

        .receipt-number-input.is-valid,
        #transfer_no.is-valid {
            border-color: #198754;
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 8 8'%3e%3cpath fill='%23198754' d='m2.3 6.73.94-.94 1.93 1.93 3.53-3.53.94.94L4.16 9.66z'/%3e%3c/svg%3e");
            background-repeat: no-repeat;
            background-position: right calc(0.375em + 0.1875rem) center;
            background-size: calc(0.75em + 0.375rem) calc(0.75em + 0.375rem);
        }

        .invalid-feedback {
            display: block;
            width: 100%;
            margin-top: 0.25rem;
            font-size: 0.875em;
            color: #dc3545;
        }

        .valid-feedback {
            display: block;
            width: 100%;
            margin-top: 0.25rem;
            font-size: 0.875em;
            color: #198754;
        }

        /* Submit button disabled state */
        .btn:disabled {
            opacity: 0.65;
            cursor: not-allowed;
        }

        /* Receipt number and transfer number checking indicator */
        .receipt-number-checking,
        #transfer_no.transfer-number-checking {
            position: relative;
        }

        .receipt-number-checking::after {
            content: '';
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            width: 16px;
            height: 16px;
            border: 2px solid #f3f3f3;
            border-top: 2px solid #007bff;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            0% { transform: translateY(-50%) rotate(0deg); }
            100% { transform: translateY(-50%) rotate(360deg); }
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <?php include '../includes/navbar.php'; ?>

    <div class="container-fluid mt-4">
        <div class="row">
            <div class="col-12">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h1><i class="fas fa-plus me-2"></i>Create New Expense เพิ่มค่าใช้จ่าย</h1>
                    <a href="../dashboard.php" class="btn btn-secondary">
                        <i class="fas fa-arrow-left me-1"></i>Back to Dashboard
                    </a>
                </div>

                <?php if ($error): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        <?php echo htmlspecialchars($error); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <form method="POST" enctype="multipart/form-data" class="expense-form">
                    <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                    
                    <!-- Basic Information -->
                    <div class="form-section">
                        <h4 class="section-title">Basic Information</h4>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="bookingno" class="form-label">Booking NO / BL</label>
                                    <input type="text" class="form-control" id="bookingno" name="bookingno"
                                           value="<?php echo htmlspecialchars($_POST['bookingno'] ?? ''); ?>">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="job_open_date" class="form-label">Job Open Date วันที่ทำรายการ  <span class="text-danger">*</span></label>
                                    <input type="date" class="form-control" id="job_open_date" name="job_open_date" 
                                           value="<?php echo $_POST['job_open_date'] ?? date('Y-m-d'); ?>" required>
                                </div>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="item_input" class="form-label">Item รายการ <span class="text-danger">*</span></label>
                                    <div class="datalist-container">
                                        <div class="input-group">
                                            <input type="text" class="form-control" id="item_input"
                                                   list="item_list" placeholder="Search or type new item..."
                                                   autocomplete="off" value="<?php echo ($_POST['item_id'] ?? '') ? htmlspecialchars($selected_item_name ?? '') : ''; ?>" required>
                                            <button class="btn btn-outline-primary" type="button" id="add_new_item_btn">
                                                <i class="fas fa-plus"></i> Add New
                                            </button>
                                        </div>
                                        <datalist id="item_list">
                                            <?php foreach ($items as $item): ?>
                                                <option value="<?php echo htmlspecialchars($item['name']); ?>"
                                                        data-id="<?php echo $item['id']; ?>">
                                                    <?php echo htmlspecialchars($item['name']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </datalist>
                                        <input type="hidden" id="item_id" name="item_id" value="<?php echo $_POST['item_id'] ?? ''; ?>">
                                        <input type="hidden" id="new_item" name="new_item" value="">
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="customer_input" class="form-label">Customer ลูกค้า</label>
                                    <div class="datalist-container">
                                        <div class="input-group">
                                            <input type="text" class="form-control" id="customer_input"
                                                   list="customer_list" placeholder="Search or type new customer..."
                                                   autocomplete="off" value="<?php echo ($_POST['customer_id'] ?? '') ? htmlspecialchars($selected_customer_name ?? '') : ''; ?>">
                                            <button class="btn btn-outline-primary" type="button" id="add_new_customer_btn">
                                                <i class="fas fa-plus"></i> Add New
                                            </button>
                                        </div>
                                        <datalist id="customer_list">
                                            <?php foreach ($customers as $customer): ?>
                                                <option value="<?php echo htmlspecialchars($customer['name']); ?>"
                                                        data-id="<?php echo $customer['id']; ?>">
                                                    <?php echo htmlspecialchars($customer['name']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </datalist>
                                        <input type="hidden" id="customer_id" name="customer_id" value="<?php echo $_POST['customer_id'] ?? ''; ?>">
                                        <input type="hidden" id="new_customer" name="new_customer" value="">
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label for="containerno" class="form-label">Container NO</label>
                            <input type="text" class="form-control" id="containerno" name="containerno"
                                   value="<?php echo htmlspecialchars($_POST['containerno'] ?? ''); ?>">
                        </div>
                    </div>

                    <!-- Driver Information -->
                    <div class="form-section">
                        <h4 class="section-title">Driver & Vehicle Information</h4>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="driver_input" class="form-label">Driver คนขับ <span class="text-danger">*</span></label>
                                    <div class="datalist-container">
                                        <input type="text" class="form-control" id="driver_input"
                                               list="driver_list" placeholder="Search driver..."
                                               autocomplete="off" value="<?php echo ($_POST['driver_id'] ?? '') ? htmlspecialchars($selected_driver_name ?? '') : ''; ?>">
                                        <datalist id="driver_list">
                                            <?php foreach ($drivers as $driver): ?>
                                                <option value="<?php echo htmlspecialchars($driver['name']); ?>"
                                                        data-id="<?php echo $driver['id']; ?>"
                                                        data-vehicle="<?php echo htmlspecialchars($driver['vehicle_plate']); ?>"
                                                        data-account="<?php echo htmlspecialchars($driver['payment_account_no']); ?>">
                                                    <?php echo htmlspecialchars($driver['name']); ?>
                                                    <?php if (!empty($driver['vehicle_plate'])): ?>
                                                        - <?php echo htmlspecialchars($driver['vehicle_plate']); ?>
                                                    <?php endif; ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </datalist>
                                        <input type="hidden" id="driver_id" name="driver_id" value="<?php echo $_POST['driver_id'] ?? ''; ?>">
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="vehicle_plate" class="form-label">Vehicle Plate ทะเบียนรถ</label>
                                    <input type="text" class="form-control" id="vehicle_plate" name="vehicle_plate" 
                                           value="<?php echo htmlspecialchars($_POST['vehicle_plate'] ?? ''); ?>" readonly>
                                </div>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="payment_account_no" class="form-label">Payment Account Number เลขที่บัญชี</label>
                                    <input type="text" class="form-control" id="payment_account_no" name="payment_account_no" 
                                           value="<?php echo htmlspecialchars($_POST['payment_account_no'] ?? ''); ?>" readonly>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="additional_details" class="form-label">Additional Details รายละเอียดเพิ่มเติม</label>
                                    <input type="text" class="form-control" id="additional_details" name="additional_details"
                                           value="<?php echo htmlspecialchars($_POST['additional_details'] ?? ''); ?>">
                                </div>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="requester" class="form-label">Requester ผู้ขอเบิก</label>
                                    <input type="text" class="form-control" id="requester" name="requester" 
                                           value="<?php echo htmlspecialchars($_POST['requester'] ?? ''); ?>" readonly>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="receiver" class="form-label">Receiver ผู้รับเงิน</label>
                                    <input type="text" class="form-control" id="receiver" name="receiver" 
                                           value="<?php echo htmlspecialchars($_POST['receiver'] ?? ''); ?>" readonly>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="payer" class="form-label">Payer ผู้จ่ายเงิน</label>
                                    <input type="text" class="form-control" id="payer" name="payer" 
                                           value="<?php echo htmlspecialchars($user['full_name']); ?>" readonly>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Payment Information -->
                    <div class="form-section">
                        <h4 class="section-title">Payment Information</h4>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="withdrawal_date" class="form-label">Withdrawal Date วันที่เบิก<span class="text-danger">*</span></label>
                                    <input type="date" class="form-control" id="withdrawal_date" name="withdrawal_date" 
                                           value="<?php echo $_POST['withdrawal_date'] ?? date('Y-m-d'); ?>" 
                                           min="<?php echo date('Y-m-d', strtotime('-1 month')); ?>" 
                                           max="<?php echo date('Y-m-d'); ?>" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="transfer_no" class="form-label">Transfer Number เลขใบโอน <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="transfer_no" name="transfer_no"
                                           value="<?php echo htmlspecialchars($_POST['transfer_no'] ?? ''); ?>" required>
                                    <div class="invalid-feedback"></div>
                                    <div class="valid-feedback"></div>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="transfer_amount" class="form-label">Transfer Amount ยอดเงินที่โอน (บาท) *</label>
                                    <input type="number" class="form-control" id="transfer_amount" name="transfer_amount"
                                           step="0.01" min="0" placeholder="0.00"
                                           value="<?php echo htmlspecialchars($_POST['transfer_amount'] ?? ''); ?>" required>
                                    <div class="form-text">ยอดเงินที่โอนจริง เพื่อเปรียบเทียบกับยอดรวมใบเสร็จ</div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Receipt Total Comparison</label>
                                    <div class="card">
                                        <div class="card-body p-2">
                                            <div class="row text-center">
                                                <div class="col-6">
                                                    <small class="text-muted">Transfer Amount</small>
                                                    <div id="display-transfer-amount" class="fw-bold text-primary">0.00</div>
                                                </div>
                                                <div class="col-6">
                                                    <small class="text-muted">Receipt Total</small>
                                                    <div id="display-receipt-total" class="fw-bold text-success">0.00</div>
                                                </div>
                                            </div>
                                            <div class="mt-2">
                                                <div id="amount-comparison" class="text-center">
                                                    <small class="text-muted">Enter amounts to compare</small>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- File Uploads -->
                    <div class="form-section">
                        <h4 class="section-title">Document Uploads ใบเสร็จและใบโอน </h4>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="transfer_slip" class="form-label">Transfer Slip Image ใบโอน <span class="text-danger">*</span></label>
                                    <input type="file" class="form-control" id="transfer_slip" name="transfer_slip"
                                           accept="image/*,.pdf" required>
                                    <div class="form-text">Accepted formats: JPG, PNG, PDF (Max: 5MB)</div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="receipts" class="form-label">Receipt Images ใบเสร็จ <span class="text-danger">*</span></label>
                                    <input type="file" class="form-control" id="receipts" name="receipts[]"
                                           accept="image/*,.pdf" multiple required>
                                    <div class="form-text">You can select multiple files เลขที่ใบโอนจะแสดงตามจำนวน</div>
                                </div>
                            </div>
                        </div>
                        
                        <div id="receipt-numbers-container" class="d-none">
                            <h6>Receipt Details</h6>
                            <div class="alert alert-info">
                                <small><i class="fas fa-info-circle"></i> กรอกรายละเอียดสำหรับแต่ละใบเสร็จ</small>
                            </div>
                            <div id="receipt-numbers"></div>
                            <div class="mt-3">
                                <strong>Total Amount: <span id="total-amount">0.00</span> บาท</strong>
                            </div>
                        </div>
                    </div>

                    <!-- Submit Buttons -->
                    <div class="form-section">
                        <div class="d-flex justify-content-between">
                            <button type="button" class="btn btn-outline-warning" onclick="resetForm()">
                                <i class="fas fa-undo me-1"></i>Reset Form
                            </button>
                            <div class="d-flex gap-2">
                                <a href="../index.php" class="btn btn-secondary">
                                    <i class="fas fa-times me-1"></i>Cancel
                                </a>
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-save me-1"></i>Create Expense
                                </button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/expense-form.js"></script>
</body>
</html>

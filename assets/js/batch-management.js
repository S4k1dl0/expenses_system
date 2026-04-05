/**
 * Batch Management JavaScript Functions
 * สำหรับการจัดการ batch status และการ reset รายการ
 */

// Global variables
let batchResetModal;

// Initialize when document is ready
$(document).ready(function() {
    // Initialize modals if they exist
    if ($('#batchResetModal').length) {
        batchResetModal = new bootstrap.Modal(document.getElementById('batchResetModal'));
    }
    
    // Initialize tooltips
    $('[data-bs-toggle="tooltip"]').tooltip();
});

/**
 * Reset single expense from pending to checked
 */
function resetExpenseStatus(expenseId, expenseNo) {
    if (!confirm(`คุณต้องการเปลี่ยนสถานะของ ${expenseNo} จาก 'pending' เป็น 'checked' หรือไม่?\n\nการดำเนินการนี้จะทำให้รายการสามารถถูกนำไปทำ batch ใหม่ได้`)) {
        return;
    }

    // Show loading
    showLoading('กำลังเปลี่ยนสถานะ...');

    $.ajax({
        url: '/api/reset_batch_status.php',
        method: 'POST',
        data: {
            action: 'reset_single_expense',
            expense_id: expenseId
        },
        success: function(response) {
            hideLoading();
            if (response.success) {
                showAlert('success', response.message);
                // Refresh the page or update the UI
                setTimeout(() => {
                    location.reload();
                }, 1500);
            } else {
                showAlert('error', response.error || 'เกิดข้อผิดพลาดในการเปลี่ยนสถานะ');
            }
        },
        error: function(xhr) {
            hideLoading();
            const response = xhr.responseJSON || {};
            showAlert('error', response.error || 'เกิดข้อผิดพลาดในการเชื่อมต่อ');
        }
    });
}

/**
 * Reset all expenses in a batch
 */
function resetBatchExpenses(batchId, pendingCount) {
    if (!confirm(`คุณต้องการเปลี่ยนสถานะของรายการทั้งหมด ${pendingCount} รายการใน batch ${batchId} จาก 'pending' เป็น 'checked' หรือไม่?\n\nการดำเนินการนี้จะทำให้รายการเหล่านี้สามารถถูกนำไปทำ batch ใหม่ได้`)) {
        return;
    }

    // Show loading
    showLoading('กำลังเปลี่ยนสถานะรายการทั้งหมด...');

    $.ajax({
        url: '/api/reset_batch_status.php',
        method: 'POST',
        data: {
            action: 'reset_batch_expenses',
            batch_id: batchId
        },
        success: function(response) {
            hideLoading();
            if (response.success) {
                showAlert('success', response.message);
                // Refresh the page or update the UI
                setTimeout(() => {
                    location.reload();
                }, 1500);
            } else {
                showAlert('error', response.error || 'เกิดข้อผิดพลาดในการเปลี่ยนสถานะ');
            }
        },
        error: function(xhr) {
            hideLoading();
            const response = xhr.responseJSON || {};
            showAlert('error', response.error || 'เกิดข้อผิดพลาดในการเชื่อมต่อ');
        }
    });
}

/**
 * Show loading overlay
 */
function showLoading(message = 'กำลังประมวลผล...') {
    if ($('#loadingOverlay').length === 0) {
        $('body').append(`
            <div id="loadingOverlay" class="position-fixed top-0 start-0 w-100 h-100 d-flex justify-content-center align-items-center" 
                 style="background: rgba(0,0,0,0.5); z-index: 9999;">
                <div class="bg-white p-4 rounded shadow text-center">
                    <div class="spinner-border text-primary mb-3" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <div>${message}</div>
                </div>
            </div>
        `);
    } else {
        $('#loadingOverlay').show();
        $('#loadingOverlay .text-center div:last-child').text(message);
    }
}

/**
 * Hide loading overlay
 */
function hideLoading() {
    $('#loadingOverlay').hide();
}

/**
 * Show alert message
 */
function showAlert(type, message) {
    const alertClass = type === 'success' ? 'alert-success' : 'alert-danger';
    const iconClass = type === 'success' ? 'fa-check-circle' : 'fa-exclamation-triangle';
    
    const alertHtml = `
        <div class="alert ${alertClass} alert-dismissible fade show" role="alert">
            <i class="fas ${iconClass} me-2"></i>
            ${message}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    `;
    
    // Add to alert container if exists, otherwise prepend to body
    if ($('#alertContainer').length) {
        $('#alertContainer').html(alertHtml);
    } else {
        $('body').prepend(alertHtml);
    }
    
    // Auto-hide success alerts after 5 seconds
    if (type === 'success') {
        setTimeout(() => {
            $('.alert-success').fadeOut();
        }, 5000);
    }
}

/**
 * Format number with Thai locale
 */
function formatNumber(number, decimals = 2) {
    return new Intl.NumberFormat('th-TH', {
        minimumFractionDigits: decimals,
        maximumFractionDigits: decimals
    }).format(number);
}

/**
 * Format currency in Thai Baht
 */
function formatCurrency(amount) {
    return '฿' + formatNumber(amount, 2);
}

/**
 * Confirm admin action with enhanced dialog
 */
function confirmAdminAction(title, message) {
    return confirm(`🔐 Admin Action Required\n\n${title}\n\n${message}\n\nคุณแน่ใจหรือไม่ที่จะดำเนินการต่อ?`);
}

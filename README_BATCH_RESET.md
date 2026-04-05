# 🔄 Batch Status Reset Feature

## 📖 Overview

ฟีเจอร์ **Batch Status Reset** ถูกพัฒนาขึ้นเพื่อแก้ไขปัญหาที่รายการค่าใช้จ่ายติดอยู่ในสถานะ `pending` หลังจากการทำ batch processing แล้ว ทำให้ไม่สามารถนำรายการเหล่านั้นมาทำ batch ใหม่ได้

## 🎯 Problem Statement

### ปัญหาที่เกิดขึ้น:
1. **Workflow ปกติ**: `open` → `checked` → `pending` → `success`
2. **ปัญหา**: รายการที่มีสถานะ `pending` ไม่สามารถถูกเลือกสำหรับ batch ใหม่ได้
3. **ผลกระทบ**: สิทธิ์ Verification ไม่สามารถทำ batch ใหม่กับรายการเหล่านี้ได้

### สาเหตุ:
- ระบบ batch creation ตรวจสอบเฉพาะรายการที่มีสถานะ `checked` เท่านั้น
- รายการที่ผ่านการ batch แล้วจะมีสถานะ `pending` และมี `batch_verification_id` หรือ `batch_review_id`

## ✅ Solution

### ฟีเจอร์ที่พัฒนา:
1. **Admin Batch Management Page** (`admin/batch_management.php`)
2. **Batch Reset API** (`api/reset_batch_status.php`)
3. **Dashboard Integration** (แสดงสถานะ pending expenses)
4. **JavaScript Functions** (`assets/js/batch-management.js`)

## 🚀 Features

### 1. **Admin Dashboard Integration**
- แสดงจำนวนรายการ pending ที่ต้องการ reset
- แสดงมูลค่ารวมของรายการ pending
- ลิงก์ไปยังหน้า Batch Management

### 2. **Batch Management Page**
- **Pending Expenses Section**: แสดงรายการที่ติด pending
- **Individual Reset**: reset รายการทีละรายการ
- **Bulk Reset**: reset หลายรายการพร้อมกัน
- **Batch Reset**: reset รายการทั้ง batch

### 3. **Reset API Endpoints**
```php
POST /api/reset_batch_status.php
Actions:
- reset_single_expense: Reset รายการเดียว
- reset_batch_expenses: Reset รายการทั้ง batch
```

### 4. **Database Operations**
```sql
-- Reset single expense
UPDATE expenses 
SET status = 'checked',
    batch_verification_id = NULL,
    batch_review_id = NULL,
    updated_at = NOW()
WHERE id = ?

-- Reset batch expenses  
UPDATE expenses 
SET status = 'checked',
    batch_verification_id = NULL,
    batch_review_id = NULL,
    updated_at = NOW()
WHERE (batch_verification_id = ? OR batch_review_id = ?)
AND status = 'pending'
```

## 🔐 Security & Permissions

### Access Control:
- ✅ เฉพาะ **Administrator** เท่านั้นที่สามารถใช้ฟีเจอร์นี้ได้
- ✅ ตรวจสอบสิทธิ์ในทุก API endpoint
- ✅ Session validation และ role checking

### Activity Logging:
```php
logActivity($user_id, 'admin_reset_batch_status', 'expenses', 
    "Admin reset expense {$expense['exno']} from pending to checked for re-batching");
```

## 📁 Files Modified/Created

### New Files:
- `admin/batch_management.php` - หน้าจัดการ batch สำหรับ admin
- `api/reset_batch_status.php` - API endpoint สำหรับ reset
- `assets/js/batch-management.js` - JavaScript functions
- `docs/ADMIN_BATCH_RESET_GUIDE.md` - คู่มือการใช้งาน

### Modified Files:
- `dashboard.php` - เพิ่มการแสดงสถานะ pending expenses
- `admin/index.php` - เพิ่มลิงก์ไปยัง batch management

## 🔄 Workflow After Reset

### Before Reset:
```
Expense Status: pending
Batch ID: BATCH_VER_20241115_001
Can be batched: ❌ No
```

### After Reset:
```
Expense Status: checked  
Batch ID: NULL
Can be batched: ✅ Yes
```

### Verification Process:
1. Admin resets รายการจาก pending → checked
2. Verification user สามารถเลือกรายการเหล่านี้ได้
3. สร้าง batch ใหม่ได้ตามปกติ

## 🧪 Testing

### Test Cases:
1. **Admin Access**: ตรวจสอบว่าเฉพาะ admin เท่านั้นที่เข้าถึงได้
2. **Single Reset**: ทดสอบ reset รายการเดียว
3. **Bulk Reset**: ทดสอบ reset หลายรายการ
4. **Batch Reset**: ทดสอบ reset ทั้ง batch
5. **Re-batching**: ตรวจสอบว่ารายการที่ reset แล้วสามารถ batch ใหม่ได้

### Validation:
- ✅ สถานะเปลี่ยนจาก pending → checked
- ✅ batch_verification_id และ batch_review_id ถูกลบ
- ✅ Activity log ถูกบันทึก
- ✅ รายการปรากฏในหน้า verification

## 📞 Support

สำหรับคำถามหรือปัญหา:
- 📖 อ่านคู่มือ: `docs/ADMIN_BATCH_RESET_GUIDE.md`
- 🔍 ตรวจสอบ Activity Logs สำหรับการ debug
- 📧 ติดต่อทีม Development

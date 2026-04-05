# Bulk Reset Tracking Fix

## 🎯 **Problem Solved**

**Original Issue:**
- เมื่อใช้ "Reset All to Checked Status" ใน Pending Expenses Reset Section
- รายการทั้งหมดถูกปรับสถานะเป็น `checked` ✅
- แต่ batch tracking ไม่ถูกอัปเดต ❌
- ทำให้ my_batches.php แสดง reset เพียง 3 batches แทน 11 batches

**User Report:**
> "ได้ทำการ reset ทุกรายการผ่านการคลิก all checkbox รายการทั้งหมดถูกปรับสถานะเป็น checked แล้ว ไม่ได้ทำการเลือกผ่าน batch จึงทำให้ที่หน้า my_batches.php?type=verification แสดงการ reset แค่ 3 batch id อีก 8 batch id ไม่ถูกปรับด้วย"

## 🔧 **Root Cause Analysis**

### **Problem Flow:**
1. **User Action**: คลิก "Reset All to Checked Status" button
2. **JavaScript**: เรียก `resetSelectedExpenses()` 
3. **API Call**: ใช้ `action: 'reset_single_expense'` สำหรับแต่ละรายการ
4. **Result**: 
   - ✅ expenses table updated (status = 'checked', batch references cleared)
   - ❌ batch_operations tracking NOT updated
   - ❌ batch_items tracking NOT updated

### **Missing Batch Tracking:**
- **8 batches** ถูก reset ผ่าน bulk operation
- **67 items** ถูก reset แต่ไม่มี tracking
- **Summary Statistics** แสดงผลไม่ถูกต้อง

## 🔧 **Solution Implemented**

### **1. New Bulk Reset API** ✅

#### **Added `reset_multiple_expenses` Action:**
```php
case 'reset_multiple_expenses':
    $expense_ids = $_POST['expense_ids'] ?? [];
    // Process all expenses in single transaction
    // Update batch tracking for affected batches
```

#### **Key Features:**
- **Single Transaction**: ประมวลผลทั้งหมดใน transaction เดียว
- **Batch Tracking**: อัปเดต batch_operations และ batch_items
- **Activity Logging**: บันทึก log ทั้งระดับ expense และ batch
- **Error Handling**: Rollback หากเกิดข้อผิดพลาด

### **2. Updated Frontend JavaScript** ✅

#### **Modified `resetSelectedExpenses()` Function:**
```javascript
// OLD: Multiple individual API calls
selectedIds.forEach(function(expenseId) {
    $.ajax({ action: 'reset_single_expense', expense_id: expenseId });
});

// NEW: Single bulk API call
$.ajax({
    action: 'reset_multiple_expenses',
    expense_ids: selectedIds
});
```

#### **Benefits:**
- **Performance**: 1 API call แทน N API calls
- **Consistency**: ข้อมูลสอดคล้องกันทุก table
- **Reliability**: Transaction-based processing

### **3. Batch Tracking Logic** ✅

#### **Affected Batch Detection:**
```php
// Track affected batches
if ($expense['batch_verification_id']) {
    $affected_batches[$expense['batch_verification_id']] = 'verification';
}
if ($expense['batch_review_id']) {
    $affected_batches[$expense['batch_review_id']] = 'review';
}
```

#### **Batch Operations Update:**
```php
UPDATE batch_operations 
SET is_reset = TRUE,
    reset_count = ?,
    last_reset_at = NOW(),
    last_reset_by = ?
WHERE batch_id = ?
```

#### **Batch Items Update:**
```php
UPDATE batch_items bi
INNER JOIN expenses e ON bi.expense_id = e.id
SET bi.is_reset = TRUE,
    bi.reset_at = NOW(),
    bi.reset_by = ?
WHERE bi.batch_id = ? AND e.batch_field IS NULL AND e.status = 'checked'
```

## 📊 **Data Fix Results**

### **Before Fix:**
```
Total Verification Batches: 11
Reset Batches: 3 (only tracked ones)
Total Reset Items: 47 (incomplete)
```

### **After Fix:**
```
Total Verification Batches: 11
Reset Batches: 11 (all batches)
Total Reset Items: 114 (complete)
```

### **Fixed Batches:**
1. **BATCH_VER_20251111_155612**: 31 items ✅
2. **BATCH_VER_20251111_112428**: 18 items ✅
3. **BATCH_VER_20251111_112225**: 12 items ✅
4. **BATCH_VER_20251111_112029**: 2 items ✅
5. **BATCH_VER_20251111_112605**: 1 item ✅
6. **BATCH_VER_20251111_112820**: 1 item ✅
7. **BATCH_VER_20251111_112921**: 1 item ✅
8. **BATCH_VER_20251111_113116**: 1 item ✅

**Total Fixed**: 67 untracked reset items

## 🎨 **UI Impact**

### **my_batches.php Display:**

#### **Before:**
```
🔵 ACTIVE STATISTICS:
   Active Batches: 8 (incorrect)
   Active Items: 67 (incorrect)
   Active Amount: ฿298,855.33 (incorrect)

🔄 RESET STATISTICS:
   Reset Batches: 3 (incomplete)
   Reset Items: 47 (incomplete)
```

#### **After:**
```
🔵 ACTIVE STATISTICS:
   Active Batches: 0 (correct - all reset)
   Active Items: 0 (correct - all reset)
   Active Amount: ฿0.00 (correct - all reset)

🔄 RESET STATISTICS:
   Reset Batches: 11 (complete)
   Reset Items: 114 (complete)
   Reset Amount: ฿376,240.08 (complete)
```

### **Visual Indicators:**
- **All 11 batches** แสดง reset warning banners
- **Reset badges** แสดงสถานะ "Fully Reset"
- **Summary Statistics** แสดงข้อมูลถูกต้อง

## 🚀 **Benefits**

### **For Users:**
1. **Accurate Display**: เห็น reset status ครบถ้วนทุก batch
2. **Consistent Data**: ข้อมูลสอดคล้องกันทุกหน้า
3. **Better Performance**: Bulk operations เร็วกว่า
4. **Reliable Tracking**: ไม่มีข้อมูลหาย

### **For System:**
1. **Data Integrity**: ข้อมูลถูกต้องทุก table
2. **Audit Trail**: มี log ครบถ้วน
3. **Scalability**: รองรับ bulk operations
4. **Maintainability**: Code ที่เข้าใจง่าย

## 🔧 **Technical Implementation**

### **API Response Format:**
```json
{
    "success": true,
    "message": "Successfully reset 67 expenses to 'checked' status",
    "reset_count": 67,
    "total_amount": 376240.08,
    "batch_updates": [
        {
            "batch_id": "BATCH_VER_20251111_155612",
            "batch_type": "verification",
            "reset_count": 31,
            "total_items": 31
        }
    ],
    "affected_batches_count": 8,
    "timestamp": "2025-11-16 02:30:15"
}
```

### **Database Transactions:**
- **Atomic Operations**: ทุกการเปลี่ยนแปลงใน single transaction
- **Rollback Support**: หากเกิดข้อผิดพลาดจะ rollback ทั้งหมด
- **Consistent State**: ข้อมูลสอดคล้องกันเสมอ

### **Error Handling:**
- **Validation**: ตรวจสอบ input ก่อนประมวลผล
- **Exception Handling**: จัดการ error อย่างเหมาะสม
- **User Feedback**: แสดงผลลัพธ์ชัดเจน

## 📱 **Future-Proof Design**

### **Extensibility:**
- **Modular API**: เพิ่ม action ใหม่ได้ง่าย
- **Flexible Tracking**: รองรับ batch types ใหม่
- **Scalable Architecture**: รองรับ volume สูง

### **Monitoring:**
- **Activity Logs**: ติดตาม bulk operations
- **Performance Metrics**: วัดประสิทธิภาพ
- **Data Validation**: ตรวจสอบความถูกต้อง

## 🎯 **Result**

### **Complete Fix:**
```
✅ Fixed 8 batches
✅ Updated 67 batch items  
✅ All reset tracking is now accurate
🚀 my_batches.php will now show all reset batches correctly
```

### **User Experience:**
- **Before**: "แสดงการ reset แค่ 3 batch id อีก 8 batch id ไม่ถูกปรับด้วย"
- **After**: "แสดงการ reset ครบถ้วน 11 batch ids พร้อม visual indicators"

**🎉 Bulk Reset Tracking ทำงานสมบูรณ์แล้ว!**

ตอนนี้เมื่อใช้ "Reset All to Checked Status":
- **ข้อมูลถูกต้อง**: ทุก batch มี tracking ครบถ้วน
- **แสดงผลสมบูรณ์**: my_batches.php แสดง reset status ทุก batch
- **Performance ดี**: ใช้ bulk API แทน multiple calls
- **Audit Trail**: มี log ครบถ้วนทุกการ reset

# Production Deployment Guide - Reset Tracking System

## 📋 **Deployment Overview**

### **Database Changes Required:**
1. **batch_operations table**: เพิ่ม 4 fields สำหรับ batch-level reset tracking
2. **batch_items table**: เพิ่ม 3 fields สำหรับ item-level reset tracking  
3. **activity_logs table**: เพิ่ม 'admin_reset' ใน action_type enum

### **Files to Deploy:**
- `api/reset_batch_status.php` (updated)
- `admin/batch_management.php` (updated)
- `expenses/my_batches.php` (updated)

## 🗄️ **Database Schema Changes**

### **1. batch_operations Table**
```sql
ALTER TABLE batch_operations 
ADD COLUMN is_reset BOOLEAN DEFAULT FALSE COMMENT 'Whether this batch has been reset',
ADD COLUMN reset_count INT DEFAULT 0 COMMENT 'Number of items that have been reset',
ADD COLUMN last_reset_at TIMESTAMP NULL COMMENT 'Timestamp of the last reset operation',
ADD COLUMN last_reset_by INT NULL COMMENT 'User ID who performed the last reset';
```

### **2. batch_items Table**
```sql
ALTER TABLE batch_items
ADD COLUMN is_reset BOOLEAN DEFAULT FALSE COMMENT 'Whether this item has been reset',
ADD COLUMN reset_at TIMESTAMP NULL COMMENT 'Timestamp when this item was reset',
ADD COLUMN reset_by INT NULL COMMENT 'User ID who reset this item';
```

### **3. activity_logs Table**
```sql
ALTER TABLE activity_logs 
MODIFY COLUMN action_type ENUM(
    'create', 'update', 'delete', 'login', 'logout', 
    'batch_create', 'batch_process', 'batch_complete', 'batch_fail', 
    'verification_submit', 'verification_approve', 'verification_reject', 
    'review_submit', 'review_approve', 'review_reject',
    'admin_reset'
) NOT NULL;
```

### **4. Indexes for Performance**
```sql
-- batch_operations indexes
ADD INDEX idx_batch_operations_reset (is_reset),
ADD INDEX idx_batch_operations_reset_at (last_reset_at);

-- batch_items indexes  
ADD INDEX idx_batch_items_reset (is_reset),
ADD INDEX idx_batch_items_reset_at (reset_at);
```

### **5. Foreign Key Constraints**
```sql
-- batch_operations foreign key
ADD FOREIGN KEY fk_batch_operations_reset_by (last_reset_by) 
    REFERENCES users(id) ON DELETE SET NULL;

-- batch_items foreign key
ADD FOREIGN KEY fk_batch_items_reset_by (reset_by) 
    REFERENCES users(id) ON DELETE SET NULL;
```

## 🚀 **Deployment Steps**

### **Step 1: Backup Database**
```bash
# สำรองข้อมูลก่อน deploy
mysqldump -u root -p expenses_system_db > backup_before_reset_tracking_$(date +%Y%m%d_%H%M%S).sql
```

### **Step 2: Deploy Database Changes**
```bash
# รัน SQL script
mysql -u root -p expenses_system_db < add_reset_tracking_fields_production.sql
```

### **Step 3: Verify Database Changes**
```bash
# ตรวจสอบการ deploy
mysql -u root -p expenses_system_db < verify_reset_tracking_deployment.sql
```

### **Step 4: Deploy Application Files**
```bash
# อัปเดตไฟล์ PHP
cp api/reset_batch_status.php /path/to/production/api/
cp admin/batch_management.php /path/to/production/admin/
cp expenses/my_batches.php /path/to/production/expenses/
```

### **Step 5: Test Functionality**
1. เข้า admin interface
2. ทดสอบ "Reset All to Checked Status"
3. ตรวจสอบ my_batches.php แสดงผลถูกต้อง
4. ตรวจสอบ database tracking data

## ✅ **Verification Checklist**

### **Database Structure:**
- [ ] batch_operations มี 4 fields ใหม่
- [ ] batch_items มี 3 fields ใหม่  
- [ ] activity_logs มี 'admin_reset' enum
- [ ] Indexes ถูกสร้างครบถ้วน
- [ ] Foreign keys ทำงานถูกต้อง

### **Application Functionality:**
- [ ] Bulk reset API ทำงานได้
- [ ] Batch tracking อัปเดตถูกต้อง
- [ ] my_batches.php แสดง reset status
- [ ] Activity logs บันทึกครบถ้วน
- [ ] Reset badges แสดงผลถูกต้อง

### **Data Integrity:**
- [ ] ข้อมูลเก่าไม่เสียหาย
- [ ] Default values ถูกต้อง
- [ ] Foreign key constraints ทำงาน
- [ ] Performance ไม่ลดลง

## 🔧 **Rollback Plan**

### **If Issues Occur:**
```sql
-- Rollback database changes
ALTER TABLE batch_operations 
DROP COLUMN is_reset,
DROP COLUMN reset_count,
DROP COLUMN last_reset_at,
DROP COLUMN last_reset_by;

ALTER TABLE batch_items
DROP COLUMN is_reset,
DROP COLUMN reset_at,
DROP COLUMN reset_by;

-- Restore activity_logs enum (remove admin_reset)
ALTER TABLE activity_logs 
MODIFY COLUMN action_type ENUM(
    'create', 'update', 'delete', 'login', 'logout', 
    'batch_create', 'batch_process', 'batch_complete', 'batch_fail', 
    'verification_submit', 'verification_approve', 'verification_reject', 
    'review_submit', 'review_approve', 'review_reject'
) NOT NULL;
```

### **Restore Application Files:**
```bash
# คืนไฟล์เดิม
git checkout HEAD~1 api/reset_batch_status.php
git checkout HEAD~1 admin/batch_management.php  
git checkout HEAD~1 expenses/my_batches.php
```

## 📊 **Expected Results**

### **Before Deployment:**
- Reset batches แสดงไม่ครบถ้วน
- Summary statistics ไม่ถูกต้อง
- Bulk reset ไม่มี batch tracking

### **After Deployment:**
- แสดง reset batches ครบถ้วน 11 batches
- Summary statistics ถูกต้อง 100%
- Bulk reset มี complete tracking
- Reset badges แสดง "Reset" แทน "Completed"

## 🎯 **Success Metrics**

### **Functional:**
- [ ] Reset tracking ทำงาน 100%
- [ ] UI แสดงผลถูกต้อง
- [ ] Performance ไม่ลดลง
- [ ] Data integrity รักษาไว้

### **User Experience:**
- [ ] ไม่มี confusion ระหว่าง reset/completed
- [ ] แสดงข้อมูล reset ครบถ้วน
- [ ] Visual consistency ดี
- [ ] Response time ยอมรับได้

## 📞 **Support Information**

### **Database Issues:**
- ตรวจสอบ MySQL error logs
- รัน verify script อีกครั้ง
- ตรวจสอบ foreign key constraints

### **Application Issues:**
- ตรวจสอบ PHP error logs
- ทดสอบ API endpoints
- ตรวจสอบ JavaScript console

### **Performance Issues:**
- รัน EXPLAIN บน queries ใหม่
- ตรวจสอบ index usage
- Monitor database performance

## 🎉 **Post-Deployment**

### **Monitoring:**
- ติดตาม reset operations
- ตรวจสอบ activity logs
- Monitor user feedback

### **Documentation:**
- อัปเดต user manual
- บันทึก deployment notes
- สร้าง troubleshooting guide

**🚀 Ready for Production Deployment!**

# 🚀 Production Server Setup Checklist

## ✅ **สิ่งที่ทำแล้ว:**
- [x] อัพโหลดไฟล์โปรเจคขึ้น server
- [x] Import database schema (`expenses_system-2.sql`)
- [x] Import stored procedures (`CREATE_PROCEDURE_FOR_PRODUCTION.sql`)

## 📋 **สิ่งที่ต้องทำต่อ:**

### 1. 🔧 **อัพเดท Database Configuration**
```bash
# อัพเดทไฟล์ config/database.php ให้ใช้ข้อมูลการเชื่อมต่อ production
# ไฟล์ได้ถูกอัพเดทแล้วใน repository
```

**ข้อมูลการเชื่อมต่อ:**
- Host: `localhost`
- Database: `expenses_system`
- Username: `nksl_expense`
- Password: `%Kpr@lgAbgp28Fx9`
- Port: `3306`

### 2. 📁 **สร้าง Directory Structure**
```bash
# รันคำสั่งนี้บน server
chmod +x create_directories.sh
./create_directories.sh
```

**หรือสร้างด้วยมือ:**
```bash
mkdir -p uploads/{receipts,transfer_slips,verification_slips,review_slips,batch_documents/verification,batch_documents/review,bulk_operations}
mkdir -p backups
chmod 755 uploads/ uploads/*/ backups/
```

### 3. 🔒 **ตั้งค่า File Permissions**
```bash
# รันคำสั่งนี้บน server
chmod +x set_permissions.sh
./set_permissions.sh
```

**หรือตั้งค่าด้วยมือ:**
```bash
find . -type f -name "*.php" -exec chmod 644 {} \;
find . -type d -exec chmod 755 {} \;
chmod 600 config/database.php
chmod 755 uploads/ uploads/*/ backups/
```

### 4. 🧪 **ทดสอบระบบ**
```bash
# เปิดในเบราว์เซอร์
https://yourdomain.com/production_test.php
```

**ตรวจสอบ:**
- ✅ PHP Version: 8.1.33
- ✅ Database Connection
- ✅ All Tables Exist (12 tables)
- ✅ Stored Procedures (2 procedures)
- ✅ Directory Structure
- ✅ Sample Data

### 5. 🔐 **Security Setup**
```bash
# ลบไฟล์ทดสอบหลังจากใช้งานเสร็จ
rm production_test.php
rm create_directories.sh
rm set_permissions.sh
rm PRODUCTION_CHECKLIST.md
```

### 6. 🌐 **เข้าใช้งานระบบ**
```bash
# เปิดในเบราว์เซอร์
https://yourdomain.com/
```

**ข้อมูลการเข้าสู่ระบบ:**
- **Admin:** `admin` / `password`
- **Data Entry:** `data_entry` / `password`
- **Verification:** `verification` / `password`
- **Reviewer:** `reviewer` / `password`
- **Report Viewer:** `report_viewer` / `password`

## 🔍 **การตรวจสอบเพิ่มเติม:**

### Database Tables (ควรมี 12 tables):
- users, items, customers, drivers, expenses
- activity_logs, receipt_numbers, batch_operations
- batch_items, batch_documents, batch_performance_logs
- expense_workflow_history

### Stored Procedures (ควรมี 2 procedures):
- CreateBatchOperation
- AddWorkflowHistory

### Upload Directories:
- uploads/receipts/
- uploads/transfer_slips/
- uploads/verification_slips/
- uploads/review_slips/
- uploads/batch_documents/verification/
- uploads/batch_documents/review/
- uploads/bulk_operations/
- backups/

## 🆘 **Troubleshooting:**

### ❌ Database Connection Failed
```bash
# ตรวจสอบ credentials ใน config/database.php
# ตรวจสอบว่า database server ทำงาน
# ตรวจสอบ firewall settings
```

### ❌ File Upload Errors
```bash
# ตรวจสอบ PHP upload settings
# ตรวจสอบ directory permissions
# ตรวจสอบ disk space
```

### ❌ Permission Denied
```bash
# ตรวจสอบ file/directory permissions
# ตรวจสอบ web server user ownership
```

## 🎉 **เสร็จสิ้น!**

เมื่อทำตามขั้นตอนทั้งหมดแล้ว ระบบจะพร้อมใช้งานบน production server!

**📞 Support:**
- PHP Version: 8.1.33
- MariaDB Version: 5.5.68
- Compatibility: Full MariaDB 5.5.68 support
- JSON Functions: Replaced with string manipulation

# 🔧 Admin Batch Reset Guide

## 📋 Overview

คู่มือนี้อธิบายการใช้งานฟีเจอร์ **Batch Status Reset** สำหรับ Administrator ในการจัดการรายการค่าใช้จ่ายที่ติดอยู่ในสถานะ `pending` หลังจากทำ batch แล้ว

## 🎯 วัตถุประสงค์

เมื่อทำ batch processing แล้ว รายการจะเปลี่ยนสถานะจาก `checked` → `pending` ซึ่งทำให้:
- ❌ สิทธิ์ Verification ไม่สามารถนำรายการเหล่านี้มาทำ batch ใหม่ได้
- ❌ รายการติดอยู่ในสถานะ pending ไม่สามารถดำเนินการต่อได้

**ฟีเจอร์ Batch Reset** ช่วยให้ Admin สามารถ:
- ✅ เปลี่ยนสถานะจาก `pending` กลับเป็น `checked`
- ✅ ให้สิทธิ์ Verification สามารถทำ batch ใหม่ได้
- ✅ จัดการรายการที่มีปัญหาในการประมวลผล

---

## 🚀 วิธีการใช้งาน

### 1. เข้าสู่หน้า Batch Management

```
Admin Panel → Batch Management
หรือ
Dashboard → Admin → Manage Batches
```

### 2. ดูรายการ Pending Expenses

ในหน้า Batch Management จะแสดง:

#### 📊 **Summary Cards**
- **Batches with Pending Items**: จำนวน batch ที่มีรายการ pending
- **Total Pending Expenses**: จำนวนรายการ pending ทั้งหมด
- **Verification Batches**: จำนวน verification batch
- **Review Batches**: จำนวน review batch

#### ⚠️ **Pending Expenses Section**
แสดงรายการที่มีสถานะ `pending` จาก batch ที่เสร็จสิ้นแล้ว:
- Expense Number
- Item Name
- Customer
- Amount
- Batch Information
- Action buttons

### 3. การ Reset รายการ

#### 🔄 **Reset รายการเดียว**
```
1. คลิกปุ่ม "Reset" ข้างรายการที่ต้องการ
2. ยืนยันการดำเนินการ
3. รายการจะเปลี่ยนสถานะจาก pending → checked
```

#### 🔄 **Reset หลายรายการ**
```
1. เลือกรายการที่ต้องการด้วย checkbox
2. คลิก "Reset Selected"
3. ยืนยันการดำเนินการ
4. รายการที่เลือกจะเปลี่ยนสถานะเป็น checked
```

#### 🔄 **Reset ทั้งหมด**
```
1. คลิก "Reset All to Checked Status"
2. ยืนยันการดำเนินการ
3. รายการ pending ทั้งหมดจะเปลี่ยนสถานะเป็น checked
```

#### 🔄 **Reset ทั้ง Batch**
```
1. ในตาราง Batch Operations หา batch ที่มี pending items
2. คลิกปุ่ม "Reset" (ไอคอน undo) ในคอลัมน์ Actions
3. ยืนยันการดำเนินการ
4. รายการ pending ทั้งหมดใน batch นั้นจะเปลี่ยนสถานะเป็น checked
```

---

## 🔍 การตรวจสอบผลลัพธ์

หลังจาก reset แล้ว:

### ✅ **สิ่งที่เกิดขึ้น:**
1. สถานะรายการเปลี่ยนจาก `pending` → `checked`
2. ลบ batch reference ออกจากรายการ
3. บันทึก activity log
4. รายการสามารถถูกเลือกสำหรับ batch ใหม่ได้

### 🔍 **การตรวจสอบ:**
1. **ในหน้า Multi Verification/Review**: รายการจะปรากฏในรายการที่สามารถเลือกได้
2. **ในหน้า Expense List**: สถานะจะแสดงเป็น `checked`
3. **ในหน้า Activity Logs**: จะมีบันทึกการ reset

---

## ⚠️ ข้อควรระวัง

### 🚨 **ข้อจำกัด:**
- ✋ เฉพาะ Administrator เท่านั้นที่สามารถใช้ฟีเจอร์นี้ได้
- ✋ สามารถ reset เฉพาะรายการที่มีสถานะ `pending` เท่านั้น
- ✋ การ reset จะลบ batch reference ออกจากรายการ

### 💡 **คำแนะนำ:**
- 🔍 ตรวจสอบสาเหตุที่รายการติด pending ก่อน reset
- 📝 บันทึกเหตุผลในการ reset เพื่อการตรวจสอบ
- 🔄 แจ้งทีม Verification หลังจาก reset เพื่อดำเนินการต่อ

---

## 🛠️ Technical Details

### **API Endpoint:**
```
POST /api/reset_batch_status.php
```

### **Actions:**
- `reset_single_expense`: Reset รายการเดียว
- `reset_batch_expenses`: Reset รายการทั้ง batch

### **Database Changes:**
```sql
UPDATE expenses 
SET status = 'checked',
    batch_verification_id = NULL,
    batch_review_id = NULL,
    updated_at = NOW()
WHERE id = ?
```

### **Activity Logging:**
```
Action: admin_reset_batch_status
Description: Admin reset expense {exno} from pending to checked for re-batching
```

---

## 📞 การติดต่อสำหรับความช่วยเหลือ

หากพบปัญหาหรือต้องการความช่วยเหลือ:
- 📧 ติดต่อทีม IT Support
- 📋 แจ้งรายละเอียด: Expense Number, Batch ID, Error Message
- 🕐 ระบุเวลาที่เกิดปัญหา

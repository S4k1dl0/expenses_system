## ขั้นตอนการทำงาน

### 1. Checker Return Process (ที่หน้า view.php)

**สิทธิ์:** Checker หรือ Administrator

**เงื่อนไข:**
- รายการต้องมีสถานะ 'open' 
- รายการต้องไม่เป็น draft (is_draft = 0)
- รายการยังไม่ถูก review โดย checker คนอื่น

**การทำงาน:**
1. Checker เปิดหน้า view.php ของรายการที่ต้องการส่งกลับ
2. คลิกปุ่ม "Return for Correction" (สีเหลือง)
3. ระบบจะขอให้ใส่เหตุผลในการส่งกลับ (*บังคับ)
4. ระบบจะเปลี่ยนรายการเป็น:
   - `is_draft = 1` (กลับเป็น draft)
   - `checker_reviewed_by = [checker_id]`
   - `checker_reviewed_at = NOW()`
   - `checker_comment = [เหตุผล]`
5. บันทึก logs activity table activity_logs


### 2. Data Entry Edit Process (ที่หน้า list.php)

**สิทธิ์:** Data Entry (เฉพาะรายการของตัวเอง)

**เงื่อนไข:**
- รายการต้องเป็น draft (is_draft = 1)
- รายการต้องเป็นของ Data Entry คนนั้น (created_by = user_id)

**การทำงาน:**
1. Data Entry เข้าหน้า list.php
2. รายการที่เป็น draft จะแสดงปุ่ม "Edit" (ไอคอนดินสอ)
3. คลิกปุ่ม Edit เพื่อแก้ไขรายการ
4. หลังแก้ไขเสร็จ สามารถ Submit ใหม่ได้
5. บันทึก logs activity table activity_logs

## ไฟล์ที่เกี่ยวข้อง

### 1. API Files
- `api/checker_return.php` - API สำหรับส่งรายการกลับเป็น draft
- `api/change_status.php` - API สำหรับเปลี่ยนสถานะรายการ

### 2. View Files  
- `expenses/view.php` - หน้าดูรายละเอียด (มีปุ่ม Return for Correction)
- `expenses/list.php` - หน้าแสดงรายการ (มีปุ่ม Edit สำหรับ draft)
- `expenses/edit.php` - หน้าแก้ไขรายการ

### 3. Function Files
- `includes/functions.php` - ฟังก์ชัน canEditExpense(), canPerformCheckerActions()

## ฟังก์ชันสำคัญ

### canEditExpense($expense, $user_role, $user_id)
ตรวจสอบว่าผู้ใช้สามารถแก้ไขรายการได้หรือไม่

**เงื่อนไข:**
- Administrator: แก้ไขได้เฉพาะ is_draft = 1 เท่านั้น
- Data Entry: แก้ไขได้เฉพาะ draft ของตัวเองเท่านั้น
- Checker: ❌ ไม่มีสิทธิ์แก้ไข (ใช้ปุ่ม Approve/Return ใน view.php)

### canPerformCheckerActions($expense, $user_role, $user_id)
ตรวจสอบว่าผู้ใช้สามารถทำ checker actions (approve/return) ได้หรือไม่

**เงื่อนไข:**
- Administrator: ทำได้กับรายการ open ที่ไม่เป็น draft
- Checker: ทำได้กับรายการ open ที่ไม่เป็น draft และยังไม่ถูก review

### บันทึก logs activity table activity_logs

## Database Schema

```sql
-- ฟิลด์สำคัญในตาราง expenses
is_draft TINYINT(1) DEFAULT 1,           -- 1 = draft, 0 = submitted
status ENUM(...) DEFAULT 'open',         -- สถานะรายการ
checker_reviewed_by INT,                 -- ID ของ checker ที่ review
checker_reviewed_at TIMESTAMP,           -- วันที่ review
checker_comment TEXT,                    -- ความเห็นของ checker
created_by INT,                          -- ID ของผู้สร้างรายการ
```

## URL สำคัญ

- หน้าแสดงรายการ: http://localhost:82/expenses_system/expenses/list.php
- หน้าดูรายละเอียด: http://localhost:82/expenses_system/expenses/view.php?id=[ID]
- หน้าแก้ไข: http://localhost:82/expenses_system/expenses/edit.php?id=[ID]

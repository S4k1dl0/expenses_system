# 👁️ Checker Visibility Fix

## 📋 **ปัญหาที่พบ**

**ปัญหา:** หลังจาก Checker ทำ Return for Correction แล้ว ไม่สามารถค้นหารายการนั้นได้ในหน้า list.php

**สาเหตุ:** ระบบมีการ filter ให้ Checker เห็นเฉพาะ:
- รายการที่ไม่เป็น draft (is_draft = 0)
- รายการที่ยังไม่ถูก review (checker_reviewed_by IS NULL)
- รายการ status 'open' เท่านั้น

**ผลกระทบ:** เมื่อ Checker ทำ Return แล้ว รายการจะกลายเป็น draft และ Checker จะหารายการนั้นไม่เจอ

---

## ✅ **การแก้ไข**

### **ไฟล์ที่แก้ไข:** `expenses/list.php`

**เดิม (มีการ filter):**
```php
} elseif ($user_role === 'checker') {
    // Checker sees only submitted (non-draft) expenses in 'open' status that haven't been reviewed
    if (empty($status_filter)) {
        $where_conditions[] = 'e.status = ? AND e.is_draft = 0 AND e.checker_reviewed_by IS NULL';
        $params[] = 'open';
    }
}
```

**ใหม่ (ไม่มี filter):**
```php
} elseif ($user_role === 'checker') {
    // Checker sees ALL expenses (no filter) so they can find expenses they returned
    // No additional filter needed - they can see everything
}
```

---

## 🎯 **ผลลัพธ์หลังแก้ไข**

### **สิทธิ์การมองเห็นข้อมูล:**

| Role | ข้อมูลที่เห็น | เหตุผล |
|------|---------------|--------|
| **Data Entry** | เฉพาะรายการของตัวเอง | ความปลอดภัยข้อมูล |
| **Checker** | ✅ **ทุกรายการ** | ต้องหาได้ทั้งที่ return และยังไม่ review |
| **Administrator** | ทุกรายการ | สิทธิ์ผู้ดูแลระบบ |
| **Verification** | เฉพาะ status 'checker' | ตาม workflow |
| **Reviewer** | เฉพาะ status 'pending' | ตาม workflow |

### **สิทธิ์การแก้ไข (ไม่เปลี่ยนแปลง):**

| Role | ปุ่ม Edit | เงื่อนไข |
|------|-----------|----------|
| **Data Entry** | ✅ แสดง | เฉพาะ draft ของตัวเอง |
| **Checker** | ❌ ไม่แสดง | ใช้ Approve/Return ใน view.php |
| **Administrator** | ✅ แสดง | เฉพาะ draft |

---

## 🔄 **Workflow ที่ถูกต้องแล้ว**

### **สำหรับ Checker:**
1. ✅ เข้าหน้า list.php → **เห็นทุกรายการ** (รวมที่ return แล้ว)
2. ✅ ค้นหารายการได้ทุกสถานะ (draft, submitted)
3. ✅ คลิกดูรายการ → ใช้ปุ่ม Approve/Return ใน view.php
4. ✅ หลัง Return → ยังหารายการนั้นเจอใน list.php

### **สำหรับ Data Entry:**
1. ✅ เข้าหน้า list.php → เห็นเฉพาะรายการของตัวเอง
2. ✅ เห็นปุ่ม Edit เฉพาะรายการ draft
3. ✅ แก้ไขรายการที่ checker return ได้
4. ✅ Submit ใหม่หลังแก้ไข

---

## 🧪 **การทดสอบ**

### **Test Script:** `test_checker_visibility.php`

**ผลลัพธ์ที่คาดหวัง:**
- ✅ Checker เห็นข้อมูลทุกรายการ (draft + submitted)
- ✅ Checker หารายการที่ return แล้วเจอ
- ✅ Data Entry ยังเห็นเฉพาะรายการของตัวเอง
- ✅ ปุ่ม Edit แสดงถูกต้องตาม role

---

## 📝 **สรุปการเปลี่ยนแปลง**

### **ไฟล์ที่อัปเดต:**
1. ✅ `expenses/list.php` - ลบ filter สำหรับ checker
2. ✅ `IMPLEMENTATION_SUMMARY.md` - เพิ่มส่วน Checker Visibility
3. ✅ `CHECKER_VISIBILITY_FIX.md` - เอกสารการแก้ไข

### **ผลประโยชน์:**
- ✅ **Checker สามารถติดตาม** รายการที่ตัวเองทำ Return ได้
- ✅ **ไม่สูญหาย** รายการหลังจาก Return
- ✅ **ความสะดวก** ในการค้นหาและติดตาม
- ✅ **ความปลอดภัย** ยังคงอยู่ (ไม่มีปุ่ม Edit)

---

## 🔗 **การทดสอบ**

1. **Login เป็น Checker** → เข้า list.php → ควรเห็นทุกรายการ
2. **ทำ Return** รายการหนึ่ง → ค้นหารายการนั้น → ควรเจอ
3. **Login เป็น Data Entry** → เข้า list.php → ควรเห็นเฉพาะของตัวเอง

**Status:** ✅ **FIXED** - Checker สามารถเห็นและค้นหาทุกรายการแล้ว

# Summary Statistics Reset Fix

## 🎯 **Problem Solved**

**Original Issue:**
- Summary Statistics แสดงตัวเลขเดิม (รวม reset batches)
- ไม่แยกแยะระหว่าง active batches กับ reset batches
- ผู้ใช้เข้าใจผิดว่ามี items/amount มากกว่าที่เป็นจริง

**User Request:**
> "หลังจาก reset แล้ว ตรง Summary Statistics ให้แสดงจำนวนให้ตรงด้วยเช่น total_batches เหลือเท่าไหร่ total_items เหลือกี่รายการ total_amount เหลือเท่าไหร่"

## 🔧 **Solution Implemented**

### **1. Updated Summary Statistics Query**

#### **New Calculations:**
```sql
-- Active totals (excluding fully reset batches)
COALESCE(SUM(CASE WHEN is_reset = 0 OR (is_reset = 1 AND reset_count < item_count) 
    THEN total_amount ELSE 0 END), 0) as active_total_amount,

COALESCE(SUM(CASE WHEN is_reset = 0 THEN item_count 
    WHEN is_reset = 1 THEN (item_count - reset_count) ELSE 0 END), 0) as active_total_items,

-- Count active batches (not fully reset)
SUM(CASE WHEN is_reset = 0 OR (is_reset = 1 AND reset_count < item_count) 
    THEN 1 ELSE 0 END) as active_batches_count
```

#### **Reset Statistics:**
```sql
-- Reset statistics
SUM(CASE WHEN is_reset = 1 THEN 1 ELSE 0 END) as reset_batches_count,
COALESCE(SUM(reset_count), 0) as total_reset_items,

-- Original totals (including reset items)
COALESCE(SUM(total_amount), 0) as original_total_amount,
COALESCE(SUM(item_count), 0) as original_total_items
```

### **2. Updated Display Layout**

#### **Primary Display (Active Statistics):**
- **Active Batches**: จำนวน batches ที่ยังไม่ถูก reset ทั้งหมด
- **Active Items**: จำนวน items ที่เหลืออยู่ (ไม่รวม reset items)
- **Active Amount**: จำนวนเงินที่เหลืออยู่ (ไม่รวม reset amount)
- **Status Counts**: Pending, Completed, Failed (ตามปกติ)

#### **Secondary Display (Reset Statistics):**
- แสดงเฉพาะเมื่อมี reset batches
- **Total Batches (all)**: จำนวน batches ทั้งหมดรวม reset
- **Original Items (all)**: จำนวน items เดิมทั้งหมด
- **Reset Batches**: จำนวน batches ที่ถูก reset
- **Reset Items**: จำนวน items ที่ถูก reset

## 📊 **Current Results**

### **Before Fix:**
```
Total Batches: 11
Total Items: 114
Total Amount: ฿376,240.08
```
*(รวม reset batch ทำให้เข้าใจผิด)*

### **After Fix:**
```
🔵 ACTIVE STATISTICS:
Active Batches: 10 (not fully reset)
Active Items: 106 (remaining)
Active Amount: ฿348,063.33 (remaining)

🔄 RESET STATISTICS:
Total Batches (all): 11
Original Items (all): 114
Reset Batches: 1
Reset Items: 8
```

### **Calculation Verification:**
- **Original Total**: ฿376,240.08
- **Reset Amount**: ฿28,176.75 (BATCH_VER_20251112_031326)
- **Remaining Amount**: ฿348,063.33 ✅
- **Original Items**: 114
- **Reset Items**: 8
- **Remaining Items**: 106 ✅

## 🎨 **UI Improvements**

### **Visual Hierarchy:**
1. **Primary Focus**: Active statistics (สีน้ำเงิน)
2. **Secondary Info**: Reset statistics (สีเทา/เหลือง)
3. **Clear Labels**: "Active", "Remaining", "not fully reset"

### **Responsive Design:**
- **Active Stats**: แสดงเด่นด้านบน
- **Reset Stats**: แสดงด้านล่างเมื่อมี reset data
- **Horizontal Rule**: แยกส่วนชัดเจน

## 🚀 **Benefits**

### **For Users:**
1. **Accurate Information**: เห็นจำนวนจริงที่เหลืออยู่
2. **Clear Understanding**: แยกแยะ active vs reset data
3. **Better Planning**: วางแผนงานจาก active statistics
4. **Transparency**: เห็นข้อมูล reset แยกต่างหาก

### **For Administrators:**
1. **Complete Picture**: เห็นทั้ง active และ reset data
2. **Impact Assessment**: เห็นผลกระทบของการ reset
3. **Audit Trail**: ติดตาม reset statistics
4. **Decision Support**: ข้อมูลสำหรับการตัดสินใจ

## 🔄 **Logic Explanation**

### **Active Batch Definition:**
- `is_reset = 0`: Batch ที่ไม่เคย reset
- `is_reset = 1 AND reset_count < item_count`: Batch ที่ reset บางส่วน

### **Active Items Calculation:**
- **Not Reset Batch**: นับ `item_count` เต็มจำนวน
- **Partially Reset Batch**: นับ `(item_count - reset_count)`
- **Fully Reset Batch**: ไม่นับ (0)

### **Active Amount Calculation:**
- **Not Reset/Partially Reset**: นับ `total_amount` เต็มจำนวน
- **Fully Reset**: ไม่นับ (0)

*Note: Amount calculation assumes reset affects entire batch amount, not individual item amounts*

## 📝 **Technical Notes**

- **Backward Compatibility**: รองรับ batches เก่าที่ไม่มี reset tracking
- **Performance**: ใช้ aggregate functions ใน single query
- **Accuracy**: ใช้ COALESCE เพื่อจัดการ NULL values
- **Flexibility**: แยก original และ active statistics ชัดเจน

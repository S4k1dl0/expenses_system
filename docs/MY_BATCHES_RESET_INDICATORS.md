# 📋 การปรับปรุงหน้า My Batches - แสดงสถานะ Reset

## 🎯 **วัตถุประสงค์**
ปรับปรุงหน้า `my_batches.php?type=verification` ให้แสดงการบ่งบอกเมื่อ batch ถูก reset โดย admin เพื่อให้ผู้ใช้ทราบสถานะที่ชัดเจน

## 🔍 **ปัญหาเดิม**
- Batch ที่ถูก reset จะยังคงแสดงในรายการ batch ปกติ
- ไม่มีการบ่งบอกว่า batch ใดถูก reset แล้ว
- ผู้ใช้ไม่ทราบว่ารายการใน batch ถูกนำออกไปแล้ว

## ✅ **การแก้ไขที่ดำเนินการ**

### 1. **ปรับปรุง Database Query**
เพิ่มการตรวจสอบสถานะ reset จาก activity logs:

```sql
SELECT bo.*, u.full_name, u.username,
       COUNT(bi.id) as total_items,
       SUM(CASE WHEN bi.status = 'completed' THEN 1 ELSE 0 END) as completed_items,
       SUM(CASE WHEN bi.status = 'failed' THEN 1 ELSE 0 END) as failed_items,
       -- Check if batch has been reset by admin
       (SELECT COUNT(*) FROM activity_logs al 
        WHERE al.table_name = 'batch_operations' 
        AND al.record_id = bo.batch_id 
        AND al.description LIKE '%reset%'
       ) as reset_count,
       -- Get latest reset information
       (SELECT al.created_at FROM activity_logs al 
        WHERE al.table_name = 'batch_operations' 
        AND al.record_id = bo.batch_id 
        AND al.description LIKE '%reset%'
        ORDER BY al.created_at DESC LIMIT 1
       ) as last_reset_date,
       -- Count remaining items in batch (items not reset)
       (SELECT COUNT(*) FROM expenses e 
        WHERE (e.batch_verification_id = bo.batch_id OR e.batch_review_id = bo.batch_id)
        AND e.status = 'pending'
       ) as remaining_items
FROM batch_operations bo
LEFT JOIN users u ON bo.user_id = u.id
LEFT JOIN batch_items bi ON bo.batch_id = bi.batch_id
GROUP BY bo.id
ORDER BY bo.created_at DESC
```

### 2. **เพิ่ม Visual Indicators**

#### **Reset Warning Banner**
```php
<?php if ($is_reset): ?>
<div class="alert alert-warning alert-sm mb-3">
    <div class="d-flex align-items-center">
        <i class="fas fa-exclamation-triangle me-2"></i>
        <div class="flex-grow-1">
            <?php if ($is_fully_reset): ?>
                <strong>Batch Fully Reset</strong> - All items have been reset by admin
            <?php else: ?>
                <strong>Batch Partially Reset</strong> - Some items have been reset by admin
            <?php endif; ?>
            <br><small class="text-muted">
                Last reset: <?php echo date('M d, Y H:i', strtotime($batch['last_reset_date'])); ?>
                <?php if ($is_partially_reset): ?>
                    | Remaining items: <?php echo $batch['remaining_items']; ?>
                <?php endif; ?>
            </small>
        </div>
        <?php if ($is_fully_reset): ?>
            <span class="badge bg-danger">Fully Reset</span>
        <?php else: ?>
            <span class="badge bg-warning text-dark">Partially Reset</span>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
```

#### **Batch Title with Reset Icon**
```php
<h6 class="mb-1">
    <i class="fas fa-barcode me-1"></i>
    <?php echo htmlspecialchars($batch['batch_id']); ?>
    <?php if ($is_reset): ?>
        <i class="fas fa-undo text-warning ms-1" title="This batch has been reset"></i>
    <?php endif; ?>
</h6>
```

#### **Items Count with Reset Information**
```php
<h5 class="mb-0">
    <?php echo number_format($batch['item_count']); ?>
    <?php if ($is_reset): ?>
        <small class="text-muted">(original)</small>
    <?php endif; ?>
</h5>
<small class="text-muted">Items</small>

<?php if ($is_reset): ?>
    <br><small class="text-warning">
        <i class="fas fa-undo me-1"></i>
        <?php 
        $reset_items = $batch['item_count'] - $batch['remaining_items'];
        echo $reset_items; 
        ?> reset
    </small>
    <?php if ($batch['remaining_items'] > 0): ?>
        <br><small class="text-info"><?php echo $batch['remaining_items']; ?> remaining</small>
    <?php endif; ?>
<?php endif; ?>
```

### 3. **เพิ่ม CSS Styling**

```css
/* Reset batch styles */
.batch-card.batch-reset {
    background: linear-gradient(135deg, #fff3cd 0%, #ffeaa7 100%);
    border: 2px solid #f39c12;
    border-left: 6px solid #e67e22;
}

.batch-card.batch-reset:hover {
    transform: translateY(-3px);
    box-shadow: 0 6px 12px rgba(243, 156, 18, 0.3);
}

.batch-reset::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 3px;
    background: repeating-linear-gradient(
        45deg,
        #f39c12,
        #f39c12 10px,
        #e67e22 10px,
        #e67e22 20px
    );
}
```

## 🎨 **ผลลัพธ์การแสดงผล**

### **Batch ปกติ (ไม่ถูก Reset)**
```
┌─────────────────────────────────────────────────┐
│ 📊 BATCH_VER_20251115_001                      │
│ Created: Nov 15, 2025 10:30                    │
│ Status: ✅ Completed | Items: 25 | ฿50,000     │
└─────────────────────────────────────────────────┘
```

### **Batch ที่ถูก Reset บางส่วน**
```
┌═════════════════════════════════════════════════┐
║ ⚠️  BATCH PARTIALLY RESET                      ║
║ Some items have been reset by admin            ║
║ Last reset: Nov 15, 2025 14:30 | Remaining: 10 ║
╠─────────────────────────────────────────────────╢
│ 📊 BATCH_VER_20251115_002 🔄                   │
│ Created: Nov 15, 2025 10:30                    │
│ Status: ✅ Completed | Items: 25 (original)    │
│ 🔄 15 reset | ℹ️ 10 remaining                   │
└─────────────────────────────────────────────────┘
```

### **Batch ที่ถูก Reset ทั้งหมด**
```
┌═════════════════════════════════════════════════┐
║ ⚠️  BATCH FULLY RESET                          ║
║ All items have been reset by admin             ║
║ Last reset: Nov 15, 2025 14:30                 ║
╠─────────────────────────────────────────────────╢
│ 📊 BATCH_VER_20251115_003 🔄                   │
│ Created: Nov 15, 2025 10:30                    │
│ Status: ✅ Completed | Items: 25 (original)    │
│ 🔄 25 reset                                     │
└─────────────────────────────────────────────────┘
```

## 🔧 **ไฟล์ที่แก้ไข**

### **expenses/my_batches.php**
- เพิ่ม query สำหรับตรวจสอบสถานะ reset
- เพิ่ม visual indicators สำหรับ batch ที่ถูก reset
- เพิ่ม CSS styling สำหรับ reset batches

## 🎯 **ประโยชน์**

### **สำหรับ Verification Team:**
- ✅ ทราบทันทีว่า batch ใดถูก reset
- ✅ เห็นจำนวนรายการที่เหลืออยู่ใน batch
- ✅ ทราบเวลาที่ถูก reset ล่าสุด

### **สำหรับ Administrator:**
- ✅ ติดตามผลของการ reset ที่ทำไป
- ✅ เห็นภาพรวมของ batch ที่ได้รับผลกระทบ
- ✅ ตรวจสอบประสิทธิภาพของการ reset

## 🚀 **การใช้งาน**

1. **เข้าสู่หน้า My Batches**: `expenses/my_batches.php?type=verification`
2. **ดู Batch ที่ถูก Reset**: จะมี warning banner สีเหลือง
3. **ตรวจสอบรายละเอียด**: คลิก "View" เพื่อดูรายการที่เหลือ
4. **ทำ Batch ใหม่**: รายการที่ถูก reset จะปรากฏใน multi_verification.php

**🎉 ระบบแสดงสถานะ Reset ใน My Batches พร้อมใช้งานแล้ว!**

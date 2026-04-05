# Admin Batch Management Reset Enhancement

## 🎯 **Enhancement Overview**

ปรับปรุง `admin/batch_management.php` เพื่อแสดงข้อมูล reset tracking ครบถ้วน:

1. **Summary Statistics**: เพิ่ม reset cards และปรับค่าตาม reset status
2. **Batch Operations List**: แสดง reset indicators ใน batch list

## 🔧 **Changes Implemented**

### **1. Enhanced Summary Statistics Query**

#### **Before:**
```sql
SELECT
    COUNT(*) as total_batches,
    SUM(CASE WHEN operation_type = 'verification' THEN 1 ELSE 0 END) as verification_count,
    SUM(CASE WHEN operation_type = 'review' THEN 1 ELSE 0 END) as review_count,
    -- Basic status counts only
```

#### **After:**
```sql
SELECT
    COUNT(*) as total_batches,
    SUM(CASE WHEN operation_type = 'verification' THEN 1 ELSE 0 END) as verification_count,
    SUM(CASE WHEN operation_type = 'review' THEN 1 ELSE 0 END) as review_count,
    -- Reset statistics
    SUM(CASE WHEN is_reset = 1 THEN 1 ELSE 0 END) as reset_batches_count,
    COALESCE(SUM(reset_count), 0) as total_reset_items,
    COALESCE(SUM(total_amount), 0) as original_total_amount,
    -- Active statistics (excluding fully reset batches)
    SUM(CASE WHEN is_reset = 0 OR (is_reset = 1 AND reset_count < item_count) THEN 1 ELSE 0 END) as active_batches_count,
    -- Active verification/review counts
    -- Calculate reset amount
    COALESCE(SUM(CASE WHEN is_reset = 1 THEN 
        (total_amount * reset_count / GREATEST(item_count, 1))
        ELSE 0 END), 0) as reset_total_amount
```

### **2. Enhanced Summary Statistics Cards**

#### **Active Statistics Row:**
```php
<!-- Active Batches Statistics -->
<div class="col-md-2">
    <div class="card bg-primary text-white">
        <div class="card-body text-center">
            <h4><?php echo $summary['active_batches_count']; ?></h4>
            <small>Active Batches</small>
            <div class="mt-1">
                <small class="opacity-75">
                    Total: <?php echo $summary['total_batches']; ?>
                </small>
            </div>
        </div>
    </div>
</div>
```

#### **Reset Statistics Row:**
```php
<!-- Reset Statistics Row -->
<?php if ($summary['reset_batches_count'] > 0): ?>
<div class="row mb-4">
    <div class="col-md-3">
        <div class="card bg-warning text-dark border-warning">
            <div class="card-body text-center">
                <h4>
                    <i class="fas fa-undo me-2"></i><?php echo $summary['reset_batches_count']; ?>
                </h4>
                <small>Reset Batches</small>
                <div class="mt-1">
                    <small class="opacity-75">
                        <?php echo round(($summary['reset_batches_count'] / $summary['total_batches']) * 100, 1); ?>% of total
                    </small>
                </div>
            </div>
        </div>
    </div>
    <!-- Reset Items, Reset Amount, Reset Impact cards -->
</div>
<?php endif; ?>
```

### **3. Enhanced Batch Operations List**

#### **Batch ID Column with Reset Indicators:**
```php
<td>
    <strong><?php echo htmlspecialchars($batch['batch_id']); ?></strong>
    
    <?php if ($batch['is_reset'] == 1): ?>
        <br><div class="badge bg-warning text-dark me-1">
            <i class="fas fa-undo me-1"></i>Reset Batch
        </div>
        <?php if ($batch['reset_count'] > 0): ?>
            <br><small class="text-warning">
                <i class="fas fa-info-circle me-1"></i>
                <?php echo $batch['reset_count']; ?> items reset
                <?php if ($batch['last_reset_at']): ?>
                    <br>Last reset: <?php echo date('M j, H:i', strtotime($batch['last_reset_at'])); ?>
                <?php endif; ?>
            </small>
        <?php endif; ?>
    <?php endif; ?>
</td>
```

#### **Items Column with Reset Progress:**
```php
<td>
    <span class="fw-bold"><?php echo $batch['total_items']; ?></span> items
    
    <?php if ($batch['is_reset'] == 1 && $batch['reset_count'] > 0): ?>
        <div class="mt-1">
            <small class="text-warning">
                <i class="fas fa-undo me-1"></i>
                <?php echo $batch['reset_count']; ?> reset
                <?php 
                $remaining_items = $batch['total_items'] - $batch['reset_count'];
                if ($remaining_items > 0): ?>
                    (<?php echo $remaining_items; ?> remaining)
                <?php else: ?>
                    (fully reset)
                <?php endif; ?>
            </small>
        </div>
    <?php endif; ?>
    
    <!-- Progress bar with reset indicator -->
    <div class="progress progress-mini mt-1">
        <div class="progress-bar bg-success" style="width: <?php echo $progress; ?>%"></div>
        <div class="progress-bar bg-danger" style="width: <?php echo $failed_progress; ?>%"></div>
        <?php if ($reset_progress > 0): ?>
            <div class="progress-bar bg-warning" style="width: <?php echo $reset_progress; ?>%"></div>
        <?php endif; ?>
    </div>
</td>
```

#### **Status Column with Reset Status:**
```php
<td>
    <?php if ($batch['is_reset'] == 1): ?>
        <!-- Show Reset status for reset batches -->
        <span class="badge bg-warning text-dark status-badge">
            <i class="fas fa-undo me-1"></i>Reset
        </span>
        <?php if ($batch['last_reset_at']): ?>
            <br><small class="text-warning">
                <?php echo date('M j, H:i', strtotime($batch['last_reset_at'])); ?>
            </small>
        <?php endif; ?>
    <?php else: ?>
        <!-- Show original status for non-reset batches -->
        <span class="badge bg-<?php echo $color; ?> status-badge">
            <?php echo ucfirst($batch['status']); ?>
        </span>
    <?php endif; ?>
</td>
```

## 📊 **Visual Enhancements**

### **Summary Statistics:**

#### **Active Statistics Cards:**
- **Active Batches**: แสดงจำนวน batches ที่ยังไม่ถูก reset หมด
- **Active Verification**: แสดงจำนวน verification batches ที่ยังใช้งานได้
- **Active Review**: แสดงจำนวน review batches ที่ยังใช้งานได้
- **Total Comparison**: แสดงเปรียบเทียบ active vs total

#### **Reset Statistics Cards:**
- **Reset Batches**: จำนวน batches ที่ถูก reset + เปอร์เซ็นต์
- **Reset Items**: จำนวน items ที่ถูก reset
- **Reset Amount**: ยอดเงินที่ถูก reset
- **Reset Impact**: เปอร์เซ็นต์ผลกระทบต่อยอดรวม

### **Batch Operations List:**

#### **Visual Indicators:**
- **Reset Badge**: สีเหลือง "Reset Batch" สำหรับ reset batches
- **Reset Info**: แสดงจำนวน items ที่ reset และเวลา reset ล่าสุด
- **Progress Bar**: เพิ่มสีเหลืองสำหรับส่วนที่ reset
- **Status Badge**: แสดง "Reset" แทน original status สำหรับ reset batches

#### **Information Display:**
- **Reset Count**: จำนวน items ที่ถูก reset
- **Remaining Items**: จำนวน items ที่เหลือ
- **Reset Timestamp**: วันที่และเวลาที่ reset ล่าสุด
- **Visual Consistency**: สีเหลืองสอดคล้องกันทั้งหมด

## 🎯 **Benefits**

### **For Administrators:**
1. **Complete Visibility**: เห็นภาพรวม reset operations ทั้งหมด
2. **Quick Identification**: ระบุ reset batches ได้ทันที
3. **Impact Assessment**: เห็นผลกระทบของ reset operations
4. **Progress Tracking**: ติดตาม reset progress ได้ชัดเจน

### **For System Management:**
1. **Data Integrity**: แสดงข้อมูล reset tracking ครบถ้วน
2. **Visual Consistency**: UI สอดคล้องกับ my_batches.php
3. **Performance Optimized**: ใช้ query เดียวดึงข้อมูลทั้งหมด
4. **Maintainable Code**: โครงสร้างชัดเจนแก้ไขง่าย

## 🔧 **Technical Implementation**

### **Database Fields Used:**
- `is_reset`: Boolean flag สำหรับ reset status
- `reset_count`: จำนวน items ที่ถูก reset
- `last_reset_at`: timestamp ของ reset ล่าสุด
- `last_reset_by`: user ที่ทำ reset ล่าสุด

### **Calculations:**
- **Active Batches**: `is_reset = 0 OR (is_reset = 1 AND reset_count < item_count)`
- **Reset Amount**: `total_amount * reset_count / item_count`
- **Reset Percentage**: `(reset_amount / original_total_amount) * 100`
- **Progress Bar**: แบ่งเป็น completed, failed, และ reset

### **Conditional Display:**
- **Reset Statistics Row**: แสดงเฉพาะเมื่อมี reset batches
- **Reset Indicators**: แสดงเฉพาะ batches ที่ถูก reset
- **Status Override**: แสดง "Reset" แทน original status

## 🎉 **Result**

### **Before Enhancement:**
```
❌ ไม่แสดงข้อมูล reset ใน summary statistics
❌ ไม่เห็น reset indicators ใน batch list
❌ ไม่รู้ว่า batch ไหนถูก reset แล้ว
❌ ไม่เห็นผลกระทบของ reset operations
```

### **After Enhancement:**
```
✅ แสดง reset statistics ครบถ้วนใน summary
✅ เห็น reset indicators ชัดเจนใน batch list
✅ ระบุ reset batches ได้ทันที
✅ เห็นผลกระทบและ progress ของ reset operations
✅ Visual consistency กับ my_batches.php
✅ Complete reset tracking visibility
```

**🎉 Admin Batch Management Reset Enhancement เสร็จสิ้น!**

ตอนนี้ admin interface แสดงข้อมูล reset tracking ครบถ้วน:
- **Summary Statistics**: แยก active vs reset statistics ชัดเจน
- **Batch Operations List**: แสดง reset indicators และ progress
- **Visual Consistency**: สีและ UI สอดคล้องกันทั้งระบบ
- **Complete Visibility**: เห็นภาพรวม reset operations ทั้งหมด

# 📊 คู่มือการ Export Excel

## 🎯 **ภาพรวม**

ระบบ Expenses Management ตอนนี้รองรับการ export ข้อมูลเป็นไฟล์ Excel (.xls) แบบ native โดยไม่ต้องใช้ library เพิ่มเติม พร้อมรองรับภาษาไทยและการจัดรูปแบบที่สวยงาม

---

## 🆚 **เปรียบเทียบ Export Options**

### **📄 CSV Export**
- **ข้อดี:** ไฟล์เล็ก, เปิดได้หลายโปรแกรม, รวดเร็ว
- **ข้อเสีย:** ไม่มีการจัดรูปแบบ, อาจมีปัญหา encoding
- **เหมาะสำหรับ:** การนำเข้าข้อมูลไประบบอื่น, การประมวลผลข้อมูล

### **📊 Excel Export (ใหม่!)**
- **ข้อดี:** จัดรูปแบบสวยงาม, รองรับภาษาไทย, เปิดใน Excel ได้ทันที
- **ข้อเสีย:** ไฟล์ใหญ่กว่า CSV เล็กน้อย
- **เหมาะสำหรับ:** รายงาน, การนำเสนอ, การวิเคราะห์ข้อมูล

---

## 📍 **ตำแหน่งปุ่ม Export**

### **1. หน้า Expenses List (`expenses/list.php`)**

#### **Export Button Group:**
```
[Export CSV] [Export Excel] [CSV (Per Receipt)] [Excel (Per Receipt)]
```

- **Export CSV** - CSV แบบสรุป (outline button)
- **Export Excel** - Excel แบบสรุป (สีเขียว)
- **CSV (Per Receipt)** - CSV แยกตามใบเสร็จ (outline info)
- **Excel (Per Receipt)** - Excel แยกตามใบเสร็จ (สีฟ้า)

### **2. หน้า Reports (`reports/index.php`)**

#### **Quick Export Section:**
```
[Export to CSV] [Export to Excel] [Print Report]
```

#### **Export Options Section:**
```
[CSV (Regular)] [Excel (Regular)] [CSV (Per Receipt)] [Excel (Per Receipt)]
```

#### **Expenses List Section:**
```
[CSV] [Excel] [CSV (Per Receipt)] [Excel (Per Receipt)]
```

---

## 🔧 **คุณสมบัติ Excel Export**

### **📋 Excel Regular (`api/export_excel.php`)**

#### **Headers ภาษาไทย:**
- ลำดับ, เลขที่ค่าใช้จ่าย, วันที่งาน, เลขที่บุ๊คกิ้ง
- รายการ, ลูกค้า, คนขับ, เลขที่ตู้, ทะเบียนรถ
- บัญชีจ่าย, ผู้ขอ, ผู้รับ, ผู้จ่าย, วันที่เบิก
- เลขที่โอน, จำนวนเงินโอน, จำนวนเงินรวม
- เลขที่ใบเสร็จ, รวมใบเสร็จ, หักใบเสร็จ, จำนวนเงินตรงกัน
- สถานะ, รายละเอียดเพิ่มเติม

#### **Verification & Review Fields:**
- จำนวนเงิน (ตรวจสอบ), เลขที่โอน (ตรวจสอบ), วันที่ (ตรวจสอบ)
- ตรวจสอบโดย, รหัสชุดตรวจสอบ
- จำนวนเงิน (อนุมัติ), เลขที่โอน (อนุมัติ), วันที่ (อนุมัติ)
- อนุมัติโดย, รหัสชุดอนุมัติ

#### **Rejection & Return Fields:**
- เหตุผลปฏิเสธ, วันที่ปฏิเสธ, ปฏิเสธโดย
- เหตุผลส่งคืน, วันที่ส่งคืน, ส่งคืนโดย

#### **System Fields:**
- สร้างโดย, วันที่สร้าง, วันที่อัปเดต

### **📋 Excel Per Receipt (`api/export_excel_per_receipt.php`)**

#### **รายละเอียดแยกตามใบเสร็จ:**
- ข้อมูล expense พื้นฐานเหมือน Excel Regular
- **เพิ่มเติม:** เลขที่ใบเสร็จ, จำนวนเงินใบเสร็จ, จำนวนเงินหัก
- **เพิ่มเติม:** จำนวนเงินสุทธิ, ประเภทการหัก, หมายเหตุการหัก

#### **การแสดงผล:**
- **Expense ไม่มีใบเสร็จ:** แสดง 1 บรรทัด พร้อมข้อมูล expense
- **Expense มีใบเสร็จ:** แสดงข้อมูล expense ในบรรทัดแรก, ใบเสร็จอื่นๆ ในบรรทัดถัดไป

---

## 🎨 **การจัดรูปแบบ Excel**

### **📊 Styles และ Formatting**

#### **Header Style:**
- **Font:** Tahoma, Size 11, Bold
- **Background:** สีเทาอ่อน (#D9D9D9)
- **Alignment:** Center, Middle
- **Borders:** เส้นขอบทุกด้าน

#### **Data Style:**
- **Font:** Tahoma, Size 10
- **Alignment:** Top, Text Wrap
- **Borders:** เส้นขอบทุกด้าน

#### **Number Style:**
- **Font:** Tahoma, Size 10
- **Alignment:** Right, Top
- **Format:** #,##0.00 (จำนวนเงินมีจุดทศนิยม)
- **Borders:** เส้นขอบทุกด้าน

### **📏 Column Widths**
- **ลำดับ:** 80px
- **เลขที่ค่าใช้จ่าย:** 120px
- **วันที่:** 100px
- **รายการ/ลูกค้า/คนขับ:** 150px
- **จำนวนเงิน:** 100px
- **รายละเอียด:** 200px

### **🔤 Font Support**
- **Thai Font:** Tahoma with CharSet 222
- **UTF-8 Encoding:** รองรับภาษาไทยเต็มรูปแบบ
- **XML Escaping:** ป้องกันปัญหาอักขระพิเศษ

---

## 💻 **เทคนิคการใช้งาน**

### **🔍 การกรองข้อมูลก่อน Export**

#### **ใน Expenses List:**
1. **ใช้ Search Box** - ค้นหาตาม Expense No, Booking No, Item, Customer, Driver
2. **เลือก Status Filter** - pending, verified, reviewed, rejected, returned
3. **เลือก Date Range** - กำหนดช่วงวันที่
4. **กด Export** - ข้อมูลที่ export จะตามการกรองที่ตั้งไว้

#### **ใน Reports:**
1. **เลือก Date Range** - วันที่เริ่มต้นและสิ้นสุด
2. **เลือก Status Filter** - สถานะที่ต้องการ
3. **เลือก User Filter** (Admin เท่านั้น) - ผู้สร้างข้อมูล
4. **เลือก Item/Customer Filter** - รายการหรือลูกค้าเฉพาะ
5. **กด Export** - ได้ข้อมูลตามเงื่อนไขที่กำหนด

### **📱 การใช้งานบน Mobile**
- **Button Groups** จัดเรียงแนวตั้งบนหน้าจอเล็ก
- **Icons** ชัดเจน เข้าใจง่าย
- **Touch-friendly** ปุ่มขนาดเหมาะสม

---

## 🔧 **เทคนิคการพัฒนา**

### **📄 Excel XML Format**

#### **Structure:**
```xml
<?xml version="1.0" encoding="UTF-8"?>
<?mso-application progid="Excel.Sheet"?>
<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet">
  <DocumentProperties>...</DocumentProperties>
  <ExcelWorkbook>...</ExcelWorkbook>
  <Styles>...</Styles>
  <Worksheet ss:Name="รายงานค่าใช้จ่าย">
    <Table>
      <Column ss:Width="80"/>
      <Row>
        <Cell ss:StyleID="Header">
          <Data ss:Type="String">ลำดับ</Data>
        </Cell>
      </Row>
    </Table>
  </Worksheet>
</Workbook>
```

#### **Key Functions:**
```php
// Encoding function
function encodeForExcel($text) {
    if (empty($text)) return '';
    
    if (!mb_check_encoding($text, 'UTF-8')) {
        $text = mb_convert_encoding($text, 'UTF-8', 'auto');
    }
    
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

// Headers
header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
```

### **🔄 Role-based Access**
```php
// Data Entry - เฉพาะข้อมูลที่สร้างเอง
if ($user_role === 'data_entry') {
    $where_conditions[] = 'e.created_by = ?';
    $params[] = $user_id;
}

// Reviewer/Administrator - ข้อมูลทั้งหมด
// ไม่มีเงื่อนไขเพิ่มเติม
```

---

## 🚀 **ข้อดีของ Native Excel Export**

### **✅ ไม่ต้องใช้ External Libraries**
- **ไม่ต้องติดตั้ง PhpSpreadsheet** - ลดความซับซ้อน
- **ไม่ต้อง Composer** - ใช้งานได้ทันที
- **ไม่มี Dependencies** - ลดปัญหาความเข้ากันได้

### **✅ Performance ดี**
- **Memory Usage ต่ำ** - ไม่โหลด library ใหญ่
- **Speed เร็ว** - generate XML โดยตรง
- **File Size เหมาะสม** - ไม่มี overhead

### **✅ Compatibility สูง**
- **Excel 2003+** - รองรับ Excel รุ่นเก่า
- **LibreOffice Calc** - เปิดได้
- **Google Sheets** - import ได้

### **✅ Customization ง่าย**
- **แก้ไข Style** - เปลี่ยน font, สี, ขนาด
- **เพิ่ม Column** - เพิ่มข้อมูลใหม่
- **ปรับ Layout** - จัดรูปแบบตามต้องการ

---

## 📊 **ตัวอย่างการใช้งาน**

### **🎯 สำหรับ Data Entry**
1. **เข้าหน้า Expenses List**
2. **กรองข้อมูลตามต้องการ** (วันที่, สถานะ)
3. **เลือก Export Excel** สำหรับรายงานสวยงาม
4. **เลือก Excel (Per Receipt)** สำหรับรายละเอียดครบถ้วน

### **🎯 สำหรับ Reviewer/Administrator**
1. **เข้าหน้า Reports**
2. **ตั้งค่า Filter** (วันที่, ผู้ใช้, สถานะ)
3. **เลือก Export Excel** จาก Quick Export
4. **ใช้ Excel (Per Receipt)** สำหรับการตรวจสอบรายละเอียด

### **🎯 สำหรับการนำเสนอ**
1. **Export Excel Regular** - ข้อมูลสรุป
2. **เปิดใน Excel** - จัดรูปแบบเพิ่มเติม
3. **สร้าง Charts** - กราฟและแผนภูมิ
4. **Print หรือ Save PDF** - สำหรับการนำเสนอ

---

## ⚠️ **ข้อควรระวัง**

### **📁 File Size**
- **Excel files ใหญ่กว่า CSV** - ประมาณ 2-3 เท่า
- **ข้อมูลมาก** - อาจใช้เวลา generate นาน
- **แนะนำ** - กรองข้อมูลก่อน export

### **🔧 Browser Compatibility**
- **Modern Browsers** - Chrome, Firefox, Safari, Edge
- **Download Behavior** - ขึ้นกับการตั้งค่า browser
- **File Association** - ตรวจสอบว่า .xls เปิดด้วย Excel

### **💾 Memory Usage**
- **Large Datasets** - อาจใช้ memory มาก
- **Server Limits** - ตรวจสอบ PHP memory_limit
- **Timeout** - ตรวจสอบ max_execution_time

---

## 🎉 **สรุป**

### **✅ Excel Export พร้อมใช้งาน!**
- **Native Excel Format** - ไม่ต้องใช้ library เพิ่มเติม
- **Thai Language Support** - รองรับภาษาไทยเต็มรูปแบบ
- **Beautiful Formatting** - จัดรูปแบบสวยงาม
- **Multiple Options** - Regular และ Per Receipt
- **Easy Access** - ปุ่มใช้งานง่ายในทุกหน้า

### **🚀 ประโยชน์ที่ได้รับ**
- **รายงานสวยงาม** - เหมาะสำหรับการนำเสนอ
- **ข้อมูลครบถ้วน** - รายละเอียดแยกตามใบเสร็จ
- **ใช้งานง่าย** - เปิดใน Excel ได้ทันที
- **ไม่มีปัญหา Encoding** - ภาษาไทยแสดงถูกต้อง

**ลองใช้งาน Excel Export และสัมผัสความสะดวกใหม่!** 📊✨

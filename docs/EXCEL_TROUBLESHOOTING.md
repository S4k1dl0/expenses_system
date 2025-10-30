# Excel Export Troubleshooting Guide

## 🚨 Common Issues and Solutions

### Issue 1: "File format is invalid" Error

**Problem:** Excel files download but can't be opened, showing "can't be opened right now the file format is invalid"

**Causes:**
- Output buffer corruption (HTML/text mixed with Excel binary data)
- Conflicting HTTP headers
- Memory/execution time limits exceeded
- PHP errors during file generation

**Solutions Applied:**
1. **Clean Output Buffer:**
   ```php
   if (ob_get_level()) {
       ob_end_clean();
   }
   ```

2. **Simplified HTTP Headers:**
   ```php
   header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
   header('Content-Disposition: attachment; filename="' . $filename . '"');
   header('Cache-Control: no-cache, no-store, must-revalidate');
   header('Pragma: no-cache');
   header('Expires: 0');
   ```

3. **Increased Limits:**
   ```php
   ini_set('memory_limit', '256M');
   ini_set('max_execution_time', 300);
   ```

4. **Error Handling:**
   ```php
   try {
       $writer = new Xlsx($spreadsheet);
       $writer->save('php://output');
   } catch (Exception $e) {
       if (ob_get_level()) {
           ob_end_clean();
       }
       header('Content-Type: text/plain');
       echo 'Error generating Excel file: ' . $e->getMessage();
   }
   ```

### Issue 2: PhpSpreadsheet Not Found

**Problem:** "Class 'PhpOffice\PhpSpreadsheet\Spreadsheet' not found"

**Solutions:**
1. **Install Dependencies:**
   ```bash
   php composer.phar install --no-dev --optimize-autoloader
   ```

2. **Check Autoloader:**
   ```php
   require_once '../vendor/autoload.php';
   ```

3. **Verify Installation:**
   - Check if `vendor/` directory exists
   - Check if `vendor/autoload.php` exists
   - Check if `vendor/phpoffice/` directory exists

### Issue 3: Memory Limit Exceeded

**Problem:** "Fatal error: Allowed memory size exhausted"

**Solutions:**
1. **Increase Memory Limit:**
   ```php
   ini_set('memory_limit', '512M'); // or higher
   ```

2. **Optimize Data Processing:**
   - Process data in smaller chunks
   - Unset large variables after use
   - Use streaming for very large datasets

### Issue 4: Execution Time Exceeded

**Problem:** "Fatal error: Maximum execution time exceeded"

**Solutions:**
1. **Increase Time Limit:**
   ```php
   ini_set('max_execution_time', 600); // 10 minutes
   ```

2. **Optimize Queries:**
   - Use efficient database queries
   - Add proper indexes
   - Limit result sets

## 🧪 Testing PhpSpreadsheet Installation

Create a test file to verify PhpSpreadsheet is working:

```php
<?php
require_once 'vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

try {
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setCellValue('A1', 'Test');
    
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="test.xlsx"');
    
    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    
    echo "✅ PhpSpreadsheet is working!";
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage();
}
?>
```

## 🔍 Debugging Steps

### 1. Check PHP Error Log
- Look for PHP errors in server error log
- Enable error reporting: `error_reporting(E_ALL);`

### 2. Check Browser Network Tab
- Verify Content-Type header
- Check response size (0 bytes = error)
- Look for HTTP error codes

### 3. Test File Download
- Right-click → Save As to download file
- Check file size on disk
- Try opening with different Excel versions

### 4. Verify Server Environment
- PHP version compatibility (7.4+)
- Available memory and execution time
- File permissions for vendor/ directory

## 📋 Deployment Checklist

### Before Deployment:
- [ ] Upload composer.json, composer.lock, composer.phar
- [ ] Run `php composer.phar install --no-dev --optimize-autoloader`
- [ ] Verify vendor/autoload.php exists
- [ ] Test PhpSpreadsheet with simple script

### After Deployment:
- [ ] Test Excel export functionality
- [ ] Check file downloads correctly
- [ ] Verify files open in Excel
- [ ] Test with different data sizes
- [ ] Monitor server error logs

## 🚀 Performance Optimization

### For Large Datasets:
1. **Use Streaming Writer** (for very large files):
   ```php
   use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
   $writer = new Xlsx($spreadsheet);
   $writer->setPreCalculateFormulas(false);
   ```

2. **Optimize Memory Usage:**
   ```php
   $spreadsheet->disconnectWorksheets();
   unset($spreadsheet);
   ```

3. **Database Optimization:**
   - Use LIMIT for testing
   - Add proper indexes
   - Use prepared statements

## 📞 Support

If issues persist:
1. Check server PHP error logs
2. Verify PhpSpreadsheet version compatibility
3. Test with minimal data set
4. Contact server administrator for memory/time limit increases

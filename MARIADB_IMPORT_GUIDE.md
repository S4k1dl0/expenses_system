# 🗄️ MariaDB 5.5.68 Import Guide

## ❌ Problem with Original SQL File

The original `expenses_system-2.sql` file contains:
- **JSON data types** (not supported in MariaDB 5.5.68)
- **JSON functions** (JSON_LENGTH, JSON_EXTRACT, JSON_UNQUOTE)
- **Modern MySQL syntax** not compatible with MariaDB 5.5.68

## ✅ Solution: Use Compatible Files

### 📁 Files to Import (in order):

1. **`expenses_system_mariadb55_compatible.sql`** - Main schema
2. **`sample_data_mariadb55.sql`** - Sample data (optional)

---

## 🚀 Import Instructions

### Method 1: phpMyAdmin (Recommended)

1. **Login to phpMyAdmin**
2. **Create Database:**
   ```sql
   CREATE DATABASE expenses_system CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
3. **Select the database**
4. **Import files in order:**
   - Click "Import" tab
   - Choose file: `expenses_system_mariadb55_compatible.sql`
   - Click "Go"
   - Wait for completion
   - Import `sample_data_mariadb55.sql` (if needed)

### Method 2: Command Line

```bash
# Create database
mysql -u nksl_expense -p -e "CREATE DATABASE expenses_system CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# Import main schema
mysql -u nksl_expense -p expenses_system < expenses_system_mariadb55_compatible.sql

# Import sample data (optional)
mysql -u nksl_expense -p expenses_system < sample_data_mariadb55.sql
```

### Method 3: MySQL Workbench

1. **Connect to server**
2. **Create schema:** `expenses_system`
3. **Open SQL file:** `expenses_system_mariadb55_compatible.sql`
4. **Execute script**
5. **Import sample data** (if needed)

---

## 🔧 Key Differences from Original

### 1. **Stored Procedures**

**Original (with JSON):**
```sql
CREATE PROCEDURE CreateBatchOperation(
    IN p_expense_ids JSON,  -- ❌ Not supported
    ...
)
```

**Compatible (with TEXT):**
```sql
CREATE PROCEDURE CreateBatchOperation(
    IN p_expense_ids_text TEXT,  -- ✅ Supported
    ...
)
```

### 2. **Data Types**

| Original | Compatible | Reason |
|----------|------------|---------|
| `JSON` | `TEXT` | JSON type not available |
| `JSON_LENGTH()` | String counting | JSON functions not available |
| `JSON_EXTRACT()` | `SUBSTRING_INDEX()` | JSON functions not available |

### 3. **Batch Processing**

**Original format:**
```json
[{"expense_id":1,"amount":1500.00},{"expense_id":2,"amount":2500.00}]
```

**Compatible format:**
```text
1:1500.00,2:2500.00
```

---

## 🧪 Verify Import Success

### 1. **Check Tables**
```sql
SHOW TABLES;
-- Should show 11 tables
```

### 2. **Check Procedures**
```sql
SHOW PROCEDURE STATUS WHERE Db = 'expenses_system';
-- Should show CreateBatchOperation and AddWorkflowHistory
```

### 3. **Test Sample Data**
```sql
SELECT COUNT(*) FROM users;     -- Should return 5
SELECT COUNT(*) FROM expenses;  -- Should return 5
SELECT COUNT(*) FROM customers; -- Should return 5
```

### 4. **Test Procedures**
```sql
-- Test batch operation creation
CALL CreateBatchOperation('verification', 3, '1:1500.00,2:2500.00', 4000.00, @batch_id);
SELECT @batch_id;
```

---

## 🔒 Security Notes

### Default User Credentials
- **Username:** All users
- **Password:** `password`
- **Hash:** `$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi`

### ⚠️ Important: Change Passwords in Production!

```sql
-- Update admin password
UPDATE users SET password = '$2y$10$YOUR_NEW_HASH_HERE' WHERE username = 'admin';
```

---

## 🐛 Troubleshooting

### Error: "Unknown column type 'JSON'"
- **Cause:** Using original SQL file with JSON types
- **Solution:** Use `expenses_system_mariadb55_compatible.sql` instead

### Error: "FUNCTION JSON_LENGTH does not exist"
- **Cause:** Using original procedures with JSON functions
- **Solution:** Import compatible procedures from our file

### Error: "You have an error in your SQL syntax"
- **Cause:** Modern MySQL syntax not supported in MariaDB 5.5.68
- **Solution:** Use our compatible SQL files

### Import Timeout
- **Cause:** Large file size
- **Solution:** 
  1. Increase `max_execution_time` in PHP
  2. Use command line import
  3. Import in smaller chunks

---

## 📊 Database Structure Overview

### Core Tables
- `users` - User accounts and roles
- `customers` - Customer information
- `items` - Expense item types
- `expenses` - Main expense records

### Batch Processing
- `batch_operations` - Batch operation records
- `batch_items` - Items in each batch
- `batch_documents` - Uploaded documents
- `batch_performance_logs` - Performance tracking

### Workflow & Audit
- `expense_workflow_history` - Detailed workflow tracking
- `activity_logs` - System activity audit trail
- `receipt_numbers` - Receipt number tracking

---

## ✅ Success Checklist

- [ ] Database created successfully
- [ ] All 11 tables imported
- [ ] 2 stored procedures created
- [ ] Sample data imported (if using)
- [ ] No import errors
- [ ] Test queries work
- [ ] Procedures execute successfully
- [ ] Ready for application connection

---

**🎉 Your MariaDB 5.5.68 compatible database is ready!**

Next step: Configure your application's `config/database.php` with the correct credentials.

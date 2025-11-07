# Export Filters Documentation

## 📊 Filter Support in Excel/CSV Exports

All export functions now support the same filters as the web interface, ensuring exported data matches what users see on screen.

## 🔍 Supported Filter Parameters

### 1. Date Filters

**Available on Both Pages:**
- `date_from` - Start date (YYYY-MM-DD format)
- `date_to` - End date (YYYY-MM-DD format)

**Legacy Support:**
- `start_date` - Alternative start date parameter
- `end_date` - Alternative end date parameter

**Database Field:** Filters by `job_open_date` (not `created_at`)

**Example:**
```
/api/export_excel_phpspreadsheet.php?date_from=2024-01-01&date_to=2024-12-31
```

### 2. Search Filter

**Available on Both Pages:**
- `search` - Text search across multiple fields:
  - Expense Number (`exno`)
  - Booking Number (`bookingno`)
  - Item Name (`item.name`)
  - Customer Name (`customer.name`)
  - Driver Name (`driver.name`)

**Example:**
```
/api/export_excel_phpspreadsheet.php?search=EXP001
```

### 3. Status Filter

**From Both Pages:**
- `status` - Filter by expense status:
  - `pending` - Pending expenses
  - `verified` - Verified expenses
  - `reviewed` - Reviewed expenses
  - `rejected` - Rejected expenses
  - `returned` - Returned expenses
  - `all` or empty - All statuses

**Example:**
```
/api/export_excel_phpspreadsheet.php?status=pending
```

### 4. User Filter

**For Admin/Reviewer/Report Viewer roles:**
- `user_id` - Filter by expense creator
- Only available for users with appropriate permissions

**Example:**
```
/api/export_excel_phpspreadsheet.php?user_id=123
```

## 🎯 Export Files Supporting Filters

### ✅ Fully Supported:
- `export_csv.php` - CSV regular export
- `export_csv_per_receipt.php` - CSV per-receipt export
- `export_excel_phpspreadsheet.php` - Excel regular export
- `export_excel_per_receipt_phpspreadsheet.php` - Excel per-receipt export

### 📋 Filter Logic:

```php
// Date filters (flexible parameter names) - Uses job_open_date
if (!empty($_GET['start_date'])) {
    $where_conditions[] = "DATE(e.job_open_date) >= ?";
    $params[] = $_GET['start_date'];
} elseif (!empty($_GET['date_from'])) {
    $where_conditions[] = "DATE(e.job_open_date) >= ?";
    $params[] = $_GET['date_from'];
}

// Search filter (multiple fields)
if (!empty($_GET['search'])) {
    $where_conditions[] = "(e.exno LIKE ? OR e.bookingno LIKE ? OR i.name LIKE ? OR c.name LIKE ? OR d.name LIKE ?)";
    $search_param = '%' . $_GET['search'] . '%';
    $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param, $search_param]);
}

// Status filter
if (!empty($_GET['status']) && $_GET['status'] !== 'all') {
    $where_conditions[] = "e.status = ?";
    $params[] = $_GET['status'];
}
```

## 🚀 Usage Examples

### From Reports Page (Full Filters):
```html
<!-- Search, date range, and status filter -->
<a href="../api/export_excel_phpspreadsheet.php?search=EXP001&date_from=2024-01-01&date_to=2024-12-31&status=pending">
    Export Pending Expenses with "EXP001" (Jan-Dec 2024)
</a>
```

### From Expenses List (Full Filters):
```html
<!-- Search, date range, and status filter -->
<a href="../api/export_excel_phpspreadsheet.php?search=customer123&date_from=2024-06-01&date_to=2024-06-30&status=verified">
    Export Verified Expenses for Customer123 (June 2024)
</a>
```

### Combined Filters:
```html
<!-- All filters combined -->
<a href="../api/export_excel_phpspreadsheet.php?search=EXP&date_from=2024-01-01&date_to=2024-12-31&status=pending&user_id=5">
    Export Pending Expenses with "EXP" from 2024 by User 5
</a>
```

## 📱 UI Filter Layout

### Reports Page Layout:
```
[Search Input (4 cols)] [Date From (2 cols)] [Date To (2 cols)] [Status (2 cols)] [User (2 cols)] [Filter] [Reset]
```

### Expenses List Layout:
```
[Search Input (3 cols)] [Date From (2 cols)] [Date To (2 cols)] [Status (2 cols)] [Filter] [Reset] [Reports]
```

## 🔧 Implementation in UI

### Automatic Filter Passing:
All export buttons use `http_build_query($_GET)` to automatically pass current filters:

```php
<a href="../api/export_excel_phpspreadsheet.php?<?php echo http_build_query($_GET); ?>" 
   class="btn btn-success">
    <i class="fas fa-file-excel"></i> Export to Excel
</a>
```

This ensures that:
- ✅ Exported data matches filtered view
- ✅ Users get exactly what they see
- ✅ No confusion about data discrepancies

## 🎯 Role-Based Access Control

### Data Entry Users:
- Can only export their own expenses
- Automatic filter: `e.created_by = {user_id}`

### Admin/Reviewer/Report Viewer:
- Can export all expenses
- Can use `user_id` filter to focus on specific users
- Can see all data across the system

## 📊 Filter Validation

### Date Format:
- Must be in `YYYY-MM-DD` format
- Invalid dates are ignored (no filter applied)

### Search Terms:
- Minimum length: No restriction
- Special characters: Automatically escaped
- Case insensitive: Uses SQL `LIKE` operator

### Status Values:
- Must match exact status values in database
- Invalid statuses are ignored

## 🔍 Debugging Filters

### Check Applied Filters:
1. **URL Parameters:** Verify correct parameters in export URL
2. **Database Query:** Check WHERE clause construction
3. **Result Count:** Compare web view vs export row count

### Common Issues:
- **Wrong parameter names:** `date_from` vs `start_date`
- **Missing filters:** Export shows all data instead of filtered
- **Case sensitivity:** Status values must match exactly

### Testing:
```php
// Debug: Show applied filters
echo "Applied filters: " . print_r($_GET, true);
echo "WHERE clause: " . $where_clause;
echo "Parameters: " . print_r($params, true);
```

## 📈 Performance Considerations

### Large Datasets:
- Date filters significantly improve performance
- Search filters on indexed columns are fast
- Status filters are efficient with proper indexing

### Optimization Tips:
- Use date ranges to limit result sets
- Combine filters to reduce data volume
- Monitor query execution time for large exports

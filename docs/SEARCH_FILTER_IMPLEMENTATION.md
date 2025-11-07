# Search Filter Implementation Guide

## 🔍 Overview

This document explains how search filters are implemented across the expenses system, including the database queries, JOIN requirements, and common issues.

## 📊 Search Filter Logic

### Multi-Field Search
The search filter searches across 5 key fields:
- **Expense Number** (`e.exno`)
- **Booking Number** (`e.bookingno`)
- **Item Name** (`i.name`)
- **Customer Name** (`c.name`)
- **Driver Name** (`d.name`)

### SQL Implementation
```php
// Search filter implementation
if (!empty($_GET['search'])) {
    $where_conditions[] = '(e.exno LIKE ? OR e.bookingno LIKE ? OR i.name LIKE ? OR c.name LIKE ? OR d.name LIKE ?)';
    $search_param = '%' . $_GET['search'] . '%';
    $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param, $search_param]);
}
```

## 🔗 Required Database JOINs

### Essential JOINs for Search
When implementing search filters, **ALL queries** must include these JOINs:

```sql
FROM expenses e
LEFT JOIN items i ON e.item_id = i.id
LEFT JOIN customers c ON e.customer_id = c.id
LEFT JOIN drivers d ON e.driver_id = d.id
LEFT JOIN users u ON e.created_by = u.id  -- If user info needed
```

### Why JOINs are Required
- **`i.name`** - Item names for search
- **`c.name`** - Customer names for search
- **`d.name`** - Driver names for search
- **`u.full_name`** - User names for display/filtering

## ⚠️ Common Issues and Solutions

### Issue 1: Missing JOINs in Secondary Queries

**Problem:**
```
SQLSTATE[42S22]: Column not found: 1054 Unknown column 'i.name' in 'where clause'
```

**Cause:**
Main query has JOINs but secondary queries (count, summary) don't.

**Solution:**
Add the same JOINs to ALL queries that use the same WHERE clause:

```php
// ❌ WRONG - Missing JOINs
$summary_stmt = $db->prepare("
    SELECT COUNT(*) as total_count
    FROM expenses e
    $where_clause  -- This uses i.name, c.name, d.name but no JOINs!
");

// ✅ CORRECT - Include JOINs
$summary_stmt = $db->prepare("
    SELECT COUNT(*) as total_count
    FROM expenses e
    LEFT JOIN items i ON e.item_id = i.id
    LEFT JOIN customers c ON e.customer_id = c.id
    LEFT JOIN drivers d ON e.driver_id = d.id
    $where_clause
");
```

### Issue 2: Column Ambiguity

**Problem:**
```
SQLSTATE[23000]: Column 'status' in field list is ambiguous
```

**Solution:**
Always prefix columns with table aliases:

```php
// ❌ WRONG
SUM(CASE WHEN status = 'open' THEN 1 ELSE 0 END) as open_count

// ✅ CORRECT
SUM(CASE WHEN e.status = 'open' THEN 1 ELSE 0 END) as open_count
```

## 📋 Implementation Checklist

### For Each Page with Search:

#### ✅ PHP Logic:
- [ ] Get search parameter: `$search = $_GET['search'] ?? '';`
- [ ] Add search condition to WHERE clause
- [ ] Use `array_merge()` for multiple search parameters
- [ ] Apply same WHERE clause to all queries

#### ✅ Database Queries:
- [ ] Main data query has all required JOINs
- [ ] Count query has same JOINs as main query
- [ ] Summary query has same JOINs as main query
- [ ] All column references use table aliases

#### ✅ UI Elements:
- [ ] Search input field with proper name attribute
- [ ] Placeholder text explaining searchable fields
- [ ] Form uses GET method
- [ ] Search value preserved in input after submit

## 🎯 Current Implementation Status

### ✅ Fully Implemented:
- **`expenses/list.php`** - Complete with all JOINs
- **`reports/index.php`** - Fixed with proper JOINs
- **Export files** - All support search filtering

### 📊 Query Structure Example:

```php
// Main query
$stmt = $db->prepare("
    SELECT 
        e.*,
        i.name as item_name,
        c.name as customer_name,
        d.name as driver_name,
        u.full_name as created_by_name
    FROM expenses e
    LEFT JOIN items i ON e.item_id = i.id
    LEFT JOIN customers c ON e.customer_id = c.id
    LEFT JOIN drivers d ON e.driver_id = d.id
    LEFT JOIN users u ON e.created_by = u.id
    $where_clause
    ORDER BY e.created_at DESC
");

// Count query (MUST have same JOINs)
$count_stmt = $db->prepare("
    SELECT COUNT(*) as total
    FROM expenses e
    LEFT JOIN items i ON e.item_id = i.id
    LEFT JOIN customers c ON e.customer_id = c.id
    LEFT JOIN drivers d ON e.driver_id = d.id
    LEFT JOIN users u ON e.created_by = u.id
    $where_clause
");

// Summary query (MUST have same JOINs)
$summary_stmt = $db->prepare("
    SELECT
        COUNT(*) as total_count,
        SUM(CASE WHEN e.status = 'open' THEN 1 ELSE 0 END) as open_count
    FROM expenses e
    LEFT JOIN items i ON e.item_id = i.id
    LEFT JOIN customers c ON e.customer_id = c.id
    LEFT JOIN drivers d ON e.driver_id = d.id
    LEFT JOIN users u ON e.created_by = u.id
    $where_clause
");
```

## 🔧 Debugging Tips

### Check Query Structure:
1. **Verify JOINs** - All queries using WHERE clause must have same JOINs
2. **Check Aliases** - Use `e.`, `i.`, `c.`, `d.` prefixes consistently
3. **Test Search** - Try searching for known values in each field

### Common Debug Steps:
```php
// Debug: Show generated WHERE clause
echo "WHERE clause: " . $where_clause . "\n";
echo "Parameters: " . print_r($params, true) . "\n";

// Debug: Test query without search first
// Then add search step by step
```

## 📈 Performance Considerations

### Indexing:
- **`expenses.exno`** - Index for expense number search
- **`expenses.bookingno`** - Index for booking number search
- **`items.name`** - Index for item name search
- **`customers.name`** - Index for customer name search
- **`drivers.name`** - Index for driver name search

### Query Optimization:
- Use `LEFT JOIN` instead of `INNER JOIN` to include records with NULL references
- Consider `LIMIT` for large result sets
- Use prepared statements to prevent SQL injection

## 🎯 Best Practices

1. **Consistent JOINs** - Same JOINs in all related queries
2. **Table Aliases** - Always use aliases and prefix columns
3. **Parameter Binding** - Use prepared statements with bound parameters
4. **Error Handling** - Catch and handle PDO exceptions
5. **Performance** - Add appropriate database indexes
6. **Security** - Validate and sanitize search input

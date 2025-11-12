# JavaScript Debugging Guide

## 🐛 Common JavaScript Issues in Expenses System

This document covers common JavaScript issues and their solutions in the expenses management system.

## 🔢 NaN (Not a Number) Issues

### Issue: selectedAmount showing "NaN"

**Symptoms:**
- Amount display shows "NaN" instead of numeric value
- Calculations fail when selecting checkboxes
- Total amounts are incorrect

**Common Causes:**
1. **Null/Undefined Values:**
   ```javascript
   // ❌ WRONG - Can cause NaN
   totalAmount += parseFloat(expense.transfer_amount);
   
   // ✅ CORRECT - Handle null/undefined
   const amount = expense.transfer_amount || expense.verification_amount || 0;
   const numericAmount = parseFloat(amount);
   if (!isNaN(numericAmount)) {
       totalAmount += numericAmount;
   }
   ```

2. **String Values:**
   ```javascript
   // ❌ WRONG - String concatenation instead of addition
   totalAmount += expense.transfer_amount; // "100" + "200" = "100200"
   
   // ✅ CORRECT - Convert to number first
   totalAmount += parseFloat(expense.transfer_amount) || 0;
   ```

3. **Missing Data Fields:**
   ```javascript
   // ❌ WRONG - Field doesn't exist
   totalAmount += parseFloat(expense.amount); // undefined
   
   // ✅ CORRECT - Check field names
   totalAmount += parseFloat(expense.transfer_amount) || 0;
   ```

### Solution Pattern:
```javascript
function calculateTotal(expenses) {
    let totalAmount = 0;
    
    expenses.forEach(expense => {
        // Multiple fallback fields
        const amount = expense.transfer_amount || expense.verification_amount || 0;
        const numericAmount = parseFloat(amount);
        
        // Validate before adding
        if (!isNaN(numericAmount) && isFinite(numericAmount)) {
            totalAmount += numericAmount;
        } else {
            console.warn('Invalid amount for expense:', expense.id, 'Amount:', amount);
        }
    });
    
    // Handle final NaN
    return isNaN(totalAmount) ? 0 : totalAmount;
}
```

## 📅 Invalid Date Issues

### Issue: dateRange showing "Invalid Date - Invalid Date"

**Symptoms:**
- Date display shows "Invalid Date"
- Date calculations fail
- Date range is incorrect

**Common Causes:**
1. **Null/Undefined Date Values:**
   ```javascript
   // ❌ WRONG - Can create Invalid Date
   const expenseDate = new Date(expense.expense_date);
   
   // ✅ CORRECT - Check for null/undefined
   const dateValue = expense.expense_date || expense.job_open_date || expense.created_at;
   if (dateValue) {
       const expenseDate = new Date(dateValue);
       if (!isNaN(expenseDate.getTime())) {
           // Valid date
       }
   }
   ```

2. **Invalid Date Formats:**
   ```javascript
   // ❌ WRONG - Invalid format
   new Date("2024-13-45"); // Invalid Date
   
   // ✅ CORRECT - Validate format
   function isValidDate(dateString) {
       const date = new Date(dateString);
       return !isNaN(date.getTime());
   }
   ```

3. **Empty Strings:**
   ```javascript
   // ❌ WRONG - Empty string creates Invalid Date
   new Date(""); // Invalid Date
   
   // ✅ CORRECT - Check for empty
   if (dateValue && dateValue.trim()) {
       const date = new Date(dateValue);
   }
   ```

### Solution Pattern:
```javascript
function calculateDateRange(expenses) {
    let minDate = null;
    let maxDate = null;
    
    expenses.forEach(expense => {
        // Multiple fallback fields
        const dateValue = expense.expense_date || expense.job_open_date || expense.created_at;
        
        if (dateValue && dateValue.trim()) {
            const expenseDate = new Date(dateValue);
            
            // Validate date
            if (!isNaN(expenseDate.getTime())) {
                if (!minDate || expenseDate < minDate) minDate = expenseDate;
                if (!maxDate || expenseDate > maxDate) maxDate = expenseDate;
            } else {
                console.warn('Invalid date for expense:', expense.id, 'Date:', dateValue);
            }
        }
    });
    
    // Format output
    if (minDate && maxDate) {
        return minDate.getTime() === maxDate.getTime() ?
            minDate.toLocaleDateString('th-TH') :
            `${minDate.toLocaleDateString('th-TH')} - ${maxDate.toLocaleDateString('th-TH')}`;
    }
    
    return '-';
}
```

## 🔗 JSON Data Issues

### Issue: Data not passed correctly to JavaScript

**Symptoms:**
- Checkbox data is undefined
- Object properties are missing
- Special characters break JSON

**Common Causes:**
1. **JSON Escaping in HTML:**
   ```html
   <!-- ❌ WRONG - Special characters break JSON -->
   <input data-expense='${JSON.stringify(expense)}'>
   
   <!-- ✅ CORRECT - Use jQuery data() -->
   <input class="expense-checkbox">
   <script>
   $('.expense-checkbox').data('expense', expense);
   </script>
   ```

2. **HTML Entity Encoding:**
   ```javascript
   // ❌ WRONG - HTML entities in JSON
   data-expense='{"name":"Customer &amp; Co"}'
   
   // ✅ CORRECT - Use jQuery data()
   $(element).data('expense', {name: "Customer & Co"});
   ```

### Solution Pattern:
```javascript
// Create elements with jQuery and use .data()
function createCheckbox(expense) {
    const checkbox = $('<input>')
        .attr('type', 'checkbox')
        .addClass('expense-checkbox')
        .data('expense', expense); // Safe data storage
    
    return checkbox;
}

// Retrieve data safely
$('.expense-checkbox').change(function() {
    const expenseData = $(this).data('expense'); // Safe data retrieval
    console.log('Expense data:', expenseData);
});
```

## 🔍 Debugging Techniques

### 1. Console Logging:
```javascript
function updateSelectedSummary() {
    selectedExpenses.forEach(expense => {
        console.log('Processing expense:', expense);
        console.log('Amount:', expense.transfer_amount, 'Type:', typeof expense.transfer_amount);
        console.log('Date:', expense.expense_date, 'Valid:', !isNaN(new Date(expense.expense_date).getTime()));
    });
}
```

### 2. Data Validation:
```javascript
function validateExpenseData(expense) {
    const issues = [];
    
    if (!expense.id) issues.push('Missing ID');
    if (!expense.transfer_amount && !expense.verification_amount) issues.push('Missing amount');
    if (!expense.expense_date && !expense.job_open_date) issues.push('Missing date');
    
    if (issues.length > 0) {
        console.warn('Expense validation issues:', issues, expense);
    }
    
    return issues.length === 0;
}
```

### 3. Error Boundaries:
```javascript
function safeCalculation(callback) {
    try {
        return callback();
    } catch (error) {
        console.error('Calculation error:', error);
        return { amount: 0, dateRange: '-' };
    }
}
```

## 🛠️ Prevention Best Practices

### 1. Always Validate Input:
```javascript
// Check for existence and type
if (value && typeof value === 'string' && value.trim()) {
    // Process value
}

// Use fallbacks
const amount = expense.transfer_amount || expense.verification_amount || 0;
```

### 2. Use Safe Parsing:
```javascript
function safeParseFloat(value, defaultValue = 0) {
    const parsed = parseFloat(value);
    return isNaN(parsed) ? defaultValue : parsed;
}

function safeParseDate(value, defaultValue = null) {
    if (!value) return defaultValue;
    const date = new Date(value);
    return isNaN(date.getTime()) ? defaultValue : date;
}
```

### 3. Consistent Data Structure:
```javascript
// Normalize data from API
function normalizeExpenseData(rawExpense) {
    return {
        id: rawExpense.id,
        amount: safeParseFloat(rawExpense.transfer_amount || rawExpense.verification_amount),
        date: safeParseDate(rawExpense.expense_date || rawExpense.job_open_date),
        // ... other fields
    };
}
```

## 🎯 Testing Checklist

### Before Deployment:
- [ ] Test with null/undefined values
- [ ] Test with empty strings
- [ ] Test with invalid dates
- [ ] Test with non-numeric amounts
- [ ] Test with special characters in data
- [ ] Check browser console for errors
- [ ] Test search functionality
- [ ] Test checkbox selection
- [ ] Verify calculations are correct

### Common Test Cases:
```javascript
// Test data scenarios
const testExpenses = [
    { id: 1, transfer_amount: null, expense_date: null },
    { id: 2, transfer_amount: "", expense_date: "" },
    { id: 3, transfer_amount: "abc", expense_date: "invalid-date" },
    { id: 4, transfer_amount: "100.50", expense_date: "2024-01-15" },
];
```

## 🔧 Quick Fixes

### For NaN Issues:
1. Add `|| 0` fallbacks
2. Use `isNaN()` checks
3. Validate before calculations

### For Date Issues:
1. Check for null/empty values
2. Use `isNaN(date.getTime())`
3. Provide fallback dates

### For Data Issues:
1. Use jQuery `.data()` instead of JSON in HTML
2. Validate data structure
3. Add error logging

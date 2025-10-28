# Batch History Management Guide

## Overview
This guide explains how Verification and Reviewer users can view, search, and manage their batch history using the new `my_batches.php` interface.

## Access Points

### 1. Navigation Menu
- **Verification Users**: Expenses → "My Verification Batches"
- **Reviewer Users**: Expenses → "My Review Batches"

### 2. Dashboard Quick Actions
- **Verification Users**: "My Verification Batches" button
- **Reviewer Users**: "My Review Batches" button

### 3. Direct URL
- **Verification**: `/expenses/my_batches.php?type=verification`
- **Review**: `/expenses/my_batches.php?type=review`

## Features

### 1. Summary Statistics
- **Total Batches**: Number of batches created
- **Total Items**: Total expense items processed
- **Total Amount**: Sum of all batch amounts
- **Status Breakdown**: Pending, Completed, Failed counts

### 2. Search and Filtering
- **Search**: By Batch ID or Notes
- **Status Filter**: All, Pending, Processing, Completed, Failed, Cancelled
- **Date Range**: From/To date filters
- **Clear Filters**: Reset all search criteria

### 3. Batch Information Display
Each batch card shows:
- **Batch ID**: Unique identifier with barcode icon
- **Creation Date**: When the batch was created
- **Status Badge**: Color-coded status indicator
- **Item Count**: Number of expenses in batch
- **Total Amount**: Sum of all expenses
- **Progress**: Completed/Failed item counts
- **Notes**: Batch description if available

### 4. Batch Actions
- **View**: Open batch details in `batch_process.php`
- **Retry**: Restart failed batches (owner/admin only)
- **Cancel**: Cancel pending/failed batches (owner/admin only)

### 5. Status Colors
- **Pending**: Yellow (warning)
- **Processing**: Blue (info)
- **Completed**: Green (success)
- **Failed**: Red (danger)
- **Cancelled**: Gray (secondary)

## Permissions

### Verification Users
- View own verification batches only
- Retry/Cancel own failed/pending batches
- Create new verification batches

### Reviewer Users
- View own review batches only
- Retry/Cancel own failed/pending batches
- Create new review batches

### Administrator Users
- View all batches (verification and review)
- Retry/Cancel any batch
- See batch creator information
- Access admin batch management panel

## Pagination
- **10 batches per page** for optimal performance
- **Navigation**: Previous/Next with page numbers
- **Status**: Shows current page range and total records

## Auto-refresh
- **Processing batches**: Page auto-refreshes every 30 seconds
- **Real-time updates**: Status changes reflected automatically

## Integration with Existing System

### 1. Batch Creation Flow
1. User creates batch via `multi_verification.php` or `multi_review.php`
2. System redirects to `batch_process.php` for processing
3. User can return to `my_batches.php` to view history

### 2. Batch Management Flow
1. User views batch list in `my_batches.php`
2. Clicks "View" to see details in `batch_process.php`
3. Can retry/cancel from either interface

### 3. Activity Logging
All batch actions are logged with appropriate action types:
- `batch_verification` - Batch verification processing
- `batch_review` - Batch review processing
- `batch_cancel` - Batch cancellation
- `batch_retry` - Batch retry

## Technical Implementation

### Database Queries
- **Role-based filtering**: Users see only their own batches
- **Efficient pagination**: LIMIT/OFFSET for large datasets
- **JOIN optimization**: Single query for batch + user + items data

### Security Features
- **Permission validation**: Role and ownership checks
- **CSRF protection**: Secure form submissions
- **Input sanitization**: All user inputs properly escaped

### Performance Considerations
- **Indexed queries**: Optimized database access
- **Lazy loading**: Only load visible batch data
- **Caching**: Statistics cached for better performance

## Best Practices

### For Users
1. **Regular monitoring**: Check batch status regularly
2. **Retry failed batches**: Address failures promptly
3. **Use filters**: Find specific batches quickly
4. **Review notes**: Add meaningful batch descriptions

### For Administrators
1. **Monitor all batches**: Use admin panel for overview
2. **Help users**: Assist with failed batch resolution
3. **System maintenance**: Regular cleanup of old batches
4. **Performance monitoring**: Watch for slow queries

## Troubleshooting

### Common Issues
1. **Empty batch list**: Check if user has created any batches
2. **Permission denied**: Verify user role and batch ownership
3. **Slow loading**: Check database indexes and query performance
4. **Failed actions**: Review error logs and user permissions
5. **SQL syntax errors**: Ensure LIMIT/OFFSET uses direct interpolation, not parameters
6. **JavaScript errors**: Verify API endpoints expect JSON, not FormData

### Error Messages
- **"No batches found"**: User hasn't created batches or filters too restrictive
- **"Access denied"**: User trying to access others' batches
- **"Batch not found"**: Invalid batch ID or deleted batch
- **"Undefined variable $stats"**: Initialize variables before try-catch block
- **"SQL syntax error near LIMIT"**: Use `{$limit}` instead of `?` parameter

### Recent Fixes Applied
1. **Fixed SQL LIMIT/OFFSET syntax**: Changed from parameterized to direct interpolation
2. **Fixed undefined variables**: Added proper initialization for $stats, $batches, etc.
3. **Fixed JavaScript API calls**: Changed from FormData to JSON for batch_retry/cancel APIs
4. **Fixed PHP syntax errors**: Added missing endif statements in dashboard.php
5. **Fixed customer_id database error**: Convert empty string to NULL for INT columns
6. **Fixed optional field validation**: Removed required attribute from driver_input field

## Future Enhancements

### Planned Features
1. **Export functionality**: CSV/PDF export of batch history
2. **Advanced analytics**: Batch performance metrics
3. **Bulk operations**: Select multiple batches for actions
4. **Email notifications**: Batch status change alerts
5. **Mobile optimization**: Responsive design improvements

### Integration Opportunities
1. **Dashboard widgets**: Batch status summary on main dashboard
2. **Report integration**: Include batch data in expense reports
3. **API endpoints**: RESTful API for batch management
4. **Webhook support**: External system notifications

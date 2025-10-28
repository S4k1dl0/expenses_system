# Expenses Management System

A comprehensive web-based expense management system built with PHP and MySQL, featuring role-based access control, multi-file batch processing, and advanced workflow management.

## 🚀 Key Features

### Core Functionality
- **Expense Management**: Create, edit, and track individual expenses
- **Multi-file Batch Processing**: Upload and process multiple expense files simultaneously
- **Verification & Review Workflow**: Two-stage approval process with reject/return capabilities
- **Master Data Management**: Manage drivers, categories, and other reference data
- **Role-based Access Control**: Granular permissions for different user types

### Batch Processing System
- **Verification Batches**: Multi-file upload with individual transfer numbers and amounts
- **Review Batches**: Batch review and approval workflow
- **Retry Mechanism**: Automatic retry for failed batch operations
- **Status Tracking**: Real-time batch status monitoring and progress updates
- **File Management**: Support for receipts, transfer slips, and verification documents

### Advanced Workflow
- **Multi-stage Approval**: Open → Pending → Success with intermediate actions
- **Reject/Return System**: Detailed feedback and resubmission capabilities
- **Workflow History**: Complete audit trail of all status changes
- **Admin Override**: Emergency approval capabilities for administrators
- **Automated Processing**: Background processing for large batches

## 📊 System Architecture

### Database Schema Updates
- **expenses table**: Added reject/return workflow columns
- **workflow_history**: JSON tracking of all status changes
- **New status ENUM**: 'open', 'pending', 'success', 'rejected', 'returned'
- **Foreign keys**: Proper relationships for rejected_by, returned_by
- **Stored procedures**: AddWorkflowHistory for tracking changes

### User Roles & Workflow
- **Data Entry**: Create expenses, resubmit returned/rejected items
- **Verification**: Review open expenses → approve/reject/return
- **Reviewer**: Review pending expenses → approve/reject/return  
- **Administrator**: Full override capabilities, system-wide access

## 🛠 Technical Implementation

### Core Technologies
- **Backend**: PHP 7.4+ with PDO
- **Database**: MySQL 5.7+ with JSON support
- **Frontend**: Bootstrap 5.1.3, jQuery, Chart.js
- **Charts**: Chart.js for interactive visualizations
- **Icons**: Font Awesome 6.0.0

### Key Files Created/Updated
- `dashboard.php` - Complete dashboard with role-based views
- `reports/advanced_reports.php` - Comprehensive reporting system
- `reports/performance_report.php` - Workflow performance analytics
- `reports/export_excel.php` - Excel export functionality
- `reports/export_pdf.php` - PDF export with professional formatting
- `api/reject_expense.php` - Reject workflow endpoint
- `api/return_expense.php` - Return workflow endpoint
- `api/resubmit_expense.php` - Resubmit workflow endpoint
- `database/add_reject_return_workflow.sql` - Schema updates
- `includes/functions.php` - Enhanced utility functions
- `includes/navbar.php` - Updated navigation with new features

## 📈 Advanced Reports Features

### Report Types Available
1. **Summary Report**: Complete expense listing with all details
2. **By Status Report**: Breakdown by workflow status with charts
3. **By User Report**: User performance analysis (Admin only)
4. **By Item Report**: Top items analysis
5. **By Customer Report**: Customer spending analysis
6. **By Date Report**: Time-based trends and patterns

### Filtering Capabilities
- **Date Range**: From/to date filtering
- **Status Filter**: Filter by any workflow status
- **User Filter**: Admin can filter by specific users
- **Item/Customer Search**: Text-based filtering
- **Report Type**: Dynamic report generation

### Export Options
- **Excel Export**: CSV format with UTF-8 BOM support
- **PDF Export**: Professional formatted reports with company branding
- **Print Support**: Optimized layouts for printing

## 🎯 Workflow Process

### Enhanced Workflow States
1. **Open**: Initial state, awaiting verification
2. **Pending**: Verified, awaiting final review
3. **Success**: Approved and completed
4. **Rejected**: Permanently rejected with detailed reason
5. **Returned**: Sent back for corrections with specific feedback

### Workflow Actions
- **Approve**: Move to next stage in workflow
- **Reject**: Permanently reject with reason
- **Return**: Send back for corrections
- **Resubmit**: Fix issues and restart workflow
- **Admin Override**: Bypass all validation (Admin only)

## 📊 Dashboard Analytics

### Personal Statistics (All Users)
- Total expenses created
- This month's expenses
- Personal activity count
- Role-specific metrics

### System Overview (Admin Only)
- Total system expenses and amounts
- Active user count
- Status breakdown with interactive charts
- User distribution by role

### Performance Metrics
- Average processing time
- Approval rates
- Rejection rates
- Return rates
- Bottleneck identification

## 🔐 Security & Access Control

### Role-based Access
- **Activity Logs**: Users see only their own activities (Admin sees all)
- **Report Access**: User reports filtered by creator (Admin sees all)
- **Workflow Permissions**: Role-specific workflow actions
- **Admin Override**: Special permissions with audit trail

### Security Features
- **Input Validation**: Server-side validation for all inputs
- **SQL Injection Protection**: Prepared statements throughout
- **File Upload Security**: Type and size validation
- **Session Management**: Secure session handling
- **Activity Logging**: Complete audit trail of all actions

## 🎨 UI/UX Enhancements

### Interactive Elements
- **Modal Dialogs**: User-friendly forms for reject/return actions
- **Status Badges**: Visual indicators with icons
- **Progress Bars**: Workflow progress visualization
- **Hover Effects**: Enhanced user interaction
- **Responsive Design**: Mobile-friendly interface

### Visual Improvements
- **Chart.js Integration**: Interactive charts and graphs
- **Color-coded Status**: Consistent color scheme
- **Professional Styling**: Clean, modern interface
- **Print Optimization**: Print-friendly layouts

## 🚀 System Status

### ✅ Completed Features
- [x] Dashboard with role-based views and charts
- [x] Complete reject/return workflow with tracking
- [x] Advanced reports with multiple types and filtering
- [x] Performance analytics and bottleneck analysis
- [x] Excel and PDF export capabilities
- [x] Enhanced UI/UX with interactive elements
- [x] Security improvements and access control
- [x] Database schema updates and optimization

### 🎯 System Ready for Production
The Expense Management System is now **complete and production-ready** with all high-priority features implemented:

1. **Management Overview** ✅ - Comprehensive dashboard
2. **Practical Workflow** ✅ - Complete reject/return system  
3. **Decision Support** ✅ - Advanced reporting and analytics

## 📞 Support & Maintenance

The system includes comprehensive logging and error handling for easy maintenance and troubleshooting. All major features have been tested and are ready for production use.

---

## 🔄 Version Control & Git

This project uses Git for version control and collaborative development.

### Git Setup
```bash
# Initialize repository (already done)
git init

# Add all files to staging
git add .

# Create initial commit
git commit -m "Initial commit: Complete expenses management system"

# Add remote repository (when available)
git remote add origin <repository-url>
git push -u origin main
```

### Branch Strategy
- **main**: Production-ready code
- **develop**: Development and testing
- **feature/***: New feature development
- **hotfix/***: Critical bug fixes

### Git Workflow
1. **Create Feature Branch**
   ```bash
   git checkout -b feature/new-feature
   ```

2. **Make Changes and Commit**
   ```bash
   git add .
   git commit -m "Add new feature: description"
   ```

3. **Push and Create Pull Request**
   ```bash
   git push origin feature/new-feature
   ```

4. **Merge to Main**
   ```bash
   git checkout main
   git merge feature/new-feature
   git push origin main
   ```

### Important Files
- `.gitignore`: Excludes sensitive files and uploads
- `uploads/.gitkeep`: Maintains upload directory structure
- `README.md`: Project documentation

### What's Tracked
✅ **Included in Git:**
- Source code (PHP, HTML, CSS, JS)
- Database schema and migrations
- Configuration templates
- Documentation and README
- Directory structure placeholders

❌ **Excluded from Git:**
- Uploaded files (`uploads/` directory)
- Database configuration (`config/database.php`)
- Log files and temporary files
- IDE-specific files
- OS-generated files

---

**Version**: 2.1.0
**Status**: Production Ready with Git
**Last Updated**: October 2024
**Developed by**: Augment Agent

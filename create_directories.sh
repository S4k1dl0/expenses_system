#!/bin/bash
# Create required directories for production server

echo "🚀 Creating directory structure for Expenses System..."

# Create main upload directories
mkdir -p uploads/receipts
mkdir -p uploads/transfer_slips
mkdir -p uploads/verification_slips
mkdir -p uploads/review_slips
mkdir -p uploads/batch_documents/verification
mkdir -p uploads/batch_documents/review
mkdir -p uploads/bulk_operations

# Create backup directory
mkdir -p backups

# Set proper permissions
chmod 755 uploads/
chmod 755 uploads/receipts/
chmod 755 uploads/transfer_slips/
chmod 755 uploads/verification_slips/
chmod 755 uploads/review_slips/
chmod 755 uploads/batch_documents/
chmod 755 uploads/batch_documents/verification/
chmod 755 uploads/batch_documents/review/
chmod 755 uploads/bulk_operations/
chmod 755 backups/

echo "✅ Directory structure created successfully!"
echo ""
echo "📁 Created directories:"
echo "   - uploads/receipts/"
echo "   - uploads/transfer_slips/"
echo "   - uploads/verification_slips/"
echo "   - uploads/review_slips/"
echo "   - uploads/batch_documents/verification/"
echo "   - uploads/batch_documents/review/"
echo "   - uploads/bulk_operations/"
echo "   - backups/"
echo ""
echo "🔒 Permissions set to 755 for all directories"

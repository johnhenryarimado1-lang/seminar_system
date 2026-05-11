<?php
/**
 * Billing Migration Script
 * This script adds billing tables and migrates existing data
 */

require_once __DIR__ . '/config/database.php';

echo "Starting billing migration...\n";

// Create database and tables
echo "1. Creating database and tables...\n";
createDatabase();
createTables();

// Run migration for billing fields
echo "2. Adding billing fields to existing seminars table...\n";
if (migrateBillingFields()) {
    echo "✓ Billing fields added successfully\n";
} else {
    echo "✗ Failed to add billing fields\n";
}

// Create billing settings for existing seminars
echo "3. Creating billing settings for existing seminars...\n";
if (createBillingSettingsForExistingSeminars()) {
    echo "✓ Billing settings created for existing seminars\n";
} else {
    echo "✗ Failed to create billing settings\n";
}

echo "Billing migration completed!\n";
echo "You can now access the billing features in the admin panel.\n";
echo "Navigate to: admin/billing.php\n";
?>

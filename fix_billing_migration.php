<?php
/**
 * Quick Fix for Billing Migration
 * Run this script to add missing billing columns
 */

// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h2>Billing Migration Fix</h2>";

require_once __DIR__ . '/config/database.php';

echo "<h3>Step 1: Creating database and tables...</h3>";

// Create database and tables
try {
    createDatabase();
    echo "✓ Database and basic tables created successfully<br>";
} catch (Exception $e) {
    echo "✗ Error creating database/tables: " . $e->getMessage() . "<br>";
}

echo "<h3>Step 2: Adding billing_enabled column to seminars table...</h3>";

// Add billing_enabled column
try {
    migrateBillingFields();
    echo "✓ billing_enabled column added successfully<br>";
} catch (Exception $e) {
    echo "✗ Error adding billing_enabled column: " . $e->getMessage() . "<br>";
}

echo "<h3>Step 3: Creating billing settings for existing seminars...</h3>";

// Create billing settings for existing seminars
try {
    $result = createBillingSettingsForExistingSeminars();
    if ($result) {
        echo "✓ Billing settings created for existing seminars<br>";
    } else {
        echo "✗ Failed to create billing settings<br>";
    }
} catch (Exception $e) {
    echo "✗ Error creating billing settings: " . $e->getMessage() . "<br>";
}

echo "<h3>Step 4: Verifying database structure...</h3>";

// Verify the columns exist
$database = new Database();
$db = $database->getConnection();

if ($db) {
    try {
        // Check seminars table structure
        $stmt = $db->prepare("DESCRIBE seminars");
        $stmt->execute();
        $seminar_columns = $stmt->fetchAll();
        
        echo "<strong>Seminars table columns:</strong><br>";
        foreach ($seminar_columns as $column) {
            echo "- " . $column['Field'] . " (" . $column['Type'] . ")<br>";
        }
        
        // Check billing_settings table exists
        $stmt = $db->prepare("SHOW TABLES LIKE 'billing_settings'");
        $stmt->execute();
        if ($stmt->rowCount() > 0) {
            echo "<br>✓ billing_settings table exists<br>";
        } else {
            echo "<br>✗ billing_settings table missing<br>";
        }
        
        // Check bills table exists
        $stmt = $db->prepare("SHOW TABLES LIKE 'bills'");
        $stmt->execute();
        if ($stmt->rowCount() > 0) {
            echo "✓ bills table exists<br>";
        } else {
            echo "✗ bills table missing<br>";
        }
        
    } catch (Exception $e) {
        echo "✗ Error verifying database: " . $e->getMessage() . "<br>";
    }
}

echo "<h3>Migration Complete!</h3>";
echo "<p>You can now use the billing features. Navigate to <a href='admin/billing.php'>admin/billing.php</a> to access billing management.</p>";
?>

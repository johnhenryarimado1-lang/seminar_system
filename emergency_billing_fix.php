<?php
/**
 * Emergency Billing Fix - Creates all missing billing tables and columns
 * Run this to fix: "Table 'seminar_system_web.billing_settings' doesn't exist"
 */

echo "<h1>🚨 Emergency Billing Database Fix</h1>";
echo "<p>This script will create all missing billing tables and columns to fix the database errors.</p>";

require_once __DIR__ . '/config/database.php';

try {
    $database = new Database();
    $db = $database->getConnection();
    
    if (!$db) {
        throw new Exception("Database connection failed");
    }
    
    echo "<h2>✅ Connected to database</h2>";
    
    // Step 1: Add billing_enabled column to seminars table
    echo "<h3>Step 1: Adding billing_enabled column to seminars table...</h3>";
    
    $stmt = $db->prepare("SELECT COUNT(*) as count FROM information_schema.columns 
                         WHERE table_schema = DATABASE() 
                         AND table_name = 'seminars' 
                         AND column_name = 'billing_enabled'");
    $stmt->execute();
    $column_exists = $stmt->fetch()['count'];
    
    if ($column_exists == 0) {
        $sql = "ALTER TABLE seminars ADD COLUMN billing_enabled BOOLEAN NOT NULL DEFAULT FALSE AFTER status";
        $db->exec($sql);
        echo "✅ billing_enabled column added to seminars table<br>";
    } else {
        echo "✅ billing_enabled column already exists in seminars table<br>";
    }
    
    // Step 2: Add billing_status column to participants table
    echo "<h3>Step 2: Adding billing_status column to participants table...</h3>";
    
    $stmt = $db->prepare("SELECT COUNT(*) as count FROM information_schema.columns 
                         WHERE table_schema = DATABASE() 
                         AND table_name = 'participants' 
                         AND column_name = 'billing_status'");
    $stmt->execute();
    $column_exists = $stmt->fetch()['count'];
    
    if ($column_exists == 0) {
        $sql = "ALTER TABLE participants ADD COLUMN billing_status ENUM('pending', 'paid', 'overdue') DEFAULT 'pending' AFTER registered_at";
        $db->exec($sql);
        echo "✅ billing_status column added to participants table<br>";
    } else {
        echo "✅ billing_status column already exists in participants table<br>";
    }
    
    // Step 3: Create billing_settings table
    echo "<h3>Step 3: Creating billing_settings table...</h3>";
    
    $stmt = $db->prepare("SHOW TABLES LIKE 'billing_settings'");
    $stmt->execute();
    
    if ($stmt->rowCount() == 0) {
        $sql = "CREATE TABLE billing_settings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            seminar_id INT NOT NULL UNIQUE,
            price_per_participant DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            currency VARCHAR(3) NOT NULL DEFAULT 'USD',
            due_days INT NOT NULL DEFAULT 7,
            payment_methods JSON,
            billing_enabled BOOLEAN NOT NULL DEFAULT FALSE,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (seminar_id) REFERENCES seminars(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        
        $db->exec($sql);
        echo "✅ billing_settings table created successfully<br>";
    } else {
        echo "✅ billing_settings table already exists<br>";
    }
    
    // Step 4: Create bills table
    echo "<h3>Step 4: Creating bills table...</h3>";
    
    $stmt = $db->prepare("SHOW TABLES LIKE 'bills'");
    $stmt->execute();
    
    if ($stmt->rowCount() == 0) {
        $sql = "CREATE TABLE bills (
            id INT AUTO_INCREMENT PRIMARY KEY,
            seminar_id INT NOT NULL,
            participant_id INT NOT NULL,
            bill_number VARCHAR(50) NOT NULL UNIQUE,
            amount DECIMAL(10,2) NOT NULL,
            currency VARCHAR(3) NOT NULL DEFAULT 'USD',
            status ENUM('pending', 'paid', 'overdue', 'partial') NOT NULL DEFAULT 'pending',
            due_date DATE NOT NULL,
            payment_method VARCHAR(50),
            paid_amount DECIMAL(10,2) DEFAULT 0.00,
            paid_date DATE,
            notes TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (seminar_id) REFERENCES seminars(id) ON DELETE CASCADE,
            FOREIGN KEY (participant_id) REFERENCES participants(id) ON DELETE CASCADE,
            INDEX idx_seminar_participant (seminar_id, participant_id),
            INDEX idx_status (status),
            INDEX idx_due_date (due_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        
        $db->exec($sql);
        echo "✅ bills table created successfully<br>";
    } else {
        echo "✅ bills table already exists<br>";
    }
    
    // Step 5: Create bill_payments table
    echo "<h3>Step 5: Creating bill_payments table...</h3>";
    
    $stmt = $db->prepare("SHOW TABLES LIKE 'bill_payments'");
    $stmt->execute();
    
    if ($stmt->rowCount() == 0) {
        $sql = "CREATE TABLE bill_payments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            bill_id INT NOT NULL,
            amount DECIMAL(10,2) NOT NULL,
            payment_method VARCHAR(50) NOT NULL,
            payment_date DATE NOT NULL,
            transaction_id VARCHAR(100),
            notes TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (bill_id) REFERENCES bills(id) ON DELETE CASCADE,
            INDEX idx_bill_id (bill_id),
            INDEX idx_payment_date (payment_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        
        $db->exec($sql);
        echo "✅ bill_payments table created successfully<br>";
    } else {
        echo "✅ bill_payments table already exists<br>";
    }
    
    // Step 6: Create billing settings for existing seminars
    echo "<h3>Step 6: Creating billing settings for existing seminars...</h3>";
    
    $stmt = $db->prepare("
        SELECT s.id 
        FROM seminars s 
        LEFT JOIN billing_settings bs ON s.id = bs.seminar_id 
        WHERE bs.seminar_id IS NULL
    ");
    $stmt->execute();
    $seminars = $stmt->fetchAll();
    
    if (!empty($seminars)) {
        foreach ($seminars as $seminar) {
            $stmt = $db->prepare("
                INSERT INTO billing_settings (seminar_id, price_per_participant, currency, due_days, payment_methods, billing_enabled)
                VALUES (:seminar_id, 0.00, 'USD', 7, '[]', FALSE)
            ");
            $stmt->bindParam(':seminar_id', $seminar['id']);
            $stmt->execute();
        }
        echo "✅ Billing settings created for " . count($seminars) . " existing seminars<br>";
    } else {
        echo "✅ All seminars already have billing settings<br>";
    }
    
    // Step 7: Verify everything is working
    echo "<h3>Step 7: Verification...</h3>";
    
    // Check all tables exist
    $required_tables = ['seminars', 'participants', 'billing_settings', 'bills', 'bill_payments'];
    $all_tables_exist = true;
    
    foreach ($required_tables as $table) {
        $stmt = $db->prepare("SHOW TABLES LIKE '$table'");
        $stmt->execute();
        if ($stmt->rowCount() > 0) {
            echo "✅ $table table exists<br>";
        } else {
            echo "❌ $table table missing<br>";
            $all_tables_exist = false;
        }
    }
    
    // Check required columns exist
    $required_columns = [
        'seminars' => ['billing_enabled'],
        'participants' => ['billing_status'],
        'billing_settings' => ['price_per_participant', 'billing_enabled']
    ];
    
    $all_columns_exist = true;
    
    foreach ($required_columns as $table => $columns) {
        foreach ($columns as $column) {
            $stmt = $db->prepare("SELECT COUNT(*) as count FROM information_schema.columns 
                                 WHERE table_schema = DATABASE() 
                                 AND table_name = '$table' 
                                 AND column_name = '$column'");
            $stmt->execute();
            if ($stmt->fetch()['count'] > 0) {
                echo "✅ $table.$column column exists<br>";
            } else {
                echo "❌ $table.$column column missing<br>";
                $all_columns_exist = false;
            }
        }
    }
    
    if ($all_tables_exist && $all_columns_exist) {
        echo "<h2>🎉 SUCCESS! All billing database components are now properly set up.</h2>";
        echo "<h3>What's been fixed:</h3>";
        echo "<ul>";
        echo "<li>✅ Added billing_enabled column to seminars table</li>";
        echo "<li>✅ Added billing_status column to participants table</li>";
        echo "<li>✅ Created billing_settings table</li>";
        echo "<li>✅ Created bills table</li>";
        echo "<li>✅ Created bill_payments table</li>";
        echo "<li>✅ Created billing settings for existing seminars</li>";
        echo "</ul>";
        
        echo "<h3>You can now:</h3>";
        echo "<ul>";
        echo "<li><a href='admin/create_seminar.php'>✅ Create seminars with billing</a></li>";
        echo "<li><a href='admin/billing.php'>✅ Manage billing</a></li>";
        echo "<li><a href='admin/participants.php'>✅ View participants</a></li>";
        echo "<li><a href='admin/dashboard.php'>✅ Use the dashboard</a></li>";
        echo "</ul>";
        
        echo "<p><strong>The database errors should now be resolved!</strong></p>";
    } else {
        echo "<h2>❌ Some issues remain. Please check the errors above.</h2>";
    }
    
} catch (Exception $e) {
    echo "<h2>❌ Error occurred:</h2>";
    echo "<p>" . $e->getMessage() . "</p>";
    echo "<p>Please check your database connection and permissions.</p>";
}
?>

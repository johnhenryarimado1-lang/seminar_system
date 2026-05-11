<?php
/**
 * Direct Database Fix Script
 * This will add the missing billing_enabled column
 */

echo "<h1>Database Fix - Adding Billing Columns</h1>";

try {
    // Connect to database
    $database = new Database();
    $db = $database->getConnection();
    
    if (!$db) {
        throw new Exception("Database connection failed");
    }
    
    echo "✓ Connected to database<br>";
    
    // Check if billing_enabled column exists
    $stmt = $db->prepare("SELECT COUNT(*) as count FROM information_schema.columns 
                         WHERE table_schema = DATABASE() 
                         AND table_name = 'seminars' 
                         AND column_name = 'billing_enabled'");
    $stmt->execute();
    $column_exists = $stmt->fetch()['count'];
    
    if ($column_exists == 0) {
        echo "Adding billing_enabled column to seminars table...<br>";
        
        // Add the column
        $sql = "ALTER TABLE seminars ADD COLUMN billing_enabled BOOLEAN NOT NULL DEFAULT FALSE AFTER status";
        $db->exec($sql);
        echo "✓ billing_enabled column added successfully<br>";
    } else {
        echo "✓ billing_enabled column already exists<br>";
    }
    
    // Create billing_settings table if not exists
    $stmt = $db->prepare("SHOW TABLES LIKE 'billing_settings'");
    $stmt->execute();
    
    if ($stmt->rowCount() == 0) {
        echo "Creating billing_settings table...<br>";
        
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
        echo "✓ billing_settings table created successfully<br>";
    } else {
        echo "✓ billing_settings table already exists<br>";
    }
    
    // Create bills table if not exists
    $stmt = $db->prepare("SHOW TABLES LIKE 'bills'");
    $stmt->execute();
    
    if ($stmt->rowCount() == 0) {
        echo "Creating bills table...<br>";
        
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
        echo "✓ bills table created successfully<br>";
    } else {
        echo "✓ bills table already exists<br>";
    }
    
    // Create bill_payments table if not exists
    $stmt = $db->prepare("SHOW TABLES LIKE 'bill_payments'");
    $stmt->execute();
    
    if ($stmt->rowCount() == 0) {
        echo "Creating bill_payments table...<br>";
        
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
        echo "✓ bill_payments table created successfully<br>";
    } else {
        echo "✓ bill_payments table already exists<br>";
    }
    
    // Add billing_status column to participants table if not exists
    $stmt = $db->prepare("SELECT COUNT(*) as count FROM information_schema.columns 
                         WHERE table_schema = DATABASE() 
                         AND table_name = 'participants' 
                         AND column_name = 'billing_status'");
    $stmt->execute();
    $column_exists = $stmt->fetch()['count'];
    
    if ($column_exists == 0) {
        echo "Adding billing_status column to participants table...<br>";
        
        $sql = "ALTER TABLE participants ADD COLUMN billing_status ENUM('pending', 'paid', 'overdue') DEFAULT 'pending' AFTER registered_at";
        $db->exec($sql);
        echo "✓ billing_status column added successfully<br>";
    } else {
        echo "✓ billing_status column already exists<br>";
    }
    
    // Create billing settings for existing seminars
    $stmt = $db->prepare("
        SELECT s.id 
        FROM seminars s 
        LEFT JOIN billing_settings bs ON s.id = bs.seminar_id 
        WHERE bs.seminar_id IS NULL
    ");
    $stmt->execute();
    $seminars = $stmt->fetchAll();
    
    if (!empty($seminars)) {
        echo "Creating billing settings for existing seminars...<br>";
        
        foreach ($seminars as $seminar) {
            $stmt = $db->prepare("
                INSERT INTO billing_settings (seminar_id, price_per_participant, currency, due_days, payment_methods, billing_enabled)
                VALUES (:seminar_id, 0.00, 'USD', 7, '[]', FALSE)
            ");
            $stmt->bindParam(':seminar_id', $seminar['id']);
            $stmt->execute();
        }
        
        echo "✓ Billing settings created for " . count($seminars) . " existing seminars<br>";
    } else {
        echo "✓ All seminars already have billing settings<br>";
    }
    
    echo "<h2>✅ Database Fix Complete!</h2>";
    echo "<p>All required billing tables and columns have been created.</p>";
    echo "<p>You can now:</p>";
    echo "<ul>";
    echo "<li><a href='admin/create_seminar.php'>Create seminars with billing</a></li>";
    echo "<li><a href='admin/billing.php'>Manage billing</a></li>";
    echo "<li><a href='admin/participants.php'>View participants</a></li>";
    echo "</ul>";
    
} catch (Exception $e) {
    echo "<h2>❌ Error</h2>";
    echo "<p>" . $e->getMessage() . "</p>";
    echo "<p>Please check your database connection and permissions.</p>";
}
?>

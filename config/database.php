<?php
/**
 * Database Configuration
 * Seminar Management System
 */

class Database {
    private $host = 'localhost';
    private $db_name = 'seminar_system_web';
    private $username = 'root';
    private $password = '';
    private $conn;

    public function getConnection() {
        $this->conn = null;

        try {
            $this->conn = new PDO("mysql:host=" . $this->host . ";dbname=" . $this->db_name, $this->username, $this->password);
            $this->conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $this->conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        } catch(PDOException $exception) {
            echo "Connection error: " . $exception->getMessage();
        }

        return $this->conn;
    }
}

// Create database if not exists
function createDatabase() {
    try {
        $conn = new PDO("mysql:host=localhost", 'root', '');
        $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        
        $sql = "CREATE DATABASE IF NOT EXISTS seminar_system_web";
        $conn->exec($sql);
        
        return $conn;
    } catch(PDOException $exception) {
        echo "Database creation error: " . $exception->getMessage();
        return false;
    }
}

// Create tables
function createTables() {
    $database = new Database();
    $db = $database->getConnection();
    
    if($db) {
        try {
            // Create admins table
            $sql_admins = "
                CREATE TABLE IF NOT EXISTS admins (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    name VARCHAR(100) NOT NULL,
                    email VARCHAR(100) NOT NULL UNIQUE,
                    password VARCHAR(255) NOT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            ";

            // Create seminars table
            $sql_seminars = "
                CREATE TABLE IF NOT EXISTS seminars (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    title VARCHAR(255) NOT NULL,
                    description TEXT,
                    date DATE NOT NULL,
                    time TIME NOT NULL,
                    venue VARCHAR(255) NOT NULL,
                    organization VARCHAR(255) NOT NULL,
                    speaker VARCHAR(255) NOT NULL,
                    max_slots INT NOT NULL DEFAULT 50,
                    unique_token VARCHAR(64) NOT NULL UNIQUE,
                    status ENUM('open', 'closed') DEFAULT 'open',
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            ";

            // Create participants table
            $sql_participants = "
                CREATE TABLE IF NOT EXISTS participants (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    seminar_id INT NOT NULL,
                    name VARCHAR(100) NOT NULL,
                    email VARCHAR(100) NOT NULL,
                    registered_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    billing_status ENUM('pending', 'paid', 'overdue') DEFAULT 'pending',
                    FOREIGN KEY (seminar_id) REFERENCES seminars(id) ON DELETE CASCADE,
                    UNIQUE KEY unique_participant (seminar_id, email)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            ";

            // Create billing_settings table
            $sql_billing_settings = "
                CREATE TABLE IF NOT EXISTS billing_settings (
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
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            ";

            // Create bills table
            $sql_bills = "
                CREATE TABLE IF NOT EXISTS bills (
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
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            ";

            // Create bill_payments table
            $sql_bill_payments = "
                CREATE TABLE IF NOT EXISTS bill_payments (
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
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            ";

            $db->exec($sql_admins);
            $db->exec($sql_seminars);
            $db->exec($sql_participants);
            $db->exec($sql_billing_settings);
            $db->exec($sql_bills);
            $db->exec($sql_bill_payments);

            // Insert default admin if not exists
            $default_admin = "
                INSERT IGNORE INTO admins (name, email, password) 
                VALUES ('Admin', 'admin@seminar.com', '" . password_hash('admin123', PASSWORD_DEFAULT) . "')
            ";
            $db->exec($default_admin);

            return true;
        } catch(PDOException $exception) {
            echo "Table creation error: " . $exception->getMessage();
            return false;
        }
    }
    return false;
}

// Migration function to add billing fields to existing seminars table
function migrateBillingFields() {
    $database = new Database();
    $db = $database->getConnection();
    
    if($db) {
        try {
            // Check if billing_enabled column exists in seminars table
            $check_column = $db->prepare("SELECT COUNT(*) as count FROM information_schema.columns 
                                         WHERE table_schema = DATABASE() 
                                         AND table_name = 'seminars' 
                                         AND column_name = 'billing_enabled'");
            $check_column->execute();
            $column_exists = $check_column->fetch()['count'];
            
            if ($column_exists == 0) {
                // Add billing_enabled column to seminars table
                $sql_add_billing = "
                    ALTER TABLE seminars 
                    ADD COLUMN billing_enabled BOOLEAN NOT NULL DEFAULT FALSE AFTER status
                ";
                $db->exec($sql_add_billing);
            }
            
            return true;
        } catch(PDOException $exception) {
            error_log("Migration error: " . $exception->getMessage());
            return false;
        }
    }
    return false;
}

// Function to create billing settings for existing seminars
function createBillingSettingsForExistingSeminars() {
    $database = new Database();
    $db = $database->getConnection();
    
    if($db) {
        try {
            // Get all seminars that don't have billing settings
            $stmt = $db->prepare("
                SELECT s.id 
                FROM seminars s 
                LEFT JOIN billing_settings bs ON s.id = bs.seminar_id 
                WHERE bs.seminar_id IS NULL
            ");
            $stmt->execute();
            $seminars = $stmt->fetchAll();
            
            foreach ($seminars as $seminar) {
                // Create default billing settings for each seminar
                $stmt = $db->prepare("
                    INSERT INTO billing_settings (seminar_id, price_per_participant, currency, due_days, payment_methods, billing_enabled)
                    VALUES (:seminar_id, 0.00, 'USD', 7, '[]', FALSE)
                ");
                $stmt->bindParam(':seminar_id', $seminar['id']);
                $stmt->execute();
            }
            
            return true;
        } catch(PDOException $exception) {
            error_log("Billing settings creation error: " . $exception->getMessage());
            return false;
        }
    }
    return false;
}
?>

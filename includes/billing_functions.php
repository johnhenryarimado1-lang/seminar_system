<?php
/**
 * Billing Functions
 * Seminar Management System
 */

require_once __DIR__ . '/../config/database.php';

/**
 * Create bill for participant when they register for a seminar with billing enabled
 */
function createBillForParticipant($participant_id, $seminar_id) {
    $database = new Database();
    $db = $database->getConnection();
    
    try {
        // Check if billing is enabled for this seminar
        $stmt = $db->prepare("
            SELECT bs.*, s.date as seminar_date 
            FROM billing_settings bs 
            JOIN seminars s ON bs.seminar_id = s.id 
            WHERE bs.seminar_id = :seminar_id AND bs.billing_enabled = TRUE
        ");
        $stmt->bindParam(':seminar_id', $seminar_id);
        $stmt->execute();
        $billing_settings = $stmt->fetch();
        
        if (!$billing_settings) {
            return false; // Billing not enabled for this seminar
        }
        
        // Check if bill already exists for this participant
        $stmt = $db->prepare("
            SELECT id FROM bills 
            WHERE participant_id = :participant_id AND seminar_id = :seminar_id
        ");
        $stmt->bindParam(':participant_id', $participant_id);
        $stmt->bindParam(':seminar_id', $seminar_id);
        $stmt->execute();
        $existing_bill = $stmt->fetch();
        
        if ($existing_bill) {
            return false; // Bill already exists
        }
        
        // Generate unique bill number
        $bill_number = generateBillNumber($seminar_id);
        
        // Calculate due date
        $due_date = date('Y-m-d', strtotime($billing_settings['seminar_date'] . ' + ' . $billing_settings['due_days'] . ' days'));
        
        // Create the bill
        $stmt = $db->prepare("
            INSERT INTO bills (seminar_id, participant_id, bill_number, amount, currency, due_date, status)
            VALUES (:seminar_id, :participant_id, :bill_number, :amount, :currency, :due_date, 'pending')
        ");
        
        $stmt->bindParam(':seminar_id', $seminar_id);
        $stmt->bindParam(':participant_id', $participant_id);
        $stmt->bindParam(':bill_number', $bill_number);
        $stmt->bindParam(':amount', $billing_settings['price_per_participant']);
        $stmt->bindParam(':currency', $billing_settings['currency']);
        $stmt->bindParam(':due_date', $due_date);
        
        if ($stmt->execute()) {
            return $db->lastInsertId();
        }
        
        return false;
    } catch(PDOException $exception) {
        error_log("Bill creation error: " . $exception->getMessage());
        return false;
    }
}

/**
 * Generate unique bill number
 */
function generateBillNumber($seminar_id) {
    $database = new Database();
    $db = $database->getConnection();
    
    try {
        // Get seminar info for bill number
        $stmt = $db->prepare("SELECT title, DATE(created_at) as created_date FROM seminars WHERE id = :seminar_id");
        $stmt->bindParam(':seminar_id', $seminar_id);
        $stmt->execute();
        $seminar = $stmt->fetch();
        
        if (!$seminar) {
            return 'BILL-UNKNOWN-' . date('Y') . '-' . str_pad(mt_rand(1, 999999), 6, '0', STR_PAD_LEFT);
        }
        
        // Create seminar prefix from title (first 3 letters, uppercase)
        $prefix = 'SEM';
        if (!empty($seminar['title'])) {
            $words = explode(' ', $seminar['title']);
            $prefix = '';
            foreach ($words as $word) {
                $prefix .= strtoupper(substr($word, 0, 1));
                if (strlen($prefix) >= 3) break;
            }
            if (strlen($prefix) < 3) {
                $prefix = strtoupper(substr($seminar['title'], 0, 3));
            }
        }
        
        // Get count of bills for this seminar
        $stmt = $db->prepare("SELECT COUNT(*) as count FROM bills WHERE seminar_id = :seminar_id");
        $stmt->bindParam(':seminar_id', $seminar_id);
        $stmt->execute();
        $count = $stmt->fetch()['count'];
        
        return $prefix . '-' . date('Y') . '-' . str_pad($count + 1, 4, '0', STR_PAD_LEFT);
    } catch(PDOException $exception) {
        error_log("Bill number generation error: " . $exception->getMessage());
        return 'BILL-' . date('Y') . '-' . str_pad(mt_rand(1, 999999), 6, '0', STR_PAD_LEFT);
    }
}

/**
 * Update overdue bills
 */
function updateOverdueBills() {
    $database = new Database();
    $db = $database->getConnection();
    
    try {
        $stmt = $db->prepare("
            UPDATE bills 
            SET status = 'overdue' 
            WHERE status = 'pending' AND due_date < CURDATE()
        ");
        return $stmt->execute();
    } catch(PDOException $exception) {
        error_log("Overdue bills update error: " . $exception->getMessage());
        return false;
    }
}

/**
 * Get billing statistics
 */
function getBillingStatistics($seminar_id = null) {
    $database = new Database();
    $db = $database->getConnection();
    
    try {
        $sql = "
            SELECT 
                COUNT(*) as total_bills,
                SUM(amount) as total_revenue,
                SUM(CASE WHEN status = 'paid' THEN amount ELSE 0 END) as paid_revenue,
                SUM(CASE WHEN status = 'pending' THEN amount ELSE 0 END) as pending_revenue,
                SUM(CASE WHEN status = 'overdue' THEN amount ELSE 0 END) as overdue_revenue,
                COUNT(CASE WHEN status = 'paid' THEN 1 END) as paid_count,
                COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_count,
                COUNT(CASE WHEN status = 'overdue' THEN 1 END) as overdue_count
            FROM bills b
            JOIN seminars s ON b.seminar_id = s.id
            JOIN billing_settings bs ON s.id = bs.seminar_id
            WHERE bs.billing_enabled = TRUE
        ";
        
        if ($seminar_id) {
            $sql .= " AND b.seminar_id = :seminar_id";
        }
        
        $stmt = $db->prepare($sql);
        if ($seminar_id) {
            $stmt->bindParam(':seminar_id', $seminar_id);
        }
        $stmt->execute();
        
        return $stmt->fetch();
    } catch(PDOException $exception) {
        error_log("Billing statistics error: " . $exception->getMessage());
        return false;
    }
}

/**
 * Create bills for all participants in a seminar (bulk operation)
 */
function createBillsForSeminar($seminar_id) {
    $database = new Database();
    $db = $database->getConnection();
    
    try {
        // Check if billing is enabled
        $stmt = $db->prepare("SELECT billing_enabled FROM billing_settings WHERE seminar_id = :seminar_id");
        $stmt->bindParam(':seminar_id', $seminar_id);
        $stmt->execute();
        $billing_settings = $stmt->fetch();
        
        if (!$billing_settings || !$billing_settings['billing_enabled']) {
            return false;
        }
        
        // Get all participants without bills
        $stmt = $db->prepare("
            SELECT p.id as participant_id 
            FROM participants p 
            LEFT JOIN bills b ON p.id = b.participant_id 
            WHERE p.seminar_id = :seminar_id AND b.id IS NULL
        ");
        $stmt->bindParam(':seminar_id', $seminar_id);
        $stmt->execute();
        $participants = $stmt->fetchAll();
        
        $created_bills = 0;
        foreach ($participants as $participant) {
            if (createBillForParticipant($participant['participant_id'], $seminar_id)) {
                $created_bills++;
            }
        }
        
        return $created_bills;
    } catch(PDOException $exception) {
        error_log("Bulk bill creation error: " . $exception->getMessage());
        return false;
    }
}

/**
 * Get seminar summary for billing
 */
function getSeminarBillingSummary($seminar_id) {
    $database = new Database();
    $db = $database->getConnection();
    
    try {
        $stmt = $db->prepare("
            SELECT 
                s.id, s.title, s.date, s.venue, s.organization,
                bs.price_per_participant, bs.currency, bs.billing_enabled,
                COUNT(p.id) as total_participants,
                COUNT(b.id) as billed_participants,
                SUM(CASE WHEN b.status = 'paid' THEN b.amount ELSE 0 END) as paid_amount,
                SUM(CASE WHEN b.status = 'pending' THEN b.amount ELSE 0 END) as pending_amount,
                SUM(b.amount) as total_amount
            FROM seminars s
            LEFT JOIN billing_settings bs ON s.id = bs.seminar_id
            LEFT JOIN participants p ON s.id = p.seminar_id
            LEFT JOIN bills b ON p.id = b.participant_id
            WHERE s.id = :seminar_id
            GROUP BY s.id
        ");
        $stmt->bindParam(':seminar_id', $seminar_id);
        $stmt->execute();
        
        return $stmt->fetch();
    } catch(PDOException $exception) {
        error_log("Seminar billing summary error: " . $exception->getMessage());
        return false;
    }
}

/**
 * Send bill notification email (placeholder function)
 */
function sendBillNotification($bill_id) {
    // This would integrate with email system
    // For now, just log the action
    error_log("Bill notification sent for bill ID: " . $bill_id);
    return true;
}
?>

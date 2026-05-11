<?php
session_start();
require_once __DIR__ . '/../config/database.php';

// Check if admin is logged in
if (!isset($_SESSION['admin_id'])) {
    header('Location: ../auth/login.php');
    exit();
}

$database = new Database();
$db = $database->getConnection();

$seminar = null;
$error = '';
$success = '';

// Handle edit request
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $edit_id = $_GET['edit'];
    try {
        $stmt = $db->prepare("SELECT * FROM seminars WHERE id = :id");
        $stmt->bindParam(':id', $edit_id);
        $stmt->execute();
        $seminar = $stmt->fetch();
        
        if (!$seminar) {
            $error = 'Seminar not found';
        }
    } catch(PDOException $exception) {
        $error = 'Database error: ' . $exception->getMessage();
    }
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $title = trim($_POST['title']);
    $description = trim($_POST['description']);
    $date = $_POST['date'];
    $time = $_POST['time'];
    $venue = trim($_POST['venue']);
    $organization = trim($_POST['organization']);
    $speaker = trim($_POST['speaker']);
    $max_slots = (int)$_POST['max_slots'];
    $status = $_POST['status'];
    
    // Billing fields
    $billing_enabled = isset($_POST['billing_enabled']) ? 1 : 0;
    $price_per_participant = $billing_enabled ? (float)$_POST['price_per_participant'] : 0.00;
    $currency = 'USD'; // Default currency
    $due_days = $billing_enabled ? (int)$_POST['due_days'] : 7;
    $payment_methods = '[]'; // Empty array since payment methods are not used
    
    // Validation
    if (empty($title) || empty($date) || empty($time) || empty($venue) || 
        empty($organization) || empty($speaker) || empty($max_slots)) {
        $error = 'All required fields must be filled';
    } elseif ($max_slots < 1) {
        $error = 'Maximum slots must be at least 1';
    } elseif (strtotime($date) < strtotime(date('Y-m-d'))) {
        $error = 'Seminar date cannot be in the past';
    } else {
        try {
            // Check if billing_enabled column exists
            $check_column = $db->prepare("SELECT COUNT(*) as count FROM information_schema.columns 
                                         WHERE table_schema = DATABASE() 
                                         AND table_name = 'seminars' 
                                         AND column_name = 'billing_enabled'");
            $check_column->execute();
            $column_exists = $check_column->fetch()['count'];
            
            if ($seminar) {
                // Update existing seminar
                if ($column_exists > 0) {
                    $stmt = $db->prepare("
                        UPDATE seminars 
                        SET title = :title, description = :description, date = :date, 
                            time = :time, venue = :venue, organization = :organization, 
                            speaker = :speaker, max_slots = :max_slots, status = :status, billing_enabled = :billing_enabled
                        WHERE id = :id
                    ");
                } else {
                    $stmt = $db->prepare("
                        UPDATE seminars 
                        SET title = :title, description = :description, date = :date, 
                            time = :time, venue = :venue, organization = :organization, 
                            speaker = :speaker, max_slots = :max_slots, status = :status
                        WHERE id = :id
                    ");
                }
                $stmt->bindParam(':id', $seminar['id']);
            } else {
                // Create new seminar
                $unique_token = bin2hex(random_bytes(32));
                if ($column_exists > 0) {
                    $stmt = $db->prepare("
                        INSERT INTO seminars 
                        (title, description, date, time, venue, organization, speaker, max_slots, unique_token, status, billing_enabled)
                        VALUES (:title, :description, :date, :time, :venue, :organization, :speaker, :max_slots, :unique_token, :status, :billing_enabled)
                    ");
                } else {
                    $stmt = $db->prepare("
                        INSERT INTO seminars 
                        (title, description, date, time, venue, organization, speaker, max_slots, unique_token, status)
                        VALUES (:title, :description, :date, :time, :venue, :organization, :speaker, :max_slots, :unique_token, :status)
                    ");
                }
                $stmt->bindParam(':unique_token', $unique_token);
            }
            
            $stmt->bindParam(':title', $title);
            $stmt->bindParam(':description', $description);
            $stmt->bindParam(':date', $date);
            $stmt->bindParam(':time', $time);
            $stmt->bindParam(':venue', $venue);
            $stmt->bindParam(':organization', $organization);
            $stmt->bindParam(':speaker', $speaker);
            $stmt->bindParam(':max_slots', $max_slots);
            $stmt->bindParam(':status', $status);
            
            // Only bind billing_enabled if column exists
            if ($column_exists > 0) {
                $stmt->bindParam(':billing_enabled', $billing_enabled);
            }
            
            if ($stmt->execute()) {
                // Handle billing settings - only if table exists
                $check_billing_table = $db->prepare("SHOW TABLES LIKE 'billing_settings'");
                $check_billing_table->execute();
                
                if ($check_billing_table->rowCount() > 0 && $billing_enabled) {
                    if ($seminar) {
                        $seminar_id = $seminar['id'];
                        // Update existing billing settings
                        $stmt = $db->prepare("
                            INSERT INTO billing_settings (seminar_id, price_per_participant, currency, due_days, payment_methods, billing_enabled)
                            VALUES (:seminar_id, :price_per_participant, :currency, :due_days, :payment_methods, :billing_enabled)
                            ON DUPLICATE KEY UPDATE 
                            price_per_participant = VALUES(price_per_participant),
                            currency = VALUES(currency),
                            due_days = VALUES(due_days),
                            payment_methods = VALUES(payment_methods),
                            billing_enabled = VALUES(billing_enabled)
                        ");
                    } else {
                        // Get the newly created seminar for display and billing settings
                        $seminar_id = $db->lastInsertId();
                        $stmt = $db->prepare("SELECT * FROM seminars WHERE id = :id");
                        $stmt->bindParam(':id', $seminar_id);
                        $stmt->execute();
                        $seminar = $stmt->fetch();
                        
                        // Create billing settings for new seminar
                        $stmt = $db->prepare("
                            INSERT INTO billing_settings (seminar_id, price_per_participant, currency, due_days, payment_methods, billing_enabled)
                            VALUES (:seminar_id, :price_per_participant, :currency, :due_days, :payment_methods, :billing_enabled)
                        ");
                    }
                    
                    $stmt->bindParam(':seminar_id', $seminar_id);
                    $stmt->bindParam(':price_per_participant', $price_per_participant);
                    $stmt->bindParam(':currency', $currency);
                    $stmt->bindParam(':due_days', $due_days);
                    $stmt->bindParam(':payment_methods', $payment_methods);
                    $stmt->bindParam(':billing_enabled', $billing_enabled);
                    $stmt->execute();
                } else {
                    // Get the newly created seminar for display
                    if (!$seminar) {
                        $seminar_id = $db->lastInsertId();
                        $stmt = $db->prepare("SELECT * FROM seminars WHERE id = :id");
                        $stmt->bindParam(':id', $seminar_id);
                        $stmt->execute();
                        $seminar = $stmt->fetch();
                    }
                }
                
                $success = $seminar ? 'Seminar updated successfully!' : 'Seminar created successfully!';
            } else {
                $error = 'Failed to save seminar. Please try again.';
            }
        } catch(PDOException $exception) {
            $error = 'Database error: ' . $exception->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $seminar ? 'Edit' : 'Create'; ?> Seminar - Seminar Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            background-color: #f8f9fa;
        }
        .sidebar {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            height: 100vh;
            color: white;
            position: fixed;
            top: 0;
            left: 0;
            width: 280px;
            overflow: hidden;
            z-index: 1000;
        }
        
        .sidebar-content {
            display: flex;
            flex-direction: column;
            height: 100vh;
            padding: 1.5rem;
        }
        
        .sidebar-top {
            flex-shrink: 0;
        }
        
        .sidebar-nav {
            flex: 1;
            overflow-y: auto;
            margin-top: 1rem;
        }
        
        .sidebar-bottom {
            flex-shrink: 0;
            margin-top: auto;
        }
        
        .logout-divider {
            height: 1px;
            background: rgba(255, 255, 255, 0.2);
            margin: 1rem 0;
        }
        
        .logout-link {
            margin-bottom: 0;
            padding: 12px 20px;
            border-radius: 8px;
            transition: all 0.3s ease;
        }
        
        .logout-link:hover {
            background: rgba(255, 255, 255, 0.1);
        }
        .sidebar .nav-link {
            color: rgba(255, 255, 255, 0.8);
            padding: 12px 20px;
            margin: 5px 0;
            border-radius: 8px;
            transition: all 0.3s ease;
        }
        .sidebar .nav-link:hover,
        .sidebar .nav-link.active {
            background: rgba(255, 255, 255, 0.2);
            color: white;
        }
        .main-content {
            padding: 30px;
            margin-left: 0;
        }
        
        @media (min-width: 768px) {
            .main-content {
                margin-left: 280px; /* Adjust based on sidebar width */
            }
        }
        .form-container {
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
        }
        .form-control:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.25);
        }
        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            padding: 12px 30px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
        }
        .registration-link {
            background: #f8f9fa;
            border: 2px dashed #dee2e6;
            border-radius: 10px;
            padding: 20px;
            margin-top: 20px;
        }
        .copy-btn {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            color: white;
            padding: 8px 16px;
            border-radius: 6px;
            font-size: 14px;
            transition: all 0.3s ease;
        }
        .copy-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 3px 10px rgba(102, 126, 234, 0.4);
        }
        
        /* Page Header Styles */
        .page-header {
            border-bottom: 1px solid #e9ecef;
            padding-bottom: 1.5rem;
        }
        
        .header-time {
            font-size: 0.875rem;
        }
        
        /* Seminar List Section Styles */
        .seminar-list-section {
            background: white;
            border-radius: 12px;
            padding: 1.5rem;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
        }
        
        .seminar-list-container .table-responsive {
            border-radius: 8px;
            overflow: hidden;
        }
        
        .seminar-list-container .table th {
            background-color: #f8f9fa;
            border-bottom: 2px solid #dee2e6;
            font-weight: 600;
            color: #495057;
            font-size: 0.875rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .seminar-list-container .table tbody tr:hover {
            background-color: #f8f9fa;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-md-3 col-lg-2 p-0">
                <div class="sidebar">
                    <div class="sidebar-content">
                        <!-- Top Section: Logo & User -->
                        <div class="sidebar-top">
                            <div class="text-center mb-4">
                                <h4><i class="fas fa-graduation-cap me-2"></i>SeminarMS</h4>
                            </div>
                            
                            <div class="mb-4">
                                <div class="text-center">
                                    <div class="mb-3">
                                        <i class="fas fa-user-circle fa-3x"></i>
                                    </div>
                                    <h6><?php echo htmlspecialchars($_SESSION['admin_name']); ?></h6>
                                    <small><?php echo htmlspecialchars($_SESSION['admin_email']); ?></small>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Middle Section: Navigation -->
                        <div class="sidebar-nav">
                            <nav class="nav flex-column">
                                <a class="nav-link" href="dashboard.php">
                                    <i class="fas fa-tachometer-alt me-2"></i>Dashboard
                                </a>
                                <a class="nav-link active" href="create_seminar.php">
                                    <i class="fas fa-plus-circle me-2"></i>Create Seminar
                                </a>
                                <a class="nav-link" href="participants.php">
                                    <i class="fas fa-users me-2"></i>Participants
                                </a>
                                <a class="nav-link" href="generate_certificates.php">
                                    <i class="fas fa-certificate me-2"></i>Generate Certificates
                                </a>
                                <a class="nav-link" href="billing.php">
                                    <i class="fas fa-dollar-sign me-2"></i>Billing
                                </a>
                            </nav>
                        </div>
                        
                        <!-- Bottom Section: Logout -->
                        <div class="sidebar-bottom">
                            <div class="logout-divider"></div>
                            <a class="nav-link logout-link" href="../auth/logout.php">
                                <i class="fas fa-sign-out-alt me-2"></i>Logout
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Main Content -->
            <div class="col-md-9 col-lg-10">
                <div class="main-content">
                    <div class="page-header mb-4">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h1 class="fw-bold mb-1"><?php echo $seminar ? 'Edit Seminar' : 'Create New Seminar'; ?></h1>
                                <p class="text-muted mb-0"><?php echo $seminar ? 'Update seminar information and settings' : 'Set up a new seminar or training session'; ?></p>
                            </div>
                            <div class="d-flex align-items-center">
                                <div class="header-time me-3">
                                    <small class="text-muted"><?php echo date('M d, Y h:i A'); ?></small>
                                </div>
                                <div>
                                    <a href="dashboard.php" class="btn btn-outline-secondary">
                                        <i class="fas fa-arrow-left me-1"></i>Back to Dashboard
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <?php if (!empty($error)): ?>
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <i class="fas fa-exclamation-circle me-2"></i><?php echo htmlspecialchars($error); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($success)): ?>
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <i class="fas fa-check-circle me-2"></i><?php echo $success; ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <div class="form-container">
                        <form method="POST" action="">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="title" class="form-label">
                                        <i class="fas fa-heading me-2"></i>Seminar Title *
                                    </label>
                                    <input type="text" class="form-control" id="title" name="title" 
                                           value="<?php echo $seminar ? htmlspecialchars($seminar['title']) : (isset($_POST['title']) ? htmlspecialchars($_POST['title']) : ''); ?>"
                                           required>
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label for="organization" class="form-label">
                                        <i class="fas fa-building me-2"></i>Organization Name *
                                    </label>
                                    <input type="text" class="form-control" id="organization" name="organization" 
                                           value="<?php echo $seminar ? htmlspecialchars($seminar['organization']) : (isset($_POST['organization']) ? htmlspecialchars($_POST['organization']) : ''); ?>"
                                           required>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label for="description" class="form-label">
                                    <i class="fas fa-align-left me-2"></i>Description / Theme
                                </label>
                                <textarea class="form-control" id="description" name="description" rows="4"><?php echo $seminar ? htmlspecialchars($seminar['description']) : (isset($_POST['description']) ? htmlspecialchars($_POST['description']) : ''); ?></textarea>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label for="date" class="form-label">
                                        <i class="fas fa-calendar me-2"></i>Date *
                                    </label>
                                    <input type="date" class="form-control" id="date" name="date" 
                                           value="<?php echo $seminar ? $seminar['date'] : (isset($_POST['date']) ? $_POST['date'] : ''); ?>"
                                           min="<?php echo date('Y-m-d'); ?>" required>
                                </div>
                                
                                <div class="col-md-4 mb-3">
                                    <label for="time" class="form-label">
                                        <i class="fas fa-clock me-2"></i>Time *
                                    </label>
                                    <input type="time" class="form-control" id="time" name="time" 
                                           value="<?php echo $seminar ? $seminar['time'] : (isset($_POST['time']) ? $_POST['time'] : ''); ?>"
                                           required>
                                </div>
                                
                                <div class="col-md-4 mb-3">
                                    <label for="max_slots" class="form-label">
                                        <i class="fas fa-users me-2"></i>Maximum Slots *
                                    </label>
                                    <input type="number" class="form-control" id="max_slots" name="max_slots" 
                                           value="<?php echo $seminar ? $seminar['max_slots'] : (isset($_POST['max_slots']) ? $_POST['max_slots'] : '50'); ?>"
                                           min="1" max="1000" required>
                                </div>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="venue" class="form-label">
                                        <i class="fas fa-map-marker-alt me-2"></i>Venue *
                                    </label>
                                    <input type="text" class="form-control" id="venue" name="venue" 
                                           value="<?php echo $seminar ? htmlspecialchars($seminar['venue']) : (isset($_POST['venue']) ? htmlspecialchars($_POST['venue']) : ''); ?>"
                                           required>
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label for="speaker" class="form-label">
                                        <i class="fas fa-microphone me-2"></i>Speaker Name *
                                    </label>
                                    <input type="text" class="form-control" id="speaker" name="speaker" 
                                           value="<?php echo $seminar ? htmlspecialchars($seminar['speaker']) : (isset($_POST['speaker']) ? htmlspecialchars($_POST['speaker']) : ''); ?>"
                                           required>
                                </div>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="status" class="form-label">
                                        <i class="fas fa-toggle-on me-2"></i>Status
                                    </label>
                                    <select class="form-select" id="status" name="status">
                                        <option value="open" <?php echo ($seminar && $seminar['status'] == 'open') || (!$seminar && !isset($_POST['status'])) ? 'selected' : ''; ?>>Open</option>
                                        <option value="closed" <?php echo ($seminar && $seminar['status'] == 'closed') || (isset($_POST['status']) && $_POST['status'] == 'closed') ? 'selected' : ''; ?>>Closed</option>
                                    </select>
                                </div>
                            </div>
                            
                            <!-- Billing Configuration Section -->
                            <div class="billing-section mt-4">
                                <div class="card border-primary">
                                    <div class="card-header bg-primary text-white">
                                        <h5 class="mb-0">
                                            <i class="fas fa-dollar-sign me-2"></i>Billing Configuration
                                        </h5>
                                    </div>
                                    <div class="card-body">
                                        <div class="row mb-3">
                                            <div class="col-md-12">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" id="billing_enabled" name="billing_enabled" 
                                                           <?php 
                                                           $billing_settings = null;
                                                           if ($seminar) {
                                                               // Check if billing_settings table exists first
                                                               $check_table = $db->prepare("SHOW TABLES LIKE 'billing_settings'");
                                                               $check_table->execute();
                                                               
                                                               if ($check_table->rowCount() > 0) {
                                                                   $stmt = $db->prepare("SELECT * FROM billing_settings WHERE seminar_id = :seminar_id");
                                                                   $stmt->bindParam(':seminar_id', $seminar['id']);
                                                                   $stmt->execute();
                                                                   $billing_settings = $stmt->fetch();
                                                               }
                                                           }
                                                           $is_billing_enabled = $billing_settings ? $billing_settings['billing_enabled'] : (isset($_POST['billing_enabled']) ? 1 : 0);
                                                           echo $is_billing_enabled ? 'checked' : '';
                                                           ?>
                                                           onchange="toggleBillingFields()">
                                                    <label class="form-check-label" for="billing_enabled">
                                                        <strong>Enable Billing for this Seminar</strong>
                                                    </label>
                                                </div>
                                                <small class="text-muted">Enable billing to charge participants for this seminar</small>
                                            </div>
                                        </div>
                                        
                                        <div id="billing_fields" style="<?php echo $is_billing_enabled ? 'display: block;' : 'display: none;'; ?>">
                                            <div class="row">
                                                <div class="col-md-4 mb-3">
                                                    <label for="price_per_participant" class="form-label">
                                                        <i class="fas fa-money-bill-wave me-2"></i>Price per Participant *
                                                    </label>
                                                    <div class="input-group">
                                                        <span class="input-group-text">$</span>
                                                        <input type="number" class="form-control" id="price_per_participant" name="price_per_participant" 
                                                               value="<?php echo $billing_settings ? $billing_settings['price_per_participant'] : (isset($_POST['price_per_participant']) ? $_POST['price_per_participant'] : '0.00'); ?>"
                                                               step="0.01" min="0" required>
                                                    </div>
                                                </div>
                                                
                                                <div class="col-md-6 mb-3">
                                                    <label for="due_days" class="form-label">
                                                        <i class="fas fa-calendar-check me-2"></i>Due Days
                                                    </label>
                                                    <input type="number" class="form-control" id="due_days" name="due_days" 
                                                           value="<?php echo $billing_settings ? $billing_settings['due_days'] : (isset($_POST['due_days']) ? $_POST['due_days'] : '7'); ?>"
                                                           min="1" max="365">
                                                    <small class="text-muted">Days before payment is due</small>
                                                </div>
                                            </div>
                                            
                                                                                    </div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="d-flex justify-content-between">
                                <a href="dashboard.php" class="btn btn-outline-secondary">
                                    <i class="fas fa-times me-1"></i>Cancel
                                </a>
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-save me-1"></i><?php echo $seminar ? 'Update' : 'Create'; ?> Seminar
                                </button>
                            </div>
                        </form>
                        
                        <?php if ($seminar && $seminar['unique_token']): ?>
                            <div class="registration-link mt-4">
                                <h6><i class="fas fa-link me-2"></i>Registration Link</h6>
                                <div class="input-group mt-2">
                                    <input type="text" class="form-control" readonly 
                                           value="<?php echo "http://" . $_SERVER['HTTP_HOST'] . dirname($_SERVER['PHP_SELF'], 2) . "/public/register.php?token=" . $seminar['unique_token']; ?>"
                                           id="regLink">
                                    <button class="copy-btn" onclick="copyLink()">
                                        <i class="fas fa-copy me-1"></i>Copy
                                    </button>
                                </div>
                                <small class="text-muted">Share this link with participants for registration</small>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Seminar List Section -->
    <div class="container-fluid mt-4">
        <div class="row">
            <div class="col-md-9 col-lg-10 offset-md-3 offset-lg-2">
                <div class="main-content">
                    <div class="seminar-list-section">
                        <div class="d-flex justify-content-between align-items-center mb-4">
                            <div>
                                <h3 class="fw-bold">
                                    <i class="fas fa-list me-2"></i>All Created Seminars
                                </h3>
                                <p class="text-muted">View and manage all your seminars</p>
                            </div>
                            <div>
                                <button class="btn btn-outline-primary btn-sm" onclick="refreshSeminarList()">
                                    <i class="fas fa-sync-alt me-1"></i>Refresh
                                </button>
                            </div>
                        </div>
                        
                        <div class="seminar-list-container">
                            <?php
                            // Get all seminars for the list
                            $all_seminars = [];
                            if ($db) {
                                try {
                                    $stmt = $db->prepare("
                                        SELECT s.*, 
                                               COUNT(p.id) as participant_count,
                                               COUNT(b.id) as bill_count,
                                               bs.billing_enabled,
                                               bs.price_per_participant
                                        FROM seminars s 
                                        LEFT JOIN participants p ON s.id = p.seminar_id 
                                        LEFT JOIN bills b ON s.id = b.seminar_id
                                        LEFT JOIN billing_settings bs ON s.id = bs.seminar_id
                                        GROUP BY s.id 
                                        ORDER BY s.created_at DESC
                                    ");
                                    $stmt->execute();
                                    $all_seminars = $stmt->fetchAll();
                                } catch(PDOException $exception) {
                                    error_log("Seminars list error: " . $exception->getMessage());
                                }
                            }
                            ?>
                            
                            <?php if (empty($all_seminars)): ?>
                                <div class="text-center py-5 bg-white rounded-3 shadow-sm">
                                    <i class="fas fa-calendar-times fa-3x text-muted mb-3"></i>
                                    <h5 class="text-muted">No seminars created yet</h5>
                                    <p class="text-muted">Create your first seminar using the form above</p>
                                </div>
                            <?php else: ?>
                                <div class="table-responsive bg-white rounded-3 shadow-sm p-3">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>Title</th>
                                                <th>Date & Time</th>
                                                <th>Venue</th>
                                                <th>Participants</th>
                                                <th>Status</th>
                                                <th>Billing</th>
                                                <th>Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($all_seminars as $seminar_item): ?>
                                                <tr>
                                                    <td>
                                                        <div>
                                                            <strong><?php echo htmlspecialchars($seminar_item['title']); ?></strong>
                                                            <br>
                                                            <small class="text-muted"><?php echo htmlspecialchars($seminar_item['organization']); ?></small>
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <div>
                                                            <?php echo date('M d, Y', strtotime($seminar_item['date'])); ?>
                                                            <br>
                                                            <small class="text-muted"><?php echo date('h:i A', strtotime($seminar_item['time'])); ?></small>
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <small><?php echo htmlspecialchars($seminar_item['venue']); ?></small>
                                                    </td>
                                                    <td>
                                                        <span class="badge bg-info">
                                                            <?php echo $seminar_item['participant_count']; ?> / <?php echo $seminar_item['max_slots']; ?>
                                                        </span>
                                                        <?php if ($seminar_item['participant_count'] > 0): ?>
                                                            <br>
                                                            <small class="text-muted"><?php echo round(($seminar_item['participant_count'] / $seminar_item['max_slots']) * 100); ?>% full</small>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <?php if ($seminar_item['status'] == 'open'): ?>
                                                            <span class="badge bg-success">Open</span>
                                                        <?php else: ?>
                                                            <span class="badge bg-secondary">Closed</span>
                                                        <?php endif; ?>
                                                        
                                                        <?php 
                                                        $seminar_date = new DateTime($seminar_item['date']);
                                                        $today = new DateTime();
                                                        if ($seminar_date < $today): ?>
                                                            <br>
                                                            <span class="badge bg-warning">Past</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <?php if ($seminar_item['billing_enabled']): ?>
                                                            <span class="badge bg-primary">
                                                                <i class="fas fa-dollar-sign me-1"></i>
                                                                $<?php echo number_format($seminar_item['price_per_participant'], 2); ?>
                                                            </span>
                                                            <?php if ($seminar_item['bill_count'] > 0): ?>
                                                                <br>
                                                                <small class="text-muted"><?php echo $seminar_item['bill_count']; ?> bills</small>
                                                            <?php endif; ?>
                                                        <?php else: ?>
                                                            <span class="badge bg-light text-dark">No Billing</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <div class="btn-group btn-group-sm">
                                                            <a href="create_seminar.php?edit=<?php echo $seminar_item['id']; ?>" 
                                                               class="btn btn-outline-primary" title="Edit Seminar">
                                                                <i class="fas fa-edit"></i>
                                                            </a>
                                                            <a href="participants.php?seminar=<?php echo $seminar_item['id']; ?>" 
                                                               class="btn btn-outline-info" title="View Participants">
                                                                <i class="fas fa-users"></i>
                                                            </a>
                                                            <?php if ($seminar_item['billing_enabled']): ?>
                                                                <a href="billing.php?seminar=<?php echo $seminar_item['id']; ?>" 
                                                                   class="btn btn-outline-success" title="Manage Billing">
                                                                    <i class="fas fa-dollar-sign"></i>
                                                                </a>
                                                            <?php endif; ?>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                
                                <!-- Summary Statistics -->
                                <div class="row mt-4">
                                    <div class="col-md-3">
                                        <div class="card border-0 bg-light">
                                            <div class="card-body text-center">
                                                <h4 class="text-primary"><?php echo count($all_seminars); ?></h4>
                                                <small class="text-muted">Total Seminars</small>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="card border-0 bg-light">
                                            <div class="card-body text-center">
                                                <h4 class="text-success">
                                                    <?php 
                                                    $total_participants = array_sum(array_column($all_seminars, 'participant_count'));
                                                    echo $total_participants; 
                                                    ?>
                                                </h4>
                                                <small class="text-muted">Total Participants</small>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="card border-0 bg-light">
                                            <div class="card-body text-center">
                                                <h4 class="text-info">
                                                    <?php 
                                                    $open_seminars = count(array_filter($all_seminars, function($s) { 
                                                        return $s['status'] == 'open'; 
                                                    }));
                                                    echo $open_seminars; 
                                                    ?>
                                                </h4>
                                                <small class="text-muted">Open Seminars</small>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="card border-0 bg-light">
                                            <div class="card-body text-center">
                                                <h4 class="text-warning">
                                                    <?php 
                                                    $billing_seminars = count(array_filter($all_seminars, function($s) { 
                                                        return $s['billing_enabled']; 
                                                    }));
                                                    echo $billing_seminars; 
                                                    ?>
                                                </h4>
                                                <small class="text-muted">Billing Enabled</small>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function copyLink() {
            const copyText = document.getElementById("regLink");
            copyText.select();
            copyText.setSelectionRange(0, 99999);
            document.execCommand("copy");
            
            // Show feedback
            const btn = event.target.closest('button');
            const originalText = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-check me-1"></i>Copied!';
            setTimeout(() => {
                btn.innerHTML = originalText;
            }, 2000);
        }
        
        function toggleBillingFields() {
            const billingEnabled = document.getElementById('billing_enabled').checked;
            const billingFields = document.getElementById('billing_fields');
            const priceInput = document.getElementById('price_per_participant');
            
            if (billingEnabled) {
                billingFields.style.display = 'block';
                priceInput.setAttribute('required', 'required');
            } else {
                billingFields.style.display = 'none';
                priceInput.removeAttribute('required');
            }
        }
        
        function refreshSeminarList() {
            location.reload();
        }
    </script>
</body>
</html>

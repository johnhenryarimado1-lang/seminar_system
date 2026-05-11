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

$error = '';
$success = '';

// Get filter parameters
$selected_seminar = isset($_GET['seminar']) ? (int)$_GET['seminar'] : '';
$selected_status = isset($_GET['status']) ? $_GET['status'] : '';

// Handle payment status update
if (isset($_POST['update_payment']) && isset($_POST['bill_id']) && isset($_POST['payment_status'])) {
    $bill_id = (int)$_POST['bill_id'];
    $payment_status = $_POST['payment_status'];
    $payment_method = isset($_POST['payment_method']) ? $_POST['payment_method'] : '';
    $payment_amount = isset($_POST['payment_amount']) ? (float)$_POST['payment_amount'] : 0;
    $notes = isset($_POST['notes']) ? trim($_POST['notes']) : '';
    
    try {
        $db->beginTransaction();
        
        // Update bill status
        $stmt = $db->prepare("
            UPDATE bills 
            SET status = :status, payment_method = :payment_method, paid_amount = :paid_amount, 
                paid_date = :paid_date, notes = :notes 
            WHERE id = :id
        ");
        
        $paid_date = ($payment_status == 'paid') ? date('Y-m-d') : null;
        
        $stmt->bindParam(':id', $bill_id);
        $stmt->bindParam(':status', $payment_status);
        $stmt->bindParam(':payment_method', $payment_method);
        $stmt->bindParam(':paid_amount', $payment_amount);
        $stmt->bindParam(':paid_date', $paid_date);
        $stmt->bindParam(':notes', $notes);
        $stmt->execute();
        
        // Record payment if status is paid or partial
        if ($payment_status == 'paid' || $payment_status == 'partial') {
            $stmt = $db->prepare("
                INSERT INTO bill_payments (bill_id, amount, payment_method, payment_date, notes)
                VALUES (:bill_id, :amount, :payment_method, :payment_date, :notes)
            ");
            $stmt->bindParam(':bill_id', $bill_id);
            $stmt->bindParam(':amount', $payment_amount);
            $stmt->bindParam(':payment_method', $payment_method);
            $stmt->bindParam(':payment_date', $paid_date);
            $stmt->bindParam(':notes', $notes);
            $stmt->execute();
        }
        
        // Update participant billing status
        $stmt = $db->prepare("
            UPDATE participants p 
            SET p.billing_status = :billing_status 
            WHERE p.id = (SELECT participant_id FROM bills WHERE id = :bill_id)
        ");
        $participant_status = ($payment_status == 'paid') ? 'paid' : 'pending';
        $stmt->bindParam(':billing_status', $participant_status);
        $stmt->bindParam(':bill_id', $bill_id);
        $stmt->execute();
        
        $db->commit();
        $success = 'Payment status updated successfully!';
    } catch(PDOException $exception) {
        $db->rollBack();
        $error = 'Failed to update payment status: ' . $exception->getMessage();
    }
}

// Get seminars for filter dropdown
$seminars = [];
if ($db) {
    try {
        $stmt = $db->prepare("
            SELECT s.*, bs.billing_enabled, bs.price_per_participant, bs.currency,
                   COUNT(p.id) as participant_count,
                   COUNT(b.id) as bill_count
            FROM seminars s 
            LEFT JOIN billing_settings bs ON s.id = bs.seminar_id
            LEFT JOIN participants p ON s.id = p.seminar_id
            LEFT JOIN bills b ON s.id = b.seminar_id
            GROUP BY s.id
            ORDER BY s.date DESC
        ");
        $stmt->execute();
        $seminars = $stmt->fetchAll();
    } catch(PDOException $exception) {
        error_log("Seminars error: " . $exception->getMessage());
    }
}

// Get bills with filters
$bills = [];
if ($db) {
    try {
        $sql = "
            SELECT b.*, p.name as participant_name, p.email as participant_email, 
                   s.title as seminar_title, s.date as seminar_date, s.venue,
                   bs.currency, bs.price_per_participant
            FROM bills b
            JOIN participants p ON b.participant_id = p.id
            JOIN seminars s ON b.seminar_id = s.id
            JOIN billing_settings bs ON s.id = bs.seminar_id
            WHERE 1=1
        ";
        
        $params = [];
        
        if ($selected_seminar) {
            $sql .= " AND b.seminar_id = :seminar_id";
            $params[':seminar_id'] = $selected_seminar;
        }
        
        if ($selected_status) {
            $sql .= " AND b.status = :status";
            $params[':status'] = $selected_status;
        }
        
        $sql .= " ORDER BY b.created_at DESC";
        
        $stmt = $db->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->execute();
        $bills = $stmt->fetchAll();
    } catch(PDOException $exception) {
        error_log("Bills error: " . $exception->getMessage());
    }
}

// Calculate statistics
$total_revenue = 0;
$paid_revenue = 0;
$pending_revenue = 0;
$overdue_count = 0;

foreach ($bills as $bill) {
    $total_revenue += $bill['amount'];
    if ($bill['status'] == 'paid') {
        $paid_revenue += $bill['amount'];
    } elseif ($bill['status'] == 'pending') {
        $pending_revenue += $bill['amount'];
    }
    if ($bill['status'] == 'overdue' || ($bill['status'] == 'pending' && strtotime($bill['due_date']) < strtotime(date('Y-m-d')))) {
        $overdue_count++;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Billing Management - Seminar Management System</title>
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
        .stats-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
            transition: transform 0.3s ease;
        }
        .stats-card:hover {
            transform: translateY(-5px);
        }
        .stats-icon {
            width: 60px;
            height: 60px;
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            color: white;
        }
        .stats-icon.revenue { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); }
        .stats-icon.paid { background: linear-gradient(135deg, #28a745 0%, #20c997 100%); }
        .stats-icon.pending { background: linear-gradient(135deg, #ffc107 0%, #fd7e14 100%); }
        .stats-icon.overdue { background: linear-gradient(135deg, #dc3545 0%, #e83e8c 100%); }
        
        .filter-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
            margin-bottom: 20px;
        }
        
        .table-container {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
        }
        
        .status-badge {
            font-size: 12px;
            padding: 6px 12px;
            border-radius: 20px;
        }
        
        .action-btn {
            padding: 6px 12px;
            font-size: 12px;
            border-radius: 6px;
        }
        
        .payment-modal .modal-content {
            border-radius: 15px;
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
                                <a class="nav-link" href="create_seminar.php">
                                    <i class="fas fa-plus-circle me-2"></i>Create Seminar
                                </a>
                                <a class="nav-link" href="participants.php">
                                    <i class="fas fa-users me-2"></i>Participants
                                </a>
                                <a class="nav-link" href="generate_certificates.php">
                                    <i class="fas fa-certificate me-2"></i>Generate Certificates
                                </a>
                                <a class="nav-link active" href="billing.php">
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
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <div>
                            <h2 class="fw-bold">Billing Management</h2>
                            <p class="text-muted">Manage seminar billing and payments</p>
                        </div>
                        <div>
                            <a href="dashboard.php" class="btn btn-outline-secondary">
                                <i class="fas fa-arrow-left me-1"></i>Back to Dashboard
                            </a>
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
                    
                    <!-- Statistics Cards -->
                    <div class="row mb-4">
                        <div class="col-md-3 mb-3">
                            <div class="stats-card">
                                <div class="d-flex align-items-center">
                                    <div class="stats-icon revenue me-3">
                                        <i class="fas fa-chart-line"></i>
                                    </div>
                                    <div>
                                        <h3 class="mb-1"><?php echo number_format($total_revenue, 2); ?></h3>
                                        <p class="text-muted mb-0">Total Revenue</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3 mb-3">
                            <div class="stats-card">
                                <div class="d-flex align-items-center">
                                    <div class="stats-icon paid me-3">
                                        <i class="fas fa-check-circle"></i>
                                    </div>
                                    <div>
                                        <h3 class="mb-1"><?php echo number_format($paid_revenue, 2); ?></h3>
                                        <p class="text-muted mb-0">Paid Revenue</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3 mb-3">
                            <div class="stats-card">
                                <div class="d-flex align-items-center">
                                    <div class="stats-icon pending me-3">
                                        <i class="fas fa-clock"></i>
                                    </div>
                                    <div>
                                        <h3 class="mb-1"><?php echo number_format($pending_revenue, 2); ?></h3>
                                        <p class="text-muted mb-0">Pending Revenue</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3 mb-3">
                            <div class="stats-card">
                                <div class="d-flex align-items-center">
                                    <div class="stats-icon overdue me-3">
                                        <i class="fas fa-exclamation-triangle"></i>
                                    </div>
                                    <div>
                                        <h3 class="mb-1"><?php echo $overdue_count; ?></h3>
                                        <p class="text-muted mb-0">Overdue Bills</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Filter Card -->
                    <div class="filter-card">
                        <div class="row align-items-end">
                            <div class="col-md-4">
                                <label for="seminar_filter" class="form-label">
                                    <i class="fas fa-filter me-2"></i>Filter by Seminar
                                </label>
                                <select class="form-select" id="seminar_filter" onchange="applyFilters()">
                                    <option value="">All Seminars</option>
                                    <?php foreach ($seminars as $seminar): ?>
                                        <?php if ($seminar['billing_enabled']): ?>
                                            <option value="<?php echo $seminar['id']; ?>" <?php echo $selected_seminar == $seminar['id'] ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($seminar['title']); ?> 
                                                (<?php echo $seminar['bill_count']; ?> bills)
                                            </option>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label for="status_filter" class="form-label">
                                    <i class="fas fa-flag me-2"></i>Filter by Status
                                </label>
                                <select class="form-select" id="status_filter" onchange="applyFilters()">
                                    <option value="">All Status</option>
                                    <option value="pending" <?php echo $selected_status == 'pending' ? 'selected' : ''; ?>>Pending</option>
                                    <option value="paid" <?php echo $selected_status == 'paid' ? 'selected' : ''; ?>>Paid</option>
                                    <option value="overdue" <?php echo $selected_status == 'overdue' ? 'selected' : ''; ?>>Overdue</option>
                                    <option value="partial" <?php echo $selected_status == 'partial' ? 'selected' : ''; ?>>Partial</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <button class="btn btn-primary" onclick="exportBills()">
                                    <i class="fas fa-download me-1"></i>Export Bills
                                </button>
                                <button class="btn btn-outline-secondary ms-2" onclick="clearFilters()">
                                    <i class="fas fa-times me-1"></i>Clear Filters
                                </button>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Bills Table -->
                    <div class="table-container">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h5 class="mb-0">Bills & Payments</h5>
                            <span class="badge bg-info">
                                <?php echo count($bills); ?> Bills
                            </span>
                        </div>
                        
                        <?php if (empty($bills)): ?>
                            <div class="text-center py-5">
                                <i class="fas fa-file-invoice-dollar fa-3x text-muted mb-3"></i>
                                <h5 class="text-muted">No bills found</h5>
                                <p class="text-muted">
                                    <?php if ($selected_seminar || $selected_status): ?>
                                        No bills match your current filters.
                                    <?php else: ?>
                                        No bills have been generated yet. Enable billing for seminars to start creating bills.
                                    <?php endif; ?>
                                </p>
                                <a href="create_seminar.php" class="btn btn-primary">
                                    <i class="fas fa-plus me-1"></i>Create Seminar with Billing
                                </a>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Bill #</th>
                                            <th>Participant</th>
                                            <th>Seminar</th>
                                            <th>Amount</th>
                                            <th>Due Date</th>
                                            <th>Status</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($bills as $bill): ?>
                                            <tr>
                                                <td>
                                                    <strong><?php echo htmlspecialchars($bill['bill_number']); ?></strong>
                                                    <br>
                                                    <small class="text-muted"><?php echo date('M d, Y', strtotime($bill['created_at'])); ?></small>
                                                </td>
                                                <td>
                                                    <div>
                                                        <strong><?php echo htmlspecialchars($bill['participant_name']); ?></strong>
                                                        <br>
                                                        <small class="text-muted"><?php echo htmlspecialchars($bill['participant_email']); ?></small>
                                                    </div>
                                                </td>
                                                <td>
                                                    <div>
                                                        <strong><?php echo htmlspecialchars($bill['seminar_title']); ?></strong>
                                                        <br>
                                                        <small class="text-muted"><?php echo date('M d, Y', strtotime($bill['seminar_date'])); ?></small>
                                                    </div>
                                                </td>
                                                <td>
                                                    <strong><?php echo $bill['currency']; ?> <?php echo number_format($bill['amount'], 2); ?></strong>
                                                    <?php if ($bill['paid_amount'] > 0): ?>
                                                        <br>
                                                        <small class="text-success">Paid: <?php echo number_format($bill['paid_amount'], 2); ?></small>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php 
                                                    $status_class = '';
                                                    $status_text = '';
                                                    
                                                    if ($bill['status'] == 'paid') {
                                                        $status_class = 'bg-success';
                                                        $status_text = 'Paid';
                                                    } elseif ($bill['status'] == 'overdue') {
                                                        $status_class = 'bg-danger';
                                                        $status_text = 'Overdue';
                                                    } elseif ($bill['status'] == 'partial') {
                                                        $status_class = 'bg-warning';
                                                        $status_text = 'Partial';
                                                    } else {
                                                        // Check if due date has passed
                                                        if (strtotime($bill['due_date']) < strtotime(date('Y-m-d'))) {
                                                            $status_class = 'bg-danger';
                                                            $status_text = 'Overdue';
                                                        } else {
                                                            $status_class = 'bg-warning';
                                                            $status_text = 'Pending';
                                                        }
                                                    }
                                                    ?>
                                                    <span class="status-badge <?php echo $status_class; ?>">
                                                        <?php echo $status_text; ?>
                                                    </span>
                                                    <br>
                                                    <small class="text-muted">Due: <?php echo date('M d, Y', strtotime($bill['due_date'])); ?></small>
                                                </td>
                                                <td>
                                                    <div class="btn-group btn-group-sm">
                                                        <button class="btn btn-outline-primary action-btn" 
                                                                onclick="generateBillPDF(<?php echo $bill['id']; ?>)" 
                                                                title="Download PDF">
                                                            <i class="fas fa-file-pdf"></i>
                                                        </button>
                                                        <button class="btn btn-outline-success action-btn" 
                                                                onclick="showPaymentModal(<?php echo $bill['id']; ?>, '<?php echo htmlspecialchars($bill['participant_name']); ?>', '<?php echo $bill['currency']; ?>', <?php echo $bill['amount']; ?>, '<?php echo $bill['status']; ?>', '<?php echo $bill['payment_method']; ?>', <?php echo $bill['paid_amount']; ?>)" 
                                                                title="Update Payment">
                                                            <i class="fas fa-money-check-alt"></i>
                                                        </button>
                                                        <button class="btn btn-outline-info action-btn" 
                                                                onclick="sendBillEmail(<?php echo $bill['id']; ?>)" 
                                                                title="Send Email">
                                                            <i class="fas fa-envelope"></i>
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Payment Update Modal -->
    <div class="modal fade payment-modal" id="paymentModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-money-check-alt me-2"></i>Update Payment Status
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="">
                    <div class="modal-body">
                        <input type="hidden" id="modal_bill_id" name="bill_id">
                        
                        <div class="row mb-3">
                            <div class="col-md-12">
                                <h6>Bill Information</h6>
                                <p class="text-muted">
                                    <strong>Participant:</strong> <span id="modal_participant_name"></span><br>
                                    <strong>Amount:</strong> <span id="modal_amount"></span><br>
                                    <strong>Current Status:</strong> <span id="modal_current_status"></span>
                                </p>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="payment_status" class="form-label">Payment Status *</label>
                                <select class="form-select" id="payment_status" name="payment_status" required onchange="togglePaymentFields()">
                                    <option value="pending">Pending</option>
                                    <option value="paid">Paid</option>
                                    <option value="partial">Partial Payment</option>
                                    <option value="overdue">Overdue</option>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="payment_method" class="form-label">Payment Method</label>
                                <select class="form-select" id="payment_method" name="payment_method">
                                    <option value="">Select Method</option>
                                    <option value="cash">Cash</option>
                                    <option value="bank_transfer">Bank Transfer</option>
                                    <option value="check">Check</option>
                                    <option value="gcash">GCash</option>
                                    <option value="other">Other</option>
                                </select>
                            </div>
                        </div>
                        
                        <div id="payment_amount_field" class="row" style="display: none;">
                            <div class="col-md-6 mb-3">
                                <label for="payment_amount" class="form-label">Payment Amount *</label>
                                <input type="number" class="form-control" id="payment_amount" name="payment_amount" 
                                       step="0.01" min="0">
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-12 mb-3">
                                <label for="notes" class="form-label">Notes</label>
                                <textarea class="form-control" id="notes" name="notes" rows="3" 
                                          placeholder="Add any notes about this payment..."></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="update_payment" class="btn btn-primary">
                            <i class="fas fa-save me-1"></i>Update Payment
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function applyFilters() {
            const seminarId = document.getElementById('seminar_filter').value;
            const status = document.getElementById('status_filter').value;
            
            let url = 'billing.php?';
            if (seminarId) url += 'seminar=' + seminarId + '&';
            if (status) url += 'status=' + status;
            
            window.location.href = url;
        }
        
        function clearFilters() {
            window.location.href = 'billing.php';
        }
        
        function exportBills() {
            // Simple CSV export
            let csv = 'Bill Number,Participant Name,Participant Email,Seminar Title,Amount,Currency,Due Date,Status,Payment Method,Paid Amount\n';
            <?php foreach ($bills as $bill): ?>
                csv += '<?php echo addslashes($bill['bill_number']); ?>,<?php echo addslashes($bill['participant_name']); ?>,<?php echo addslashes($bill['participant_email']); ?>,<?php echo addslashes($bill['seminar_title']); ?>,<?php echo $bill['amount']; ?>,<?php echo $bill['currency']; ?>,<?php echo $bill['due_date']; ?>,<?php echo $bill['status']; ?>,<?php echo addslashes($bill['payment_method'] ?: ''); ?>,<?php echo $bill['paid_amount']; ?>\n';
            <?php endforeach; ?>
            
            const blob = new Blob([csv], { type: 'text/csv' });
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.setAttribute('hidden', '');
            a.setAttribute('href', url);
            a.setAttribute('download', 'bills.csv');
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
        }
        
        function showPaymentModal(billId, participantName, currency, amount, currentStatus, paymentMethod, paidAmount) {
            document.getElementById('modal_bill_id').value = billId;
            document.getElementById('modal_participant_name').textContent = participantName;
            document.getElementById('modal_amount').textContent = currency + ' ' + amount.toFixed(2);
            document.getElementById('modal_current_status').textContent = currentStatus;
            document.getElementById('payment_status').value = currentStatus;
            document.getElementById('payment_method').value = paymentMethod || '';
            document.getElementById('payment_amount').value = paidAmount || '';
            
            const modal = new bootstrap.Modal(document.getElementById('paymentModal'));
            modal.show();
        }
        
        function togglePaymentFields() {
            const status = document.getElementById('payment_status').value;
            const amountField = document.getElementById('payment_amount_field');
            const amountInput = document.getElementById('payment_amount');
            
            if (status === 'paid' || status === 'partial') {
                amountField.style.display = 'block';
                amountInput.setAttribute('required', 'required');
            } else {
                amountField.style.display = 'none';
                amountInput.removeAttribute('required');
            }
        }
        
        function generateBillPDF(billId) {
            window.open('generate_bill.php?id=' + billId + '&format=pdf', '_blank');
        }
        
        function sendBillEmail(billId) {
            // This would trigger email sending functionality
            alert('Email functionality would be implemented here. Bill ID: ' + billId);
        }
    </script>
</body>
</html>

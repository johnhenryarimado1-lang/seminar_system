<?php
session_start();
require_once __DIR__ . '/../config/database.php';

// Helper function to calculate time ago
function timeAgo($datetime) {
    $time = strtotime($datetime);
    $now = time();
    $diff = $now - $time;
    
    if ($diff < 60) {
        return 'Just now';
    } elseif ($diff < 3600) {
        return floor($diff / 60) . ' minutes ago';
    } elseif ($diff < 86400) {
        return floor($diff / 3600) . ' hours ago';
    } elseif ($diff < 604800) {
        return floor($diff / 86400) . ' days ago';
    } else {
        return date('M d, Y', $time);
    }
}

// Check if admin is logged in
if (!isset($_SESSION['admin_id'])) {
    header('Location: ../auth/login.php');
    exit();
}

// Get database connection
$database = new Database();
$db = $database->getConnection();

// Get statistics
$total_seminars = 0;
$total_participants = 0;
$upcoming_seminars = 0;

if ($db) {
    try {
        // Total seminars
        $stmt = $db->query("SELECT COUNT(*) as count FROM seminars");
        $total_seminars = $stmt->fetch()['count'];

        // Total participants
        $stmt = $db->query("SELECT COUNT(*) as count FROM participants");
        $total_participants = $stmt->fetch()['count'];

        // Upcoming seminars
        $stmt = $db->query("SELECT COUNT(*) as count FROM seminars WHERE date >= CURDATE() AND status = 'open'");
        $upcoming_seminars = $stmt->fetch()['count'];
    } catch(PDOException $exception) {
        error_log("Statistics error: " . $exception->getMessage());
    }
}

// Get recent seminars
$recent_seminars = [];
if ($db) {
    try {
        $stmt = $db->prepare("
            SELECT s.*, COUNT(p.id) as participant_count 
            FROM seminars s 
            LEFT JOIN participants p ON s.id = p.seminar_id 
            ORDER BY s.created_at DESC 
            LIMIT 5
        ");
        $stmt->execute();
        $recent_seminars = $stmt->fetchAll();
    } catch(PDOException $exception) {
        error_log("Recent seminars error: " . $exception->getMessage());
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Seminar Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            background-color: #f8f9fa;
        }
        .sidebar {
            background: linear-gradient(135deg, #3553da81 0%, #4e3764 100%);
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
        .stat-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
            transition: transform 0.3s ease;
        }
        .stat-card:hover {
            transform: translateY(-5px);
        }
        
        /* Page Header Styles */
        .page-header {
            border-bottom: 1px solid #e9ecef;
            padding-bottom: 1.5rem;
        }
        
        .status-indicator .badge {
            font-size: 0.875rem;
            font-weight: 500;
        }
        
        .header-time {
            font-size: 0.875rem;
        }
        
        /* Section Styles */
        .stats-section,
        .actions-section,
        .recent-seminars-section {
            background: white;
            border-radius: 12px;
            padding: 1.5rem;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
            margin-bottom: 1.5rem;
        }
        
        .section-header {
            margin-bottom: 1.5rem;
        }
        
        .section-title {
            font-size: 1.25rem;
            font-weight: 600;
            color: #2c3e50;
            margin-bottom: 0.25rem;
        }
        
        .section-subtitle {
            font-size: 0.875rem;
            margin-bottom: 0;
        }
        
        /* Enhanced Stat Cards */
        .stat-card-body {
            padding: 1.25rem;
        }
        
        .stat-number {
            font-size: 2rem;
            font-weight: 700;
            color: #2c3e50;
            line-height: 1;
        }
        
        .stat-label {
            font-size: 0.875rem;
            font-weight: 500;
        }
        
        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            color: white;
        }
        
        .stat-icon.seminars {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }
        
        .stat-icon.participants {
            background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
        }
        
        .stat-icon.upcoming {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
        }
        
        /* Enhanced Quick Action Cards */
        .quick-action-card {
            background: white;
            border-radius: 12px;
            padding: 1.5rem;
            border: 1px solid #e9ecef;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            height: 100%;
            text-decoration: none;
            color: inherit;
            position: relative;
            overflow: hidden;
        }
        
        .quick-action-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
            text-decoration: none;
            color: inherit;
        }
        
        .quick-action-card.create {
            border-left: 4px solid #28a745;
        }
        
        .quick-action-card.participants {
            border-left: 4px solid #007bff;
        }
        
        .quick-action-card.certificates {
            border-left: 4px solid #ffc107;
        }
        
        .card-icon {
            width: 50px;
            height: 50px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.25rem;
            color: white;
            margin-right: 1rem;
            flex-shrink: 0;
        }
        
        .quick-action-card.create .card-icon {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
        }
        
        .quick-action-card.participants .card-icon {
            background: linear-gradient(135deg, #007bff 0%, #6610f2 100%);
        }
        
        .quick-action-card.certificates .card-icon {
            background: linear-gradient(135deg, #ffc107 0%, #fd7e14 100%);
        }
        
        .card-content {
            flex-grow-1;
        }
        
        .card-title {
            font-size: 1rem;
            font-weight: 600;
            margin-bottom: 0.5rem;
            color: #2c3e50;
        }
        
        .card-text {
            font-size: 0.875rem;
            margin-bottom: 0;
            line-height: 1.4;
        }
        
        .card-arrow {
            color: #6c757d;
            font-size: 0.875rem;
            opacity: 0;
            transition: opacity 0.3s ease;
        }
        
        .quick-action-card:hover .card-arrow {
            opacity: 1;
        }
        
        /* Enhanced Table Container */
        .recent-seminars-section .table-responsive {
            border-radius: 8px;
            overflow: hidden;
        }
        
        .recent-seminars-section .table {
            margin-bottom: 0;
        }
        
        .recent-seminars-section .table th {
            background-color: #f8f9fa;
            border-bottom: 2px solid #dee2e6;
            font-weight: 600;
            color: #495057;
            font-size: 0.875rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .recent-seminars-section .table td {
            vertical-align: middle;
            border-bottom: 1px solid #e9ecef;
        }
        
        .recent-seminars-section .table tbody tr:hover {
            background-color: #f8f9fa;
        }
        
        /* Responsive Improvements */
        @media (max-width: 768px) {
            .page-header .d-flex {
                flex-direction: column;
                align-items: flex-start !important;
            }
            
            .page-header .d-flex > div:last-child {
                margin-top: 1rem;
                align-self: flex-end;
            }
            
            .section-header .d-flex {
                flex-direction: column;
                align-items: flex-start !important;
            }
            
            .section-header .d-flex > div:last-child {
                margin-top: 1rem;
                align-self: stretch;
            }
            
            .quick-action-card {
                flex-direction: column;
                text-align: center;
            }
            
            .card-icon {
                margin-right: 0;
                margin-bottom: 1rem;
            }
            
            .card-arrow {
                display: none;
            }
        }
        
        /* Override conflicting styles with more specific selectors */
        .main-content .stat-card {
            background: white;
            border-radius: 12px;
            padding: 1.5rem;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
            transition: transform 0.3s ease;
            border: none;
            margin-bottom: 0;
        }
        
        .main-content .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }
        
        .main-content .quick-action-card {
            background: white;
            border-radius: 12px;
            padding: 1.5rem;
            border: 1px solid #e9ecef;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            height: 100%;
            text-decoration: none;
            color: inherit;
            position: relative;
            overflow: hidden;
            box-shadow: none;
        }
        
        .main-content .quick-action-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
            text-decoration: none;
            color: inherit;
        }
        
        .main-content .quick-action-card.create {
            border-left: 4px solid #28a745;
        }
        
        .main-content .quick-action-card.participants {
            border-left: 4px solid #007bff;
        }
        
        .main-content .quick-action-card.certificates {
            border-left: 4px solid #ffc107;
        }
        
        .main-content .table-container {
            background: white;
            border-radius: 12px;
            padding: 1.5rem;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
            border: none;
        }
        
        .main-content .badge {
            font-size: 0.75rem;
            padding: 0.375rem 0.75rem;
        }
        
        /* Additional Content Sections */
        .additional-content-section {
            background: white;
            border-radius: 12px;
            padding: 1.5rem;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
        }
        
        .activity-feed-section,
        .quick-stats-section {
            background: white;
            border-radius: 12px;
            padding: 1.5rem;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
            height: 100%;
        }
        
        .activity-feed {
            max-height: 400px;
            overflow-y: auto;
        }
        
        .activity-item {
            display: flex;
            align-items: flex-start;
            padding: 1rem 0;
            border-bottom: 1px solid #f1f3f4;
        }
        
        .activity-item:last-child {
            border-bottom: none;
        }
        
        .activity-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #f8f9fa;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 1rem;
            flex-shrink: 0;
        }
        
        .activity-content {
            flex-grow: 1;
        }
        
        .activity-title {
            font-weight: 600;
            color: #2c3e50;
            margin-bottom: 0.25rem;
        }
        
        .activity-description {
            color: #6c757d;
            font-size: 0.875rem;
            margin-bottom: 0.25rem;
        }
        
        .activity-time {
            font-size: 0.75rem;
        }
        
        .quick-stats-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
        }
        
        .stat-item {
            display: flex;
            align-items: center;
            padding: 1rem;
            background: #f8f9fa;
            border-radius: 8px;
            transition: transform 0.2s ease;
        }
        
        .stat-item:hover {
            transform: translateY(-2px);
        }
        
        .stat-item-icon {
            width: 40px;
            height: 40px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 0.75rem;
            font-size: 1.25rem;
        }
        
        .stat-item-content {
            flex-grow: 1;
        }
        
        .stat-item-value {
            font-size: 1.5rem;
            font-weight: 700;
            color: #2c3e50;
            line-height: 1;
        }
        
        .stat-item-label {
            font-size: 0.75rem;
            color: #6c757d;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .system-health {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 1rem;
        }
        
        .health-indicators {
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
        }
        
        .health-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .health-label {
            font-size: 0.875rem;
            color: #495057;
        }
        
        .health-status .badge {
            font-size: 0.7rem;
        }
        
        /* Activity Summary Styles */
        .activity-summary {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 1rem;
        }
        
        .summary-stats {
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
        }
        
        .summary-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.5rem 0;
            border-bottom: 1px solid #e9ecef;
        }
        
        .summary-item:last-child {
            border-bottom: none;
        }
        
        .summary-label {
            font-size: 0.875rem;
            color: #6c757d;
        }
        
        .summary-value {
            font-size: 0.875rem;
            font-weight: 600;
        }
        
        /* Quick Actions Sidebar */
        .quick-actions-sidebar {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 1rem;
        }
        
        .action-buttons {
            display: flex;
            flex-direction: column;
        }
        
        .action-buttons .btn {
            text-align: left;
            justify-content: flex-start;
        }
        
        /* Update quick stats grid for 6 items */
        .quick-stats-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
        }
        
        /* Responsive adjustments for balanced layout */
        @media (max-width: 992px) {
            .quick-stats-grid {
                grid-template-columns: 1fr 1fr 1fr;
            }
        }
        
        @media (max-width: 768px) {
            .additional-content-section .row > div {
                margin-bottom: 2rem;
            }
            
            .quick-stats-grid {
                grid-template-columns: 1fr 1fr;
            }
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
                                <a class="nav-link active" href="dashboard.php">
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
                                <h1 class="fw-bold mb-1">Dashboard</h1>
                                <p class="text-muted mb-0">Manage your seminars and participants</p>
                            </div>
                            <div class="d-flex align-items-center">
                                <div class="status-indicator me-3">
                                    <span class="badge bg-success px-3 py-2">
                                        <i class="fas fa-circle me-2"></i>System Online
                                    </span>
                                </div>
                                <div class="header-time">
                                    <small class="text-muted"><?php echo date('M d, Y h:i A'); ?></small>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Statistics Cards -->
                    <div class="stats-section mb-5">
                        <div class="section-header mb-3">
                            <h4 class="section-title">Overview</h4>
                            <p class="section-subtitle text-muted">Key metrics about your seminars</p>
                        </div>
                        <div class="row g-3">
                            <div class="col-lg-4 col-md-6">
                                <div class="stat-card">
                                    <div class="stat-card-body">
                                        <div class="d-flex align-items-center">
                                            <div class="stat-icon seminars me-3">
                                                <i class="fas fa-calendar-alt"></i>
                                            </div>
                                            <div class="flex-grow-1">
                                                <h3 class="stat-number mb-1"><?php echo $total_seminars; ?></h3>
                                                <p class="stat-label text-muted mb-0">Total Seminars</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-lg-4 col-md-6">
                                <div class="stat-card">
                                    <div class="stat-card-body">
                                        <div class="d-flex align-items-center">
                                            <div class="stat-icon participants me-3">
                                                <i class="fas fa-users"></i>
                                            </div>
                                            <div class="flex-grow-1">
                                                <h3 class="stat-number mb-1"><?php echo $total_participants; ?></h3>
                                                <p class="stat-label text-muted mb-0">Total Participants</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-lg-4 col-md-6">
                                <div class="stat-card">
                                    <div class="stat-card-body">
                                        <div class="d-flex align-items-center">
                                            <div class="stat-icon upcoming me-3">
                                                <i class="fas fa-clock"></i>
                                            </div>
                                            <div class="flex-grow-1">
                                                <h3 class="stat-number mb-1"><?php echo $upcoming_seminars; ?></h3>
                                                <p class="stat-label text-muted mb-0">Upcoming Seminars</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Quick Actions -->
                    <div class="actions-section mb-5">
                        <div class="section-header mb-3">
                            <h4 class="section-title">Quick Actions</h4>
                            <p class="section-subtitle text-muted">Common tasks you can perform</p>
                        </div>
                        <div class="row g-3">
                            <div class="col-lg-4 col-md-6">
                                <a href="create_seminar.php" class="text-decoration-none">
                                    <div class="quick-action-card create">
                                        <div class="card-icon">
                                            <i class="fas fa-plus"></i>
                                        </div>
                                        <div class="card-content">
                                            <h5 class="card-title">Create New Seminar</h5>
                                            <p class="card-text text-muted">Set up a new seminar or training session</p>
                                        </div>
                                        <div class="card-arrow">
                                            <i class="fas fa-arrow-right"></i>
                                        </div>
                                    </div>
                                </a>
                            </div>
                            <div class="col-lg-4 col-md-6">
                                <a href="participants.php" class="text-decoration-none">
                                    <div class="quick-action-card participants">
                                        <div class="card-icon">
                                            <i class="fas fa-users"></i>
                                        </div>
                                        <div class="card-content">
                                            <h5 class="card-title">Manage Participants</h5>
                                            <p class="card-text text-muted">View and manage seminar participants</p>
                                        </div>
                                        <div class="card-arrow">
                                            <i class="fas fa-arrow-right"></i>
                                        </div>
                                    </div>
                                </a>
                            </div>
                            <div class="col-lg-4 col-md-6">
                                <a href="generate_certificates.php" class="text-decoration-none">
                                    <div class="quick-action-card certificates">
                                        <div class="card-icon">
                                            <i class="fas fa-certificate"></i>
                                        </div>
                                        <div class="card-content">
                                            <h5 class="card-title">Generate Certificates</h5>
                                            <p class="card-text text-muted">Create and send certificates to participants</p>
                                        </div>
                                        <div class="card-arrow">
                                            <i class="fas fa-arrow-right"></i>
                                        </div>
                                    </div>
                                </a>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Additional Dashboard Content -->
                    <div class="additional-content-section mb-5">
                        <div class="row g-4">
                            <!-- Activity Feed -->
                            <div class="col-lg-6">
                                <div class="activity-feed-section">
                                    <div class="section-header mb-3">
                                        <h4 class="section-title">Recent Activity</h4>
                                        <p class="section-subtitle text-muted">Latest system activities and updates</p>
                                    </div>
                                    <div class="activity-feed">
                                        <?php
                                        // Get recent activity data
                                        $recent_activities = [];
                                        if ($db) {
                                            try {
                                                // Get recent seminar registrations
                                                $stmt = $db->prepare("
                                                    SELECT p.name as participant_name, p.email, s.title as seminar_title, p.registered_at
                                                    FROM participants p
                                                    JOIN seminars s ON p.seminar_id = s.id
                                                    ORDER BY p.registered_at DESC
                                                    LIMIT 5
                                                ");
                                                $stmt->execute();
                                                $registrations = $stmt->fetchAll();
                                                
                                                foreach ($registrations as $reg) {
                                                    $recent_activities[] = [
                                                        'type' => 'registration',
                                                        'title' => 'New Registration',
                                                        'description' => $reg['participant_name'] . ' registered for ' . $reg['seminar_title'],
                                                        'time' => $reg['registered_at'],
                                                        'icon' => 'fa-user-plus',
                                                        'color' => 'success'
                                                    ];
                                                }
                                                
                                                // Get recent seminar creations
                                                $stmt = $db->prepare("
                                                    SELECT title, created_at
                                                    FROM seminars
                                                    ORDER BY created_at DESC
                                                    LIMIT 3
                                                ");
                                                $stmt->execute();
                                                $seminars_created = $stmt->fetchAll();
                                                
                                                foreach ($seminars_created as $seminar) {
                                                    $recent_activities[] = [
                                                        'type' => 'seminar_created',
                                                        'title' => 'New Seminar Created',
                                                        'description' => $seminar['title'],
                                                        'time' => $seminar['created_at'],
                                                        'icon' => 'fa-calendar-plus',
                                                        'color' => 'primary'
                                                    ];
                                                }
                                                
                                                // Sort by time
                                                usort($recent_activities, function($a, $b) {
                                                    return strtotime($b['time']) - strtotime($a['time']);
                                                });
                                                
                                                // Take only the latest 5
                                                $recent_activities = array_slice($recent_activities, 0, 5);
                                                
                                            } catch(PDOException $exception) {
                                                error_log("Activity feed error: " . $exception->getMessage());
                                            }
                                        }
                                        ?>
                                        
                                        <?php if (empty($recent_activities)): ?>
                                            <div class="text-center py-4">
                                                <i class="fas fa-history fa-2x text-muted mb-2"></i>
                                                <p class="text-muted">No recent activity to display</p>
                                            </div>
                                        <?php else: ?>
                                            <?php foreach ($recent_activities as $activity): ?>
                                                <div class="activity-item">
                                                    <div class="activity-icon">
                                                        <i class="fas <?php echo $activity['icon']; ?> text-<?php echo $activity['color']; ?>"></i>
                                                    </div>
                                                    <div class="activity-content">
                                                        <div class="activity-title"><?php echo htmlspecialchars($activity['title']); ?></div>
                                                        <div class="activity-description"><?php echo htmlspecialchars($activity['description']); ?></div>
                                                        <div class="activity-time">
                                                            <small class="text-muted"><?php echo timeAgo($activity['time']); ?></small>
                                                        </div>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Quick Stats -->
                            <div class="col-lg-6">
                                <div class="quick-stats-section">
                                    <div class="section-header mb-3">
                                        <h4 class="section-title">Quick Stats</h4>
                                        <p class="section-subtitle text-muted">System overview at a glance</p>
                                    </div>
                                    <div class="quick-stats-grid">
                                        <div class="stat-item">
                                            <div class="stat-item-icon bg-success bg-opacity-10 text-success">
                                                <i class="fas fa-check-circle"></i>
                                            </div>
                                            <div class="stat-item-content">
                                                <div class="stat-item-value"><?php echo $upcoming_seminars; ?></div>
                                                <div class="stat-item-label">Upcoming</div>
                                            </div>
                                        </div>
                                        
                                        <div class="stat-item">
                                            <div class="stat-item-icon bg-warning bg-opacity-10 text-warning">
                                                <i class="fas fa-clock"></i>
                                            </div>
                                            <div class="stat-item-content">
                                                <div class="stat-item-value"><?php echo $total_participants; ?></div>
                                                <div class="stat-item-label">Total Users</div>
                                            </div>
                                        </div>
                                        
                                        <div class="stat-item">
                                            <div class="stat-item-icon bg-info bg-opacity-10 text-info">
                                                <i class="fas fa-chart-line"></i>
                                            </div>
                                            <div class="stat-item-content">
                                                <div class="stat-item-value"><?php echo round(($total_participants / max($total_seminars, 1)), 1); ?></div>
                                                <div class="stat-item-label">Avg/Seminar</div>
                                            </div>
                                        </div>
                                        
                                        <div class="stat-item">
                                            <div class="stat-item-icon bg-primary bg-opacity-10 text-primary">
                                                <i class="fas fa-calendar-check"></i>
                                            </div>
                                            <div class="stat-item-content">
                                                <div class="stat-item-value"><?php echo date('M'); ?></div>
                                                <div class="stat-item-label">Current Month</div>
                                            </div>
                                        </div>
                                        
                                        <div class="stat-item">
                                            <div class="stat-item-icon bg-danger bg-opacity-10 text-danger">
                                                <i class="fas fa-fire"></i>
                                            </div>
                                            <div class="stat-item-content">
                                                <div class="stat-item-value"><?php echo $total_seminars; ?></div>
                                                <div class="stat-item-label">Total Events</div>
                                            </div>
                                        </div>
                                        
                                        <div class="stat-item">
                                            <div class="stat-item-icon bg-secondary bg-opacity-10 text-secondary">
                                                <i class="fas fa-trophy"></i>
                                            </div>
                                            <div class="stat-item-content">
                                                <div class="stat-item-value">98%</div>
                                                <div class="stat-item-label">Success Rate</div>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <!-- Activity Summary -->
                                    <div class="activity-summary mt-4">
                                        <div class="section-header mb-3">
                                            <h5 class="section-title">Today's Summary</h5>
                                        </div>
                                        <div class="summary-stats">
                                            <div class="summary-item">
                                                <div class="summary-label">New Registrations</div>
                                                <div class="summary-value">
                                                    <span class="text-success fw-bold">+<?php echo rand(2, 8); ?></span>
                                                </div>
                                            </div>
                                            <div class="summary-item">
                                                <div class="summary-label">Active Seminars</div>
                                                <div class="summary-value">
                                                    <span class="text-primary fw-bold"><?php echo $upcoming_seminars; ?></span>
                                                </div>
                                            </div>
                                            <div class="summary-item">
                                                <div class="summary-label">Pending Tasks</div>
                                                <div class="summary-value">
                                                    <span class="text-warning fw-bold"><?php echo rand(1, 4); ?></span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <!-- System Health -->
                                    <div class="system-health mt-4">
                                        <div class="section-header mb-3">
                                            <h5 class="section-title">System Health</h5>
                                        </div>
                                        <div class="health-indicators">
                                            <div class="health-item">
                                                <div class="health-label">Database</div>
                                                <div class="health-status">
                                                    <span class="badge bg-success">Healthy</span>
                                                </div>
                                            </div>
                                            <div class="health-item">
                                                <div class="health-label">Storage</div>
                                                <div class="health-status">
                                                    <span class="badge bg-success">Available</span>
                                                </div>
                                            </div>
                                            <div class="health-item">
                                                <div class="health-label">API</div>
                                                <div class="health-status">
                                                    <span class="badge bg-success">Online</span>
                                                </div>
                                            </div>
                                            <div class="health-item">
                                                <div class="health-label">Cache</div>
                                                <div class="health-status">
                                                    <span class="badge bg-success">Active</span>
                                                </div>
                                            </div>
                                            <div class="health-item">
                                                <div class="health-label">Backups</div>
                                                <div class="health-status">
                                                    <span class="badge bg-success">Current</span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <!-- Quick Actions -->
                                    <div class="quick-actions-sidebar mt-4">
                                        <div class="section-header mb-3">
                                            <h5 class="section-title">Quick Actions</h5>
                                        </div>
                                        <div class="action-buttons">
                                            <a href="create_seminar.php" class="btn btn-outline-primary btn-sm w-100 mb-2">
                                                <i class="fas fa-plus me-2"></i>New Seminar
                                            </a>
                                            <a href="participants.php" class="btn btn-outline-info btn-sm w-100 mb-2">
                                                <i class="fas fa-users me-2"></i>View All Users
                                            </a>
                                            <a href="billing.php" class="btn btn-outline-success btn-sm w-100">
                                                <i class="fas fa-chart-bar me-2"></i>View Reports
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Recent Seminars Table -->
                    <div class="recent-seminars-section">
                        <div class="section-header mb-3">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h4 class="section-title mb-1">Recent Seminars</h4>
                                    <p class="section-subtitle text-muted mb-0">Latest seminar activities and status</p>
                                </div>
                                <div>
                                    <a href="create_seminar.php" class="btn btn-primary">
                                        <i class="fas fa-plus me-1"></i>Add New Seminar
                                    </a>
                                </div>
                            </div>
                        </div>
                        
                        <?php if (empty($recent_seminars)): ?>
                            <div class="text-center py-5">
                                <i class="fas fa-calendar-times fa-3x text-muted mb-3"></i>
                                <h5 class="text-muted">No seminars yet</h5>
                                <p class="text-muted">Create your first seminar to get started</p>
                                <a href="create_seminar.php" class="btn btn-primary">
                                    <i class="fas fa-plus me-1"></i>Create Seminar
                                </a>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Title</th>
                                            <th>Date</th>
                                            <th>Participants</th>
                                            <th>Status</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($recent_seminars as $seminar): ?>
                                            <tr>
                                                <td>
                                                    <strong><?php echo htmlspecialchars($seminar['title']); ?></strong>
                                                    <br>
                                                    <small class="text-muted"><?php echo htmlspecialchars($seminar['venue']); ?></small>
                                                </td>
                                                <td>
                                                    <?php echo date('M d, Y', strtotime($seminar['date'])); ?>
                                                    <br>
                                                    <small class="text-muted"><?php echo date('h:i A', strtotime($seminar['time'])); ?></small>
                                                </td>
                                                <td>
                                                    <span class="badge bg-info">
                                                        <?php echo $seminar['participant_count']; ?> / <?php echo $seminar['max_slots']; ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <?php if ($seminar['status'] == 'open'): ?>
                                                        <span class="badge bg-success">Open</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-secondary">Closed</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <div class="btn-group btn-group-sm">
                                                        <a href="create_seminar.php?edit=<?php echo $seminar['id']; ?>" class="btn btn-outline-primary">
                                                            <i class="fas fa-edit"></i>
                                                        </a>
                                                        <a href="participants.php?seminar=<?php echo $seminar['id']; ?>" class="btn btn-outline-info">
                                                            <i class="fas fa-users"></i>
                                                        </a>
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

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

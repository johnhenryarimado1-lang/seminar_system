<?php
session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../fpdf.php';

// Check if admin is logged in
if (!isset($_SESSION['admin_id'])) {
    header('Location: ../auth/login.php');
    exit();
}

$database = new Database();
$db = $database->getConnection();

$bill_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$format = isset($_GET['format']) ? $_GET['format'] : 'pdf';

if ($bill_id === 0) {
    die('Invalid bill ID');
}

// Get bill details with all related information
$stmt = $db->prepare("
    SELECT b.*, p.name as participant_name, p.email as participant_email, 
           s.title as seminar_title, s.description as seminar_description, 
           s.date as seminar_date, s.time as seminar_time, s.venue, 
           s.organization, s.speaker, bs.currency, bs.price_per_participant,
           a.name as admin_name, a.email as admin_email
    FROM bills b
    JOIN participants p ON b.participant_id = p.id
    JOIN seminars s ON b.seminar_id = s.id
    JOIN billing_settings bs ON s.id = bs.seminar_id
    LEFT JOIN admins a ON a.id = 1
    WHERE b.id = :bill_id
");
$stmt->bindParam(':bill_id', $bill_id);
$stmt->execute();
$bill = $stmt->fetch();

if (!$bill) {
    die('Bill not found');
}

// Generate bill number if not exists
if (empty($bill['bill_number'])) {
    $bill_number = 'BILL-' . date('Y') . '-' . str_pad($bill_id, 6, '0', STR_PAD_LEFT);
    $stmt = $db->prepare("UPDATE bills SET bill_number = :bill_number WHERE id = :id");
    $stmt->bindParam(':bill_number', $bill_number);
    $stmt->bindParam(':id', $bill_id);
    $stmt->execute();
    $bill['bill_number'] = $bill_number;
}

if ($format === 'pdf') {
    // Generate PDF Bill
    generatePDFBill($bill);
} elseif ($format === 'csv') {
    // Generate CSV Export
    generateCSVBill($bill);
} else {
    die('Invalid format specified');
}

function generatePDFBill($bill) {
    // Create PDF instance
    $pdf = new FPDF();
    $pdf->AddPage();
    
    // Set colors
    $primary_color = array(102, 126, 234);
    $text_color = array(51, 51, 51);
    $light_gray = array(245, 245, 245);
    
    // Header
    $pdf->SetFillColor($primary_color[0], $primary_color[1], $primary_color[2]);
    $pdf->SetTextColor(255, 255, 255);
    $pdf->SetFont('Arial', 'B', 20);
    $pdf->Cell(0, 15, 'INVOICE', 0, 1, 'C', true);
    $pdf->Ln(5);
    
    // Bill Number and Date
    $pdf->SetTextColor($text_color[0], $text_color[1], $text_color[2]);
    $pdf->SetFont('Arial', '', 12);
    $pdf->Cell(60, 8, 'Bill Number:', 0, 0);
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 8, $bill['bill_number'], 0, 1);
    
    $pdf->SetFont('Arial', '', 12);
    $pdf->Cell(60, 8, 'Issue Date:', 0, 0);
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 8, date('F d, Y', strtotime($bill['created_at'])), 0, 1);
    
    $pdf->SetFont('Arial', '', 12);
    $pdf->Cell(60, 8, 'Due Date:', 0, 0);
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 8, date('F d, Y', strtotime($bill['due_date'])), 0, 1);
    
    $pdf->Ln(10);
    
    // Bill To Section
    $pdf->SetFillColor($light_gray[0], $light_gray[1], $light_gray[2]);
    $pdf->SetFont('Arial', 'B', 14);
    $pdf->Cell(0, 10, 'Bill To:', 0, 1, 'L', true);
    $pdf->SetFont('Arial', '', 12);
    $pdf->Cell(0, 8, $bill['participant_name'], 0, 1);
    $pdf->Cell(0, 8, $bill['participant_email'], 0, 1);
    $pdf->Ln(5);
    
    // Seminar Details
    $pdf->SetFillColor($light_gray[0], $light_gray[1], $light_gray[2]);
    $pdf->SetFont('Arial', 'B', 14);
    $pdf->Cell(0, 10, 'Seminar Details:', 0, 1, 'L', true);
    $pdf->SetFont('Arial', '', 12);
    $pdf->Cell(0, 8, $bill['seminar_title'], 0, 1);
    
    if (!empty($bill['seminar_description'])) {
        $pdf->MultiCell(0, 8, $bill['seminar_description'], 0, 1);
    }
    
    $pdf->Cell(0, 8, 'Date: ' . date('F d, Y', strtotime($bill['seminar_date'])), 0, 1);
    $pdf->Cell(0, 8, 'Time: ' . date('h:i A', strtotime($bill['seminar_time'])), 0, 1);
    $pdf->Cell(0, 8, 'Venue: ' . $bill['venue'], 0, 1);
    $pdf->Cell(0, 8, 'Organization: ' . $bill['organization'], 0, 1);
    $pdf->Cell(0, 8, 'Speaker: ' . $bill['speaker'], 0, 1);
    $pdf->Ln(10);
    
    // Items Table
    $pdf->SetFillColor($primary_color[0], $primary_color[1], $primary_color[2]);
    $pdf->SetTextColor(255, 255, 255);
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(100, 10, 'Description', 1, 0, 'C', true);
    $pdf->Cell(30, 10, 'Quantity', 1, 0, 'C', true);
    $pdf->Cell(30, 10, 'Unit Price', 1, 0, 'C', true);
    $pdf->Cell(30, 10, 'Total', 1, 1, 'C', true);
    
    // Reset text color for table content
    $pdf->SetTextColor($text_color[0], $text_color[1], $text_color[2]);
    $pdf->SetFont('Arial', '', 12);
    
    // Seminar registration fee item
    $pdf->Cell(100, 10, 'Seminar Registration Fee', 1, 0, 'L');
    $pdf->Cell(30, 10, '1', 1, 0, 'C');
    $pdf->Cell(30, 10, $bill['currency'] . ' ' . number_format($bill['price_per_participant'], 2), 1, 0, 'C');
    $pdf->Cell(30, 10, $bill['currency'] . ' ' . number_format($bill['price_per_participant'], 2), 1, 1, 'C');
    
    // Total
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(160, 10, 'Total Amount:', 1, 0, 'R');
    $pdf->Cell(30, 10, $bill['currency'] . ' ' . number_format($bill['amount'], 2), 1, 1, 'C');
    
    // Payment Status
    $pdf->Ln(10);
    $pdf->SetFillColor($light_gray[0], $light_gray[1], $light_gray[2]);
    $pdf->SetFont('Arial', 'B', 14);
    $pdf->Cell(0, 10, 'Payment Status:', 0, 1, 'L', true);
    $pdf->SetFont('Arial', '', 12);
    
    $status_text = ucfirst($bill['status']);
    if ($bill['status'] === 'paid') {
        $pdf->SetTextColor(0, 128, 0);
        $status_text .= ' on ' . date('F d, Y', strtotime($bill['paid_date']));
    } elseif ($bill['status'] === 'overdue') {
        $pdf->SetTextColor(255, 0, 0);
    } else {
        $pdf->SetTextColor(255, 165, 0);
    }
    
    $pdf->Cell(0, 8, $status_text, 0, 1);
    
    if (!empty($bill['payment_method'])) {
        $pdf->SetTextColor($text_color[0], $text_color[1], $text_color[2]);
        $pdf->Cell(0, 8, 'Payment Method: ' . ucfirst(str_replace('_', ' ', $bill['payment_method'])), 0, 1);
    }
    
    if ($bill['paid_amount'] > 0) {
        $pdf->Cell(0, 8, 'Amount Paid: ' . $bill['currency'] . ' ' . number_format($bill['paid_amount'], 2), 0, 1);
    }
    
    // Notes
    if (!empty($bill['notes'])) {
        $pdf->Ln(5);
        $pdf->SetFont('Arial', 'B', 12);
        $pdf->Cell(0, 8, 'Notes:', 0, 1);
        $pdf->SetFont('Arial', '', 12);
        $pdf->MultiCell(0, 8, $bill['notes'], 0, 1);
    }
    
    // Footer
    $pdf->Ln(20);
    $pdf->SetTextColor($text_color[0], $text_color[1], $text_color[2]);
    $pdf->SetFont('Arial', 'I', 10);
    $pdf->Cell(0, 8, 'Generated by Seminar Management System', 0, 1, 'C');
    
    // Output PDF
    $filename = 'bill_' . $bill['bill_number'] . '.pdf';
    $pdf->Output('D', $filename);
}

function generateCSVBill($bill) {
    $filename = 'bill_' . $bill['bill_number'] . '.csv';
    
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    
    $output = fopen('php://output', 'w');
    
    // CSV Headers
    fputcsv($output, ['Bill Information']);
    fputcsv($output, ['Bill Number', $bill['bill_number']]);
    fputcsv($output, ['Issue Date', date('F d, Y', strtotime($bill['created_at']))]);
    fputcsv($output, ['Due Date', date('F d, Y', strtotime($bill['due_date']))]);
    fputcsv($output, ['Status', ucfirst($bill['status'])]);
    fputcsv($output, []);
    
    // Participant Information
    fputcsv($output, ['Participant Information']);
    fputcsv($output, ['Name', $bill['participant_name']]);
    fputcsv($output, ['Email', $bill['participant_email']]);
    fputcsv($output, []);
    
    // Seminar Information
    fputcsv($output, ['Seminar Information']);
    fputcsv($output, ['Title', $bill['seminar_title']]);
    fputcsv($output, ['Description', $bill['seminar_description']]);
    fputcsv($output, ['Date', date('F d, Y', strtotime($bill['seminar_date']))]);
    fputcsv($output, ['Time', date('h:i A', strtotime($bill['seminar_time']))]);
    fputcsv($output, ['Venue', $bill['venue']]);
    fputcsv($output, ['Organization', $bill['organization']]);
    fputcsv($output, ['Speaker', $bill['speaker']]);
    fputcsv($output, []);
    
    // Billing Information
    fputcsv($output, ['Billing Information']);
    fputcsv($output, ['Description', 'Quantity', 'Unit Price', 'Total']);
    fputcsv($output, ['Seminar Registration Fee', '1', $bill['currency'] . ' ' . number_format($bill['price_per_participant'], 2), $bill['currency'] . ' ' . number_format($bill['amount'], 2)]);
    fputcsv($output, []);
    fputcsv($output, ['Total Amount', $bill['currency'] . ' ' . number_format($bill['amount'], 2)]);
    
    if ($bill['paid_amount'] > 0) {
        fputcsv($output, ['Amount Paid', $bill['currency'] . ' ' . number_format($bill['paid_amount'], 2)]);
        fputcsv($output, ['Balance Due', $bill['currency'] . ' ' . number_format($bill['amount'] - $bill['paid_amount'], 2)]);
    }
    
    if (!empty($bill['payment_method'])) {
        fputcsv($output, ['Payment Method', ucfirst(str_replace('_', ' ', $bill['payment_method']))]);
    }
    
    if (!empty($bill['notes'])) {
        fputcsv($output, []);
        fputcsv($output, ['Notes', $bill['notes']]);
    }
    
    fclose($output);
}
?>

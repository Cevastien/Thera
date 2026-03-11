<?php
session_start();
// Prevent browser from caching this page
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: Sat, 01 Jan 2000 00:00:00 GMT");
require_once '../authentication/config.php'; // Using the path from your paste

// API Endpoint for Appointment Check
if (isset($_GET['api']) && $_GET['api'] === 'appointment-check') {
    // Verify that user is logged in and is a therapist
    if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'therapist') {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit();
    }

    // Get therapist ID
    $user_id = $_SESSION['user_id'];
    $therapist_id = null;

    $stmt = $conn->prepare("SELECT id FROM therapists WHERE user_id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $therapist = $result->fetch_assoc();
        $therapist_id = $therapist['id'];
    } else {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Therapist record not found']);
        exit();
    }

    // Get the last known appointment ID from the request
    $last_id = isset($_GET['last_id']) ? intval($_GET['last_id']) : 0;

    // Get appointment counts for statistics
    $stmt = $conn->prepare("SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status = 'Scheduled' THEN 1 ELSE 0 END) as scheduled,
        SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) as completed,
        SUM(CASE WHEN status = 'Cancelled' THEN 1 ELSE 0 END) as cancelled,
        SUM(CASE WHEN status = 'Rescheduled' THEN 1 ELSE 0 END) as rescheduled
        FROM appointments WHERE therapist_id = ?");
    $stmt->bind_param("i", $therapist_id);
    $stmt->execute();
    $counts = $stmt->get_result()->fetch_assoc();

    // Check for new appointments
    $stmt = $conn->prepare("SELECT MAX(id) as max_id FROM appointments WHERE therapist_id = ?");
    $stmt->bind_param("i", $therapist_id);
    $stmt->execute();
    $max_id_result = $stmt->get_result()->fetch_assoc();
    $max_id = $max_id_result['max_id'];

    // Count new appointments
    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM appointments 
                           WHERE therapist_id = ? AND id > ? AND created_at > NOW() - INTERVAL 5 MINUTE");
    $stmt->bind_param("ii", $therapist_id, $last_id);
    $stmt->execute();
    $new_count_result = $stmt->get_result()->fetch_assoc();
    $new_appointment_count = $new_count_result['count'];

    // Get today's new appointments
    $today = date('Y-m-d');
    $stmt = $conn->prepare("SELECT a.*, 
        p.first_name AS patient_first_name, 
        p.last_name AS patient_last_name,
        p.email AS patient_email,
        p.treatment_needed
        FROM appointments a 
        INNER JOIN patients p ON a.patient_id = p.id 
        WHERE a.therapist_id = ? AND a.date = ? AND a.id > ?
        ORDER BY a.time ASC");
    $stmt->bind_param("isi", $therapist_id, $today, $last_id);
    $stmt->execute();
    $today_appointments = $stmt->get_result();
    $today_appointments_array = [];
    
    while ($appointment = $today_appointments->fetch_assoc()) {
        $today_appointments_array[] = $appointment;
    }

    // Get all new appointments
    $stmt = $conn->prepare("SELECT a.*, 
        p.first_name AS patient_first_name, 
        p.last_name AS patient_last_name,
        p.email AS patient_email,
        p.treatment_needed,
        p.medical_history
        FROM appointments a 
        INNER JOIN patients p ON a.patient_id = p.id 
        WHERE a.therapist_id = ? AND a.id > ?
        ORDER BY a.date ASC, a.time ASC");
    $stmt->bind_param("ii", $therapist_id, $last_id);
    $stmt->execute();
    $all_appointments = $stmt->get_result();
    $all_appointments_array = [];
    
    while ($appointment = $all_appointments->fetch_assoc()) {
        $all_appointments_array[] = $appointment;
    }

    // Prepare response
    $response = [
        'success' => true,
        'has_updates' => ($max_id > $last_id || $new_appointment_count > 0),
        'counts' => $counts,
        'last_id' => $max_id,
        'new_appointment_count' => $new_appointment_count,
        'today_appointments' => $today_appointments_array,
        'all_appointments' => $all_appointments_array
    ];

    // Send response
    header('Content-Type: application/json');
    echo json_encode($response);
    exit();
}

// API Endpoint for Appointment Updates
if (isset($_GET['api']) && $_GET['api'] === 'appointment-update') {
    // Verify that user is logged in and is a therapist
    if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'therapist') {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit();
    }

    // Get therapist ID
    $user_id = $_SESSION['user_id'];
    $therapist_id = null;

    $stmt = $conn->prepare("SELECT id FROM therapists WHERE user_id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $therapist = $result->fetch_assoc();
        $therapist_id = $therapist['id'];
    } else {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Therapist record not found']);
        exit();
    }

    // Handle AJAX requests
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $response = ['success' => false];
        
        // Decode JSON data
        $data = json_decode(file_get_contents('php://input'), true);
        
        if (!isset($data['action']) || !isset($data['appointment_id'])) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Missing required parameters']);
            exit();
        }
        
        $appointment_id = $data['appointment_id'];
        $action = $data['action'];
        
        // Verify the appointment belongs to this therapist
        $stmt = $conn->prepare("SELECT id FROM appointments WHERE id = ? AND therapist_id = ?");
        $stmt->bind_param("ii", $appointment_id, $therapist_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'You do not have permission to modify this appointment']);
            exit();
        }
        
        // Perform requested action
        switch ($action) {
            case 'accept':
                $stmt = $conn->prepare("UPDATE appointments SET status = 'Scheduled' WHERE id = ?");
                $stmt->bind_param("i", $appointment_id);
                break;
                
            case 'reschedule':
                if (!isset($data['date']) || !isset($data['time'])) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'Missing date or time for reschedule']);
                    exit();
                }
                
                $date = $data['date'];
                $time = $data['time'];
                
                $stmt = $conn->prepare("UPDATE appointments SET date = ?, time = ?, status = 'Rescheduled' WHERE id = ?");
                $stmt->bind_param("ssi", $date, $time, $appointment_id);
                break;
                
            case 'update_notes':
                if (!isset($data['notes'])) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'Missing notes parameter']);
                    exit();
                }
                
                $notes = $data['notes'];
                
                $stmt = $conn->prepare("UPDATE appointments SET notes = ? WHERE id = ?");
                $stmt->bind_param("si", $notes, $appointment_id);
                break;
                
            case 'cancel':
                $stmt = $conn->prepare("UPDATE appointments SET status = 'Cancelled' WHERE id = ?");
                $stmt->bind_param("i", $appointment_id);
                break;
                
            case 'complete':
                $stmt = $conn->prepare("UPDATE appointments SET status = 'Completed' WHERE id = ?");
                $stmt->bind_param("i", $appointment_id);
                break;
                
            default:
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Invalid action requested']);
                exit();
        }
        
        if ($stmt->execute()) {
            // Get updated appointment data to return
            $stmt = $conn->prepare("SELECT a.*, 
                p.first_name AS patient_first_name, 
                p.last_name AS patient_last_name,
                p.email AS patient_email,
                p.treatment_needed
                FROM appointments a 
                INNER JOIN patients p ON a.patient_id = p.id 
                WHERE a.id = ?");
            $stmt->bind_param("i", $appointment_id);
            $stmt->execute();
            $appointment = $stmt->get_result()->fetch_assoc();
            
            echo json_encode([
                'success' => true, 
                'message' => 'Appointment updated successfully',
                'appointment' => $appointment
            ]);
        } else {
            http_response_code(500);
            echo json_encode([
                'success' => false, 
                'message' => 'Database error: ' . $stmt->error
            ]);
        }
    } else {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    }
    exit();
}

// Regular dashboard page handling
// Check if user is logged in and is therapist
if(!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'therapist') {
    header("Location: /TheraCare/authentication/login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$therapist_id = null;

// Get the therapist ID from the therapists table
$stmt = $conn->prepare("SELECT id, first_name, last_name, specialization, consultation_fee FROM therapists WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

if($result->num_rows > 0) {
    $therapist = $result->fetch_assoc();
    $therapist_id = $therapist['id'];
    $fullName = $therapist['first_name'] . ' ' . $therapist['last_name'];
    $specialization = $therapist['specialization'];
    $consultation_fee = $therapist['consultation_fee'];
} else {
    // Handle error if therapist record not found
    $fullName = 'Therapist User';
    $specialization = 'Not specified';
    $consultation_fee = 'Not set';
    
    // Check if any name data is available in session
    if (isset($_SESSION['first_name']) && isset($_SESSION['last_name'])) {
        $fullName = $_SESSION['first_name'] . ' ' . $_SESSION['last_name'];
    } elseif (isset($_SESSION['user_name'])) {
        $fullName = $_SESSION['user_name'];
    }
}

// Get unread notifications count
$notification_count = 0;
$notifications = [];

// Check if the notifications table exists
$table_exists = false;
$check_table = $conn->query("SHOW TABLES LIKE 'notifications'");
if ($check_table->num_rows > 0) {
    $table_exists = true;
}

if ($table_exists && $user_id) {
    // Get unread notification count
    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM notifications 
                           WHERE user_id = ? AND is_read = 0");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $notification_count = $result->fetch_assoc()['count'];
    }
    
    // Get recent notifications
    $stmt = $conn->prepare("SELECT id, message, type, created_at, is_read, related_id 
                          FROM notifications 
                          WHERE user_id = ? 
                          ORDER BY created_at DESC LIMIT 5");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $notifications_result = $stmt->get_result();
    
    while ($notification = $notifications_result->fetch_assoc()) {
        $notifications[] = $notification;
    }
}

// Get appointment counts for statistics
$stmt = $conn->prepare("SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) as pending,
    SUM(CASE WHEN status = 'Scheduled' THEN 1 ELSE 0 END) as scheduled,
    SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) as completed,
    SUM(CASE WHEN status = 'Cancelled' THEN 1 ELSE 0 END) as cancelled,
    SUM(CASE WHEN status = 'Rescheduled' THEN 1 ELSE 0 END) as rescheduled
    FROM appointments WHERE therapist_id = ?");
$stmt->bind_param("i", $therapist_id);
$stmt->execute();
$counts = $stmt->get_result()->fetch_assoc();

// Get today's appointments
$today = date('Y-m-d');
$stmt = $conn->prepare("SELECT a.*, 
    p.first_name AS patient_first_name, 
    p.last_name AS patient_last_name,
    p.email AS patient_email,
    p.treatment_needed AS treatment_needed
    FROM appointments a 
    INNER JOIN patients p ON a.patient_id = p.id 
    WHERE a.therapist_id = ? AND a.date = ? 
    ORDER BY a.time ASC");
$stmt->bind_param("is", $therapist_id, $today);
$stmt->execute();
$today_appointments = $stmt->get_result();

// Get upcoming appointments (excluding today)
$stmt = $conn->prepare("SELECT a.*, 
    p.first_name AS patient_first_name, 
    p.last_name AS patient_last_name,
    p.email AS patient_email,
    p.treatment_needed AS treatment_needed
    FROM appointments a 
    INNER JOIN patients p ON a.patient_id = p.id 
    WHERE a.therapist_id = ? AND a.date > ? AND a.status IN ('Pending', 'Scheduled', 'Rescheduled')
    ORDER BY a.date ASC, a.time ASC
    LIMIT 10");
$stmt->bind_param("is", $therapist_id, $today);
$stmt->execute();
$upcoming_appointments = $stmt->get_result();

// Get all appointments for the main list
$stmt = $conn->prepare("SELECT a.*, 
    p.first_name AS patient_first_name, 
    p.last_name AS patient_last_name,
    p.email AS patient_email,
    p.treatment_needed AS treatment_needed,
    p.medical_history AS medical_history
    FROM appointments a 
    INNER JOIN patients p ON a.patient_id = p.id 
    WHERE a.therapist_id = ? 
    ORDER BY 
        CASE 
            WHEN a.status = 'Pending' THEN 1
            WHEN a.status = 'Scheduled' THEN 2
            WHEN a.status = 'Rescheduled' THEN 3
            WHEN a.status = 'Completed' THEN 4
            WHEN a.status = 'Cancelled' THEN 5
        END,
        a.date ASC, 
        a.time ASC");
$stmt->bind_param("i", $therapist_id);
$stmt->execute();
$all_appointments = $stmt->get_result();

// Find the highest appointment ID (for new appointment detection)
$max_appointment_id = 0;
$check_max_id = $conn->prepare("SELECT MAX(id) as max_id FROM appointments WHERE therapist_id = ?");
$check_max_id->bind_param("i", $therapist_id);
$check_max_id->execute();
$max_id_result = $check_max_id->get_result();
if ($max_id_result->num_rows > 0) {
    $max_appointment_id = $max_id_result->fetch_assoc()['max_id'];
}

// Get recent activity
$stmt = $conn->prepare("SELECT a.*, 
    p.first_name AS patient_first_name, 
    p.last_name AS patient_last_name,
    DATE_FORMAT(a.created_at, '%b %d, %Y at %h:%i %p') AS formatted_date
    FROM appointments a 
    INNER JOIN patients p ON a.patient_id = p.id 
    WHERE a.therapist_id = ? 
    ORDER BY a.created_at DESC
    LIMIT 5");
$stmt->bind_param("i", $therapist_id);
$stmt->execute();
$recent_activity = $stmt->get_result();

// Calculate appointment metrics percentages
$completion_rate = ($counts['total'] > 0) ? round(($counts['completed'] / $counts['total']) * 100) : 0;
$cancellation_rate = ($counts['total'] > 0) ? round(($counts['cancelled'] / $counts['total']) * 100) : 0;

// Function to get status badge HTML
function getStatusBadge($status) {
    $color = '';
    switch($status) {
        case 'Pending':
            $color = 'bg-yellow-500/20 text-yellow-500';
            break;
        case 'Scheduled':
            $color = 'bg-green-500/20 text-green-500';
            break;
        case 'Completed':
            $color = 'bg-blue-500/20 text-blue-500';
            break;
        case 'Cancelled':
            $color = 'bg-red-500/20 text-red-500';
            break;
        case 'Rescheduled':
            $color = 'bg-purple-500/20 text-purple-500';
            break;
    }
    return '<span class="px-2 py-1 rounded text-xs font-medium ' . $color . '">' . $status . '</span>';
}

// Process appointment actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action']) && isset($_POST['appointment_id'])) {
        $appointment_id = $_POST['appointment_id'];
        
        if ($_POST['action'] === 'accept') {
            $stmt = $conn->prepare("UPDATE appointments SET status = 'Scheduled' WHERE id = ? AND therapist_id = ?");
            $stmt->bind_param("ii", $appointment_id, $therapist_id);
            $stmt->execute();
        } 
        else if ($_POST['action'] === 'reschedule' && isset($_POST['date']) && isset($_POST['time'])) {
            $date = $_POST['date'];
            $time = $_POST['time'];
            $stmt = $conn->prepare("UPDATE appointments SET date = ?, time = ?, status = 'Rescheduled' WHERE id = ? AND therapist_id = ?");
            $stmt->bind_param("ssii", $date, $time, $appointment_id, $therapist_id);
            $stmt->execute();
        } 
        else if ($_POST['action'] === 'update_notes' && isset($_POST['notes'])) {
            $notes = $_POST['notes'];
            $stmt = $conn->prepare("UPDATE appointments SET notes = ? WHERE id = ? AND therapist_id = ?");
            $stmt->bind_param("sii", $notes, $appointment_id, $therapist_id);
            $stmt->execute();
        } 
        else if ($_POST['action'] === 'cancel') {
            $stmt = $conn->prepare("UPDATE appointments SET status = 'Cancelled' WHERE id = ? AND therapist_id = ?");
            $stmt->bind_param("ii", $appointment_id, $therapist_id);
            $stmt->execute();
        }
        else if ($_POST['action'] === 'complete') {
            $stmt = $conn->prepare("UPDATE appointments SET status = 'Completed' WHERE id = ? AND therapist_id = ?");
            $stmt->bind_param("ii", $appointment_id, $therapist_id);
            $stmt->execute();
        }
        else if ($_POST['action'] === 'mark_read' && $table_exists) {
            // Mark notification as read
            $notification_id = $_POST['notification_id'];
            $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?");
            $stmt->bind_param("ii", $notification_id, $user_id);
            $stmt->execute();
        }
        else if ($_POST['action'] === 'mark_all_read' && $table_exists) {
            // Mark all notifications as read
            $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
        }
        
        // Redirect to refresh the page
        header("Location: " . $_SERVER['PHP_SELF']);
        exit();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Therapist Dashboard - TheraCare</title>
    <!-- Back-button bypass guard -->
    <script>
      window.addEventListener('pageshow', function(e) {
        if (e.persisted) { window.location.reload(); }
      });
    </script>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script>
    tailwind.config = {
        theme: {
            extend: {
                fontFamily: {
                    'inter': ['Inter', 'sans-serif']
                },
                colors: {
                    blue: {
                        100: '#b5e4ff',
                        500: '#0082cd',
                        600: '#0082cd',
                        700: '#0082cd'
                    },
                    indigo: {
                        100: '#b5e4ff',
                        500: '#0082cd',
                        600: '#0082cd'
                    }
                }
            }
        }
    }
    </script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #111827;
            color: #fff;
        }
        
        .card {
            background-color: #1f2937;
            border-radius: 0.75rem;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }
        
        .progress-bar {
            height: 6px;
            border-radius: 3px;
            overflow: hidden;
        }
        
        .appointment-card {
            transition: transform 0.3s ease;
        }
        
        .appointment-card:hover {
            transform: translateY(-5px);
        }
        
        .modal {
            transition: opacity 0.25s ease;
        }
        
        .badge-blue { background-color: rgba(59, 130, 246, 0.2); }
        .badge-green { background-color: rgba(16, 185, 129, 0.2); }
        .badge-red { background-color: rgba(239, 68, 68, 0.2); }
        .badge-yellow { background-color: rgba(245, 158, 11, 0.2); }
        .badge-purple { background-color: rgba(139, 92, 246, 0.2); }
        
        .text-blue { color: #3b82f6; }
        .text-green { color: #10b981; }
        .text-red { color: #ef4444; }
        .text-yellow { color: #f59e0b; }
        .text-purple { color: #8b5cf6; }
        
        .bg-blue-bar { background-color: #3b82f6; }
        .bg-green-bar { background-color: #10b981; }
        .bg-red-bar { background-color: #ef4444; }
        .bg-yellow-bar { background-color: #f59e0b; }
        .bg-purple-bar { background-color: #8b5cf6; }
        
        .notifications-dropdown {
            max-height: 350px;
            overflow-y: auto;
        }
        
        .notification-item {
            position: relative;
            transition: all 0.2s ease;
        }
        
        .notification-item:hover {
            background-color: #374151;
        }
        
        .notification-unread {
            background-color: rgba(59, 130, 246, 0.1);
        }
        
        /* Animation for new appointments */
        @keyframes highlight {
            0% { background-color: rgba(59, 130, 246, 0.3); }
            100% { background-color: transparent; }
        }
        
        .highlight-new {
            animation: highlight 2s ease-out;
        }
    </style>
    <!-- Auto refresh every 60 seconds -->
    <meta http-equiv="refresh" content="60">
</head>
<body class="font-inter">
    <!-- Header -->
    <header class="bg-[#111827] border-b border-gray-700 text-white p-4 shadow-md">
        <div class="container mx-auto flex justify-between items-center">
            <div>
                <h1 class="text-2xl font-bold">TheraCare</h1>
                <p class="text-sm font-medium text-gray-400"><?php echo htmlspecialchars($specialization); ?> Specialist</p>
            </div>
            <div class="flex items-center">
                <!-- Notification Bell -->
                <div class="relative mr-4">
                    <button id="notificationBell" onclick="toggleNotifications()" class="text-white hover:text-blue-300 focus:outline-none">
                        <i class="fas fa-bell text-xl"></i>
                        <?php if ($notification_count > 0): ?>
                            <span id="notificationBadge" class="absolute -top-2 -right-2 bg-red-500 text-white text-xs rounded-full h-5 w-5 flex items-center justify-center">
                                <?php echo $notification_count; ?>
                            </span>
                        <?php endif; ?>
                    </button>
                    
                    <!-- Notifications Dropdown -->
                    <div id="notificationsDropdown" class="hidden absolute right-0 mt-2 w-80 bg-gray-800 rounded-md shadow-lg z-20">
                        <div class="p-3 border-b border-gray-700 flex justify-between items-center">
                            <h3 class="text-lg font-semibold">Notifications</h3>
                            <?php if ($notification_count > 0 && $table_exists): ?>
                                <form method="post" class="inline">
                                    <input type="hidden" name="action" value="mark_all_read">
                                    <button type="submit" class="text-sm text-blue-400 hover:text-blue-300">
                                        Mark all as read
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                        
                        <div class="notifications-dropdown">
                            <?php if (empty($notifications)): ?>
                                <div class="p-4 text-center text-gray-400">
                                    <p>No notifications</p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($notifications as $notification): ?>
                                    <div class="notification-item p-3 border-b border-gray-700 <?php echo $notification['is_read'] ? '' : 'notification-unread'; ?>">
                                        <div class="flex items-start">
                                            <div class="h-9 w-9 rounded-full bg-blue-500/20 flex items-center justify-center mr-3 flex-shrink-0">
                                                <?php if ($notification['type'] === 'appointment'): ?>
                                                    <i class="fas fa-calendar-plus text-blue-500"></i>
                                                <?php elseif ($notification['type'] === 'system'): ?>
                                                    <i class="fas fa-bell text-yellow-500"></i>
                                                <?php else: ?>
                                                    <i class="fas fa-envelope text-green-500"></i>
                                                <?php endif; ?>
                                            </div>
                                            <div class="flex-grow">
                                                <p class="text-sm"><?php echo htmlspecialchars($notification['message']); ?></p>
                                                <p class="text-xs text-gray-400 mt-1">
                                                    <?php echo date('M d, Y g:i A', strtotime($notification['created_at'])); ?>
                                                </p>
                                                <?php if (!$notification['is_read']): ?>
                                                    <form method="post" class="mt-2">
                                                        <input type="hidden" name="action" value="mark_read">
                                                        <input type="hidden" name="notification_id" value="<?php echo $notification['id']; ?>">
                                                        <button type="submit" class="text-xs text-blue-400 hover:text-blue-300">
                                                            Mark as read
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
                <div class="mr-6 text-right">
                    <p class="font-bold"><?php echo htmlspecialchars($fullName); ?></p>
                    <p class="text-sm text-gray-400">Fee: ₱<?php echo htmlspecialchars($consultation_fee); ?> pesos</p>
                </div>
                <div class="relative">
                    <a href="/TheraCare/authentication/logout.php" class="bg-red-600 hover:bg-red-700 text-white px-4 py-2 rounded-md shadow-sm flex items-center">
                        <i class="fas fa-sign-out-alt mr-2"></i> Logout
                    </a>
                </div>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <main class="container mx-auto py-6 px-4">
        <!-- Stats Cards -->
        <div class="grid grid-cols-1 md:grid-cols-4 gap-5 mb-6">
            <!-- Total Appointments Card -->
            <div class="card p-5">
                <div class="flex items-center mb-4">
                    <div class="w-12 h-12 rounded-full bg-blue-500/20 flex items-center justify-center mr-3">
                        <i class="fas fa-calendar-check text-blue-500 text-xl"></i>
                    </div>
                    <div>
                        <h3 class="text-3xl font-bold" id="total-count"><?php echo $counts['total']; ?></h3>
                        <p class="text-sm text-gray-400">Total Appointments</p>
                    </div>
                </div>
                <div class="w-full progress-bar bg-gray-700">
                    <div class="h-full bg-blue-bar" style="width: 100%"></div>
                </div>
            </div>
            
            <!-- Pending Appointments Card -->
            <div class="card p-5">
                <div class="flex items-center mb-4">
                    <div class="w-12 h-12 rounded-full bg-yellow-500/20 flex items-center justify-center mr-3">
                        <i class="fas fa-clock text-yellow-500 text-xl"></i>
                    </div>
                    <div>
                        <h3 class="text-3xl font-bold" id="pending-count"><?php echo $counts['pending']; ?></h3>
                        <p class="text-sm text-gray-400">Pending</p>
                    </div>
                </div>
                <div class="w-full progress-bar bg-gray-700">
                    <div class="h-full bg-yellow-bar" id="pending-bar" style="width: <?php echo ($counts['total'] > 0) ? (($counts['pending'] / $counts['total']) * 100) : 0; ?>%"></div>
                </div>
            </div>
            
            <!-- Scheduled Appointments Card -->
            <div class="card p-5">
                <div class="flex items-center mb-4">
                    <div class="w-12 h-12 rounded-full bg-green-500/20 flex items-center justify-center mr-3">
                        <i class="fas fa-calendar-alt text-green-500 text-xl"></i>
                    </div>
                    <div>
                        <h3 class="text-3xl font-bold" id="scheduled-count"><?php echo $counts['scheduled']; ?></h3>
                        <p class="text-sm text-gray-400">Scheduled</p>
                    </div>
                </div>
                <div class="w-full progress-bar bg-gray-700">
                    <div class="h-full bg-green-bar" id="scheduled-bar" style="width: <?php echo ($counts['total'] > 0) ? (($counts['scheduled'] / $counts['total']) * 100) : 0; ?>%"></div>
                </div>
            </div>
            
            <!-- Completed Appointments Card -->
            <div class="card p-5">
                <div class="flex items-center mb-4">
                    <div class="w-12 h-12 rounded-full bg-blue-500/20 flex items-center justify-center mr-3">
                        <i class="fas fa-check-circle text-blue-500 text-xl"></i>
                    </div>
                    <div>
                        <h3 class="text-3xl font-bold" id="completed-count"><?php echo $counts['completed']; ?></h3>
                        <p class="text-sm text-gray-400">Completed</p>
                    </div>
                </div>
                <div class="w-full progress-bar bg-gray-700">
                    <div class="h-full bg-blue-bar" id="completed-bar" style="width: <?php echo ($counts['total'] > 0) ? (($counts['completed'] / $counts['total']) * 100) : 0; ?>%"></div>
                </div>
            </div>
        </div>
        
        <!-- Two-column layout -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <!-- Left column - Today's Appointments and Metrics -->
            <div class="lg:col-span-2 space-y-6">
                <!-- Today's Appointments -->
                <div class="card">
                    <div class="flex justify-between items-center p-5 border-b border-gray-700">
                        <div class="flex items-center">
                            <div class="w-10 h-10 rounded-lg bg-blue-500/20 flex items-center justify-center mr-3">
                                <i class="fas fa-calendar-day text-blue-500"></i>
                            </div>
                            <h2 class="text-xl font-bold">Today's Schedule</h2>
                        </div>
                        <p class="text-gray-400 text-sm"><?php echo date('F d, Y'); ?></p>
                    </div>
                    <div class="p-5" id="today-appointments-container">
                        <?php if ($today_appointments->num_rows > 0): ?>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4" id="today-appointments-grid">
                                <?php while ($appointment = $today_appointments->fetch_assoc()): ?>
                                    <div class="bg-gray-800 rounded-lg p-4 appointment-card" data-appointment-id="<?php echo $appointment['id']; ?>">
                                        <div class="flex justify-between items-start mb-3">
                                            <div>
                                                <h3 class="font-semibold"><?php echo htmlspecialchars($appointment['patient_first_name'] . ' ' . $appointment['patient_last_name']); ?></h3>
                                                <p class="text-sm text-gray-400"><?php echo date('h:i A', strtotime($appointment['time'])); ?></p>
                                            </div>
                                            <div>
                                                <?php echo getStatusBadge($appointment['status']); ?>
                                            </div>
                                        </div>
                                        <p class="text-sm text-gray-300"><span class="font-medium">Type:</span> <?php echo htmlspecialchars($appointment['visit_type']); ?></p>
                                        <p class="text-sm text-gray-300"><span class="font-medium">Treatment:</span> <?php echo htmlspecialchars($appointment['treatment_needed']); ?></p>
                                        
                                        <div class="mt-3 space-x-2 flex">
                                            <?php if ($appointment['status'] === 'Pending'): ?>
                                                <form method="post" class="inline">
                                                    <input type="hidden" name="appointment_id" value="<?php echo $appointment['id']; ?>">
                                                    <input type="hidden" name="action" value="accept">
                                                    <button type="submit" class="bg-green-500 hover:bg-green-600 text-white px-2 py-1 rounded text-xs font-medium">
                                                        <i class="fas fa-check mr-1"></i> Accept
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                            
                                            <?php if (in_array($appointment['status'], ['Pending', 'Scheduled', 'Rescheduled'])): ?>
                                                <button onclick="openRescheduleModal(<?php echo $appointment['id']; ?>)" class="bg-blue-500 hover:bg-blue-600 text-white px-2 py-1 rounded text-xs font-medium">
                                                    <i class="fas fa-calendar-alt mr-1"></i> Reschedule
                                                </button>
                                                
                                                <button onclick="openCancelModal(<?php echo $appointment['id']; ?>)" class="bg-red-500 hover:bg-red-600 text-white px-2 py-1 rounded text-xs font-medium">
                                                    <i class="fas fa-times mr-1"></i> Cancel
                                                </button>
                                                
                                                <button onclick="openNotesModal(<?php echo $appointment['id']; ?>, '<?php echo addslashes($appointment['notes']); ?>')" class="bg-purple-500 hover:bg-purple-600 text-white px-2 py-1 rounded text-xs font-medium">
                                                    <i class="fas fa-edit mr-1"></i> Notes
                                                </button>
                                            <?php endif; ?>
                                            
                                            <?php if (in_array($appointment['status'], ['Scheduled', 'Rescheduled'])): ?>
                                                <form method="post" class="inline">
                                                    <input type="hidden" name="appointment_id" value="<?php echo $appointment['id']; ?>">
                                                    <input type="hidden" name="action" value="complete">
                                                    <button type="submit" class="bg-blue-700 hover:bg-blue-800 text-white px-2 py-1 rounded text-xs font-medium">
                                                        <i class="fas fa-check-double mr-1"></i> Complete
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endwhile; ?>
                            </div>
                        <?php else: ?>
                            <div class="flex flex-col items-center justify-center py-10 text-center" id="no-appointments-message">
                                <div class="w-20 h-20 rounded-full bg-blue-500/10 flex items-center justify-center mb-4">
                                    <i class="fas fa-calendar text-blue-500 text-2xl"></i>
                                </div>
                                <h3 class="text-xl font-medium mb-2">No appointments today</h3>
                                <p class="text-gray-400">Enjoy your free day!</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Appointment Metrics -->
                <div class="card">
                    <div class="flex items-center p-5 border-b border-gray-700">
                        <div class="w-10 h-10 rounded-lg bg-blue-500/20 flex items-center justify-center mr-3">
                            <i class="fas fa-chart-line text-blue-500"></i>
                        </div>
                        <h2 class="text-xl font-bold">Appointment Metrics</h2>
                    </div>
                    <div class="p-5">
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
                            <!-- Total -->
                            <div class="bg-blue-500/10 rounded-lg p-4">
                                <h3 class="text-gray-400 mb-1 text-sm">Total Appointments</h3>
                                <p class="text-3xl font-bold text-blue-500" id="metrics-total"><?php echo $counts['total']; ?></p>
                            </div>
                            <!-- Cancelled -->
                            <div class="bg-red-500/10 rounded-lg p-4">
                                <h3 class="text-gray-400 mb-1 text-sm">Cancelled</h3>
                                <p class="text-3xl font-bold text-red-500" id="metrics-cancelled"><?php echo $counts['cancelled']; ?></p>
                            </div>
                            <!-- Completed -->
                            <div class="bg-green-500/10 rounded-lg p-4">
                                <h3 class="text-gray-400 mb-1 text-sm">Completed</h3>
                                <p class="text-3xl font-bold text-green-500" id="metrics-completed"><?php echo $counts['completed']; ?></p>
                            </div>
                        </div>
                        
                        <!-- Completion Rate -->
                        <div class="mb-5">
                            <div class="flex justify-between mb-2">
                                <p class="text-sm font-medium">Completion Rate</p>
                                <p class="text-sm font-medium" id="completion-rate"><?php echo $completion_rate; ?>%</p>
                            </div>
                            <div class="w-full h-2 bg-gray-700 rounded-full overflow-hidden">
                                <div class="h-full bg-green-500" id="completion-bar" style="width: <?php echo $completion_rate; ?>%"></div>
                            </div>
                        </div>
                        
                        <!-- Cancellation Rate -->
                        <div>
                            <div class="flex justify-between mb-2">
                                <p class="text-sm font-medium">Cancellation Rate</p>
                                <p class="text-sm font-medium" id="cancellation-rate"><?php echo $cancellation_rate; ?>%</p>
                            </div>
                            <div class="w-full h-2 bg-gray-700 rounded-full overflow-hidden">
                                <div class="h-full bg-red-500" id="cancellation-bar" style="width: <?php echo $cancellation_rate; ?>%"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Right column - Recent Activity -->
            <div class="space-y-6">
                <!-- Recent Activity -->
                <div class="card">
                    <div class="flex items-center p-5 border-b border-gray-700">
                        <div class="w-10 h-10 rounded-lg bg-purple-500/20 flex items-center justify-center mr-3">
                            <i class="fas fa-history text-purple-500"></i>
                        </div>
                        <h2 class="text-xl font-bold">Recent Activities</h2>
                    </div>
                    <div class="p-5" id="recent-activity-container">
                        <?php if ($recent_activity->num_rows > 0): ?>
                            <div class="space-y-6 relative" id="recent-activity-list">
                                <div class="absolute left-4 top-0 bottom-0 w-0.5 bg-gray-700"></div>
                                
                                <?php while ($activity = $recent_activity->fetch_assoc()): ?>
                                    <div class="flex" data-activity-id="<?php echo $activity['id']; ?>">
                                        <div class="relative flex items-center justify-center flex-shrink-0">
                                            <div class="h-8 w-8 rounded-full bg-blue-500 flex items-center justify-center z-10">
                                                <i class="fas fa-calendar-plus text-white text-xs"></i>
                                            </div>
                                        </div>
                                        <div class="ml-4">
                                            <p class="text-sm font-semibold mb-1">
                                                <?php 
                                                    switch($activity['status']) {
                                                        case 'Pending':
                                                            echo 'New appointment created';
                                                            break;
                                                        case 'Scheduled':
                                                            echo 'Appointment scheduled';
                                                            break;
                                                        case 'Completed':
                                                            echo 'Appointment completed';
                                                            break;
                                                        case 'Cancelled':
                                                            echo 'Appointment cancelled';
                                                            break;
                                                        case 'Rescheduled':
                                                            echo 'Appointment rescheduled';
                                                            break;
                                                    }
                                                ?>
                                            </p>
                                            <p class="text-gray-400 text-xs mb-1"><?php echo $activity['formatted_date']; ?></p>
                                            <p class="text-sm text-gray-300">
                                                Patient: <?php echo htmlspecialchars($activity['patient_first_name'] . ' ' . $activity['patient_last_name']); ?>
                                            </p>
                                            <div class="mt-1">
                                                <?php echo getStatusBadge($activity['status']); ?>
                                            </div>
                                        </div>
                                    </div>
                                <?php endwhile; ?>
                            </div>
                        <?php else: ?>
                            <div class="flex flex-col items-center justify-center py-10 text-center" id="no-activity-message">
                                <div class="w-16 h-16 rounded-full bg-purple-500/10 flex items-center justify-center mb-4">
                                    <i class="fas fa-history text-purple-500 text-xl"></i>
                                </div>
                                <h3 class="text-lg font-medium mb-2">No recent activity</h3>
                                <p class="text-gray-400 text-sm">Activities will appear here once you start managing appointments</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Treatment Specialization -->
                <div class="card">
                    <div class="flex items-center p-5 border-b border-gray-700">
                        <div class="w-10 h-10 rounded-lg bg-green-500/20 flex items-center justify-center mr-3">
                            <i class="fas fa-stethoscope text-green-500"></i>
                        </div>
                        <h2 class="text-xl font-bold">Your Specialization</h2>
                    </div>
                    <div class="p-5">
                        <div class="bg-gray-800 rounded-lg p-4">
                            <div class="flex items-center">
                                <div class="w-12 h-12 rounded-full bg-green-500/20 flex items-center justify-center mr-3">
                                    <i class="fas fa-user-md text-green-500 text-xl"></i>
                                </div>
                                <div>
                                    <h3 class="font-semibold"><?php echo htmlspecialchars($specialization); ?></h3>
                                    <p class="text-sm text-gray-400">Specialist</p>
                                </div>
                            </div>
                            <div class="mt-4">
                                <p class="text-sm text-gray-300 mb-2">Consultation Fee</p>
                                <div class="bg-gray-700 rounded-lg p-3">
                                    <p class="text-lg font-bold text-green-500">₱<?php echo htmlspecialchars($consultation_fee); ?> pesos</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- All Appointments -->
        <div class="card mt-6">
            <div class="flex items-center p-5 border-b border-gray-700">
                <div class="w-10 h-10 rounded-lg bg-blue-500/20 flex items-center justify-center mr-3">
                    <i class="fas fa-calendar-alt text-blue-500"></i>
                </div>
                <h2 class="text-xl font-bold">All Appointments</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-700">
                    <thead class="bg-gray-800">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-400 uppercase tracking-wider">Patient</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-400 uppercase tracking-wider">Date & Time</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-400 uppercase tracking-wider">Type</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-400 uppercase tracking-wider">Status</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-400 uppercase tracking-wider">Notes</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-400 uppercase tracking-wider">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-700" id="all-appointments-tbody">
                        <?php if ($all_appointments->num_rows > 0): ?>
                            <?php while ($appointment = $all_appointments->fetch_assoc()): ?>
                                <tr class="hover:bg-gray-800" data-appointment-id="<?php echo $appointment['id']; ?>">
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="text-sm font-medium">
                                            <?php echo htmlspecialchars($appointment['patient_first_name'] . ' ' . $appointment['patient_last_name']); ?>
                                        </div>
                                        <div class="text-sm text-gray-400">
                                            <?php echo htmlspecialchars($appointment['patient_email']); ?>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="text-sm">
                                            <?php echo date('M d, Y', strtotime($appointment['date'])); ?>
                                        </div>
                                        <div class="text-sm text-gray-400">
                                            <?php echo date('h:i A', strtotime($appointment['time'])); ?>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="text-sm">
                                            <?php echo htmlspecialchars($appointment['visit_type']); ?>
                                        </div>
                                        <div class="text-sm text-gray-400">
                                            <?php echo htmlspecialchars($appointment['treatment_needed']); ?>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <?php echo getStatusBadge($appointment['status']); ?>
                                    </td>
                                    <td class="px-6 py-4">
                                        <div class="text-sm truncate max-w-xs">
                                            <?php echo $appointment['notes'] ? htmlspecialchars($appointment['notes']) : '<span class="text-gray-500 italic">No notes</span>'; ?>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                        <div class="flex space-x-3">
                                            <?php if ($appointment['status'] === 'Pending'): ?>
                                                <form method="post" class="inline">
                                                    <input type="hidden" name="appointment_id" value="<?php echo $appointment['id']; ?>">
                                                    <input type="hidden" name="action" value="accept">
                                                    <button type="submit" class="text-green-500 hover:text-green-400">
                                                        <i class="fas fa-check"></i>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                            
                                            <?php if (in_array($appointment['status'], ['Pending', 'Scheduled', 'Rescheduled'])): ?>
                                                <button onclick="openRescheduleModal(<?php echo $appointment['id']; ?>)" class="text-blue-500 hover:text-blue-400">
                                                    <i class="fas fa-calendar-alt"></i>
                                                </button>
                                                
                                                <button onclick="openCancelModal(<?php echo $appointment['id']; ?>)" class="text-red-500 hover:text-red-400">
                                                    <i class="fas fa-times"></i>
                                                </button>
                                            <?php endif; ?>
                                            
                                            <button onclick="openNotesModal(<?php echo $appointment['id']; ?>, '<?php echo addslashes($appointment['notes']); ?>')" class="text-purple-500 hover:text-purple-400">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            
                                            <button onclick="openPatientDetailsModal('<?php echo htmlspecialchars($appointment['patient_first_name'] . ' ' . $appointment['patient_last_name']); ?>', '<?php echo htmlspecialchars($appointment['patient_email']); ?>', '<?php echo htmlspecialchars($appointment['treatment_needed']); ?>', '<?php echo addslashes($appointment['medical_history']); ?>')" class="text-gray-400 hover:text-white">
                                                <i class="fas fa-user"></i>
                                            </button>
                                            
                                            <?php if (in_array($appointment['status'], ['Scheduled', 'Rescheduled'])): ?>
                                                <form method="post" class="inline">
                                                    <input type="hidden" name="appointment_id" value="<?php echo $appointment['id']; ?>">
                                                    <input type="hidden" name="action" value="complete">
                                                    <button type="submit" class="text-blue-500 hover:text-blue-400">
                                                        <i class="fas fa-check-double"></i>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr id="no-appointments-row">
                                <td colspan="6" class="px-6 py-10 text-center text-gray-400">
                                    <div class="flex flex-col items-center">
                                        <i class="fas fa-calendar-times text-4xl mb-4 text-gray-600"></i>
                                        <p>No appointments found</p>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    <!-- Modals -->
    <!-- Reschedule Modal -->
    <div id="rescheduleModal" class="modal fixed inset-0 bg-black bg-opacity-70 flex items-center justify-center z-50 hidden">
        <div class="bg-gray-800 rounded-lg shadow-xl p-6 max-w-md w-full">
            <h3 class="text-xl font-bold mb-4 text-white flex items-center">
                <i class="fas fa-calendar-alt mr-2 text-blue-500"></i>
                Reschedule Appointment
            </h3>
            <form method="post" id="rescheduleForm">
                <input type="hidden" name="action" value="reschedule">
                <input type="hidden" id="reschedule_appointment_id" name="appointment_id" value="">
                
                <div class="mb-4">
                    <label for="date" class="block text-sm font-medium text-gray-300 mb-1">New Date</label>
                    <input type="date" id="date" name="date" class="w-full px-3 py-2 bg-gray-700 border border-gray-600 rounded-md text-white focus:ring-blue-500 focus:border-blue-500" required>
                </div>
                
                <div class="mb-6">
                    <label for="time" class="block text-sm font-medium text-gray-300 mb-1">New Time</label>
                    <input type="time" id="time" name="time" class="w-full px-3 py-2 bg-gray-700 border border-gray-600 rounded-md text-white focus:ring-blue-500 focus:border-blue-500" required>
                </div>
                
                <div class="flex justify-end space-x-3">
                    <button type="button" onclick="closeModal('rescheduleModal')" class="px-4 py-2 bg-gray-600 text-white rounded-md hover:bg-gray-700 font-medium">
                        Cancel
                    </button>
                    <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700 font-medium">
                        Reschedule
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Notes Modal -->
    <div id="notesModal" class="modal fixed inset-0 bg-black bg-opacity-70 flex items-center justify-center z-50 hidden">
        <div class="bg-gray-800 rounded-lg shadow-xl p-6 max-w-md w-full">
            <h3 class="text-xl font-bold mb-4 text-white flex items-center">
                <i class="fas fa-edit mr-2 text-purple-500"></i>
                Update Patient Notes
            </h3>
            <form method="post" id="notesForm">
                <input type="hidden" name="action" value="update_notes">
                <input type="hidden" id="notes_appointment_id" name="appointment_id" value="">
                
                <div class="mb-6">
                    <label for="notes" class="block text-sm font-medium text-gray-300 mb-1">Notes</label>
                    <textarea id="notes" name="notes" rows="5" class="w-full px-3 py-2 bg-gray-700 border border-gray-600 rounded-md text-white focus:ring-purple-500 focus:border-purple-500"></textarea>
                </div>
                
                <div class="flex justify-end space-x-3">
                    <button type="button" onclick="closeModal('notesModal')" class="px-4 py-2 bg-gray-600 text-white rounded-md hover:bg-gray-700 font-medium">
                        Cancel
                    </button>
                    <button type="submit" class="px-4 py-2 bg-purple-600 text-white rounded-md hover:bg-purple-700 font-medium">
                        Save Notes
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Cancel Modal -->
    <div id="cancelModal" class="modal fixed inset-0 bg-black bg-opacity-70 flex items-center justify-center z-50 hidden">
        <div class="bg-gray-800 rounded-lg shadow-xl p-6 max-w-md w-full">
            <h3 class="text-xl font-bold mb-4 text-white flex items-center">
                <i class="fas fa-exclamation-triangle mr-2 text-red-500"></i>
                Cancel Appointment
            </h3>
            <p class="mb-6 text-gray-300">Are you sure you want to cancel this appointment? This action cannot be undone.</p>
            
            <form method="post" id="cancelForm">
                <input type="hidden" name="action" value="cancel">
                <input type="hidden" id="cancel_appointment_id" name="appointment_id" value="">
                
                <div class="flex justify-end space-x-3">
                    <button type="button" onclick="closeModal('cancelModal')" class="px-4 py-2 bg-gray-600 text-white rounded-md hover:bg-gray-700 font-medium">
                        No, Keep Appointment
                    </button>
                    <button type="submit" class="px-4 py-2 bg-red-600 text-white rounded-md hover:bg-red-700 font-medium">
                        Yes, Cancel Appointment
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Patient Details Modal -->
    <div id="patientDetailsModal" class="modal fixed inset-0 bg-black bg-opacity-70 flex items-center justify-center z-50 hidden">
        <div class="bg-gray-800 rounded-lg shadow-xl p-6 max-w-md w-full">
            <h3 class="text-xl font-bold mb-4 text-white flex items-center">
                <i class="fas fa-user mr-2 text-blue-500"></i>
                Patient Details
            </h3>
            
            <div class="mb-4">
                <p class="text-sm font-medium text-gray-400">Name</p>
                <p id="patient_name" class="text-lg"></p>
            </div>
            
            <div class="mb-4">
                <p class="text-sm font-medium text-gray-400">Email</p>
                <p id="patient_email" class="text-lg"></p>
            </div>
            
            <div class="mb-4">
                <p class="text-sm font-medium text-gray-400">Treatment Needed</p>
                <p id="patient_treatment" class="text-lg"></p>
            </div>
            
            <div class="mb-6">
                <p class="text-sm font-medium text-gray-400">Medical History</p>
                <div id="patient_history" class="text-md bg-gray-700 p-3 rounded-md mt-1 max-h-32 overflow-y-auto"></div>
            </div>
            
            <div class="flex justify-end">
                <button type="button" onclick="closeModal('patientDetailsModal')" class="px-4 py-2 bg-gray-600 text-white rounded-md hover:bg-gray-700 font-medium">
                    Close
                </button>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Set minimum date for reschedule to today
            const today = new Date().toISOString().split('T')[0];
            if (document.getElementById('date')) {
                document.getElementById('date').min = today;
            }
            
            // Initialize dynamic updates
            initDynamicUpdates();
        });
        
        // Global variable to track the last known appointment ID
        let lastKnownAppointmentId = <?php echo $max_appointment_id; ?>;
        
        // Function to check for new appointments
        function initDynamicUpdates() {
            // Poll for updates every 15 seconds
            setInterval(checkForNewAppointments, 15000);
        }
        
        // Function to check for new appointments
        function checkForNewAppointments() {
            // Create fetch request to check for new appointments
            fetch('?api=appointment-check&last_id=' + lastKnownAppointmentId)
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.has_updates) {
                        // Update the last known appointment ID
                        if (data.last_id && data.last_id > lastKnownAppointmentId) {
                            lastKnownAppointmentId = data.last_id;
                        }
                        
                        // Update appointment counts
                        if (data.counts) {
                            updateAppointmentCounts(data.counts);
                        }
                        
                        // Update today's appointments if needed
                        if (data.today_appointments && data.today_appointments.length > 0) {
                            updateTodayAppointments(data.today_appointments);
                        }
                        
                        // Update all appointments if needed
                        if (data.all_appointments && data.all_appointments.length > 0) {
                            updateAllAppointments(data.all_appointments);
                        }
                        
                        // Show notification for new appointments
                        if (data.new_appointment_count > 0) {
                            showNotification(
                                'New Appointments', 
                                `You have ${data.new_appointment_count} new appointment request(s)`, 
                                'success'
                            );
                        }
                    }
                })
                .catch(error => {
                    console.error('Error checking for new appointments:', error);
                });
        }
        
        // Function to update appointment counts
        function updateAppointmentCounts(counts) {
            // Update stat cards
            document.getElementById('total-count').textContent = counts.total;
            document.getElementById('pending-count').textContent = counts.pending;
            document.getElementById('scheduled-count').textContent = counts.scheduled;
            document.getElementById('completed-count').textContent = counts.completed;
            
            // Update progress bars
            if (counts.total > 0) {
                document.getElementById('pending-bar').style.width = ((counts.pending / counts.total) * 100) + '%';
                document.getElementById('scheduled-bar').style.width = ((counts.scheduled / counts.total) * 100) + '%';
                document.getElementById('completed-bar').style.width = ((counts.completed / counts.total) * 100) + '%';
            } else {
                document.getElementById('pending-bar').style.width = '0%';
                document.getElementById('scheduled-bar').style.width = '0%';
                document.getElementById('completed-bar').style.width = '0%';
            }
            
            // Update metrics
            document.getElementById('metrics-total').textContent = counts.total;
            document.getElementById('metrics-cancelled').textContent = counts.cancelled;
            document.getElementById('metrics-completed').textContent = counts.completed;
            
            // Calculate and update rates
            const completionRate = counts.total > 0 ? Math.round((counts.completed / counts.total) * 100) : 0;
            const cancellationRate = counts.total > 0 ? Math.round((counts.cancelled / counts.total) * 100) : 0;
            
            document.getElementById('completion-rate').textContent = completionRate + '%';
            document.getElementById('completion-bar').style.width = completionRate + '%';
            
            document.getElementById('cancellation-rate').textContent = cancellationRate + '%';
            document.getElementById('cancellation-bar').style.width = cancellationRate + '%';
        }
        
        // Function to update today's appointments
        function updateTodayAppointments(appointments) {
            const container = document.getElementById('today-appointments-container');
            const noAppointmentsMessage = document.getElementById('no-appointments-message');
            let grid = document.getElementById('today-appointments-grid');
            
            // If there's a "no appointments" message and we have appointments, remove it
            if (noAppointmentsMessage && appointments.length > 0) {
                noAppointmentsMessage.remove();
                
                // Create a grid if it doesn't exist
                if (!grid) {
                    grid = document.createElement('div');
                    grid.id = 'today-appointments-grid';
                    grid.className = 'grid grid-cols-1 md:grid-cols-2 gap-4';
                    container.appendChild(grid);
                }
            }
            
            // Process each appointment
            appointments.forEach(appointment => {
                // Check if this appointment already exists in today's list
                const existingCard = document.querySelector(`.appointment-card[data-appointment-id="${appointment.id}"]`);
                
                if (existingCard) {
                    // Update the existing card (status badge, actions, etc.)
                    updateAppointmentCard(existingCard, appointment);
                } else {
                    // Create a new card and add it to the grid
                    const newCard = createAppointmentCard(appointment);
                    
                    // Add highlight animation for new cards
                    newCard.classList.add('highlight-new');
                    
                    // Add to grid
                    if (grid) {
                        grid.appendChild(newCard);
                    }
                }
            });
        }
        
        // Function to create an appointment card
        function createAppointmentCard(appointment) {
            const card = document.createElement('div');
            card.className = 'bg-gray-800 rounded-lg p-4 appointment-card';
            card.setAttribute('data-appointment-id', appointment.id);
            
            // Format time for display
            const time = new Date(`2000-01-01T${appointment.time}`);
            const timeFormatted = time.toLocaleTimeString([], {hour: 'numeric', minute:'2-digit'});
            
            // Build card HTML
            let html = `
                <div class="flex justify-between items-start mb-3">
                    <div>
                        <h3 class="font-semibold">${appointment.patient_first_name} ${appointment.patient_last_name}</h3>
                        <p class="text-sm text-gray-400">${timeFormatted}</p>
                    </div>
                    <div>
                        ${getStatusBadgeHTML(appointment.status)}
                    </div>
                </div>
                <p class="text-sm text-gray-300"><span class="font-medium">Type:</span> ${appointment.visit_type}</p>
                <p class="text-sm text-gray-300"><span class="font-medium">Treatment:</span> ${appointment.treatment_needed}</p>
                
                <div class="mt-3 space-x-2 flex">`;
            
            // Add action buttons based on status
            if (appointment.status === 'Pending') {
                html += `
                    <form method="post" class="inline">
                        <input type="hidden" name="appointment_id" value="${appointment.id}">
                        <input type="hidden" name="action" value="accept">
                        <button type="submit" class="bg-green-500 hover:bg-green-600 text-white px-2 py-1 rounded text-xs font-medium">
                            <i class="fas fa-check mr-1"></i> Accept
                        </button>
                    </form>`;
            }
            
            if (['Pending', 'Scheduled', 'Rescheduled'].includes(appointment.status)) {
                html += `
                    <button onclick="openRescheduleModal(${appointment.id})" class="bg-blue-500 hover:bg-blue-600 text-white px-2 py-1 rounded text-xs font-medium">
                        <i class="fas fa-calendar-alt mr-1"></i> Reschedule
                    </button>
                    
                    <button onclick="openCancelModal(${appointment.id})" class="bg-red-500 hover:bg-red-600 text-white px-2 py-1 rounded text-xs font-medium">
                        <i class="fas fa-times mr-1"></i> Cancel
                    </button>
                    
                    <button onclick="openNotesModal(${appointment.id}, '${appointment.notes || ''}')" class="bg-purple-500 hover:bg-purple-600 text-white px-2 py-1 rounded text-xs font-medium">
                        <i class="fas fa-edit mr-1"></i> Notes
                    </button>`;
            }
            
            if (['Scheduled', 'Rescheduled'].includes(appointment.status)) {
                html += `
                    <form method="post" class="inline">
                        <input type="hidden" name="appointment_id" value="${appointment.id}">
                        <input type="hidden" name="action" value="complete">
                        <button type="submit" class="bg-blue-700 hover:bg-blue-800 text-white px-2 py-1 rounded text-xs font-medium">
                            <i class="fas fa-check-double mr-1"></i> Complete
                        </button>
                    </form>`;
            }
            
            html += `</div>`;
            
            card.innerHTML = html;
            return card;
        }
        
        // Function to update an existing appointment card
        function updateAppointmentCard(card, appointment) {
            // Update status badge
            const statusBadgeContainer = card.querySelector('.flex.justify-between.items-start div:last-child');
            if (statusBadgeContainer) {
                statusBadgeContainer.innerHTML = getStatusBadgeHTML(appointment.status);
            }
            
            // Update action buttons based on new status
            const actionsContainer = card.querySelector('.mt-3.space-x-2.flex');
            if (actionsContainer) {
                actionsContainer.innerHTML = '';
                
                // Add action buttons based on status
                if (appointment.status === 'Pending') {
                    const acceptForm = document.createElement('form');
                    acceptForm.method = 'post';
                    acceptForm.className = 'inline';
                    acceptForm.innerHTML = `
                        <input type="hidden" name="appointment_id" value="${appointment.id}">
                        <input type="hidden" name="action" value="accept">
                        <button type="submit" class="bg-green-500 hover:bg-green-600 text-white px-2 py-1 rounded text-xs font-medium">
                            <i class="fas fa-check mr-1"></i> Accept
                        </button>
                    `;
                    actionsContainer.appendChild(acceptForm);
                }
                
                if (['Pending', 'Scheduled', 'Rescheduled'].includes(appointment.status)) {
                    // Reschedule button
                    const rescheduleBtn = document.createElement('button');
                    rescheduleBtn.className = 'bg-blue-500 hover:bg-blue-600 text-white px-2 py-1 rounded text-xs font-medium';
                    rescheduleBtn.innerHTML = '<i class="fas fa-calendar-alt mr-1"></i> Reschedule';
                    rescheduleBtn.setAttribute('onclick', `openRescheduleModal(${appointment.id})`);
                    actionsContainer.appendChild(rescheduleBtn);
                    
                    // Cancel button
                    const cancelBtn = document.createElement('button');
                    cancelBtn.className = 'bg-red-500 hover:bg-red-600 text-white px-2 py-1 rounded text-xs font-medium';
                    cancelBtn.innerHTML = '<i class="fas fa-times mr-1"></i> Cancel';
                    cancelBtn.setAttribute('onclick', `openCancelModal(${appointment.id})`);
                    actionsContainer.appendChild(cancelBtn);
                    
                    // Notes button
                    const notesBtn = document.createElement('button');
                    notesBtn.className = 'bg-purple-500 hover:bg-purple-600 text-white px-2 py-1 rounded text-xs font-medium';
                    notesBtn.innerHTML = '<i class="fas fa-edit mr-1"></i> Notes';
                    notesBtn.setAttribute('onclick', `openNotesModal(${appointment.id}, '${appointment.notes || ''}')`);
                    actionsContainer.appendChild(notesBtn);
                }
                
                if (['Scheduled', 'Rescheduled'].includes(appointment.status)) {
                    const completeForm = document.createElement('form');
                    completeForm.method = 'post';
                    completeForm.className = 'inline';
                    completeForm.innerHTML = `
                        <input type="hidden" name="appointment_id" value="${appointment.id}">
                        <input type="hidden" name="action" value="complete">
                        <button type="submit" class="bg-blue-700 hover:bg-blue-800 text-white px-2 py-1 rounded text-xs font-medium">
                            <i class="fas fa-check-double mr-1"></i> Complete
                        </button>
                    `;
                    actionsContainer.appendChild(completeForm);
                }
            }
        }
        
        // Function to get status badge HTML
        function getStatusBadgeHTML(status) {
            let color = '';
            switch(status) {
                case 'Pending':
                    color = 'bg-yellow-500/20 text-yellow-500';
                    break;
                case 'Scheduled':
                    color = 'bg-green-500/20 text-green-500';
                    break;
                case 'Completed':
                    color = 'bg-blue-500/20 text-blue-500';
                    break;
                case 'Cancelled':
                    color = 'bg-red-500/20 text-red-500';
                    break;
                case 'Rescheduled':
                    color = 'bg-purple-500/20 text-purple-500';
                    break;
            }
            return `<span class="px-2 py-1 rounded text-xs font-medium ${color}">${status}</span>`;
        }
        
        // Function to update all appointments table
        function updateAllAppointments(appointments) {
            const tbody = document.getElementById('all-appointments-tbody');
            const noAppointmentsRow = document.getElementById('no-appointments-row');
            
            // If there's a "no appointments" message and we have appointments, remove it
            if (noAppointmentsRow && appointments.length > 0) {
                noAppointmentsRow.remove();
            }
            
            // Process each appointment
            appointments.forEach(appointment => {
                // Check if this appointment already exists in the table
                const existingRow = tbody.querySelector(`tr[data-appointment-id="${appointment.id}"]`);
                
                if (existingRow) {
                    // Update the existing row
                    // (For simplicity, we'll just update the status badge - you could update more)
                    const statusCell = existingRow.querySelector('td:nth-child(4)');
                    if (statusCell) {
                        statusCell.innerHTML = getStatusBadgeHTML(appointment.status);
                    }
                } else {
                    // Create a new row for this appointment
                    const newRow = document.createElement('tr');
                    newRow.className = 'hover:bg-gray-800 highlight-new';
                    newRow.setAttribute('data-appointment-id', appointment.id);
                    
                    // Format date and time
                    const date = new Date(appointment.date);
                    const dateFormatted = date.toLocaleDateString('en-US', {month: 'short', day: 'numeric', year: 'numeric'});
                    const time = new Date(`2000-01-01T${appointment.time}`);
                    const timeFormatted = time.toLocaleTimeString([], {hour: 'numeric', minute:'2-digit'});
                    
                    // Build row HTML
                    newRow.innerHTML = `
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="text-sm font-medium">
                                ${appointment.patient_first_name} ${appointment.patient_last_name}
                            </div>
                            <div class="text-sm text-gray-400">
                                ${appointment.patient_email}
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="text-sm">
                                ${dateFormatted}
                            </div>
                            <div class="text-sm text-gray-400">
                                ${timeFormatted}
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="text-sm">
                                ${appointment.visit_type}
                            </div>
                            <div class="text-sm text-gray-400">
                                ${appointment.treatment_needed}
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            ${getStatusBadgeHTML(appointment.status)}
                        </td>
                        <td class="px-6 py-4">
                            <div class="text-sm truncate max-w-xs">
                                ${appointment.notes ? appointment.notes : '<span class="text-gray-500 italic">No notes</span>'}
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                            <div class="flex space-x-3">
                    `;
                    
                    // Add action buttons based on status
                    if (appointment.status === 'Pending') {
                        newRow.innerHTML += `
                            <form method="post" class="inline">
                                <input type="hidden" name="appointment_id" value="${appointment.id}">
                                <input type="hidden" name="action" value="accept">
                                <button type="submit" class="text-green-500 hover:text-green-400">
                                    <i class="fas fa-check"></i>
                                </button>
                            </form>
                        `;
                    }
                    
                    if (['Pending', 'Scheduled', 'Rescheduled'].includes(appointment.status)) {
                        newRow.innerHTML += `
                            <button onclick="openRescheduleModal(${appointment.id})" class="text-blue-500 hover:text-blue-400">
                                <i class="fas fa-calendar-alt"></i>
                            </button>
                            
                            <button onclick="openCancelModal(${appointment.id})" class="text-red-500 hover:text-red-400">
                                <i class="fas fa-times"></i>
                            </button>
                        `;
                    }
                    
                    newRow.innerHTML += `
                        <button onclick="openNotesModal(${appointment.id}, '${appointment.notes || ''}')" class="text-purple-500 hover:text-purple-400">
                            <i class="fas fa-edit"></i>
                        </button>
                        
                        <button onclick="openPatientDetailsModal('${appointment.patient_first_name} ${appointment.patient_last_name}', '${appointment.patient_email}', '${appointment.treatment_needed}', '${appointment.medical_history || ''}')" class="text-gray-400 hover:text-white">
                            <i class="fas fa-user"></i>
                        </button>
                    `;
                    
                    if (['Scheduled', 'Rescheduled'].includes(appointment.status)) {
                        newRow.innerHTML += `
                            <form method="post" class="inline">
                                <input type="hidden" name="appointment_id" value="${appointment.id}">
                                <input type="hidden" name="action" value="complete">
                                <button type="submit" class="text-blue-500 hover:text-blue-400">
                                    <i class="fas fa-check-double"></i>
                                </button>
                            </form>
                        `;
                    }
                    
                    newRow.innerHTML += `
                            </div>
                        </td>
                    `;
                    
                    // Add the row to the table at the appropriate position
                    if (appointment.status === 'Pending') {
                        // For pending appointments, add to the top
                        if (tbody.firstChild) {
                            tbody.insertBefore(newRow, tbody.firstChild);
                        } else {
                            tbody.appendChild(newRow);
                        }
                    } else {
                        // For other statuses, add to the bottom
                        tbody.appendChild(newRow);
                    }
                }
            });
        }
        
        // Modal functions
        function openRescheduleModal(appointmentId) {
            document.getElementById('reschedule_appointment_id').value = appointmentId;
            document.getElementById('rescheduleModal').classList.remove('hidden');
        }
        
        function openNotesModal(appointmentId, notes) {
            document.getElementById('notes_appointment_id').value = appointmentId;
            document.getElementById('notes').value = notes || '';
            document.getElementById('notesModal').classList.remove('hidden');
        }
        
        function openCancelModal(appointmentId) {
            document.getElementById('cancel_appointment_id').value = appointmentId;
            document.getElementById('cancelModal').classList.remove('hidden');
        }
        
        function openPatientDetailsModal(name, email, treatment, history) {
            document.getElementById('patient_name').textContent = name;
            document.getElementById('patient_email').textContent = email;
            document.getElementById('patient_treatment').textContent = treatment;
            document.getElementById('patient_history').textContent = history || 'No medical history available';
            document.getElementById('patientDetailsModal').classList.remove('hidden');
        }
        
        function closeModal(modalId) {
            document.getElementById(modalId).classList.add('hidden');
        }
        
        // Toggle notifications dropdown
        function toggleNotifications() {
            const dropdown = document.getElementById('notificationsDropdown');
            dropdown.classList.toggle('hidden');
        }
        
        // Close notifications when clicking outside
        window.addEventListener('click', function(event) {
            const dropdown = document.getElementById('notificationsDropdown');
            const bell = document.getElementById('notificationBell');
            
            if (!dropdown.contains(event.target) && event.target !== bell && !bell.contains(event.target)) {
                dropdown.classList.add('hidden');
            }
        });
        
        // Close modals when clicking outside
        window.onclick = function(event) {
            const modals = document.getElementsByClassName('modal');
            for (let i = 0; i < modals.length; i++) {
                if (event.target === modals[i]) {
                    modals[i].classList.add('hidden');
                }
            }
        };
        
        // Function to show notifications
        function showNotification(title, message, type) {
            const notification = document.createElement('div');
            notification.classList.add(
                'fixed', 'top-4', 'right-4', 'p-4', 'rounded-lg', 'shadow-lg',
                'max-w-md', 'z-50', 'flex', 'items-center', 'font-inter'
            );
            
            // Set background color based on type
            if (type === 'success') {
                notification.classList.add('bg-green-900', 'border-l-4', 'border-green-500');
            } else if (type === 'error') {
                notification.classList.add('bg-red-900', 'border-l-4', 'border-red-500');
            } else {
                notification.classList.add('bg-blue-900', 'border-l-4', 'border-blue-500');
            }
            
            notification.innerHTML = `
                <div class="mr-3">
                    <svg class="h-6 w-6 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        ${type === 'success' 
                            ? '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>'
                            : '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>'}
                    </svg>
                </div>
                <div>
                    <p class="font-bold text-white">${title}</p>
                    <p class="text-gray-200">${message}</p>
                </div>
                <button class="ml-auto text-white hover:text-gray-300" onclick="this.parentElement.remove()">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                    </svg>
                </button>
            `;
            
            document.body.appendChild(notification);
            
            // Auto-remove after 5 seconds
            setTimeout(() => {
                if (document.body.contains(notification)) {
                    notification.remove();
                }
            }, 5000);
        }
    </script>
</body>
</html>

<?php
// Close connection
$conn->close();
?>
<?php
/**
 * TheraCare Patient Appointment Booking System
 * 
 * This file handles appointment booking functionality for patients including:
 * - Booking new appointments
 * - Viewing existing appointments
 * - Canceling appointments
 * - Rescheduling appointments
 * - AJAX functionality for real-time status updates
 * 
 * @version 1.3
 * @author TheraCare Development Team
 */

// Start output buffering to prevent "headers already sent" errors
ob_start();

// ======================================================
// AJAX REQUEST HANDLING
// ======================================================
// Process AJAX requests separately before any HTML output
if (isset($_POST['ajax_action'])) {
    // Modified session handling - only access existing session for AJAX
    if (session_id() === '') {
        // Only start a session if one isn't already active
        session_start();
    }
    
    // Include database connection
    include_once '../authentication/config.php';
    
    // Database connection fallback for AJAX
    if (!isset($conn)) {
        try {
            $conn = new mysqli("localhost", "root", "", "theracare");
            if ($conn->connect_error) {
                ob_end_clean(); // Clear any buffered output
                header('Content-Type: application/json');
                die(json_encode(['success' => false, 'message' => "Connection failed: " . $conn->connect_error]));
            }
        } catch(Exception $e) {
            ob_end_clean(); // Clear any buffered output
            header('Content-Type: application/json');
            die(json_encode(['success' => false, 'message' => "Connection failed: " . $e->getMessage()]));
        }
    }
    
    // Clear any output buffer to ensure headers can be sent
    ob_end_clean();
    
    // Set content type for all AJAX responses
    header('Content-Type: application/json');
    
    // Verify user is logged in
    if (!isset($_SESSION['user_id'])) {
        echo json_encode(['success' => false, 'message' => 'Authentication required']);
        exit;
    }
    
    // Handle different AJAX actions
    $action = $_POST['ajax_action'];
    
    if ($action === 'update_status' && isset($_POST['appointment_id']) && isset($_POST['status'])) {
        // Get valid statuses from database
        $status_query = "SHOW COLUMNS FROM appointments LIKE 'status'";
        $status_result = $conn->query($status_query);
        $valid_statuses = [];
        
        if ($status_result && $status_result->num_rows > 0) {
            $row = $status_result->fetch_assoc();
            if (isset($row['Type'])) {
                // If it's an enum, parse the values
                if (preg_match("/^enum\(\'(.*)\'\)$/", $row['Type'], $matches)) {
                    $valid_statuses = explode("','", $matches[1]);
                }
            }
        }
        
        // Update appointment status
        $appointment_id = $conn->real_escape_string($_POST['appointment_id']);
        $status = $conn->real_escape_string($_POST['status']);
        
        // Validate status value against database-defined values
        if (!in_array($status, $valid_statuses)) {
            echo json_encode(['success' => false, 'message' => 'Invalid status value']);
            exit;
        }
        
        // Update the appointment status
        $stmt = $conn->prepare("UPDATE appointments SET status = ? WHERE id = ?");
        $stmt->bind_param("si", $status, $appointment_id);
        
        if ($stmt->execute()) {
            echo json_encode([
                'success' => true, 
                'message' => 'Appointment status updated successfully',
                'appointment_id' => $appointment_id,
                'status' => $status
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to update appointment status: ' . $conn->error]);
        }
        $stmt->close();
        exit;
    } 
    else if ($action === 'get_statuses' && isset($_POST['appointment_ids'])) {
        // Get current status for multiple appointments
        $ids = $_POST['appointment_ids'];
        
        // Validate and sanitize IDs
        if (!preg_match('/^[0-9,]+$/', $ids)) {
            echo json_encode(['success' => false, 'message' => 'Invalid appointment IDs']);
            exit;
        }
        
        // Convert comma-separated string to array
        $id_array = explode(',', $ids);
        $id_array = array_filter($id_array, 'is_numeric');
        
        if (empty($id_array)) {
            echo json_encode(['success' => false, 'message' => 'No valid appointment IDs provided']);
            exit;
        }
        
        // Build placeholders for prepared statement
        $placeholders = implode(',', array_fill(0, count($id_array), '?'));
        
        // Create the prepared statement
        $query = "SELECT id, status FROM appointments WHERE id IN ($placeholders)";
        $stmt = $conn->prepare($query);
        
        if (!$stmt) {
            echo json_encode(['success' => false, 'message' => 'Failed to prepare statement: ' . $conn->error]);
            exit;
        }
        
        // Create the types string and bind parameters
        $types = str_repeat('i', count($id_array));
        $stmt->bind_param($types, ...$id_array);
        
        // Execute the query
        if (!$stmt->execute()) {
            echo json_encode(['success' => false, 'message' => 'Failed to execute query: ' . $stmt->error]);
            exit;
        }
        
        // Get the result
        $result = $stmt->get_result();
        
        // Fetch all appointments
        $appointments = [];
        while ($row = $result->fetch_assoc()) {
            $appointments[] = $row;
        }
        
        // Return the appointments
        echo json_encode([
            'success' => true,
            'appointments' => $appointments
        ]);
        
        $stmt->close();
        exit;
    }
    else if ($action === 'get_therapists_by_specialization' && isset($_POST['specialization'])) {
        // Get therapists by specialization
        $specialization = $conn->real_escape_string($_POST['specialization']);
        
        // Query to get available therapists with the selected specialization
        $query = "SELECT id, first_name, last_name, specialization, consultation_fee, available_slots 
                  FROM therapists 
                  WHERE status = 'Available' " . 
                  (!empty($specialization) ? "AND specialization = ?" : "") . 
                  " ORDER BY first_name, last_name";
        
        $stmt = $conn->prepare($query);
        
        if (!empty($specialization)) {
            $stmt->bind_param("s", $specialization);
        }
        
        if (!$stmt->execute()) {
            echo json_encode(['success' => false, 'message' => 'Failed to execute query: ' . $stmt->error]);
            exit;
        }
        
        $result = $stmt->get_result();
        
        // Fetch all therapists
        $therapists = [];
        while ($row = $result->fetch_assoc()) {
            $therapists[] = $row;
        }
        
        // Return the therapists
        echo json_encode([
            'success' => true,
            'therapists' => $therapists
        ]);
        
        $stmt->close();
        exit;
    }
    
    // If we get here, the action was not recognized
    echo json_encode(['success' => false, 'message' => 'Invalid action']);
    exit;
}

// NORMAL PAGE PROCESSING STARTS HERE

// Modified session handling to avoid duplicate session_start calls
$session_already_started = false;
if (function_exists('session_status')) {
    // For PHP 5.4.0 and above
    if (session_status() === PHP_SESSION_ACTIVE) {
        $session_already_started = true;
    }
} else {
    // For older PHP versions
    if (session_id() !== '') {
        $session_already_started = true;
    }
}

// Only start session if not already started
if (!$session_already_started) {
    session_start();
}

// Include database connection file
include_once '../authentication/config.php';

// Database connection fallback in case include fails
if (!isset($conn)) {
    try {
        $conn = new mysqli("localhost", "root", "", "theracare");
        if ($conn->connect_error) {
            die("Connection failed: " . $conn->connect_error);
        }
    } catch(Exception $e) {
        die("Connection failed: " . $e->getMessage());
    }
}

// Check if user is logged in and is a patient
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'patient') {
    header("Location: /TheraCare/authentication/login.php");
    exit();
}

$patient_id = $_SESSION['user_id'];

// Get patient information from database
$patient_info = null;
$patient_query = $conn->prepare("SELECT * FROM patients WHERE id = ?");
$patient_query->bind_param("i", $patient_id);
$patient_query->execute();
$patient_result = $patient_query->get_result();
if ($patient_result->num_rows > 0) {
    $patient_info = $patient_result->fetch_assoc();
}
$patient_query->close();

// Get system settings if available
$system_settings = [];
$settings_query = "SELECT setting_key, setting_value FROM system_settings";
$settings_result = $conn->query($settings_query);
if ($settings_result && $settings_result->num_rows > 0) {
    while ($row = $settings_result->fetch_assoc()) {
        $system_settings[$row['setting_key']] = $row['setting_value'];
    }
}

// Initialize message variables
$message = "";
$error = "";

// Only get specializations that have available therapists
$specializations = [];
$spec_query = "SELECT DISTINCT specialization FROM therapists WHERE status = 'Available' ORDER BY specialization";
$spec_result = $conn->query($spec_query);
if ($spec_result) {
    while ($row = $spec_result->fetch_assoc()) {
        $specializations[] = $row['specialization'];
    }
}

// If no specializations found from active therapists, fall back to the database definition
if (empty($specializations)) {
    $spec_query = "SHOW COLUMNS FROM therapists LIKE 'specialization'";
    $spec_result = $conn->query($spec_query);
    if ($spec_result && $spec_result->num_rows > 0) {
        $row = $spec_result->fetch_assoc();
        if (isset($row['Type'])) {
            // If it's an enum, parse the values
            if (preg_match("/^enum\(\'(.*)\'\)$/", $row['Type'], $matches)) {
                $specializations = explode("','", $matches[1]);
            }
        }
    }
}

// Get available visit types from the database definition
$visit_types = [];
$visit_query = "SHOW COLUMNS FROM appointments LIKE 'visit_type'";
$visit_result = $conn->query($visit_query);
if ($visit_result && $visit_result->num_rows > 0) {
    $row = $visit_result->fetch_assoc();
    if (isset($row['Type'])) {
        // If it's an enum, parse the values
        if (preg_match("/^enum\(\'(.*)\'\)$/", $row['Type'], $matches)) {
            $visit_types = explode("','", $matches[1]);
        }
    }
}

// If no visit types found, use default ones
if (empty($visit_types)) {
    $visit_types = ['Initial Consultation', 'Follow-up', 'Emergency', 'Telehealth'];
}

// Get available appointment status values
$status_types = [];
$status_query = "SHOW COLUMNS FROM appointments LIKE 'status'";
$status_result = $conn->query($status_query);
if ($status_result && $status_result->num_rows > 0) {
    $row = $status_result->fetch_assoc();
    if (isset($row['Type'])) {
        // If it's an enum, parse the values
        if (preg_match("/^enum\(\'(.*)\'\)$/", $row['Type'], $matches)) {
            $status_types = explode("','", $matches[1]);
        }
    }
}

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['ajax_action'])) {
    if (isset($_POST['book_appointment'])) {
        // Validate required fields are present
        if (!isset($_POST['therapist_id']) || !isset($_POST['date']) || !isset($_POST['time']) || !isset($_POST['visit_type'])) {
            $error = "All required fields must be completed.";
        } else {
            // Sanitize input data
            $therapist_id = $conn->real_escape_string($_POST['therapist_id']);
            $date = $conn->real_escape_string($_POST['date']);
            $time = $conn->real_escape_string($_POST['time']);
            $visit_type = $conn->real_escape_string($_POST['visit_type']);
            $notes = isset($_POST['notes']) ? $conn->real_escape_string($_POST['notes']) : '';
            
            // Validate therapist ID is numeric
            if (!is_numeric($therapist_id)) {
                $error = "Invalid therapist selection.";
            } else {
                // Validate date format
                $date_obj = DateTime::createFromFormat('Y-m-d', $date);
                $time_obj = DateTime::createFromFormat('H:i', $time);
                
                // Check if therapist exists and is available
                $therapist_check = $conn->prepare("SELECT id, status, available_slots FROM therapists WHERE id = ?");
                if (!$therapist_check) {
                    $error = "Database error: " . $conn->error;
                } else {
                    $therapist_check->bind_param("i", $therapist_id);
                    $therapist_check->execute();
                    $therapist_result = $therapist_check->get_result();
                    
                    if ($therapist_result->num_rows === 0) {
                        $error = "The selected therapist does not exist.";
                    } else {
                        $therapist = $therapist_result->fetch_assoc();
                        $therapist_check->close();
                        
                        // Continue with validation logic
                        // Validate date and time
                        if (!$date_obj || !$time_obj || $date_obj->format('Y-m-d') !== $date) {
                            $error = "Invalid date or time format.";
                        } 
                        // Validate that date is in the future
                        elseif ($date < date('Y-m-d') || ($date == date('Y-m-d') && $time <= date('H:i'))) {
                            $error = "Appointment must be scheduled for a future date and time.";
                        }
                        // Validate business hours (10 AM to 5 PM)
                        elseif ($time_obj->format('H') < 10 || $time_obj->format('H') >= 17) {
                            $error = "Appointments must be scheduled between 10:00 AM and 5:00 PM.";
                        }
                        // Validate therapist availability
                        elseif ($therapist['status'] !== 'Available') {
                            $error = "The selected therapist is not available.";
                        }
                        else {
                            // Check if therapist has another appointment at the same time
                            $check_overlap = $conn->prepare("
                                SELECT id FROM appointments 
                                WHERE therapist_id = ? AND date = ? AND time = ? 
                                AND status NOT IN ('Cancelled', 'Rescheduled')
                            ");
                            $check_overlap->bind_param("iss", $therapist_id, $date, $time);
                            $check_overlap->execute();
                            $check_overlap->store_result();
                            
                            if ($check_overlap->num_rows > 0) {
                                $error = "The therapist already has an appointment at this time. Please select a different time.";
                                $check_overlap->close();
                            } else {
                                $check_overlap->close();
                                
                                // Book new appointment
                                $stmt = $conn->prepare("INSERT INTO appointments (patient_id, therapist_id, date, time, visit_type, notes, status) 
                                                        VALUES (?, ?, ?, ?, ?, ?, 'Pending')");
                                $stmt->bind_param("iissss", $patient_id, $therapist_id, $date, $time, $visit_type, $notes);
                                
                                if ($stmt->execute()) {
                                    $message = "Appointment booked successfully! The therapist will confirm your appointment soon.";
                                    
                                    // Update therapist status if necessary
                                    $check_slots = $conn->prepare("
                                        SELECT COUNT(*) as appointment_count 
                                        FROM appointments a 
                                        WHERE a.therapist_id = ? AND a.date = ? 
                                        AND a.status NOT IN ('Cancelled', 'Rescheduled')
                                    ");
                                    $check_slots->bind_param("is", $therapist_id, $date);
                                    $check_slots->execute();
                                    $slots_result = $check_slots->get_result();
                                    
                                    if ($slots_result->num_rows > 0) {
                                        $slots_row = $slots_result->fetch_assoc();
                                        $appointment_count = $slots_row['appointment_count'];
                                        
                                        // Check if therapist is at capacity based on available slots
                                        if ($therapist['available_slots'] !== null && $appointment_count >= $therapist['available_slots']) {
                                            // Update therapist status to Busy if all slots are filled
                                            $update_status = $conn->prepare("UPDATE therapists SET status = 'Busy' WHERE id = ?");
                                            $update_status->bind_param("i", $therapist_id);
                                            $update_status->execute();
                                            $update_status->close();
                                        }
                                    }
                                    $check_slots->close();
                                } else {
                                    $error = "Failed to book appointment: " . $conn->error;
                                }
                                $stmt->close();
                            }
                        }
                    }
                }
            }
        }
    } elseif (isset($_POST['cancel_appointment'])) {
        // Cancel appointment
        $appointment_id = $conn->real_escape_string($_POST['appointment_id']);
        
        // Check if appointment exists and belongs to this patient
        $check_stmt = $conn->prepare("SELECT id, therapist_id, date FROM appointments WHERE id = ? AND patient_id = ?");
        $check_stmt->bind_param("ii", $appointment_id, $patient_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if ($check_result->num_rows > 0) {
            $appointment = $check_result->fetch_assoc();
            $check_stmt->close();
            
            $stmt = $conn->prepare("UPDATE appointments SET status = 'Cancelled' WHERE id = ? AND patient_id = ?");
            $stmt->bind_param("ii", $appointment_id, $patient_id);
            
            if ($stmt->execute()) {
                $message = "Appointment cancelled successfully!";
                
                // Update therapist status back to Available if necessary
                $therapist_id = $appointment['therapist_id'];
                $appointment_date = $appointment['date'];
                
                // Check if there are remaining appointments for this therapist on this date
                $check_remaining = $conn->prepare("
                    SELECT COUNT(*) as remaining 
                    FROM appointments 
                    WHERE therapist_id = ? AND date = ? 
                    AND status NOT IN ('Cancelled', 'Rescheduled')
                ");
                $check_remaining->bind_param("is", $therapist_id, $appointment_date);
                $check_remaining->execute();
                $remaining_result = $check_remaining->get_result();
                $remaining_row = $remaining_result->fetch_assoc();
                $check_remaining->close();
                
                // If no more appointments for this therapist on this date, update status to Available
                if ($remaining_row['remaining'] == 0) {
                    $update_status = $conn->prepare("UPDATE therapists SET status = 'Available' WHERE id = ? AND status = 'Busy'");
                    $update_status->bind_param("i", $therapist_id);
                    $update_status->execute();
                    $update_status->close();
                }
            } else {
                $error = "Failed to cancel appointment: " . $conn->error;
            }
            $stmt->close();
        } else {
            $error = "Invalid appointment or permission denied.";
            $check_stmt->close();
        }
    } elseif (isset($_POST['reschedule_appointment'])) {
        // Reschedule appointment
        $appointment_id = $conn->real_escape_string($_POST['appointment_id']);
        $new_date = $conn->real_escape_string($_POST['new_date']);
        $new_time = $conn->real_escape_string($_POST['new_time']);
        
        // Validate date format
        $date_obj = DateTime::createFromFormat('Y-m-d', $new_date);
        $time_obj = DateTime::createFromFormat('H:i', $new_time);
        
        if (!$date_obj || !$time_obj || $date_obj->format('Y-m-d') !== $new_date) {
            $error = "Invalid date or time format for rescheduling.";
        } 
        // Validate that date is in the future
        elseif ($new_date < date('Y-m-d') || ($new_date == date('Y-m-d') && $new_time <= date('H:i'))) {
            $error = "Reschedule must be for a future date and time.";
        }
        // Validate business hours (10 AM to 5 PM)
        elseif ($time_obj->format('H') < 10 || $time_obj->format('H') >= 17) {
            $error = "Appointments must be scheduled between 10:00 AM and 5:00 PM.";
        }
        else {
            // Get appointment details
            $check_stmt = $conn->prepare("SELECT id, therapist_id FROM appointments WHERE id = ? AND patient_id = ?");
            $check_stmt->bind_param("ii", $appointment_id, $patient_id);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result();
            
            if ($check_result->num_rows > 0) {
                $appointment = $check_result->fetch_assoc();
                $therapist_id = $appointment['therapist_id'];
                $check_stmt->close();
                
                // Check if therapist has another appointment at the same time
                $check_overlap = $conn->prepare("
                    SELECT id FROM appointments 
                    WHERE therapist_id = ? AND date = ? AND time = ? 
                    AND status NOT IN ('Cancelled', 'Rescheduled')
                    AND id != ?
                ");
                $check_overlap->bind_param("issi", $therapist_id, $new_date, $new_time, $appointment_id);
                $check_overlap->execute();
                $check_overlap->store_result();
                
                if ($check_overlap->num_rows > 0) {
                    $error = "The therapist already has an appointment at this time. Please select a different time.";
                    $check_overlap->close();
                } else {
                    $check_overlap->close();
                    
                    // Update appointment with new date and time
                    $stmt = $conn->prepare("UPDATE appointments SET date = ?, time = ?, status = 'Rescheduled' WHERE id = ? AND patient_id = ?");
                    $stmt->bind_param("ssii", $new_date, $new_time, $appointment_id, $patient_id);
                    
                    if ($stmt->execute()) {
                        $message = "Appointment rescheduled successfully!";
                    } else {
                        $error = "Failed to reschedule appointment: " . $conn->error;
                    }
                    $stmt->close();
                }
            } else {
                $error = "Invalid appointment or permission denied.";
                $check_stmt->close();
            }
        }
    }
}

// Get available therapists with optional specialization filter
$specialization_filter = isset($_GET['specialization']) ? $_GET['specialization'] : '';

$therapists = [];
if (!empty($specialization_filter)) {
    $stmt = $conn->prepare("
        SELECT id, first_name, last_name, specialization, consultation_fee, available_slots, status
        FROM therapists 
        WHERE status = 'Available' AND specialization = ?
        ORDER BY first_name, last_name
    ");
    $stmt->bind_param("s", $specialization_filter);
} else {
    $stmt = $conn->prepare("
        SELECT id, first_name, last_name, specialization, consultation_fee, available_slots, status
        FROM therapists 
        WHERE status = 'Available'
        ORDER BY first_name, last_name
    ");
}
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $therapists[] = $row;
}
$stmt->close();

// Get patient's appointments
$appointments = [];
$stmt = $conn->prepare("
    SELECT a.*, t.first_name as therapist_first_name, t.last_name as therapist_last_name,
           t.specialization, t.consultation_fee, t.available_slots
    FROM appointments a 
    JOIN therapists t ON a.therapist_id = t.id 
    WHERE a.patient_id = ? 
    ORDER BY a.date DESC, a.time DESC
");
$stmt->bind_param("i", $patient_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $appointments[] = $row;
}
$stmt->close();

// Create a variable to prevent navbar.php from starting a session again
$_SESSION['session_already_started'] = true;

// Clear any output buffering before including navbar
ob_end_flush();

// Include navbar
include_once __DIR__ . '/../pages/navbar.php';

// Function to get status color classes
function getStatusClasses($status) {
    $status_colors = [
        'Pending' => 'bg-blue-100 text-blue-800',
        'Scheduled' => 'bg-blue-100 text-blue-800',
        'Completed' => 'bg-teal-100 text-teal-800',
        'Confirmed' => 'bg-teal-100 text-teal-800',
        'Cancelled' => 'bg-red-100 text-red-800',
        'Rescheduled' => 'bg-indigo-100 text-indigo-800'
    ];
    
    return isset($status_colors[trim($status)]) ? $status_colors[trim($status)] : 'bg-slate-100 text-slate-800';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Appointments - TheraCare</title>
    <!-- styles are provided by Tailwind CDN below -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/js/all.min.js"></script>
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- Add Inter font -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script>
      tailwind.config = {
        theme: {
          extend: {
            fontFamily: {
              sans: ['Inter', 'sans-serif'],
            },
            colors: {
              primary: {
                50: '#f0f7ff',
                100: '#e0efff',
                200: '#bae0ff',
                300: '#7cc5ff',
                400: '#36a4ff',
                500: '#0087ff',
                600: '#0062d6',
                700: '#0050b0',
                800: '#004492',
                900: '#003a78',
              },
            }
          }
        }
      }
    </script>
    <style>
        [x-cloak] { display: none !important; }
        
        body {
            font-family: 'Inter', sans-serif;
        }
        
        .card-shadow {
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            transition: all 0.3s ease;
        }
        
        .card-shadow:hover {
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
        }
        
        .tab-active {
            border-bottom: 3px solid #0087ff;
            color: #0087ff;
            font-weight: 600;
        }
        
        .tab-inactive {
            border-bottom: 3px solid transparent;
            color: #6b7280;
        }
        
        .tab-inactive:hover {
            color: #4b5563;
            background-color: #f9fafb;
        }
        
        .input-focus {
            border-color: #0087ff;
            box-shadow: 0 0 0 3px rgba(0, 135, 255, 0.25);
        }

        .custom-gradient {
            background: linear-gradient(to right, #0050b0, #0087ff, #0050b0);
        }
    </style>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/alpinejs/3.10.3/cdn.min.js" defer></script>
</head>
<body class="bg-slate-50 font-sans">
    <div class="container mx-auto px-20 py-20 max-w-7xl">
        <!-- Header Section with dynamic content -->
        <div class="relative custom-gradient rounded-2xl shadow-2xl mb-8 overflow-hidden">
            <!-- Decorative elements -->
            <div class="absolute top-0 right-0 w-64 h-64 bg-white opacity-5 rounded-full -translate-y-1/2 translate-x-1/2"></div>
            <div class="absolute bottom-0 left-0 w-40 h-40 bg-white opacity-5 rounded-full translate-y-1/2 -translate-x-1/2"></div>
            
            <div class="relative px-10 py-12 text-white">
                <div class="flex items-center space-x-3 mb-2">
                    <div class="h-1 w-6 bg-primary-300 rounded"></div>
                    <span class="text-primary-200 uppercase text-sm font-semibold tracking-wider">Appointments</span>
                </div>
                
                <h1 class="text-4xl font-bold mb-3 text-white">Welcome, <?php echo isset($patient_info['first_name']) ? htmlspecialchars($patient_info['first_name']) : 'Patient'; ?></h1>
                <p class="text-primary-100 text-lg max-w-2xl">Manage your therapy appointments with our qualified professionals. Book new sessions, view or reschedule your existing appointments all in one place.</p>
            </div>
        </div>
        
        <!-- Alert Messages -->
        <?php if (!empty($message)): ?>
            <div class="mb-6 bg-teal-50 border-l-4 border-teal-500 p-4 rounded shadow-sm text-teal-700 animate-fade-in">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <svg class="h-5 w-5 text-teal-500" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
                        </svg>
                    </div>
                    <div class="ml-3">
                        <p class="text-sm font-medium"><?php echo $message; ?></p>
                    </div>
                </div>
            </div>
        <?php endif; ?>
        
        <?php if (!empty($error)): ?>
            <div class="mb-6 bg-red-50 border-l-4 border-red-500 p-4 rounded shadow-sm text-red-700 animate-fade-in">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <svg class="h-5 w-5 text-red-500" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"></path>
                        </svg>
                    </div>
                    <div class="ml-3">
                        <p class="text-sm font-medium"><?php echo $error; ?></p>
                    </div>
                </div>
            </div>
        <?php endif; ?>
        
        <div class="grid grid-cols-1 lg:grid-cols-4 gap-8">
             <!-- Left Column: Book Appointment -->
             <div class="lg:col-span-1">
                <div class="bg-white rounded-xl shadow-md overflow-hidden h-full transition-all card-shadow">
                    <div class="px-6 py-4 border-b border-slate-200 custom-gradient text-white">
                        <h2 class="text-lg font-medium flex items-center">
                            <svg class="w-5 h-5 mr-2 text-primary-200" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                            </svg>
                            Book New Appointment
                        </h2>
                    </div>
                
                    <div class="p-5">
                       <!-- Specialization Filter -->
<div class="mb-4">
    <form method="GET" action="" class="space-y-3">
        <div>
            <label for="specialization" class="block text-sm font-medium text-slate-600 mb-1.5">Filter by Specialization</label>
            <div class="relative rounded-lg border border-slate-200 bg-slate-50 hover:border-slate-300 focus-within:border-primary-500 focus-within:ring-1 focus-within:ring-primary-500 transition-all">
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                    <svg class="h-5 w-5 text-primary-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z"></path>
                    </svg>
                </div>
                <select name="specialization" id="specialization" class="block w-full rounded-lg bg-transparent border-0 py-2.5 pl-10 pr-10 text-slate-700 focus:outline-none appearance-none">
                    <option value="">All Specializations</option>
                    <?php foreach ($specializations as $spec): ?>
                        <option value="<?php echo $spec; ?>" <?php echo ($specialization_filter === $spec) ? 'selected' : ''; ?>>
                            <?php echo $spec; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none">
                    <svg class="h-5 w-5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 9l4-4 4 4m0 6l-4 4-4-4"></path>
                    </svg>
                </div>
            </div>
            <div class="flex justify-end mt-2">
                <button type="submit" class="py-1.5 px-3 bg-primary-100 text-primary-600 rounded-md hover:bg-primary-200 focus:outline-none focus:ring-2 focus:ring-primary-500 text-xs font-medium transition-colors">
                    Apply Filter
                </button>
            </div>
        </div>
    </form>
</div>
<div class="border-b border-slate-200 mb-4"></div>

<form method="POST" action="" class="space-y-4">
    <div>
        <label for="therapist_id" class="block text-sm font-medium text-slate-600 mb-1.5">Select Therapist</label>
        <div class="relative rounded-lg border border-slate-200 bg-slate-50 hover:border-slate-300 focus-within:border-primary-500 focus-within:ring-1 focus-within:ring-primary-500 transition-all">
            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                <svg class="h-5 w-5 text-primary-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                </svg>
            </div>
            <select name="therapist_id" id="therapist_id" class="block w-full rounded-lg bg-transparent border-0 py-2.5 pl-10 pr-10 text-slate-700 focus:outline-none appearance-none" required>
                <option value="">-- Select Therapist --</option>
                <?php foreach ($therapists as $therapist): ?>
                    <option value="<?php echo $therapist['id']; ?>">
                        <?php echo $therapist['first_name'] . ' ' . $therapist['last_name']; ?>
                        (<?php echo $therapist['specialization']; ?>)
                        <?php if ($therapist['consultation_fee']): ?>
                            - ₱<?php echo number_format($therapist['consultation_fee'], 2); ?>
                        <?php endif; ?>
                        <?php if ($therapist['available_slots']): ?>
                            - <?php echo $therapist['available_slots']; ?> slots available
                        <?php endif; ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none">
                <svg class="h-5 w-5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 9l4-4 4 4m0 6l-4 4-4-4"></path>
                </svg>
            </div>
        </div>
    </div>
    
    <!-- Phone Number Field - ADDED HERE -->
    <div>
        <label for="phone" class="block text-sm font-medium text-slate-600 mb-1.5">Phone Number</label>
        <div class="relative rounded-lg border border-slate-200 bg-slate-50 hover:border-slate-300 focus-within:border-primary-500 focus-within:ring-1 focus-within:ring-primary-500 transition-all">
            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                <svg class="h-5 w-5 text-primary-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"></path>
                </svg>
            </div>
            <input type="tel" name="phone" id="phone" class="block w-full rounded-lg bg-transparent border-0 py-2.5 pl-10 pr-4 text-slate-700 focus:outline-none" placeholder="Enter phone number" 
                <?php if (isset($patient) && $patient['phone']): ?>
                    value="<?php echo htmlspecialchars($patient['phone']); ?>"
                <?php endif; ?>
                required>
        </div>
    </div>
    
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-4">
        <div>
            <label for="date" class="block text-sm font-medium text-slate-600 mb-1.5">Date</label>
            <div class="relative rounded-lg border border-slate-200 bg-slate-50 hover:border-slate-300 focus-within:border-primary-500 focus-within:ring-1 focus-within:ring-primary-500 transition-all">
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                    <svg class="h-5 w-5 text-primary-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                    </svg>
                </div>
                <input type="date" name="date" id="date" class="block w-full rounded-lg bg-transparent border-0 py-2.5 pl-10 pr-4 text-slate-700 focus:outline-none appearance-none" required min="<?php echo date('Y-m-d'); ?>">
            </div>
        </div>
        
        <div>
            <label for="time" class="block text-sm font-medium text-slate-600 mb-1.5">Time</label>
            <div class="relative rounded-lg border border-slate-200 bg-slate-50 hover:border-slate-300 focus-within:border-primary-500 focus-within:ring-1 focus-within:ring-primary-500 transition-all">
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                    <svg class="h-5 w-5 text-primary-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
                <select name="time" id="time" class="block w-full rounded-lg bg-transparent border-0 py-2.5 pl-10 pr-10 text-slate-700 focus:outline-none appearance-none" required>
                    <option value="">-- Select Time --</option>
                    <?php 
                    // Generate time slots from 10am to 5pm every 30 minutes
                    $start_time = strtotime('10:00');
                    $end_time = strtotime('17:00');
                    $interval = 30 * 60; // 30 minutes in seconds
                    
                    for ($time = $start_time; $time <= $end_time; $time += $interval) {
                        $formatted_time = date('H:i', $time);
                        $display_time = date('g:i A', $time);
                        echo "<option value=\"$formatted_time\">$display_time</option>";
                    }
                    ?>
                </select>
                <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none">
                    <svg class="h-5 w-5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 9l4-4 4 4m0 6l-4 4-4-4"></path>
                    </svg>
                </div>
            </div>
        </div>
    </div>
    <p class="text-xs text-slate-500 -mt-2 mb-4">Hours: 10:00 AM - 5:00 PM</p>
    
    <div>
        <label for="visit_type" class="block text-sm font-medium text-slate-600 mb-1.5">Visit Type</label>
        <div class="relative rounded-lg border border-slate-200 bg-slate-50 hover:border-slate-300 focus-within:border-primary-500 focus-within:ring-1 focus-within:ring-primary-500 transition-all">
            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                <svg class="h-5 w-5 text-primary-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"></path>
                </svg>
            </div>
            <select name="visit_type" id="visit_type" class="block w-full rounded-lg bg-transparent border-0 py-2.5 pl-10 pr-10 text-slate-700 focus:outline-none appearance-none" required>
                <?php foreach ($visit_types as $type): ?>
                    <option value="<?php echo $type; ?>"><?php echo $type; ?></option>
                <?php endforeach; ?>
            </select>
            <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none">
                <svg class="h-5 w-5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 9l4-4 4 4m0 6l-4 4-4-4"></path>
                </svg>
            </div>
        </div>
    </div>
    
    <div>
        <label for="notes" class="block text-sm font-medium text-slate-600 mb-1.5">Notes (Optional)</label>
        <div class="relative rounded-lg border border-slate-200 bg-slate-50 hover:border-slate-300 focus-within:border-primary-500 focus-within:ring-1 focus-within:ring-primary-500 transition-all">
            <div class="absolute top-3 left-0 pl-3 flex items-start pointer-events-none">
                <svg class="h-5 w-5 text-primary-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                </svg>
            </div>
            <textarea name="notes" id="notes" class="block w-full rounded-lg bg-transparent border-0 py-2.5 pl-10 pr-4 text-slate-700 focus:outline-none" rows="2" placeholder="Add any specific concerns or questions..."></textarea>
        </div>
    </div>
    
    <button type="submit" name="book_appointment" class="w-full py-3 px-4 border-0 rounded-lg shadow-sm text-sm font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-colors mt-5 flex items-center justify-center">
        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
        </svg>
        Book Appointment
    </button>
</form>
                    </div>
                </div>
            </div>
            
            <!-- Right Column: Appointment List -->
            <div class="lg:col-span-3">
                <div class="bg-white rounded-xl shadow-md overflow-hidden h-full transition-all card-shadow">
                    <div class="px-6 py-5 border-b border-slate-200 bg-slate-50">
                        <h2 class="text-xl font-semibold text-slate-800 flex items-center">
                            <svg class="w-5 h-5 mr-2 text-primary-600" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                            </svg>
                            Your Appointments
                        </h2>
                    </div>
                    <div class="p-6">
                        <?php if (count($appointments) > 0): ?>
                            <div x-data="{ 
                                activeTab: 'upcoming', 
                                showReschedule: false, 
                                appointmentToReschedule: null,
                                appointmentDetails: {},
                                setAppointment(id, date, time) {
                                    this.appointmentToReschedule = id;
                                    this.appointmentDetails = {
                                        id: id,
                                        date: date,
                                        time: time
                                    };
                                    this.showReschedule = true;
                                }
                            }" class="mb-4">
                                <div class="flex border-b border-slate-200 mb-6 overflow-x-auto">
                                    <button 
                                        @click="activeTab = 'upcoming'" 
                                        :class="activeTab === 'upcoming' ? 'tab-active' : 'tab-inactive'"
                                        class="py-3 px-6 text-sm focus:outline-none whitespace-nowrap transition-all">
                                        <svg class="w-4 h-4 inline-block mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                                        </svg>
                                        Upcoming
                                    </button>
                                    <button 
                                        @click="activeTab = 'past'" 
                                        :class="activeTab === 'past' ? 'tab-active' : 'tab-inactive'"
                                        class="py-3 px-6 text-sm focus:outline-none whitespace-nowrap transition-all">
                                        <svg class="w-4 h-4 inline-block mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                        </svg>
                                        Past
                                    </button>
                                    <button 
                                        @click="activeTab = 'cancelled'" 
                                        :class="activeTab === 'cancelled' ? 'tab-active' : 'tab-inactive'"
                                        class="py-3 px-6 text-sm focus:outline-none whitespace-nowrap transition-all">
                                        <svg class="w-4 h-4 inline-block mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                                        </svg>
                                        Cancelled
                                    </button>
                                    <button 
                                        @click="activeTab = 'rescheduled'" 
                                        :class="activeTab === 'rescheduled' ? 'tab-active' : 'tab-inactive'"
                                        class="py-3 px-6 text-sm focus:outline-none whitespace-nowrap transition-all">
                                        <svg class="w-4 h-4 inline-block mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path>
                                        </svg>
                                        Rescheduled
                                    </button>
                                </div>
                                
                                <!-- Reschedule Modal -->
                                <div x-show="showReschedule" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50" x-cloak>
                                    <div class="bg-white rounded-xl p-6 max-w-md w-full mx-4 shadow-2xl" @click.away="showReschedule = false">
                                        <h3 class="text-lg font-semibold mb-4 text-slate-800">Reschedule Appointment</h3>
                                        <form method="POST" action="">
                                            <input type="hidden" name="appointment_id" x-bind:value="appointmentToReschedule">
                                            <div class="space-y-4">
                                                <div>
                                                    <label for="new_date" class="block text-sm font-medium text-slate-700 mb-1">New Date</label>
                                                    <div class="relative rounded-lg border border-slate-200 bg-slate-50 hover:border-slate-300 focus-within:border-primary-500 focus-within:ring-1 focus-within:ring-primary-500 transition-all">
                                                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                                            <svg class="h-5 w-5 text-primary-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                                                            </svg>
                                                        </div>
                                                        <input type="date" name="new_date" id="new_date" class="block w-full rounded-lg bg-transparent border-0 py-2.5 pl-10 pr-4 text-slate-700 focus:outline-none appearance-none" required min="<?php echo date('Y-m-d'); ?>">
                                                    </div>
                                                </div>
                                                <div>
                                                    <label for="new_time" class="block text-sm font-medium text-slate-700 mb-1">New Time</label>
                                                    <div class="relative rounded-lg border border-slate-200 bg-slate-50 hover:border-slate-300 focus-within:border-primary-500 focus-within:ring-1 focus-within:ring-primary-500 transition-all">
                                                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                                            <svg class="h-5 w-5 text-primary-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                                            </svg>
                                                        </div>
                                                        <select name="new_time" id="new_time" class="block w-full rounded-lg bg-transparent border-0 py-2.5 pl-10 pr-10 text-slate-700 focus:outline-none appearance-none" required>
                                                            <option value="">-- Select Time --</option>
                                                            <?php 
                                                            // Generate time slots from 10am to 5pm every 30 minutes
                                                            $start_time = strtotime('10:00');
                                                            $end_time = strtotime('17:00');
                                                            $interval = 30 * 60; // 30 minutes in seconds
                                                            
                                                            for ($time = $start_time; $time <= $end_time; $time += $interval) {
                                                                $formatted_time = date('H:i', $time);
                                                                $display_time = date('g:i A', $time);
                                                                echo "<option value=\"$formatted_time\">$display_time</option>";
                                                            }
                                                            ?>
                                                        </select>
                                                        <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none">
                                                            <svg class="h-5 w-5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 9l4-4 4 4m0 6l-4 4-4-4"></path>
                                                            </svg>
                                                        </div>
                                                    </div>
                                                    <p class="text-xs text-slate-500 mt-1">Hours: 10:00 AM - 5:00 PM</p>
                                                </div>
                                                <div class="flex justify-end space-x-3 mt-6">
                                                    <button type="button" @click="showReschedule = false" class="px-4 py-2 border border-slate-300 rounded-lg text-slate-700 bg-white hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-slate-500 transition-colors">
                                                        Cancel
                                                    </button>
                                                    <button type="submit" name="reschedule_appointment" class="px-4 py-2 border border-transparent rounded-lg shadow-sm text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-colors">
                                                        Reschedule
                                                    </button>
                                                </div>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                                
                                <!-- Upcoming Appointments -->
                                <div x-show="activeTab === 'upcoming'" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <?php 
                                    $today = date('Y-m-d');
                                    $hasUpcoming = false;
                                    foreach ($appointments as $appointment): 
                                        if ($appointment['date'] >= $today && $appointment['status'] !== 'Cancelled'):
                                            $hasUpcoming = true;
                                    ?>
                                        <div class="bg-white border border-slate-200 rounded-xl overflow-hidden shadow-sm hover:shadow transition-all" data-appointment-id="<?php echo $appointment['id']; ?>">
                                            <div class="px-5 py-4 border-b border-slate-100 bg-slate-50 flex justify-between items-center">
                                                <div class="flex items-center">
                                                    <div class="flex-shrink-0 mr-2">
                                                        <svg class="h-5 w-5 text-primary-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                                                        </svg>
                                                    </div>
                                                    <span class="text-sm font-medium text-slate-700">
                                                        <?php echo date('D, M d, Y', strtotime($appointment['date'])); ?>
                                                    </span>
                                                </div>
                                                <span class="status-badge inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo getStatusClasses($appointment['status']); ?>">
                                                    <?php echo $appointment['status']; ?>
                                                </span>
                                            </div>
                                            <div class="p-5">
                                                <div class="flex items-center mb-3">
                                                    <svg class="h-5 w-5 text-slate-400 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                                    </svg>
                                                    <span class="text-sm text-slate-600">
                                                        <?php echo date('h:i A', strtotime($appointment['time'])); ?>
                                                    </span>
                                                </div>
                                                
                                                <h3 class="text-lg font-medium text-slate-900 mb-2">
                                                    Dr. <?php echo $appointment['therapist_first_name'] . ' ' . $appointment['therapist_last_name']; ?>
                                                </h3>
                                                
                                                <div class="flex flex-wrap gap-2 mb-3">
                                                    <div class="flex items-center text-sm text-slate-600">
                                                        <svg class="h-4 w-4 text-primary-500 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z"></path>
                                                        </svg>
                                                        <?php echo $appointment['specialization']; ?>
                                                    </div>
                                                    
                                                    <div class="flex items-center text-sm text-slate-600">
                                                        <svg class="h-4 w-4 text-primary-500 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"></path>
                                                        </svg>
                                                        <?php echo $appointment['visit_type']; ?>
                                                    </div>
                                                    
                                                    <?php if ($appointment['consultation_fee']): ?>
                                                        <div class="flex items-center text-sm text-slate-600">
                                                            <svg class="h-4 w-4 text-primary-500 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                                            </svg>
                                                            ₱<?php echo number_format($appointment['consultation_fee'], 2); ?>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                                
                                                <?php if (!empty($appointment['notes'])): ?>
                                                <div class="mt-3 text-sm text-slate-600 bg-slate-50 p-3 rounded-lg border border-slate-100">
                                                    <p class="font-medium mb-1 text-slate-700">Notes:</p>
                                                    <p><?php echo nl2br(htmlspecialchars($appointment['notes'])); ?></p>
                                                </div>
                                                <?php endif; ?>
                                                
                                                <div class="mt-4 flex justify-end space-x-2">
                                                    <?php if ($appointment['status'] !== 'Completed'): ?>
                                                    <button 
                                                        type="button" 
                                                        @click="setAppointment(<?php echo $appointment['id']; ?>, '<?php echo $appointment['date']; ?>', '<?php echo $appointment['time']; ?>')" 
                                                        class="inline-flex items-center px-3 py-2 border border-primary-300 text-sm font-medium rounded-lg text-primary-700 bg-white hover:bg-primary-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-colors">
                                                        <svg class="h-4 w-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                                                        </svg>
                                                        Reschedule
                                                    </button>
                                                    <form method="POST" action="" onsubmit="return confirm('Are you sure you want to cancel this appointment?');">
                                                        <input type="hidden" name="appointment_id" value="<?php echo $appointment['id']; ?>">
                                                        <button type="submit" name="cancel_appointment" class="inline-flex items-center px-3 py-2 border border-red-300 text-sm font-medium rounded-lg text-red-700 bg-white hover:bg-red-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500 transition-colors">
                                                            <svg class="h-4 w-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                                                            </svg>
                                                            Cancel
                                                        </button>
                                                    </form>
                                                    <?php else: ?>
                                                    <span class="inline-flex items-center px-3 py-2 border border-teal-300 text-sm font-medium rounded-lg text-teal-700 bg-white">
                                                        <svg class="h-4 w-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                                                        </svg>
                                                        Completed
                                                    </span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                    <?php 
                                        endif; 
                                    endforeach; 
                                    if (!$hasUpcoming):
                                    ?>
                                        <div class="col-span-full text-center py-12 bg-slate-50 rounded-xl border border-slate-200">
                                            <div class="inline-block p-4 rounded-full bg-primary-100 text-primary-500 mb-4">
                                                <svg class="h-8 w-8" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path>
                                                </svg>
                                            </div>
                                            <h3 class="text-lg font-medium text-slate-800">No upcoming appointments</h3>
                                            <p class="mt-1 text-sm text-slate-500">Use the form to schedule your next session</p>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                
                                <!-- Past Appointments -->
                                <div x-show="activeTab === 'past'" x-cloak class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <?php 
                                    $hasPast = false;
                                    foreach ($appointments as $appointment): 
                                        if ($appointment['date'] < $today && $appointment['status'] !== 'Cancelled' && $appointment['status'] !== 'Rescheduled'):
                                            $hasPast = true;
                                    ?>
                                        <div class="bg-white border border-slate-200 rounded-xl overflow-hidden shadow-sm" data-appointment-id="<?php echo $appointment['id']; ?>">
                                            <div class="px-5 py-4 border-b border-slate-100 bg-slate-50 flex justify-between items-center">
                                                <div class="flex items-center">
                                                    <div class="flex-shrink-0 mr-2">
                                                        <svg class="h-5 w-5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                                                        </svg>
                                                    </div>
                                                    <span class="text-sm font-medium text-slate-700">
                                                        <?php echo date('D, M d, Y', strtotime($appointment['date'])); ?>
                                                    </span>
                                                </div>
                                                <span class="status-badge inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo getStatusClasses($appointment['status']); ?>">
                                                    <?php echo $appointment['status']; ?>
                                                </span>
                                            </div>
                                            <div class="p-5">
                                                <div class="flex items-center mb-3">
                                                    <svg class="h-5 w-5 text-slate-400 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                                    </svg>
                                                    <span class="text-sm text-slate-600">
                                                        <?php echo date('h:i A', strtotime($appointment['time'])); ?>
                                                    </span>
                                                </div>
                                                
                                                <h3 class="text-lg font-medium text-slate-900 mb-2">
                                                    Dr. <?php echo $appointment['therapist_first_name'] . ' ' . $appointment['therapist_last_name']; ?>
                                                </h3>
                                                
                                                <div class="flex flex-wrap gap-2 mb-3">
                                                    <div class="flex items-center text-sm text-slate-600">
                                                        <svg class="h-4 w-4 text-slate-400 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z"></path>
                                                        </svg>
                                                        <?php echo $appointment['specialization']; ?>
                                                    </div>
                                                    
                                                    <div class="flex items-center text-sm text-slate-600">
                                                        <svg class="h-4 w-4 text-slate-400 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"></path>
                                                        </svg>
                                                        <?php echo $appointment['visit_type']; ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    <?php 
                                        endif; 
                                    endforeach; 
                                    if (!$hasPast):
                                    ?>
                                        <div class="col-span-full text-center py-12 bg-slate-50 rounded-xl border border-slate-200">
                                            <div class="inline-block p-4 rounded-full bg-slate-200 text-slate-500 mb-4">
                                                <svg class="h-8 w-8" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                                </svg>
                                            </div>
                                            <h3 class="text-lg font-medium text-slate-800">No past appointments</h3>
                                            <p class="mt-1 text-sm text-slate-500">Your appointment history will appear here</p>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                
                                <!-- Cancelled Appointments -->
                                <div x-show="activeTab === 'cancelled'" x-cloak class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <?php 
                                    $hasCancelled = false;
                                    foreach ($appointments as $appointment): 
                                        if ($appointment['status'] === 'Cancelled'):
                                            $hasCancelled = true;
                                    ?>
                                        <div class="bg-white border border-slate-200 rounded-xl overflow-hidden shadow-sm opacity-80" data-appointment-id="<?php echo $appointment['id']; ?>">
                                            <div class="px-5 py-4 border-b border-slate-100 bg-slate-50 flex justify-between items-center">
                                                <div class="flex items-center">
                                                    <div class="flex-shrink-0 mr-2">
                                                        <svg class="h-5 w-5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                                                        </svg>
                                                    </div>
                                                    <span class="text-sm font-medium text-slate-700">
                                                        <?php echo date('D, M d, Y', strtotime($appointment['date'])); ?>
                                                    </span>
                                                </div>
                                                <span class="status-badge inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800">
                                                    Cancelled
                                                </span>
                                            </div>
                                            <div class="p-5">
                                                <div class="flex items-center mb-3">
                                                    <svg class="h-5 w-5 text-slate-400 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                                    </svg>
                                                    <span class="text-sm text-slate-600">
                                                        <?php echo date('h:i A', strtotime($appointment['time'])); ?>
                                                    </span>
                                                </div>
                                                
                                                <h3 class="text-lg font-medium text-slate-700 mb-2">
                                                    Dr. <?php echo $appointment['therapist_first_name'] . ' ' . $appointment['therapist_last_name']; ?>
                                                </h3>
                                                
                                                <div class="flex flex-wrap gap-2 mb-3">
                                                    <div class="flex items-center text-sm text-slate-500">
                                                        <svg class="h-4 w-4 text-slate-400 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z"></path>
                                                        </svg>
                                                        <?php echo $appointment['specialization']; ?>
                                                    </div>
                                                    
                                                    <div class="flex items-center text-sm text-slate-500">
                                                        <svg class="h-4 w-4 text-slate-400 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"></path>
                                                        </svg>
                                                        <?php echo $appointment['visit_type']; ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    <?php 
                                        endif; 
                                    endforeach; 
                                    if (!$hasCancelled):
                                    ?>
                                        <div class="col-span-full text-center py-12 bg-slate-50 rounded-xl border border-slate-200">
                                            <div class="inline-block p-4 rounded-full bg-slate-200 text-slate-500 mb-4">
                                                <svg class="h-8 w-8" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                                                </svg>
                                            </div>
                                            <h3 class="text-lg font-medium text-slate-800">No cancelled appointments</h3>
                                            <p class="mt-1 text-sm text-slate-500">Cancelled appointments will appear here</p>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <!-- Rescheduled Appointments -->
                                <div x-show="activeTab === 'rescheduled'" x-cloak class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <?php 
                                    $hasRescheduled = false;
                                    foreach ($appointments as $appointment): 
                                        if ($appointment['status'] === 'Rescheduled'):
                                            $hasRescheduled = true;
                                    ?>
                                        <div class="bg-white border border-slate-200 rounded-xl overflow-hidden shadow-sm" data-appointment-id="<?php echo $appointment['id']; ?>">
                                            <div class="px-5 py-4 border-b border-slate-100 bg-slate-50 flex justify-between items-center">
                                                <div class="flex items-center">
                                                    <div class="flex-shrink-0 mr-2">
                                                        <svg class="h-5 w-5 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                                                        </svg></div>
                                                    <span class="text-sm font-medium text-slate-700">
                                                        <?php echo date('D, M d, Y', strtotime($appointment['date'])); ?>
                                                    </span>
                                                </div>
                                                <span class="status-badge inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo getStatusClasses($appointment['status']); ?>">
                                                    <?php echo $appointment['status']; ?>
                                                </span>
                                            </div>
                                            <div class="p-5">
                                                <div class="flex items-center mb-3">
                                                    <svg class="h-5 w-5 text-slate-400 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                                    </svg>
                                                    <span class="text-sm text-slate-600">
                                                        <?php echo date('h:i A', strtotime($appointment['time'])); ?>
                                                    </span>
                                                </div>
                                                
                                                <h3 class="text-lg font-medium text-slate-900 mb-2">
                                                    Dr. <?php echo $appointment['therapist_first_name'] . ' ' . $appointment['therapist_last_name']; ?>
                                                </h3>
                                                
                                                <div class="flex flex-wrap gap-2 mb-3">
                                                    <div class="flex items-center text-sm text-slate-600">
                                                        <svg class="h-4 w-4 text-primary-500 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z"></path>
                                                        </svg>
                                                        <?php echo $appointment['specialization']; ?>
                                                    </div>
                                                    
                                                    <div class="flex items-center text-sm text-slate-600">
                                                        <svg class="h-4 w-4 text-primary-500 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"></path>
                                                        </svg>
                                                        <?php echo $appointment['visit_type']; ?>
                                                    </div>
                                                </div>
                                                
                                                <?php if (!empty($appointment['notes'])): ?>
                                                <div class="mt-3 text-sm text-slate-600 bg-slate-50 p-3 rounded-lg border border-slate-100">
                                                    <p class="font-medium mb-1 text-slate-700">Notes:</p>
                                                    <p><?php echo nl2br(htmlspecialchars($appointment['notes'])); ?></p>
                                                </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php 
                                        endif; 
                                    endforeach; 
                                    if (!$hasRescheduled):
                                    ?>
                                        <div class="col-span-full text-center py-12 bg-slate-50 rounded-xl border border-slate-200">
                                            <div class="inline-block p-4 rounded-full bg-slate-200 text-slate-500 mb-4">
                                                <svg class="h-8 w-8" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path>
                                                </svg>
                                            </div>
                                            <h3 class="text-lg font-medium text-slate-800">No rescheduled appointments</h3>
                                            <p class="mt-1 text-sm text-slate-500">Rescheduled appointments will appear here</p>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-16">
                                <div class="inline-block p-6 rounded-full bg-primary-100 text-primary-500 mb-6">
                                    <svg class="w-12 h-12" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path>
                                    </svg>
                                </div>
                                <h3 class="text-xl font-medium text-slate-900 mb-2">No appointments yet</h3>
                                <p class="mt-2 text-base text-slate-500 max-w-md mx-auto">
                                    Book your first appointment with one of our therapists to get started on your wellness journey.
                                </p>
                                <a href="#" class="mt-6 inline-flex items-center px-5 py-3 border border-transparent text-base font-medium rounded-lg shadow-sm text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-colors" onclick="document.getElementById('therapist_id').focus(); return false;">
                                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path>
                                    </svg>
                                    Book Now
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        // Automatically update specialization selection without needing to click Apply Filter
        const specializationSelect = document.getElementById('specialization');
        if (specializationSelect) {
            specializationSelect.addEventListener('change', function() {
                const selectedSpecialization = this.value;
                
                // Create a form and submit it to reload the page with the filter
                const form = document.createElement('form');
                form.method = 'GET';
                form.action = window.location.pathname;
                
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'specialization';
                input.value = selectedSpecialization;
                
                form.appendChild(input);
                document.body.appendChild(form);
                form.submit();
            });
        }

        // Auto-refresh appointment statuses every 30 seconds
        function refreshAppointmentStatuses() {
            const appointmentElements = document.querySelectorAll('[data-appointment-id]');
            if (appointmentElements.length > 0) {
                // Collect all appointment IDs
                const appointmentIds = Array.from(appointmentElements).map(el => el.dataset.appointmentId).join(',');
                
                // Create form data
                const formData = new FormData();
                formData.append('ajax_action', 'get_statuses');
                formData.append('appointment_ids', appointmentIds);
                
                // Send AJAX request
                fetch(window.location.href, {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.appointments) {
                        data.appointments.forEach(appointment => {
                            // Find all elements with this appointment ID
                            const elements = document.querySelectorAll(`[data-appointment-id="${appointment.id}"]`);
                            elements.forEach(element => {
                                // Update status badge
                                const statusBadge = element.querySelector('.status-badge');
                                if (statusBadge) {
                                    statusBadge.textContent = appointment.status;
                                    // Remove all existing status classes
                                    statusBadge.className = 'status-badge inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium';
                                    
                                    // Add new status class based on the status
                                    switch(appointment.status.trim()) {
                                        case 'Confirmed':
                                        case 'Completed':
                                            statusBadge.classList.add('bg-teal-100', 'text-teal-800');
                                            break;
                                        case 'Pending':
                                        case 'Scheduled':
                                            statusBadge.classList.add('bg-blue-100', 'text-blue-800');
                                            break;
                                        case 'Cancelled':
                                            statusBadge.classList.add('bg-red-100', 'text-red-800');
                                            break;
                                        case 'Rescheduled':
                                            statusBadge.classList.add('bg-indigo-100', 'text-indigo-800');
                                            break;
                                        default:
                                            statusBadge.classList.add('bg-slate-100', 'text-slate-800');
                                    }
                                }
                                
                                // Also handle tab changes if status has been updated
                                if (appointment.status === 'Cancelled' || appointment.status === 'Rescheduled') {
                                    // If we're on the upcoming tab, might need to move this to another tab
                                    const alpineData = Alpine.getElementData(document.querySelector('[x-data]'));
                                    if (alpineData && alpineData.activeTab === 'upcoming') {
                                        // Remove element with animation
                                        element.style.transition = 'all 0.5s ease';
                                        element.style.opacity = '0';
                                        setTimeout(() => {
                                            element.style.height = '0';
                                            element.style.overflow = 'hidden';
                                            element.style.marginBottom = '0';
                                            element.style.padding = '0';
                                        }, 500);
                                    }
                                }
                            });
                        });
                    }
                })
                .catch(error => {
                    console.error('Error refreshing appointment statuses:', error);
                });
            }
        }
        
        // Initial refresh and set interval
        refreshAppointmentStatuses();
        setInterval(refreshAppointmentStatuses, 30000); // 30 seconds
        
        // Initialize date fields with current date
        const dateInputs = document.querySelectorAll('input[type="date"]');
        const today = new Date().toISOString().split('T')[0];
        dateInputs.forEach(input => {
            if (!input.value) {
                input.value = today;
            }
        });
        
        // Add event listener for therapist selection
        const therapistSelect = document.getElementById('therapist_id');
        if (therapistSelect) {
            therapistSelect.addEventListener('change', function() {
                // Fetch therapist data and update available slots display
                const selectedOption = this.options[this.selectedIndex];
                const therapistId = this.value;
                
                if (therapistId) {
                    // You could add AJAX here to get more details about therapist availability
                    // For now, we'll just show a simple message
                    const therapistName = selectedOption.textContent.split('(')[0].trim();
                    console.log(`Selected ${therapistName}`);
                    
                    // You could display available slots for the selected date
                    // This would require another AJAX call to check the therapist's schedule
                }
            });
        }
        
        // Add event listener for date selection
        const dateInput = document.getElementById('date');
        if (dateInput) {
            dateInput.addEventListener('change', function() {
                const selectedDate = this.value;
                const therapistId = document.getElementById('therapist_id').value;
                
                if (therapistId && selectedDate) {
                    // Here you could make an AJAX call to check for available time slots
                    // on the selected date for the selected therapist
                    console.log(`Checking availability for date: ${selectedDate}`);
                    
                    // You could update the time dropdown based on available slots
                    // This would be more dynamic than static time options
                }
            });
        }
    });
    </script>
</body>
</html>
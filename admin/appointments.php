<?php
/**
 * Thera Care - Appointment Management System
 * 
 * This file handles the display and management of appointments through a calendar interface.
 * It processes AJAX requests for appointment creation, updating, and status changes.
 */

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Auth gate — must be authenticated and admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: /TheraCare/authentication/login.php');
    exit();
}

// Prevent browser from caching admin pages
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: Sat, 01 Jan 2000 00:00:00 GMT");

/**
 * Check if a therapist has available slots
 * 
 * @param mysqli $conn Database connection
 * @param int $therapist_id Therapist ID
 * @param int $appointment_id Current appointment ID (for updates, 0 for new appointments)
 * @return array [success, message]
 */
function checkTherapistAvailability($conn, $therapist_id, $appointment_id = 0) {
    // Get therapist's total available slots
    $query = "SELECT available_slots FROM therapists WHERE id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $therapist_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        return [false, "Therapist not found"];
    }
    
    $therapist = $result->fetch_assoc();
    $available_slots = $therapist['available_slots'];
    
    // Get count of therapist's active appointments
    // Exclude the current appointment if we're updating an existing one
    $query = "SELECT COUNT(*) as appointment_count FROM appointments 
              WHERE therapist_id = ? 
              AND status IN ('Pending', 'Scheduled', 'Rescheduled')";
    
    if ($appointment_id > 0) {
        $query .= " AND id != ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("ii", $therapist_id, $appointment_id);
    } else {
        $stmt = $conn->prepare($query);
        $stmt->bind_param("i", $therapist_id);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $appointment_count = $row['appointment_count'];
    
    // Check if therapist has available slots
    if ($appointment_count >= $available_slots) {
        return [false, "This therapist has no available slots. Please select another therapist or try a different date."];
    }
    
    return [true, "Therapist has available slots"];
}

/**
 * Check if a specific time slot is available for a therapist on a given date
 * 
 * @param mysqli $conn Database connection
 * @param int $therapist_id Therapist ID
 * @param string $date Appointment date (YYYY-MM-DD)
 * @param string $time Appointment time (HH:MM:SS)
 * @param int $appointment_id Current appointment ID (for updates, 0 for new appointments)
 * @return array [success, message]
 */
function checkTimeSlotAvailability($conn, $therapist_id, $date, $time, $appointment_id = 0) {
    // Check for overlapping appointments
    $query = "SELECT id FROM appointments 
              WHERE therapist_id = ? 
              AND date = ? 
              AND time = ?
              AND status IN ('Pending', 'Scheduled', 'Rescheduled')";
    
    // Exclude the current appointment if we're updating an existing one
    if ($appointment_id > 0) {
        $query .= " AND id != ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("issi", $therapist_id, $date, $time, $appointment_id);
    } else {
        $stmt = $conn->prepare($query);
        $stmt->bind_param("iss", $therapist_id, $date, $time);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        return [false, "This time slot is already booked. Please select another time."];
    }
    
    return [true, "Time slot is available"];
}

/**
 * Validate appointment availability
 * 
 * @param mysqli $conn Database connection
 * @param int $therapist_id Therapist ID
 * @param string $date Appointment date (YYYY-MM-DD)
 * @param string $time Appointment time (HH:MM:SS)
 * @param int $appointment_id Current appointment ID (for updates, 0 for new appointments)
 * @return array [success, message]
 */
function validateAppointment($conn, $therapist_id, $date, $time, $appointment_id = 0) {
    // First check therapist's overall availability
    list($slotsAvailable, $slotsMessage) = checkTherapistAvailability($conn, $therapist_id, $appointment_id);
    if (!$slotsAvailable) {
        return [false, $slotsMessage];
    }
    
    // Then check specific time slot availability
    list($timeAvailable, $timeMessage) = checkTimeSlotAvailability($conn, $therapist_id, $date, $time, $appointment_id);
    if (!$timeAvailable) {
        return [false, $timeMessage];
    }
    
    return [true, "Appointment slot is available"];
}

// AJAX Handler Section - Must be at the top before any output
if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_action'])) {
    // Include database connection
    $conn = mysqli_connect("localhost", "root", "", "theracare");
    
    // Check connection
    if (!$conn) {
        header('Content-Type: application/json');
        die(json_encode(['success' => false, 'message' => "Connection failed: " . mysqli_connect_error()]));
    }
    
    // Set content type for all AJAX responses
    header('Content-Type: application/json');
    
    // Handle different AJAX actions
    $action = $_POST['ajax_action'];
    
    if ($action === 'update_status' && isset($_POST['appointment_id']) && isset($_POST['status'])) {
        // Update appointment status
        $appointment_id = $conn->real_escape_string($_POST['appointment_id']);
        $status = $conn->real_escape_string($_POST['status']);
        
        // Validate status value
        $valid_statuses = ['Pending', 'Scheduled', 'Completed', 'Cancelled', 'Rescheduled'];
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
    else if ($action === 'check_availability') {
        // Get parameters
        $therapist_id = isset($_POST['therapist_id']) ? intval($_POST['therapist_id']) : 0;
        $appointment_date = isset($_POST['appointment_date']) ? $_POST['appointment_date'] : '';
        $appointment_time = isset($_POST['appointment_time']) ? $_POST['appointment_time'] : '';
        $appointment_id = isset($_POST['appointment_id']) ? intval($_POST['appointment_id']) : 0;
        
        // Validate parameters
        if (!$therapist_id || !$appointment_date || !$appointment_time) {
            echo json_encode([
                'success' => false, 
                'message' => 'Missing required parameters'
            ]);
            exit;
        }
        
        // Check availability
        list($isAvailable, $message) = validateAppointment(
            $conn, 
            $therapist_id, 
            $appointment_date, 
            $appointment_time, 
            $appointment_id
        );
        
        echo json_encode([
            'success' => $isAvailable,
            'message' => $message
        ]);
        
        exit;
    }
    else if ($action === 'get_appointment_details' && isset($_POST['appointment_id'])) {
        // Get detailed information for a specific appointment
        $appointment_id = $conn->real_escape_string($_POST['appointment_id']);
        
        $query = "SELECT a.*,
        p.first_name as patient_first_name, 
        p.last_name as patient_last_name, 
        p.email as patient_email, 
        p.phone as patient_phone, 
        p.treatment_needed as therapy_specialization,
        t.first_name as therapist_first_name, 
        t.last_name as therapist_last_name, 
        t.specialization as therapist_specialization
 FROM appointments a
 LEFT JOIN patients p ON a.patient_id = p.id
 LEFT JOIN therapists t ON a.therapist_id = t.id
 WHERE a.id = ?";
        
        $stmt = $conn->prepare($query);
        $stmt->bind_param("i", $appointment_id);
        
        if (!$stmt->execute()) {
            echo json_encode(['success' => false, 'message' => 'Failed to fetch appointment details: ' . $stmt->error]);
            exit;
        }
        
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            echo json_encode(['success' => false, 'message' => 'Appointment not found']);
            exit;
        }
        
        $appointment = $result->fetch_assoc();
        
        echo json_encode([
            'success' => true,
            'appointment' => $appointment
        ]);
        
        $stmt->close();
        exit;
    }
    else if ($action === 'save_appointment') {
        // Get form data
        $first_name = $conn->real_escape_string($_POST['first_name']);
        $last_name = $conn->real_escape_string($_POST['last_name']);
        $email = $conn->real_escape_string($_POST['email']);
        $phone = isset($_POST['phone']) ? $conn->real_escape_string($_POST['phone']) : null;
        $specialization = $conn->real_escape_string($_POST['specialization']);
        $therapist_id = $conn->real_escape_string($_POST['therapist_id']);
        $appointment_date = $conn->real_escape_string($_POST['appointment_date']);
        $appointment_time = $conn->real_escape_string($_POST['appointment_time']);
        $visit_type = $conn->real_escape_string($_POST['visit_type']);
        $notes = isset($_POST['notes']) ? $conn->real_escape_string($_POST['notes']) : null;
        $status = isset($_POST['status']) ? $conn->real_escape_string($_POST['status']) : 'Scheduled'; // Default status for new appointments
        
        // Check if this is an edit or new appointment
        $isEdit = isset($_POST['edit_mode']) && $_POST['edit_mode'] === 'true';
        $appointmentId = isset($_POST['edit_appointment_id']) ? intval($_POST['edit_appointment_id']) : null;
        
        // Begin transaction
        $conn->begin_transaction();
        
        try {
            // Validate appointment availability
            list($isAvailable, $validationMessage) = validateAppointment(
                $conn, 
                $therapist_id, 
                $appointment_date, 
                $appointment_time, 
                $appointmentId
            );
            
            if (!$isAvailable) {
                throw new Exception($validationMessage);
            }
            
            // Check if patient exists
            $stmt = $conn->prepare("SELECT id FROM patients WHERE email = ?");
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                // Patient exists
                $patient = $result->fetch_assoc();
                $patient_id = $patient['id'];
                
                // Update patient info
                $stmt = $conn->prepare("UPDATE patients SET first_name = ?, last_name = ?, phone = ?, treatment_needed = ? WHERE id = ?");
                $stmt->bind_param("ssssi", $first_name, $last_name, $phone, $specialization, $patient_id);
                $stmt->execute();
            } else {
                // Create new patient
                // First, check if user exists with this email
                $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
                $stmt->bind_param("s", $email);
                $stmt->execute();
                $result = $stmt->get_result();
                
                if ($result->num_rows > 0) {
                    // User exists
                    $user = $result->fetch_assoc();
                    $user_id = $user['id'];
                    
                    // Update user info
                    $stmt = $conn->prepare("UPDATE users SET first_name = ?, last_name = ? WHERE id = ?");
                    $stmt->bind_param("ssi", $first_name, $last_name, $user_id);
                    $stmt->execute();
                } else {
                    // Create new user
                    $password = password_hash(uniqid(), PASSWORD_DEFAULT); // Generate random password
                    $role = 'patient';
                    
                    $stmt = $conn->prepare("INSERT INTO users (email, password, first_name, last_name, role) VALUES (?, ?, ?, ?, ?)");
                    $stmt->bind_param("sssss", $email, $password, $first_name, $last_name, $role);
                    $stmt->execute();
                    $user_id = $conn->insert_id;
                }
                
                // Create patient record
                $stmt = $conn->prepare("INSERT INTO patients (id, email, first_name, last_name, phone, treatment_needed) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("isssss", $user_id, $email, $first_name, $last_name, $phone, $specialization);
                $stmt->execute();
                $patient_id = $user_id;
            }
            
            // Now handle the appointment
            if ($isEdit && $appointmentId) {
                // Update existing appointment
                $stmt = $conn->prepare("UPDATE appointments SET patient_id = ?, therapist_id = ?, date = ?, time = ?, visit_type = ?, notes = ?, status = ? WHERE id = ?");
                $stmt->bind_param("iisssssi", $patient_id, $therapist_id, $appointment_date, $appointment_time, $visit_type, $notes, $status, $appointmentId);
                $stmt->execute();
                $appointment_id = $appointmentId;
            } else {
                // Create new appointment
                $stmt = $conn->prepare("INSERT INTO appointments (patient_id, therapist_id, date, time, visit_type, notes, status) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("iisssss", $patient_id, $therapist_id, $appointment_date, $appointment_time, $visit_type, $notes, $status);
                $stmt->execute();
                $appointment_id = $conn->insert_id;
            }
            
            // Get therapist name
            $stmt = $conn->prepare("SELECT CONCAT(first_name, ' ', last_name) AS name, specialization FROM therapists WHERE id = ?");
            $stmt->bind_param("i", $therapist_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $therapist = $result->fetch_assoc();
            $therapist_name = $therapist['name'];
            $therapist_specialization = $therapist['specialization'];
            
            // Commit transaction
            $conn->commit();
            
            // Return success response
            echo json_encode([
                'success' => true,
                'message' => $isEdit ? 'Appointment updated successfully' : 'Appointment created successfully',
                'appointment_id' => $appointment_id,
                'patient_name' => "$first_name $last_name",
                'patient_email' => $email,
                'patient_phone' => $phone,
                'therapist_id' => $therapist_id,
                'therapist_name' => $therapist_name,
                'therapist_specialization' => $therapist_specialization,
                'specialization' => $specialization,
                'date' => $appointment_date,
                'time' => $appointment_time,
                'visit_type' => $visit_type,
                'notes' => $notes,
                'status' => $status
            ]);
        } catch (Exception $e) {
            // Rollback on error
            $conn->rollback();
            echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
        }
        
        exit;
    }
    
    // If we get here, the action was not recognized
    echo json_encode(['success' => false, 'message' => 'Invalid action']);
    exit;
}

// Set timezone to ensure correct date
date_default_timezone_set('Asia/Manila'); // Philippines timezone

// Get current month and year - force to current date if viewing today's calendar
if (!isset($_GET['month']) && !isset($_GET['year'])) {
    $month = date('n');
    $year = date('Y');
} else {
    $month = isset($_GET['month']) ? intval($_GET['month']) : date('n');
    $year = isset($_GET['year']) ? intval($_GET['year']) : date('Y');
}

// Store current day information for highlighting today
$currentDay = date('j');
$currentMonth = date('n');
$currentYear = date('Y');

// Display today's date in the subtitle
$todayFormatted = date('l, F j, Y');

// Fetch available therapists and their specializations
$conn = mysqli_connect("localhost", "root", "", "theracare");
if (!$conn) {
    die("Connection failed: " . mysqli_connect_error());
}

// Get all available therapists
$therapistQuery = "SELECT id, first_name, last_name, specialization, consultation_fee 
                  FROM therapists 
                  WHERE status = 'Available'
                  ORDER BY specialization, last_name, first_name";
$therapistResult = mysqli_query($conn, $therapistQuery);

// Array to store therapists and their specializations
$therapists = [];
$availableSpecializations = [];

if ($therapistResult && mysqli_num_rows($therapistResult) > 0) {
    while($row = mysqli_fetch_assoc($therapistResult)) {
        $therapists[] = $row;
        
        // Create array of unique specializations that have therapists
        if (!in_array($row['specialization'], $availableSpecializations) && !empty($row['specialization'])) {
            $availableSpecializations[] = $row['specialization'];
        }
    }
}

// Sort specializations alphabetically
sort($availableSpecializations);
?>

<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <!-- Required Meta Tags -->
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <meta name="description" content="Thera Care - Appointment Management System">
    <title>Thera Care - Appointments</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script>
    tailwind.config = {
        theme: {
            extend: {
                fontFamily: {
                    'inter': ['Inter', 'sans-serif']
                }
            }
        }
    }
    </script>
    
    <!-- Favicon -->
    <link rel="shortcut icon" href="../../favicon.ico">
    
    <!-- SF Pro Display from Apple (CDN) -->
    <link href="https://fonts.cdnfonts.com/css/sf-pro-display" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Theme Check -->
    <script>
        const html = document.querySelector('html');
        const isLightOrAuto = localStorage.getItem('hs_theme') === 'light' || (localStorage.getItem('hs_theme') === 'auto' && !window.matchMedia('(prefers-color-scheme: dark)').matches);
        const isDarkOrAuto = localStorage.getItem('hs_theme') === 'dark' || (localStorage.getItem('hs_theme') === 'auto' && window.matchMedia('(prefers-color-scheme: dark)').matches);

        if (isLightOrAuto && html.classList.contains('dark')) html.classList.remove('dark');
        else if (isDarkOrAuto && html.classList.contains('light')) html.classList.remove('light');
        else if (isDarkOrAuto && !html.classList.contains('dark')) html.classList.add('dark');
        else if (isLightOrAuto && !html.classList.contains('light')) html.classList.add('light');
    </script>
    
    <!-- Custom CSS -->
    <style>
        :root {
            --primary: #0070F3;
            --primary-dark: #0058C9;
            --success: #10b981;
            --danger: #ef4444;
            --warning: #f59e0b;
            --info: #3b82f6;
        }
        
        body {
            font-family: 'SF Pro Display', -apple-system, BlinkMacSystemFont, system-ui, sans-serif;
            background-color: #ffffff;
            -webkit-font-smoothing: antialiased;
        }
        
        .ios-card {
            border-radius: 16px;
            box-shadow: 0 4px 24px rgba(0, 0, 0, 0.06);
        }
        
        .ios-input {
            border-radius: 12px;
            font-size: 15px;
            padding: 12px 16px;
            border: 1px solid #e2e8f0;
        }
        
        .ios-input:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 4px rgba(0, 113, 243, 0.15);
        }
        
        .ios-badge {
            border-radius: 12px;
            font-weight: 500;
            font-size: 12px;
            padding: 4px 12px;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        
        .custom-scrollbar::-webkit-scrollbar {
            width: 4px;
        }
        
        .custom-scrollbar::-webkit-scrollbar-track {
            background: rgba(229, 231, 235, 0.5);
            border-radius: 10px;
        }
        
        .custom-scrollbar::-webkit-scrollbar-thumb {
            background: rgba(156, 163, 175, 0.7);
            border-radius: 10px;
        }
        
        .custom-scrollbar::-webkit-scrollbar-thumb:hover {
            background: rgba(107, 114, 128, 0.8);
        }
        
        .appointment-card {
            transition: none;
        }
        
        /* Notification styles */
        #validationMessages {
            z-index: 9999;
        }

        #validationMessages > div {
            opacity: 1;
            transform: translateY(0);
            max-width: 400px;
        }
        
        /* Modal animation - simplified */
        .modal-enter {
            opacity: 0;
        }
        
        .modal-enter-active {
            opacity: 1;
            transition: opacity 200ms ease-out;
        }
    </style>
</head>

<body class="font-inter bg-white min-h-screen">
    <!-- Sidebar -->
    <?php include 'sidebar.php'; ?>
    <!-- End Sidebar -->
    
    <!-- Improved Header -->
    <header class="sticky top-0 inset-x-0 z-50 w-full bg-white border-b border-gray-200 shadow-sm transition-none lg:ps-64">
        <nav class="mx-auto w-full px-4 sm:px-6 md:px-8 py-3">
            <div class="flex items-center justify-between">
                <!-- Page Title and Description -->
                <div class="flex-1 min-w-0">
                    <h1 class="text-xl font-semibold text-slate-800 truncate">
                        Appointments 
                    </h1>
                    <p class="text-sm text-slate-500 mt-1 hidden sm:block">
                        Manage patient appointments and schedule
                    </p>
                </div>

                <!-- Right Side Actions -->
                <div class="flex items-center gap-2 sm:gap-3">
                    <!-- Search Toggle (Mobile) -->
                    <button type="button" class="p-2 text-slate-500 hover:bg-slate-100 rounded-full transition-colors lg:hidden">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                        <span class="sr-only">Search</span>
                    </button>

                    <!-- Notification Button -->
                    <div class="relative">
                        <button type="button" class="p-2 text-slate-500 hover:bg-slate-100 rounded-full transition-colors relative">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                            </svg>
                            <!-- Notification Indicator -->
                            <span class="absolute top-1.5 right-1.5 block h-2 w-2 rounded-full bg-red-500 ring-2 ring-white"></span>
                            <span class="sr-only">Notifications</span>
                        </button>
                    </div>

                    <!-- User Dropdown -->
                    <div class="relative inline-flex">
                        <button id="user-dropdown" type="button" class="flex items-center gap-x-2 rounded-full border-2 border-gray-200 p-1 text-slate-700 transition-none">
                            <img class="size-8 rounded-full object-cover" src="https://images.unsplash.com/photo-1568602471122-7832951cc4c5?ixlib=rb-4.0.3&ixid=MnwxMjA3fDB8MHxwaG90by1wYWdlfHx8fGVufDB8fHx8&auto=format&fit=facearea&facepad=2&w=320&h=320&q=80" alt="User avatar">
                            <span class="hidden md:inline-flex font-medium text-sm">Admin</span>
                        </button>
                    </div>
                </div>
            </div>
        </nav>
    </header>
    <!-- End Header -->

    <!-- Main Content -->
    <div class="w-full lg:ps-64">
        <div class="p-4 sm:p-6 md:p-8 max-w-7xl mx-auto">
            
            <?php
            // Get current month and year
            $month = isset($_GET['month']) ? intval($_GET['month']) : date('n');
            $year = isset($_GET['year']) ? intval($_GET['year']) : date('Y');
            ?>
            
            <!-- Calendar -->
            <div class="ios-card bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 overflow-hidden">
                <!-- Header -->
                <div class="px-6 py-5 border-b border-slate-200 bg-white">
                    <div class="flex flex-wrap items-center justify-between gap-4">
                        <!-- Left side - Title and subtitle -->
                        <div>
                            <h2 class="text-xl font-semibold text-slate-800">
                                Appointments Calendar
                            </h2>
                            <p class="text-sm text-slate-500 mt-1">
                                View and manage therapy appointments
                            </p>
                        </div>
                        
                        <!-- Right side - Actions -->
                        <div class="flex flex-wrap items-center gap-3">
                            <a href="?month=<?php echo $month == 1 ? 12 : $month - 1; ?>&year=<?php echo $month == 1 ? $year - 1 : $year; ?>" class="py-2 px-3 inline-flex items-center gap-x-2 text-sm font-medium rounded-lg border border-slate-200 bg-white text-slate-800 shadow-sm transition-none">
                                <i class="fa-solid fa-chevron-left size-4"></i>
                                <span>Previous</span>
                            </a>
                            
                            <span class="text-base font-semibold text-slate-800 bg-white py-2 px-4 rounded-lg shadow-sm border border-slate-200">
                                <?php echo date('F Y', mktime(0, 0, 0, $month, 1, $year)); ?>
                            </span>
                            
                            <a href="?month=<?php echo $month == 12 ? 1 : $month + 1; ?>&year=<?php echo $month == 12 ? $year + 1 : $year; ?>" class="py-2 px-3 inline-flex items-center gap-x-2 text-sm font-medium rounded-lg border border-slate-200 bg-white text-slate-800 shadow-sm transition-none">
                                <span>Next</span>
                                <i class="fa-solid fa-chevron-right size-4"></i>
                            </a>
                            
                            <a class="py-2 px-3 inline-flex items-center gap-x-2 text-sm font-medium rounded-lg border border-transparent bg-blue-600 text-white shadow-md transition-none" href="javascript:void(0);" onclick="openAppointmentModal(event)">
                                <i class="fa-solid fa-plus size-4"></i>
                                <span>Add Appointment</span>
                            </a>
                        </div>
                    </div>
                </div>
                <!-- End Header -->

                <!-- Calendar Grid - Adjusted to fit viewport better -->
                <div class="p-4 md:p-6">
                    <!-- Days of the week -->
                    <div class="grid grid-cols-7 gap-1 mb-2">
                        <?php
                        $days = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
                        foreach ($days as $day) {
                            echo '<div class="text-center font-semibold text-sm py-2 text-slate-700 dark:text-slate-300 bg-slate-100 dark:bg-slate-800 rounded">' . $day . '</div>';
                        }
                        ?>
                    </div>
                    
                    <!-- Calendar dates -->
                    <div class="grid grid-cols-7 gap-1">
                        <?php
                        // Database connection
                        $conn = mysqli_connect("localhost", "root", "", "theracare");
                        
                        // Check connection
                        if (!$conn) {
                            die("Connection failed: " . mysqli_connect_error());
                        }
                        
                        // Get the first day of the month
                        $firstDayOfMonth = mktime(0, 0, 0, $month, 1, $year);
                        $numberDays = date('t', $firstDayOfMonth);
                        $dateComponents = getdate($firstDayOfMonth);
                        $monthName = $dateComponents['month'];
                        $dayOfWeek = $dateComponents['wday'];
                        
                        // Create calendar cells for days before the start of month
                        for ($i = 0; $i < $dayOfWeek; $i++) {
                            echo '<div class="h-24 p-1 border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/50 rounded-lg opacity-50"></div>';
                        }
                        
                        // Fetch appointments for this month
                        $startDate = "$year-$month-01";
                        $endDate = "$year-$month-$numberDays";

                        // Using your actual table structure
                        $sql = "SELECT a.id, a.date, a.time, a.status, a.patient_id, a.therapist_id, a.visit_type, a.notes,
                              CONCAT(p.first_name, ' ', p.last_name) AS patient_name, 
                              CONCAT(t.first_name, ' ', t.last_name) AS therapist_name,
                              t.specialization AS therapist_specialization
                              FROM appointments a
                              LEFT JOIN patients p ON a.patient_id = p.id
                              LEFT JOIN therapists t ON a.therapist_id = t.id
                              WHERE a.date BETWEEN '$startDate' AND '$endDate'";

                        $result = mysqli_query($conn, $sql);

                        // Create array of appointments indexed by day
                        $appointments = [];
                        if ($result && mysqli_num_rows($result) > 0) {
                            while($row = mysqli_fetch_assoc($result)) {
                                $day = date('j', strtotime($row['date']));
                                if (!isset($appointments[$day])) {
                                    $appointments[$day] = [];
                                }
                                $appointments[$day][] = $row;
                            }
                        }
                        
                        // Create calendar cells for days of the month
                        for ($i = 1; $i <= $numberDays; $i++) {
                            $isToday = ($i == date('j') && $month == date('n') && $year == date('Y'));
                            $todayClass = $isToday ? 'ring-2 ring-blue-500 dark:ring-blue-400 bg-blue-50 dark:bg-blue-900/20' : 'hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors duration-200';
                            $dayNumberClass = $isToday ? 'bg-blue-500 text-white' : 'bg-slate-100 dark:bg-slate-700 text-slate-800 dark:text-slate-200';
                            
                            echo '<div class="h-24 p-1 border border-slate-200 dark:border-slate-700 rounded-lg ' . $todayClass . ' overflow-hidden group">';
                            echo '<div class="font-medium text-sm mb-1 w-6 h-6 flex items-center justify-center rounded-full ' . $dayNumberClass . '">' . $i . '</div>';
                            
                            // Display appointments for this day
                            if (isset($appointments[$i])) {
                                echo '<div class="space-y-1 overflow-y-auto max-h-16 custom-scrollbar">';
                                foreach ($appointments[$i] as $appointment) {
                                    // Determine status color
                                    $statusColor = '';
                                    $statusIcon = '';
                                    switch($appointment['status'] ?? 'Scheduled') {
                                        case 'Pending':
                                            $statusColor = 'bg-yellow-100 text-yellow-800 dark:bg-yellow-800/30 dark:text-yellow-400 border-l-4 border-yellow-500';
                                            $statusIcon = '<i class="fa-solid fa-clock size-3"></i>';
                                            break;
                                        case 'Scheduled':
                                            $statusColor = 'bg-blue-100 text-blue-800 dark:bg-blue-800/30 dark:text-blue-400 border-l-4 border-blue-500';
                                            $statusIcon = '<i class="fa-solid fa-calendar-check size-3"></i>';
                                            break;
                                        case 'Completed':
                                            $statusColor = 'bg-green-100 text-green-800 dark:bg-green-800/30 dark:text-green-400 border-l-4 border-green-500';
                                            $statusIcon = '<i class="fa-solid fa-check size-3"></i>';
                                            break;
                                        case 'Cancelled':
                                            $statusColor = 'bg-red-100 text-red-800 dark:bg-red-800/30 dark:text-red-400 border-l-4 border-red-500';
                                            $statusIcon = '<i class="fa-solid fa-times size-3"></i>';
                                            break;
                                        case 'Rescheduled':
                                            $statusColor = 'bg-purple-100 text-purple-800 dark:bg-purple-800/30 dark:text-purple-400 border-l-4 border-purple-500';
                                            $statusIcon = '<i class="fa-solid fa-rotate size-3"></i>';
                                            break;
                                    }
                                
                                    $time = isset($appointment['time']) ? date('H:i', strtotime($appointment['time'])) : '';
                                    $patientName = $appointment['patient_name'] ?? 'Unknown Patient';
                                    $therapistName = $appointment['therapist_name'] ?? 'Unassigned';
                                    $appointmentId = $appointment['id'] ?? '';
                                    $visitType = $appointment['visit_type'] ?? '';
                                    $notes = $appointment['notes'] ?? '';
                                    
                                    // Check if this is an emergency appointment
                                    $isEmergency = ($visitType === 'Emergency');
                                    $emergencyClass = $isEmergency ? 'border-r-4 border-red-500 animate-pulse' : '';
                                    
                                    // Create data attributes for all the appointment details
                                    echo '<div class="appointment-card p-1 text-xs rounded ' . $statusColor . ' ' . $emergencyClass . ' truncate shadow-sm hover:shadow-md transition-shadow duration-200 cursor-pointer relative" 
                                        data-appointment-id="' . $appointmentId . '"
                                        data-patient-name="' . htmlspecialchars($patientName) . '"
                                        data-therapist-name="' . htmlspecialchars($therapistName) . '"
                                        data-therapist-id="' . $appointment['therapist_id'] . '"
                                        data-therapist-specialization="' . htmlspecialchars($appointment['therapist_specialization']) . '"
                                        data-status="' . ($appointment['status'] ?? 'Scheduled') . '"
                                        data-time="' . $time . '"
                                        data-date="' . ($appointment['date'] ?? '') . '"
                                        data-visit-type="' . htmlspecialchars($visitType) . '"
                                        data-notes="' . htmlspecialchars($notes) . '"
                                        onclick="showAppointmentDetails(this)"
                                        onmouseover="showAppointmentTooltip(this)"
                                        onmouseout="hideAppointmentTooltip()">';
                                    
                                    echo '<div class="flex items-center gap-1">';
                                    echo $statusIcon;
                                    echo '<span class="font-semibold">' . $time . '</span>';
                                    
                                    // Add emergency indicator
                                    if ($isEmergency) {
                                        echo '<span class="inline-flex items-center justify-center w-4 h-4 ml-auto bg-red-600 text-white rounded-full" title="Emergency">
                                                <i class="fa-solid fa-exclamation text-[8px]"></i>
                                             </span>';
                                    }
                                    
                                    echo '</div>';
                                    echo '</div>';
                                }
                                echo '</div>';
                            } else {
                                // Add a subtle "add" button that appears on hover for empty days
                                echo '<div class="hidden group-hover:flex justify-center items-center h-12 opacity-30 hover:opacity-100 transition-opacity">';
                                echo '<button class="w-8 h-8 rounded-full bg-slate-200 dark:bg-slate-700 flex items-center justify-center ios-btn" onclick="openAppointmentModal(event, \''. $year .'-'. sprintf('%02d', $month) .'-'. sprintf('%02d', $i) .'\')">';
                                echo '<i class="fa-solid fa-plus text-slate-600 dark:text-slate-300"></i>';
                                echo '</button>';
                                echo '</div>';
                            }
                            
                            echo '</div>';
                            
                            // Start a new row if it's the end of the week
                            if (($i + $dayOfWeek) % 7 == 0 && $i < $numberDays) {
                                echo '</div><div class="grid grid-cols-7 gap-1">';
                            }
                        }
                        
                        // Fill in empty cells at the end
                        $totalCells = $dayOfWeek + $numberDays;
                        $remainingCells = 7 - ($totalCells % 7);
                        if ($remainingCells < 7) {
                            for ($i = 0; $i < $remainingCells; $i++) {
                                echo '<div class="h-24 p-1 border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/50 rounded-lg opacity-50"></div>';
                            }
                        }
                        
                        mysqli_close($conn);
                        ?>
                    </div>
                </div>
                <!-- End Calendar Grid -->

                <!-- Improved Appointment Modal -->
                <div id="appointmentModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black bg-opacity-50 hidden">
                    <div class="bg-white dark:bg-slate-800 rounded-lg shadow-xl w-full max-w-md mx-4 max-h-[85vh] overflow-y-auto modal-enter">
                        <div class="p-3 border-b border-slate-200 dark:border-slate-700 sticky top-0 bg-white dark:bg-slate-800 z-10">
                            <div class="flex justify-between items-center">
                                <div>
                                    <h2 class="text-lg font-semibold text-slate-800 dark:text-white" id="modalTitle">Book New Appointment</h2>
                                    <p class="text-xs text-slate-500 dark:text-slate-400">Selected: <span id="displaySelectedDate" class="font-medium text-blue-600 dark:text-blue-400"></span></p>
                                </div>
                                <button type="button" onclick="closeAppointmentModal()" class="text-slate-500 hover:text-slate-700 dark:text-slate-300 dark:hover:text-white">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                                    </svg>
                                </button>
                            </div>
                        </div>
                        
                        <form id="appointmentForm" class="p-4" method="POST" action="#">
                            <input type="hidden" name="selected_date" id="selectedDate">
                            <input type="hidden" name="patient_id" id="patientId" value="<?php echo isset($_SESSION['user_id']) ? $_SESSION['user_id'] : ''; ?>">
                            <input type="hidden" name="edit_mode" id="editMode" value="false">
                            <input type="hidden" name="edit_appointment_id" id="editAppointmentId" value="">
                            
                            <div class="space-y-3">
                                <!-- Simplified form with sections instead of tabs -->
                                <div class="space-y-3">
                                    <h3 class="text-sm font-semibold text-slate-800 dark:text-white border-b pb-2 border-slate-200 dark:border-slate-700">
                                        Patient Information
                                    </h3>
                                    
                                    <div class="grid grid-cols-2 gap-3">
                                        <div>
                                            <label for="first_name" class="block text-xs font-medium text-slate-700 dark:text-slate-300">First Name*</label>
                                            <input type="text" name="first_name" id="first_name" required 
                                                class="w-full px-3 py-1.5 border border-slate-300 dark:border-slate-600 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 dark:bg-slate-700 dark:text-white text-sm">
                                        </div>
                                        <div>
                                            <label for="last_name" class="block text-xs font-medium text-slate-700 dark:text-slate-300">Last Name*</label>
                                            <input type="text" name="last_name" id="last_name" required 
                                                class="w-full px-3 py-1.5 border border-slate-300 dark:border-slate-600 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 dark:bg-slate-700 dark:text-white text-sm">
                                        </div>
                                    </div>
                                    
                                    <div class="grid grid-cols-2 gap-3">
    <div>
        <label for="email" class="block text-xs font-medium text-slate-700 dark:text-slate-300">Email*</label>
        <input type="email" name="email" id="email" required
               class="w-full px-3 py-1.5 border border-slate-300 dark:border-slate-600 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 dark:bg-slate-700 dark:text-white text-sm">
    </div>
    <div>
        <label for="phone" class="block text-xs font-medium text-slate-700 dark:text-slate-300">Phone</label>
        <input type="tel" name="phone" id="phone"
               class="w-full px-3 py-1.5 border border-slate-300 dark:border-slate-600 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 dark:bg-slate-700 dark:text-white text-sm">
    </div>
</div>
                                </div>
                                
                                <div class="space-y-3">
                                    <h3 class="text-sm font-semibold text-slate-800 dark:text-white border-b pb-2 border-slate-200 dark:border-slate-700">
                                        Appointment Details
                                    </h3>
                                    
                                    <div>
                                        <label for="specialization" class="block text-xs font-medium text-slate-700 dark:text-slate-300">Therapy Specialization*</label>
                                        <select name="specialization" id="specialization" <?php echo !empty($availableSpecializations) ? 'required' : ''; ?> onchange="updateTherapistOptions()"
    class="w-full px-3 py-1.5 border border-slate-300 dark:border-slate-600 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 dark:bg-slate-700 dark:text-white text-sm">
    <option value="">Select Specialization</option>
    <?php
    foreach ($availableSpecializations as $specialization) {
        echo '<option value="' . htmlspecialchars($specialization) . '">' . htmlspecialchars($specialization) . '</option>';
    }
    ?>
</select>
                                    </div>
                                    
                                    <div>
                                        <label for="therapist" class="block text-xs font-medium text-slate-700 dark:text-slate-300">Select Therapist*</label>
                                        <select name="therapist_id" id="therapist" required onchange="updateConsultationFee()"
                                            class="w-full px-3 py-1.5 border border-slate-300 dark:border-slate-600 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 dark:bg-slate-700 dark:text-white text-sm">
                                            <option value="">Select Therapist</option>
                                            <?php
                                            // Generate therapist options
                                            foreach ($therapists as $therapist) {
                                                echo '<option value="' . $therapist['id'] . '" data-specialization="' . htmlspecialchars($therapist['specialization']) . '" data-fee="' . htmlspecialchars($therapist['consultation_fee'] ?? 0) . '">' . 
                                                     htmlspecialchars($therapist['first_name'] . ' ' . $therapist['last_name']) . ' - ' . 
                                                     htmlspecialchars($therapist['specialization']) . 
                                                     (isset($therapist['consultation_fee']) ? ' (₱' . htmlspecialchars($therapist['consultation_fee']) . ')' : '') . 
                                                     '</option>';
                                            }
                                            ?>
                                        </select>
                                    </div>
                                    
                                    <div class="grid grid-cols-2 gap-3">
                                        <div>
                                            <label for="appointment_date" class="block text-xs font-medium text-slate-700 dark:text-slate-300">Date*</label>
                                            <input type="date" name="appointment_date" id="appointment_date" required 
                                                class="w-full px-3 py-1.5 border border-slate-300 dark:border-slate-600 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 dark:bg-slate-700 dark:text-white text-sm">
                                        </div>
                                        <div>
                                            <label for="appointment_time" class="block text-xs font-medium text-slate-700 dark:text-slate-300">Time*</label>
                                            <select name="appointment_time" id="appointment_time" required 
                                                class="w-full px-3 py-1.5 border border-slate-300 dark:border-slate-600 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 dark:bg-slate-700 dark:text-white text-sm">
                                                <option value="">Select Time</option>
                                                <option value="10:00">10:00 AM</option>
                                                <option value="10:30">10:30 AM</option>
                                                <option value="11:00">11:00 AM</option>
                                                <option value="11:30">11:30 AM</option>
                                                <option value="12:00">12:00 PM</option>
                                                <option value="12:30">12:30 PM</option>
                                                <option value="13:00">1:00 PM</option>
                                                <option value="13:30">1:30 PM</option>
                                                <option value="14:00">2:00 PM</option>
                                                <option value="14:30">2:30 PM</option>
                                                <option value="15:00">3:00 PM</option>
                                                <option value="15:30">3:30 PM</option>
                                                <option value="16:00">4:00 PM</option>
                                                <option value="16:30">4:30 PM</option>
                                                <option value="17:00">5:00 PM</option>
                                            </select>
                                            <p class="text-xs text-slate-500 mt-1">Business hours: 10:00 AM - 5:00 PM</p>
                                        </div>
                                    </div>
                                    
                                    <div class="grid grid-cols-2 gap-3">
                                        <div>
                                            <label for="visit_type" class="block text-xs font-medium text-slate-700 dark:text-slate-300">Visit Type*</label>
                                            <select name="visit_type" id="visit_type" required 
                                                class="w-full px-3 py-1.5 border border-slate-300 dark:border-slate-600 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 dark:bg-slate-700 dark:text-white text-sm">
                                                <option value="">Select Type</option>
                                                <option value="Initial Consultation">Initial Consultation</option>
                                                <option value="Follow-up">Follow-up</option>
                                                <option value="Emergency">Emergency</option>
                                            </select>
                                        </div>
                                        <div>
                                            <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Consultation Fee</label>
                                            <div id="consultationFee" class="px-3 py-1.5 border border-slate-200 dark:border-slate-700 rounded-lg bg-slate-50 dark:bg-slate-800 text-sm font-medium">₱0.00</div>
                                        </div>
                                    </div>
                                    
                                    <div>
                                        <label for="status" class="block text-xs font-medium text-slate-700 dark:text-slate-300">Status</label>
                                        <select name="status" id="status" 
                                            class="w-full px-3 py-1.5 border border-slate-300 dark:border-slate-600 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 dark:bg-slate-700 dark:text-white text-sm">
                                            <option value="Scheduled">Scheduled</option>
                                            <option value="Pending">Pending</option>
                                            <option value="Completed">Completed</option>
                                            <option value="Cancelled">Cancelled</option>
                                            <option value="Rescheduled">Rescheduled</option>
                                        </select>
                                    </div>
                                    
                                    <div>
                                        <label for="notes" class="block text-xs font-medium text-slate-700 dark:text-slate-300">Notes</label>
                                        <textarea name="notes" id="notes" rows="2" 
                                            class="w-full px-3 py-1.5 border border-slate-300 dark:border-slate-600 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 dark:bg-slate-700 dark:text-white text-sm"
                                            placeholder="Additional details..."></textarea>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Modal Actions -->
                            <div class="mt-4 flex justify-end space-x-3 border-t border-slate-200 dark:border-slate-700 pt-3">
                                <button type="button" onclick="closeAppointmentModal()" 
                                    class="px-3 py-1.5 bg-slate-200 text-slate-700 rounded-lg hover:bg-slate-300 transition-colors duration-200 dark:bg-slate-700 dark:text-slate-300 dark:hover:bg-slate-600 text-sm">
                                    Cancel
                                </button>
                                <button type="submit" id="bookAppointmentBtn"
                                    class="px-3 py-1.5 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors duration-200 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 text-sm">
                                    Book Appointment
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Appointment Details Modal -->
                <div id="appointmentDetailsModal" class="fixed inset-0 z-50 hidden overflow-y-auto">
                    <div class="flex items-center justify-center min-h-screen p-4">
                        <div class="fixed inset-0 bg-black bg-opacity-50 transition-opacity" onclick="closeAppointmentDetails()"></div>
                        
                        <div class="relative bg-white dark:bg-slate-800 rounded-xl shadow-xl max-w-md w-full p-6 transform transition-all ios-card modal-enter">
                            <button type="button" onclick="closeAppointmentDetails()" class="absolute top-3 right-3 text-slate-400 hover:text-slate-500 dark:hover:text-slate-300 p-1 rounded-full hover:bg-slate-100 dark:hover:bg-slate-700 transition-colors">
                                <i class="fa-solid fa-times size-5"></i>
                            </button>
                            
                            <div class="flex items-center mb-4">
                                <div id="status-indicator" class="w-3 h-3 rounded-full bg-yellow-500 mr-2"></div>
                                <h3 class="text-lg font-semibold text-slate-800 dark:text-white">Appointment Details</h3>
                            </div>
                            
                            <div class="space-y-4">
                                <div>
                                    <p class="text-sm font-medium text-slate-500 dark:text-slate-400">Appointment Date</p>
                                    <p id="appointment-date" class="mt-1 text-base font-semibold text-slate-900 dark:text-slate-100"></p>
                                </div>
                                
                                <div>
                                    <p class="text-sm font-medium text-slate-500 dark:text-slate-400">Time</p>
                                    <p id="appointment-time" class="mt-1 text-base font-semibold text-slate-900 dark:text-slate-100"></p>
                                </div>
                                
                                <div>
                                    <p class="text-sm font-medium text-slate-500 dark:text-slate-400">Visit Type</p>
                                    <p id="appointment-visit-type" class="mt-1 text-base font-semibold text-slate-900 dark:text-slate-100 flex items-center"></p>
                                </div>
                                
                                <div>
                                    <p class="text-sm font-medium text-slate-500 dark:text-slate-400">Status</p>
                                    <p id="appointment-status" class="mt-1 text-base font-semibold text-slate-900 dark:text-slate-100"></p>
                                </div>
                                
                                <div>
                                    <p class="text-sm font-medium text-slate-500 dark:text-slate-400">Patient</p>
                                    <p id="patient-name" class="mt-1 text-base font-semibold text-slate-900 dark:text-slate-100"></p>
                                </div>
                                
                                <div>
                                    <p class="text-sm font-medium text-slate-500 dark:text-slate-400">Therapist</p>
                                    <p id="therapist-name" class="mt-1 text-base font-semibold text-slate-900 dark:text-slate-100"></p>
                                </div>
                                
                                <div id="notes-container" class="hidden">
                                    <p class="text-sm font-medium text-slate-500 dark:text-slate-400">Notes</p>
                                    <p id="appointment-notes" class="mt-1 text-base text-slate-900 dark:text-slate-100"></p>
                                </div>
                            </div>
                            
                            <div class="mt-6 flex gap-3">
                                <button type="button" id="edit-button" class="ios-btn flex-1 inline-flex justify-center items-center px-4 py-2.5 text-sm font-medium text-white bg-blue-600 border border-transparent rounded-lg hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 shadow-sm hover:shadow-md transition-all">
                                    <i class="fa-solid fa-pen-to-square mr-2"></i>
                                    Edit
                                </button>
                                <button type="button" id="status-button" class="ios-btn flex-1 inline-flex justify-center items-center px-4 py-2.5 text-sm font-medium text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 dark:bg-slate-700 dark:text-slate-200 dark:border-slate-600 dark:hover:bg-slate-600 shadow-sm hover:shadow-md transition-all">
                                    <i class="fa-solid fa-check-circle mr-2"></i>
                                    Mark Completed
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Improved Appointment Tooltip with longer display time -->
                <div id="appointmentTooltip" class="absolute z-50 bg-white dark:bg-slate-800 shadow-lg rounded-xl p-3 w-72 hidden pointer-events-auto border border-slate-200 dark:border-slate-700 ios-card tooltip-fade-in">
                    <div class="flex items-center mb-2 border-b pb-2 border-slate-200 dark:border-slate-700">
                        <div id="tooltip-status-indicator" class="w-3 h-3 rounded-full bg-yellow-500 mr-2"></div>
                        <p id="tooltip-status" class="text-sm font-medium text-slate-900 dark:text-slate-100">Scheduled</p>
                    </div>
                    
                    <div class="flex justify-between mb-2">
                        <div>
                            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Date</p>
                            <p id="tooltip-date" class="text-sm font-semibold text-slate-900 dark:text-slate-100">March 15, 2025</p>
                        </div>
                        <div>
                            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Time</p>
                            <p id="tooltip-time" class="text-sm font-semibold text-slate-900 dark:text-slate-100">10:00 AM</p>
                        </div>
                    </div>
                    
                    <div class="mb-2">
                        <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Patient</p>
                        <div class="flex items-center">
                            <i class="fa-solid fa-user text-slate-400 size-4 mr-1.5"></i>
                            <p id="tooltip-patient" class="text-sm text-slate-800 dark:text-slate-200">John Doe</p>
                        </div>
                    </div>
                    
                    <div>
                        <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Therapist</p>
                        <div class="flex items-center">
                            <i class="fa-solid fa-user-md text-slate-400 size-4 mr-1.5"></i>
                            <p id="tooltip-therapist" class="text-sm text-slate-800 dark:text-slate-200">Dr. Smith</p>
                        </div>
                    </div>
                </div>

                <!-- Add validation messages container -->
                <div id="validationMessages" class="fixed bottom-4 right-4 z-50"></div>
                
                <!-- Footer -->
                <div class="px-6 py-4 grid gap-3 md:flex md:justify-between md:items-center border-t border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900">
                    <div class="flex flex-wrap items-center gap-3">
                        <div class="flex items-center gap-2">
                            <div class="flex h-3 w-3 rounded-full bg-blue-500"></div>
                            <p class="text-sm text-slate-700 dark:text-slate-300">Scheduled</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <div class="flex h-3 w-3 rounded-full bg-yellow-500"></div>
                            <p class="text-sm text-slate-700 dark:text-slate-300">Pending</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <div class="flex h-3 w-3 rounded-full bg-green-500"></div>
                            <p class="text-sm text-slate-700 dark:text-slate-300">Completed</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <div class="flex h-3 w-3 rounded-full bg-red-500"></div>
                            <p class="text-sm text-slate-700 dark:text-slate-300">Cancelled</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <div class="flex h-3 w-3 rounded-full bg-purple-500"></div>
                            <p class="text-sm text-slate-700 dark:text-slate-300">Rescheduled</p>
                        </div>
                        <div class="flex items-center gap-2 ml-2">
                            <div class="inline-flex items-center justify-center w-4 h-4 bg-red-600 text-white rounded-full">
                                <i class="fa-solid fa-exclamation text-[8px]"></i>
                            </div>
                            <p class="text-sm text-slate-700 dark:text-slate-300 font-semibold">Emergency</p>
                        </div>
                    </div>
                </div>
                <!-- End Footer -->
            </div>
            <!-- End Calendar -->
        </div>
    </div>
    <!-- End Content -->

    <!-- JavaScript for handling appointment details -->
    <script>
        // Store therapist data for JavaScript functions
        const therapistData = <?php echo json_encode($therapists); ?>;
        
        // Function to update appointment status
        function updateAppointmentStatus(appointmentId, newStatus) {
            // Find the appointment card in the calendar
            const appointmentCard = document.querySelector(`[data-appointment-id="${appointmentId}"]`);
            
            if (!appointmentCard) {
                showNotification('Could not find the appointment to update.', 'error');
                return false;
            }
            
            // Create form data for AJAX request
            const formData = new FormData();
            formData.append('ajax_action', 'update_status');
            formData.append('appointment_id', appointmentId);
            formData.append('status', newStatus);
            
            // Show loading indicator
            const originalHtml = appointmentCard.innerHTML;
            appointmentCard.innerHTML = '<div class="flex items-center justify-center w-full"><i class="fas fa-spinner fa-spin"></i></div>';
            
            // Make AJAX request to update status in database
            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(response => {
                if (!response.ok) {
                    throw new Error('Network response was not ok');
                }
                return response.json();
            })
            .then(data => {
                if (data.success) {
                    // Update the status attribute
                    appointmentCard.setAttribute('data-status', newStatus);
                    
                    // Update card appearance based on new status
                    let statusColor = '';
                    let statusIcon = '';
                    
                    switch(newStatus) {
                        case 'Pending':
                            statusColor = 'bg-yellow-100 text-yellow-800 dark:bg-yellow-800/30 dark:text-yellow-400 border-l-4 border-yellow-500';
                            statusIcon = '<i class="fa-solid fa-clock size-3"></i>';
                            break;
                        case 'Scheduled':
                            statusColor = 'bg-blue-100 text-blue-800 dark:bg-blue-800/30 dark:text-blue-400 border-l-4 border-blue-500';
                            statusIcon = '<i class="fa-solid fa-calendar-check size-3"></i>';
                            break;
                        case 'Completed':
                            statusColor = 'bg-green-100 text-green-800 dark:bg-green-800/30 dark:text-green-400 border-l-4 border-green-500';
                            statusIcon = '<i class="fa-solid fa-check size-3"></i>';
                            break;
                        case 'Cancelled':
                            statusColor = 'bg-red-100 text-red-800 dark:bg-red-800/30 dark:text-red-400 border-l-4 border-red-500';
                            statusIcon = '<i class="fa-solid fa-times size-3"></i>';
                            break;
                        case 'Rescheduled':
                            statusColor = 'bg-purple-100 text-purple-800 dark:bg-purple-800/30 dark:text-purple-400 border-l-4 border-purple-500';
                            statusIcon = '<i class="fa-solid fa-rotate size-3"></i>';
                            break;
                    }
                    
                    // Remove all status-related classes and add the new ones
                    appointmentCard.className = appointmentCard.className.replace(/bg-\w+-\d+ text-\w+-\d+ dark:bg-\w+-\d+\/\d+ dark:text-\w+-\d+ border-l-\d+ border-\w+-\d+/g, '').trim();
                    appointmentCard.className += ' appointment-card p-1 text-xs rounded ' + statusColor + ' truncate shadow-sm hover:shadow-md transition-shadow duration-200 cursor-pointer';
                    
                    // Update the icon
                    const timeValue = appointmentCard.getAttribute('data-time');
                    appointmentCard.innerHTML = `
                        <div class="flex items-center gap-1">
                            ${statusIcon}
                            <span class="font-semibold">${timeValue}</span>
                        </div>
                    `;
                    
                    // Show success notification
                    showNotification(data.message, 'success');
                } else {
                    // Restore original content
                    appointmentCard.innerHTML = originalHtml;
                    showNotification('Error: ' + data.message, 'error');
                }
            })
            .catch(error => {
                // Restore original content
                appointmentCard.innerHTML = originalHtml;
                showNotification('Error updating appointment status: ' + error, 'error');
                return false;
            });
            
            return true;
        }

   // Function to handle appointment editing
function editAppointment(element) {
    // Close the details modal
    closeAppointmentDetails();

    // Set edit mode
    document.getElementById('editMode').value = "true";
    document.getElementById('editAppointmentId').value = element.getAttribute('data-appointment-id');

    // Get appointment details from data attributes
    const patientName = element.getAttribute('data-patient-name').split(' ');
    const firstName = patientName[0] || '';
    const lastName = patientName.slice(1).join(' ') || '';
    const therapistId = element.getAttribute('data-therapist-id');
    const therapistSpecialization = element.getAttribute('data-therapist-specialization');
    const status = element.getAttribute('data-status');
    const time = element.getAttribute('data-time');
    const date = element.getAttribute('data-date');
    const visitType = element.getAttribute('data-visit-type');
    const notes = element.getAttribute('data-notes');

    // Get additional details via AJAX
    const formData = new FormData();
    formData.append('ajax_action', 'get_appointment_details');
    formData.append('appointment_id', element.getAttribute('data-appointment-id'));

    fetch(window.location.href, {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            const appointment = data.appointment;

            // Set email and phone if available
            if (appointment.patient_email) {
                document.getElementById('email').value = appointment.patient_email;
            }
            if (appointment.patient_phone) {
                document.getElementById('phone').value = appointment.patient_phone;
            }

            // Set therapy specialization
               // Set therapy specialization
    if (appointment.therapy_specialization) {
        const specialization = appointment.therapy_specialization;
        const specializationSelect = document.getElementById('specialization');
        
        // Check if the option exists
        const optionExists = Array.from(specializationSelect.options).some(option => 
            option.value === specialization
        );
        
        // Add the option if it doesn't exist
        if (!optionExists && specialization) {
            const newOption = new Option(specialization, specialization);
            specializationSelect.add(newOption);
        }
        
        // Set the value
        document.getElementById('specialization').value = specialization;
    }
        }
    })
    .catch(error => {
        console.error('Error fetching appointment details:', error);
    });

    // Populate form fields
    document.getElementById('first_name').value = firstName;
    document.getElementById('last_name').value = lastName;

    // Set specialization (this should be done before setting therapist)
    if (therapistSpecialization) {
        document.getElementById('specialization').value = therapistSpecialization;
    }

    // Set therapist (this needs to be after setting specialization)
    setTimeout(() => {
        updateTherapistOptions();
        document.getElementById('therapist').value = therapistId;
        updateConsultationFee();
    }, 100);

    // Set date, time, and status
    document.getElementById('appointment_date').value = date;
    document.getElementById('appointment_time').value = time;
    document.getElementById('selectedDate').value = date;
    document.getElementById('status').value = status;

    // Set visit type and notes
    document.getElementById('visit_type').value = visitType;
    document.getElementById('notes').value = notes;

    // Update the displayed date
    document.getElementById('displaySelectedDate').textContent = formatDateForDisplay(date);

    // Change modal title and button text
    document.getElementById('modalTitle').textContent = 'Edit Appointment';
    document.getElementById('bookAppointmentBtn').textContent = 'Update Appointment';

    // Show the appointment modal
    const modal = document.getElementById('appointmentModal');
    modal.classList.remove('hidden');

    // Add animation
    setTimeout(() => {
        modal.querySelector('.modal-enter').classList.add('modal-enter-active');
    }, 10);
}

        // Show appointment details modal
        function showAppointmentDetails(element) {
            const modal = document.getElementById('appointmentDetailsModal');
            const patientName = element.getAttribute('data-patient-name');
            const therapistName = element.getAttribute('data-therapist-name');
            const status = element.getAttribute('data-status');
            const time = element.getAttribute('data-time');
            const date = element.getAttribute('data-date');
            const visitType = element.getAttribute('data-visit-type');
            const notes = element.getAttribute('data-notes');
            
            // Format date for display
            const appointmentDate = new Date(date);
            const formattedDate = appointmentDate.toLocaleDateString('en-US', { 
                weekday: 'long', 
                year: 'numeric', 
                month: 'long', 
                day: 'numeric' 
            });
            
            // Update modal content
            document.getElementById('patient-name').textContent = patientName;
            document.getElementById('therapist-name').textContent = therapistName;
            document.getElementById('appointment-status').textContent = status;
            document.getElementById('appointment-time').textContent = time;
            document.getElementById('appointment-date').textContent = formattedDate;
            document.getElementById('appointment-visit-type').textContent = visitType;
            
            // Show or hide notes
            const notesContainer = document.getElementById('notes-container');
            const appointmentNotes = document.getElementById('appointment-notes');
            
            if (notes && notes.trim() !== '') {
                appointmentNotes.textContent = notes;
                notesContainer.classList.remove('hidden');
            } else {
                notesContainer.classList.add('hidden');
            }
            
            // Update status indicator color and button
            const statusIndicator = document.getElementById('status-indicator');
            const statusButton = document.getElementById('status-button');
            
            switch(status) {
                case 'Pending':
                    statusIndicator.className = 'w-3 h-3 rounded-full bg-yellow-500 mr-2';
                    statusButton.innerHTML = '<i class="fa-solid fa-calendar-check mr-2"></i>Confirm Appointment';
                    statusButton.className = 'ios-btn flex-1 inline-flex justify-center items-center px-4 py-2.5 text-sm font-medium text-white bg-yellow-600 border border-transparent rounded-lg hover:bg-yellow-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-yellow-500 shadow-sm hover:shadow-md transition-all';
                    break;
                case 'Scheduled':
                    statusIndicator.className = 'w-3 h-3 rounded-full bg-blue-500 mr-2';
                    statusButton.innerHTML = '<i class="fa-solid fa-check-circle mr-2"></i>Mark Completed';
                    statusButton.className = 'ios-btn flex-1 inline-flex justify-center items-center px-4 py-2.5 text-sm font-medium text-white bg-blue-600 border border-transparent rounded-lg hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 shadow-sm hover:shadow-md transition-all';
                    break;
                case 'Completed':
                    statusIndicator.className = 'w-3 h-3 rounded-full bg-green-500 mr-2';
                    statusButton.innerHTML = '<i class="fa-solid fa-calendar mr-2"></i>Mark Scheduled';
                    statusButton.className = 'ios-btn flex-1 inline-flex justify-center items-center px-4 py-2.5 text-sm font-medium text-white bg-green-600 border border-transparent rounded-lg hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500 shadow-sm hover:shadow-md transition-all';
                    break;
                case 'Cancelled':
                    statusIndicator.className = 'w-3 h-3 rounded-full bg-red-500 mr-2';
                    statusButton.innerHTML = '<i class="fa-solid fa-calendar mr-2"></i>Mark Scheduled';
                    statusButton.className = 'ios-btn flex-1 inline-flex justify-center items-center px-4 py-2.5 text-sm font-medium text-white bg-red-600 border border-transparent rounded-lg hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500 shadow-sm hover:shadow-md transition-all';
                    break;
                case 'Rescheduled':
                    statusIndicator.className = 'w-3 h-3 rounded-full bg-purple-500 mr-2';
                    statusButton.innerHTML = '<i class="fa-solid fa-calendar mr-2"></i>Mark Scheduled';
                    statusButton.className = 'ios-btn flex-1 inline-flex justify-center items-center px-4 py-2.5 text-sm font-medium text-white bg-purple-600 border border-transparent rounded-lg hover:bg-purple-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-purple-500 shadow-sm hover:shadow-md transition-all';
                    break;
            }
            
            // Set up edit button click handler
            const editButton = document.getElementById('edit-button');
            editButton.onclick = function() {
                editAppointment(element);
            };
            
            // Add click event for status button
            statusButton.onclick = function() {
                let newStatus = '';
                
                switch(status) {
                    case 'Pending':
                        newStatus = 'Scheduled';
                        break;
                    case 'Scheduled':
                        newStatus = 'Completed';
                        break;
                    case 'Completed':
                    case 'Cancelled':
                    case 'Rescheduled':
                        newStatus = 'Scheduled';
                        break;
                }
                
                // Show loading state on button
                const originalButtonHtml = statusButton.innerHTML;
                statusButton.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i>Updating...';
                statusButton.disabled = true;
                
                if (updateAppointmentStatus(element.getAttribute('data-appointment-id'), newStatus)) {
                    // Update the details modal content to reflect the change
                    document.getElementById('appointment-status').textContent = newStatus;
                    
                    // Update the status indicator in the modal
                    switch(newStatus) {
                        case 'Pending':
                            statusIndicator.className = 'w-3 h-3 rounded-full bg-yellow-500 mr-2';
                            statusButton.innerHTML = '<i class="fa-solid fa-calendar-check mr-2"></i>Confirm Appointment';
                            statusButton.className = 'ios-btn flex-1 inline-flex justify-center items-center px-4 py-2.5 text-sm font-medium text-white bg-yellow-600 border border-transparent rounded-lg hover:bg-yellow-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-yellow-500 shadow-sm hover:shadow-md transition-all';
                            break;
                        case 'Scheduled':
                            statusIndicator.className = 'w-3 h-3 rounded-full bg-blue-500 mr-2';
                            statusButton.innerHTML = '<i class="fa-solid fa-check-circle mr-2"></i>Mark Completed';
                            statusButton.className = 'ios-btn flex-1 inline-flex justify-center items-center px-4 py-2.5 text-sm font-medium text-white bg-blue-600 border border-transparent rounded-lg hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 shadow-sm hover:shadow-md transition-all';
                            break;
                        case 'Completed':
                            statusIndicator.className = 'w-3 h-3 rounded-full bg-green-500 mr-2';
                            statusButton.innerHTML = '<i class="fa-solid fa-calendar mr-2"></i>Mark Scheduled';
                            statusButton.className = 'ios-btn flex-1 inline-flex justify-center items-center px-4 py-2.5 text-sm font-medium text-white bg-green-600 border border-transparent rounded-lg hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500 shadow-sm hover:shadow-md transition-all';
                            break;
                        case 'Cancelled':
                            statusIndicator.className = 'w-3 h-3 rounded-full bg-red-500 mr-2';
                            statusButton.innerHTML = '<i class="fa-solid fa-calendar mr-2"></i>Mark Scheduled';
                            statusButton.className = 'ios-btn flex-1 inline-flex justify-center items-center px-4 py-2.5 text-sm font-medium text-white bg-red-600 border border-transparent rounded-lg hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500 shadow-sm hover:shadow-md transition-all';
                            break;
                        case 'Rescheduled':
                            statusIndicator.className = 'w-3 h-3 rounded-full bg-purple-500 mr-2';
                            statusButton.innerHTML = '<i class="fa-solid fa-calendar mr-2"></i>Mark Scheduled';
                            statusButton.className = 'ios-btn flex-1 inline-flex justify-center items-center px-4 py-2.5 text-sm font-medium text-white bg-purple-600 border border-transparent rounded-lg hover:bg-purple-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-purple-500 shadow-sm hover:shadow-md transition-all';
                            break;
                    }
                    
                    // Update the element's status attribute so tooltip shows correct info
                    element.setAttribute('data-status', newStatus);
                    
                    // Re-enable button
                    statusButton.disabled = false;
                } else {
                    // Restore button on error
                    statusButton.innerHTML = originalButtonHtml;
                    statusButton.disabled = false;
                }
            };
            
            // Show modal with animation
            modal.classList.remove('hidden');
            setTimeout(() => {
                modal.querySelector('.modal-enter').classList.add('modal-enter-active');
            }, 10);
        }
        
        // Close appointment details modal
        function closeAppointmentDetails() {
            const modal = document.getElementById('appointmentDetailsModal');
            const modalContent = modal.querySelector('.modal-enter');
            
            // Add exit animation
            modalContent.style.transition = 'opacity 300ms, transform 300ms';
            modalContent.style.opacity = '0';
            modalContent.style.transform = 'translateY(20px)';
            
            // Hide modal after animation completes
            setTimeout(() => {
                modal.classList.add('hidden');
                // Reset animation
                modalContent.style.transition = '';
                modalContent.style.opacity = '';
                modalContent.style.transform = '';
                modalContent.classList.remove('modal-enter-active');
            }, 300);
        }
        
        // Variable to track tooltip timer
        let tooltipTimer;
        
        // Show appointment tooltip on hover
        function showAppointmentTooltip(element) {
            // Clear any existing timer to prevent hiding if user moves between appointments quickly
            if (tooltipTimer) {
                clearTimeout(tooltipTimer);
            }
            
            const tooltip = document.getElementById('appointmentTooltip');
            const patientName = element.getAttribute('data-patient-name');
            const therapistName = element.getAttribute('data-therapist-name');
            const status = element.getAttribute('data-status');
            const time = element.getAttribute('data-time');
            const date = element.getAttribute('data-date');
            const visitType = element.getAttribute('data-visit-type');
            const isEmergency = visitType === 'Emergency';
            
            // Format date for display
            const appointmentDate = new Date(date);
            const formattedDate = appointmentDate.toLocaleDateString('en-US', { 
                month: 'long', 
                day: 'numeric',
                year: 'numeric'
            });
            
            // Update tooltip content
            document.getElementById('tooltip-patient').textContent = patientName;
            document.getElementById('tooltip-therapist').textContent = therapistName;
            document.getElementById('tooltip-status').textContent = status + (isEmergency? ' (Emergency)' : '');
            document.getElementById('tooltip-time').textContent = time;
            document.getElementById('tooltip-date').textContent = formattedDate;
            
            // Update status indicator color
            const tooltipStatusIndicator = document.getElementById('tooltip-status-indicator');
            
            switch(status) {
                case 'Pending':
                    tooltipStatusIndicator.className = 'w-3 h-3 rounded-full bg-yellow-500 mr-2';
                    break;
                case 'Scheduled':
                    tooltipStatusIndicator.className = 'w-3 h-3 rounded-full bg-blue-500 mr-2';
                    break;
                case 'Completed':
                    tooltipStatusIndicator.className = 'w-3 h-3 rounded-full bg-green-500 mr-2';
                    break;
                case 'Cancelled':
                    tooltipStatusIndicator.className = 'w-3 h-3 rounded-full bg-red-500 mr-2';
                    break;
                case 'Rescheduled':
                    tooltipStatusIndicator.className = 'w-3 h-3 rounded-full bg-purple-500 mr-2';
                    break;
            }
            
            // If it's an emergency, add a red border or background to the tooltip
            if (isEmergency) {
                tooltip.classList.add('border-red-500', 'border-r-4');
                document.getElementById('tooltip-status').classList.add('text-red-700', 'font-bold');
            } else {
                tooltip.classList.remove('border-red-500', 'border-r-4');
                document.getElementById('tooltip-status').classList.remove('text-red-700', 'font-bold');
            }
            
            // Position tooltip near the appointment card
            const rect = element.getBoundingClientRect();
            tooltip.style.top = rect.bottom + window.scrollY + 10 + 'px';
            tooltip.style.left = rect.left + window.scrollX + 'px';
            
            // Show tooltip with animation
            tooltip.classList.remove('hidden');
            tooltip.classList.add('tooltip-fade-in');
            tooltip.classList.remove('tooltip-fade-out');
        }
        
        // Hide appointment tooltip with a delay to keep it visible longer
        function hideAppointmentTooltip() {
            const tooltip = document.getElementById('appointmentTooltip');
            
            // Add a delay before starting the hiding animation
            tooltipTimer = setTimeout(() => {
                tooltip.classList.remove('tooltip-fade-in');
                tooltip.classList.add('tooltip-fade-out');
                
                // Hide after transition completes
                setTimeout(() => {
                    tooltip.classList.add('hidden');
                }, 300);
            }, 1200); // Keep visible for 1.2 seconds before starting to hide
        }
        
        // Function to show notifications
        function showNotification(message, type = 'success') {
            const notifications = document.getElementById('validationMessages');
            const notification = document.createElement('div');
            
            notification.className = type === 'success' 
                ? 'bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-2 shadow-md' 
                : 'bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-2 shadow-md';
                
            notification.innerHTML = `
                <div class="flex items-center">
                    <i class="fa-solid ${type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'} mr-2"></i>
                    <span>${message}</span>
                </div>
            `;
            
            notifications.appendChild(notification);
            
            // Remove the notification after 4 seconds
            setTimeout(() => {
                notification.style.opacity = '0';
                notification.style.transform = 'translateY(-10px)';
                notification.style.transition = 'opacity 0.5s ease, transform 0.5s ease';
                
                setTimeout(() => {
                    notifications.removeChild(notification);
                }, 500);
            }, 4000);
        }

        // Function to refresh appointment statuses periodically
        function refreshAppointmentStatuses() {
            // Get all appointment elements
            const appointmentCards = document.querySelectorAll('[data-appointment-id]');
            
            if (appointmentCards.length === 0) return;
            
            // Collect all appointment IDs
            const appointmentIds = Array.from(appointmentCards)
                .map(card => card.getAttribute('data-appointment-id'))
                .filter(id => id && !id.toString().startsWith('new-'))
                .join(',');
            
            if (!appointmentIds) return;
            
            // Create form data for AJAX request
            const formData = new FormData();
            formData.append('ajax_action', 'get_statuses');
            formData.append('appointment_ids', appointmentIds);
            
            // Make AJAX request to get current statuses
            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success && data.appointments) {
                    // Update each appointment card with the current status
                    data.appointments.forEach(appointment => {
                        const card = document.querySelector(`[data-appointment-id="${appointment.id}"]`);
                        if (card) {
                            const currentStatus = card.getAttribute('data-status');
                            
                            // Only update if status has changed
                            if (currentStatus !== appointment.status) {
                                // Update the status attribute
                                card.setAttribute('data-status', appointment.status);
                                
                                // Update card appearance based on new status
                                let statusColor = '';
                                let statusIcon = '';
                                
                                switch(appointment.status) {
                                    case 'Pending':
                                        statusColor = 'bg-yellow-100 text-yellow-800 dark:bg-yellow-800/30 dark:text-yellow-400 border-l-4 border-yellow-500';
                                        statusIcon = '<i class="fa-solid fa-clock size-3"></i>';
                                        break;
                                    case 'Scheduled':
                                        statusColor = 'bg-blue-100 text-blue-800 dark:bg-blue-800/30 dark:text-blue-400 border-l-4 border-blue-500';
                                        statusIcon = '<i class="fa-solid fa-calendar-check size-3"></i>';
                                        break;
                                    case 'Completed':
                                        statusColor = 'bg-green-100 text-green-800 dark:bg-green-800/30 dark:text-green-400 border-l-4 border-green-500';
                                        statusIcon = '<i class="fa-solid fa-check size-3"></i>';
                                        break;
                                    case 'Cancelled':
                                        statusColor = 'bg-red-100 text-red-800 dark:bg-red-800/30 dark:text-red-400 border-l-4 border-red-500';
                                        statusIcon = '<i class="fa-solid fa-times size-3"></i>';
                                        break;
                                    case 'Rescheduled':
                                        statusColor = 'bg-purple-100 text-purple-800 dark:bg-purple-800/30 dark:text-purple-400 border-l-4 border-purple-500';
                                        statusIcon = '<i class="fa-solid fa-rotate size-3"></i>';
                                        break;
                                }
                                
                                // Remove all status-related classes and add the new ones
                                card.className = card.className.replace(/bg-\w+-\d+ text-\w+-\d+ dark:bg-\w+-\d+\/\d+ dark:text-\w+-\d+ border-l-\d+ border-\w+-\d+/g, '').trim();
                                card.className += ' appointment-card p-1 text-xs rounded ' + statusColor + ' truncate shadow-sm hover:shadow-md transition-shadow duration-200 cursor-pointer';
                                
                                // Update the icon and time
                                const timeValue = card.getAttribute('data-time');
                                card.innerHTML = `
                                    <div class="flex items-center gap-1">
                                        ${statusIcon}
                                        <span class="font-semibold">${timeValue}</span>
                                    </div>
                                `;
                            }
                        }
                    });
                }
            })
            .catch(error => console.error('Error refreshing appointment statuses:', error));
        }

        /**
         * Check appointment availability before form submission
         * @param {Function} callback - Callback function with boolean result
         */
        function checkAppointmentAvailability(callback) {
            const therapistId = document.getElementById('therapist').value;
            const appointmentDate = document.getElementById('appointment_date').value;
            const appointmentTime = document.getElementById('appointment_time').value;
            const isEdit = document.getElementById('editMode').value === 'true';
            const appointmentId = isEdit ? document.getElementById('editAppointmentId').value : 0;
            
            // Validate required fields
            if (!therapistId || !appointmentDate || !appointmentTime) {
                showNotification('Please fill in all required fields', 'error');
                callback(false);
                return;
            }
            
            // Show loading state
            const submitBtn = document.getElementById('bookAppointmentBtn');
            const originalBtnText = submitBtn.textContent;
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i>Checking availability...';
            
            // Create form data for checking availability
            const formData = new FormData();
            formData.append('ajax_action', 'check_availability');
            formData.append('therapist_id', therapistId);
            formData.append('appointment_date', appointmentDate);
            formData.append('appointment_time', appointmentTime);
            formData.append('appointment_id', appointmentId);
            
            // Make AJAX request to check availability
            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                // Reset button state
                submitBtn.disabled = false;
                submitBtn.innerHTML = originalBtnText;
                
                if (data.success) {
                    // Slot is available, proceed with form submission
                    callback(true);
                } else {
                    // Slot is not available, show error message
                    showNotification(data.message, 'error');
                    callback(false);
                }
            })
            .catch(error => {
                console.error('Error checking availability:', error);
                submitBtn.disabled = false;
                submitBtn.innerHTML = originalBtnText;
                showNotification('Error checking availability. Please try again.', 'error');
                callback(false);
            });
        }

        // Helper function to add/update appointment to calendar
        function addAppointmentToCalendar() {
            // Check if we're in edit mode
            const isEditMode = document.getElementById('editMode').value === "true";
            const appointmentId = document.getElementById('editAppointmentId').value;
            
            // Get form values
            const firstName = document.getElementById('first_name').value;
            const lastName = document.getElementById('last_name').value;
            const email = document.getElementById('email').value;
            const phone = document.getElementById('phone').value || '';
            const specialization = document.getElementById('specialization').value;
            const therapistId = document.getElementById('therapist').value;
            const therapistText = document.getElementById('therapist').options[document.getElementById('therapist').selectedIndex].text;
            const therapistName = therapistText.split(' - ')[0];
            const therapistSpecialization = document.getElementById('therapist').options[document.getElementById('therapist').selectedIndex].getAttribute('data-specialization') || '';
            const date = document.getElementById('appointment_date').value;
            const time = document.getElementById('appointment_time').value;
            const visitType = document.getElementById('visit_type').value;
            const status = document.getElementById('status').value;
            const notes = document.getElementById('notes').value || '';
            
            // Create form data for saving to database
            const formData = new FormData();
            formData.append('ajax_action', 'save_appointment');
            formData.append('first_name', firstName);
            formData.append('last_name', lastName);
            formData.append('email', email);
            formData.append('phone', phone);
            formData.append('specialization', specialization);
            formData.append('therapist_id', therapistId);
            formData.append('appointment_date', date);
            formData.append('appointment_time', time);
            formData.append('visit_type', visitType);
            formData.append('status', status);
            formData.append('notes', notes);
            
            // Add edit mode info if necessary
            if (isEditMode) {
                formData.append('edit_mode', 'true');
                formData.append('edit_appointment_id', appointmentId);
            }
            
            // Show loading state
            const submitBtn = document.getElementById('bookAppointmentBtn');
            const originalBtnText = submitBtn.textContent;
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i>Saving...';
            
            // Save to database first
            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const patientName = `${firstName} ${lastName}`;
                    
                    if (isEditMode) {
                        // Find the existing appointment card
                        const appointmentCard = document.querySelector(`[data-appointment-id="${appointmentId}"]`);
                        
                        if (!appointmentCard) {
                            showNotification('Could not find the appointment to update.', 'error');
                            return;
                        }
                        
                        const oldDate = appointmentCard.getAttribute('data-date');
                        
                        // Check if the date has changed
                        if (oldDate !== date) {
                            // Remove from the old day's container
                            const oldContainer = appointmentCard.parentElement;
                            oldContainer.removeChild(appointmentCard);
                            
                            // Find the new day cell
                            const newDate = new Date(date);
                            const dayNumber = newDate.getDate();
                            
                            const calendarCells = document.querySelectorAll('.grid-cols-7 > div');
                            let targetCell = null;
                            
                            for (const cell of calendarCells) {
                                const dayDiv = cell.querySelector('div.font-medium');
                                if (dayDiv && dayDiv.textContent.trim() == dayNumber) {
                                    targetCell = cell;
                                    break;
                                }
                            }
                            
                            if (targetCell) {
                                // Look for or create container for appointments
                                let appointmentsContainer = targetCell.querySelector('.space-y-1');
                                
                                if (!appointmentsContainer) {
                                    appointmentsContainer = document.createElement('div');
                                    appointmentsContainer.className = 'space-y-1 overflow-y-auto max-h-16 custom-scrollbar';
                                    targetCell.appendChild(appointmentsContainer);
                                }
                                
                                // Update the appointment card's attributes
                                updateAppointmentCardAttributes(appointmentCard, {
                                    patientName,
                                    therapistName,
                                    therapistId,
                                    therapistSpecialization,
                                    date,
                                    time,
                                    status,
                                    visitType,
                                    notes
                                });
                                
                                // Add to the new day's container
                                appointmentsContainer.appendChild(appointmentCard);
                                
                                // Clean up empty containers
                                if (oldContainer.children.length === 0) {
                                    oldContainer.parentElement.removeChild(oldContainer);
                                }
                            } else {
                                showNotification('Could not find the target date on the calendar.', 'error');
                                return;
                            }
                        } else {
                            // Just update the existing card attributes
                            updateAppointmentCardAttributes(appointmentCard, {
                                patientName,
                                therapistName,
                                therapistId,
                                therapistSpecialization,
                                date,
                                time,
                                status,
                                visitType,
                                notes
                            });
                        }
                        
                        showNotification('Appointment successfully updated!', 'success');
                    } else {
                        // For new appointments, use the real ID from the server
                        const newAppointmentId = data.appointment_id;
                        
                        // Format date to get day number
                        const appointmentDate = new Date(date);
                        const dayNumber = appointmentDate.getDate();
                        
                        // Find the correct calendar cell for this day
                        const calendarCells = document.querySelectorAll('.grid-cols-7 > div');
                        let targetCell = null;
                        
                        for (const cell of calendarCells) {
                            // Look for the div containing just the day number
                            const dayDiv = cell.querySelector('div.font-medium');
                            if (dayDiv && dayDiv.textContent.trim() == dayNumber) {
                                targetCell = cell;
                                break;
                            }
                        }
                        
                        if (targetCell) {
                            // Check if there's already a container for appointments
                            let appointmentsContainer = targetCell.querySelector('.space-y-1');
                            
                            if (!appointmentsContainer) {
                                // Create container for appointments if it doesn't exist
                                appointmentsContainer = document.createElement('div');
                                appointmentsContainer.className = 'space-y-1 overflow-y-auto max-h-16 custom-scrollbar';
                                targetCell.appendChild(appointmentsContainer);
                            }
                            
                            // Determine status color and icon
                            let statusColor = '';
                            let statusIcon = '';
                            
                            switch(status) {
                                case 'Pending':
                                    statusColor = 'bg-yellow-100 text-yellow-800 dark:bg-yellow-800/30 dark:text-yellow-400 border-l-4 border-yellow-500';
                                    statusIcon = '<i class="fa-solid fa-clock size-3"></i>';
                                    break;
                                case 'Scheduled':
                                    statusColor = 'bg-blue-100 text-blue-800 dark:bg-blue-800/30 dark:text-blue-400 border-l-4 border-blue-500';
                                    statusIcon = '<i class="fa-solid fa-calendar-check size-3"></i>';
                                    break;
                                case 'Completed':
                                    statusColor = 'bg-green-100 text-green-800 dark:bg-green-800/30 dark:text-green-400 border-l-4 border-green-500';
                                    statusIcon = '<i class="fa-solid fa-check size-3"></i>';
                                    break;
                                case 'Cancelled':
                                    statusColor = 'bg-red-100 text-red-800 dark:bg-red-800/30 dark:text-red-400 border-l-4 border-red-500';
                                    statusIcon = '<i class="fa-solid fa-times size-3"></i>';
                                    break;
                                case 'Rescheduled':
                                    statusColor = 'bg-purple-100 text-purple-800 dark:bg-purple-800/30 dark:text-purple-400 border-l-4 border-purple-500';
                                    statusIcon = '<i class="fa-solid fa-rotate size-3"></i>';
                                    break;
                            }
                            
                            // Create a new appointment card
                            const appointmentCard = document.createElement('div');
                            appointmentCard.className = `appointment-card p-1 text-xs rounded ${statusColor} truncate shadow-sm hover:shadow-md transition-shadow duration-200 cursor-pointer`;
                            
                            // Add data attributes
                            appointmentCard.setAttribute('data-appointment-id', newAppointmentId);
                            appointmentCard.setAttribute('data-patient-name', patientName);
                            appointmentCard.setAttribute('data-therapist-name', therapistName);
                            appointmentCard.setAttribute('data-therapist-id', therapistId);
                            appointmentCard.setAttribute('data-therapist-specialization', therapistSpecialization);
                            appointmentCard.setAttribute('data-status', status);
                            appointmentCard.setAttribute('data-time', time);
                            appointmentCard.setAttribute('data-date', date);
                            appointmentCard.setAttribute('data-visit-type', visitType);
                            appointmentCard.setAttribute('data-notes', notes);
                            
                            // Add event listeners
                            appointmentCard.onclick = function() { showAppointmentDetails(this); };
                            appointmentCard.onmouseover = function() { showAppointmentTooltip(this); };
                            appointmentCard.onmouseout = hideAppointmentTooltip;
                            
                            // Add content to appointment card
                            appointmentCard.innerHTML = `
                                <div class="flex items-center gap-1">
                                    ${statusIcon}
                                    <span class="font-semibold">${time}</span>
                                </div>
                            `;
                            
                            // Check if this is an emergency and add indicator
                            if (visitType === 'Emergency') {
                                appointmentCard.classList.add('border-r-4', 'border-red-500', 'animate-pulse');
                                
                                // Add emergency indicator icon
                                const timeContainer = appointmentCard.querySelector('div.flex');
                                const emergencyIcon = document.createElement('span');
                                emergencyIcon.className = 'inline-flex items-center justify-center w-4 h-4 ml-auto bg-red-600 text-white rounded-full';
                                emergencyIcon.title = 'Emergency';
                                emergencyIcon.innerHTML = '<i class="fa-solid fa-exclamation text-[8px]"></i>';
                                timeContainer.appendChild(emergencyIcon);
                            }
                            
                            // Add the new appointment to the container
                            appointmentsContainer.appendChild(appointmentCard);
                            
                            // Show success message
                            showNotification('Appointment successfully booked!', 'success');
                        } else {
                            showNotification('Could not find the selected date on the calendar.', 'error');
                        }
                    }
                } else {
                    showNotification(data.message || 'Error saving appointment', 'error');
                }
            })
            .catch(error => {
                console.error('Error saving appointment:', error);
                showNotification('Error saving appointment: ' + error.message, 'error');
            })
            .finally(() => {
                // Reset button state
                submitBtn.disabled = false;
                submitBtn.textContent = originalBtnText;
                
                // Close the modal
                closeAppointmentModal();
            });
            
            // Reset edit mode
            document.getElementById('editMode').value = "false";
            document.getElementById('editAppointmentId').value = "";
        }
        
        // Helper function to update appointment card attributes
        function updateAppointmentCardAttributes(card, data) {
            card.setAttribute('data-patient-name', data.patientName);
            card.setAttribute('data-therapist-name', data.therapistName);
            card.setAttribute('data-therapist-id', data.therapistId);
            card.setAttribute('data-therapist-specialization', data.therapistSpecialization);
            card.setAttribute('data-date', data.date);
            card.setAttribute('data-time', data.time);
            card.setAttribute('data-status', data.status);
            card.setAttribute('data-visit-type', data.visitType);
            card.setAttribute('data-notes', data.notes);
            
            // Update status appearance
            let statusColor = '';
            let statusIcon = '';
            
            switch(data.status) {
                case 'Pending':
                    statusColor = 'bg-yellow-100 text-yellow-800 dark:bg-yellow-800/30 dark:text-yellow-400 border-l-4 border-yellow-500';
                    statusIcon = '<i class="fa-solid fa-clock size-3"></i>';
                    break;
                case 'Scheduled':
                    statusColor = 'bg-blue-100 text-blue-800 dark:bg-blue-800/30 dark:text-blue-400 border-l-4 border-blue-500';
                    statusIcon = '<i class="fa-solid fa-calendar-check size-3"></i>';
                    break;
                case 'Completed':
                    statusColor = 'bg-green-100 text-green-800 dark:bg-green-800/30 dark:text-green-400 border-l-4 border-green-500';
                    statusIcon = '<i class="fa-solid fa-check size-3"></i>';
                    break;
                case 'Cancelled':
                    statusColor = 'bg-red-100 text-red-800 dark:bg-red-800/30 dark:text-red-400 border-l-4 border-red-500';
                    statusIcon = '<i class="fa-solid fa-times size-3"></i>';
                    break;
                case 'Rescheduled':
                    statusColor = 'bg-purple-100 text-purple-800 dark:bg-purple-800/30 dark:text-purple-400 border-l-4 border-purple-500';
                    statusIcon = '<i class="fa-solid fa-rotate size-3"></i>';
                    break;
            }
            
            // Remove all status-related classes and add the new ones
            card.className = card.className.replace(/bg-\w+-\d+ text-\w+-\d+ dark:bg-\w+-\d+\/\d+ dark:text-\w+-\d+ border-l-\d+ border-\w+-\d+/g, '').trim();
            card.className += ' appointment-card p-1 text-xs rounded ' + statusColor + ' truncate shadow-sm hover:shadow-md transition-shadow duration-200 cursor-pointer';
            
            // Update the icon and time
            card.innerHTML = `
                <div class="flex items-center gap-1">
                    ${statusIcon}
                    <span class="font-semibold">${data.time}</span>
                </div>
            `;
        }

        // Helper function to format date
        function formatDateForDisplay(dateStr) {
            const date = new Date(dateStr);
            return date.toLocaleDateString('en-US', {
                weekday: 'long',
                month: 'long',
                day: 'numeric',
                year: 'numeric'
            });
        }
        
        // Open add appointment modal with pre-selected date
        function openAppointmentModal(event, selectedDate = null) {
            // Prevent event from propagating
            if (event) {
                event.stopPropagation();
            }
            
            // Reset the form and edit mode
            document.getElementById('appointmentForm').reset();
            document.getElementById('editMode').value = "false";
            document.getElementById('editAppointmentId').value = "";
            document.getElementById('modalTitle').textContent = 'Book New Appointment';
            document.getElementById('bookAppointmentBtn').textContent = 'Book Appointment';
            
            // Default status to Scheduled for new appointments
            document.getElementById('status').value = 'Scheduled';
            
            const modal = document.getElementById('appointmentModal');
            const selectedDateInput = document.getElementById('selectedDate');
            const appointmentDateInput = document.getElementById('appointment_date');
            
            // If a date is passed, set it in both inputs
            if (selectedDate) {
                selectedDateInput.value = selectedDate;
                appointmentDateInput.value = selectedDate;
                document.getElementById('displaySelectedDate').textContent = formatDateForDisplay(selectedDate);
            } else {
                // If no specific date, use today's date
                const today = new Date().toISOString().split('T')[0];
                selectedDateInput.value = today;
                appointmentDateInput.value = today;
                document.getElementById('displaySelectedDate').textContent = formatDateForDisplay(today);
            }
            
            // Show the modal with animation
            modal.classList.remove('hidden');
            setTimeout(() => {
                modal.querySelector('.modal-enter').classList.add('modal-enter-active');
            }, 10);
        }

        function closeAppointmentModal() {
            const modal = document.getElementById('appointmentModal');
            const modalContent = modal.querySelector('.modal-enter');
            
            // Add exit animation
            modalContent.style.transition = 'opacity 300ms, transform 300ms';
            modalContent.style.opacity = '0';
            modalContent.style.transform = 'translateY(20px)';
            
            // Hide modal after animation completes
            setTimeout(() => {
                modal.classList.add('hidden');
                document.body.classList.remove('overflow-hidden');
                
                // Reset animation
                modalContent.style.transition = '';
                modalContent.style.opacity = '';
                modalContent.style.transform = '';
                modalContent.classList.remove('modal-enter-active');
                
                // Reset form and edit mode
                document.getElementById('appointmentForm').reset();
                document.getElementById('consultationFee').textContent = '₱0.00';
                document.getElementById('editMode').value = "false";
                document.getElementById('editAppointmentId').value = "";
                document.getElementById('modalTitle').textContent = 'Book New Appointment';
                document.getElementById('bookAppointmentBtn').textContent = 'Book Appointment';
            }, 300);
        }
        
        // Update therapist options based on selected specialization
        function updateTherapistOptions() {
            const specialization = document.getElementById('specialization').value;
            const therapistSelect = document.getElementById('therapist');
            
            // Clear any current selection
            therapistSelect.value = '';
            
            // Reset consultation fee display
            document.getElementById('consultationFee').textContent = '₱0.00';
            
            if (!specialization) {
                // If no specialization selected, show only the default option
                Array.from(therapistSelect.options).forEach(option => {
                    if (option.value === '') {
                        option.style.display = 'block';
                    } else {
                        option.style.display = 'none';
                    }
                });
                return;
            }
            
            // Show only matching therapists
            let matchFound = false;
            Array.from(therapistSelect.options).forEach(option => {
                if (option.value === '') {
                    option.style.display = 'block'; // Always show the default option
                } else if (option.getAttribute('data-specialization') === specialization) {
                    option.style.display = 'block';
                    matchFound = true;
                } else {
                    option.style.display = 'none';
                }
            });
            
            // Show notification if no therapists with selected specialization
            if (!matchFound) {
                showNotification('No therapists available for this specialization. Please select a different specialization.', 'error');
            }
        }
        
        // Update consultation fee when therapist is selected
        function updateConsultationFee() {
            const therapistSelect = document.getElementById('therapist');
            const feeDisplay = document.getElementById('consultationFee');
            
            if (therapistSelect.value) {
                const selectedOption = therapistSelect.options[therapistSelect.selectedIndex];
                const fee = selectedOption.getAttribute('data-fee') || 0;
                feeDisplay.textContent = `₱${parseFloat(fee).toFixed(2)}`;
            } else {
                feeDisplay.textContent = '₱0.00';
            }
        }
        
        // Form validation
        function validateAppointmentForm() {
            const form = document.getElementById('appointmentForm');
            let isValid = true;
            const validationMessages = document.getElementById('validationMessages');
            validationMessages.innerHTML = '';
            
            // Check required fields
            const requiredFields = form.querySelectorAll('[required]');
            requiredFields.forEach(field => {
                if (!field.value.trim()) {
                    isValid = false;
                    field.classList.add('border-red-500');
                    
                    // Add validation message
                    const fieldName = field.previousElementSibling ? field.previousElementSibling.textContent.replace('*', '') : 'Field';
                    const message = document.createElement('div');
                    message.className = 'bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-2';
                    message.innerHTML = `
                        <div class="flex items-center">
                            <i class="fa-solid fa-exclamation-circle mr-2"></i>
                            <span>${fieldName} is required</span>
                        </div>
                    `;
                    validationMessages.appendChild(message);
                } else {
                    field.classList.remove('border-red-500');
                }
            });
            
            // Check email format
            const emailField = document.getElementById('email');
            if (emailField.value && !isValidEmail(emailField.value)) {
                isValid = false;
                emailField.classList.add('border-red-500');
                
                const message = document.createElement('div');
                message.className = 'bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-2';
                message.innerHTML = `
                    <div class="flex items-center">
                        <i class="fa-solid fa-exclamation-circle mr-2"></i>
                        <span>Please enter a valid email address</span>
                    </div>
                `;
                validationMessages.appendChild(message);
            }
            
            return isValid;
        }
        
        // Helper function to validate email format
        function isValidEmail(email) {
            const re = /^(([^<>()\[\]\\.,;:\s@"]+(\.[^<>()\[\]\\.,;:\s@"]+)*)|(".+"))@((\[[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}])|(([a-zA-Z\-0-9]+\.)+[a-zA-Z]{2,}))$/;
            return re.test(String(email).toLowerCase());
        }
        
        // Close when clicking outside modals
        window.addEventListener('click', function(event) {
            const appointmentDetailsModal = document.getElementById('appointmentDetailsModal');
            const appointmentModal = document.getElementById('appointmentModal');
            
            // Only close modals if clicking directly on the modal background, not just anywhere on the document
            if (event.target === appointmentDetailsModal) {
                closeAppointmentDetails();
            }
            
            if (event.target === appointmentModal) {
                closeAppointmentModal();
            }
        });
        
        // Keyboard accessibility - close modals with Escape key
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                closeAppointmentDetails();
                closeAppointmentModal();
            }
        });
        
        // Initialize dark mode toggle
        document.addEventListener('DOMContentLoaded', function() {
            const themeToggleBtn = document.getElementById('theme-toggle');
            
            if (themeToggleBtn) {
                themeToggleBtn.addEventListener('click', function() {
                    // Check if document has dark class
                    if (document.documentElement.classList.contains('dark')) {
                        // Switch to light mode
                        document.documentElement.classList.remove('dark');
                        localStorage.setItem('hs_theme', 'light');
                    } else {
                        // Switch to dark mode
                        document.documentElement.classList.add('dark');
                        localStorage.setItem('hs_theme', 'dark');
                    }
                });
            }
            
            // Set up event listeners
            document.getElementById('therapist').addEventListener('change', updateConsultationFee);
            
            // Form submission
            document.getElementById('appointmentForm').addEventListener('submit', function(e) {
                e.preventDefault();
                
                if (validateAppointmentForm()) {
                    // Check availability before proceeding
                    checkAppointmentAvailability(function(isAvailable) {
                        if (isAvailable) {
                            // If available, proceed with adding appointment
                            addAppointmentToCalendar();
                        }
                    });
                }
            });
            
            // Initialize periodic status updates
            refreshAppointmentStatuses();
            setInterval(refreshAppointmentStatuses, 30000);  // Check every 30 seconds
        });
    </script>
</body>
</html>
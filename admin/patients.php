<?php
// Auth gate — must be authenticated and admin
if (session_status() === PHP_SESSION_NONE) { session_start(); }

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: /TheraCare/authentication/login.php');
    exit();
}

// Prevent browser from caching admin pages
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: Sat, 01 Jan 2000 00:00:00 GMT");

// Database connection
$servername = "localhost";
$username = "root"; // Change if needed
$password = ""; // Change if needed
$dbname = "theracare";

// Create connection
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// CSRF token for all POST actions
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (
        !isset($_POST['csrf_token']) ||
        !isset($_SESSION['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        http_response_code(403);
        exit;
    }
}

// Handle AJAX requests
if (isset($_GET['action']) || (isset($_POST['action']) && $_SERVER['REQUEST_METHOD'] === 'POST')) {
    $action = isset($_GET['action']) ? $_GET['action'] : $_POST['action'];
    
    header('Content-Type: application/json');
    
    switch ($action) {
        case 'get_patients':
            // Get all patients with therapist information
            $query = "SELECT 
                p.id, 
                p.first_name, 
                p.last_name, 
                p.email, 
                p.phone, 
                p.treatment_needed,
                p.medical_history, 
                (SELECT CONCAT(t.first_name, ' ', t.last_name) 
                    FROM therapists t 
                    JOIN appointments a ON t.id = a.therapist_id 
                    WHERE a.patient_id = p.id 
                    ORDER BY a.date DESC LIMIT 1) AS therapist_name,
                (SELECT t.specialization 
                    FROM therapists t 
                    JOIN appointments a ON t.id = a.therapist_id 
                    WHERE a.patient_id = p.id 
                    ORDER BY a.date DESC LIMIT 1) AS therapist_specialization,
                (SELECT COUNT(*) FROM appointments WHERE patient_id = p.id) AS appointment_count,
                (SELECT COUNT(*) FROM appointments WHERE patient_id = p.id AND status = 'Completed') AS completed_appointments
            FROM patients p
            ORDER BY p.id DESC";
            
            $result = $conn->query($query);
            $patients = [];
            
            if ($result && $result->num_rows > 0) {
                while ($row = $result->fetch_assoc()) {
                    // Calculate completion rate
                    $total = intval($row['appointment_count']);
                    $completed = intval($row['completed_appointments']);
                    $row['completion_rate'] = $total > 0 ? round(($completed / $total) * 100) : 0;
                    
                    $patients[] = $row;
                }
            }
            
            echo json_encode(['data' => $patients]);
            break;
            
        case 'get_patient':
            $id = intval($_GET['id']);
            $query = "SELECT * FROM patients WHERE id = $id";
            $result = $conn->query($query);
            
            if ($result && $result->num_rows > 0) {
                $patient = $result->fetch_assoc();
                echo json_encode($patient);
            } else {
                echo json_encode(['error' => 'Patient not found']);
            }
            break;
            
        case 'add_patient':
            // Extract form data
            $first_name = $conn->real_escape_string($_POST['first_name']);
            $last_name = $conn->real_escape_string($_POST['last_name']);
            $email = $conn->real_escape_string($_POST['email']);
            $phone = $conn->real_escape_string($_POST['phone']);
            $treatment_needed = $conn->real_escape_string($_POST['treatment_needed']);
            $medical_history = $conn->real_escape_string($_POST['medical_history']);
            $password = $conn->real_escape_string($_POST['password']);

            // Password complexity policy
            if (
                strlen($password) < 8 ||
                !preg_match("/[A-Z]/", $password) ||
                !preg_match("/[0-9]/", $password) ||
                !preg_match("/[!@#$%^&*]/", $password)
            ) {
                echo json_encode([
                    'success' => false,
                    'message' => 'Password must be at least 8 characters and include an uppercase letter, a number, and a special character (!@#$%^&*).'
                ]);
                break;
            }
            
            // Check if email already exists
            $checkQuery = "SELECT id FROM users WHERE email = '$email'";
            $checkResult = $conn->query($checkQuery);
            
            if ($checkResult && $checkResult->num_rows > 0) {
                echo json_encode(['success' => false, 'message' => 'Email already exists']);
                break;
            }
            
            // Begin transaction
            $conn->begin_transaction();
            
            try {
                // Insert user account
                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                $userQuery = "INSERT INTO users (email, password, role, first_name, last_name) 
                             VALUES ('$email', '$hashedPassword', 'patient', '$first_name', '$last_name')";
                
                if (!$conn->query($userQuery)) {
                    throw new Exception("Error creating user account: " . $conn->error);
                }
                
                $userId = $conn->insert_id;
                
                // Insert patient profile
                $patientQuery = "INSERT INTO patients (id, email, phone, medical_history, treatment_needed, first_name, last_name) 
                               VALUES ($userId, '$email', '$phone', '$medical_history', '$treatment_needed', '$first_name', '$last_name')";
                
                if (!$conn->query($patientQuery)) {
                    throw new Exception("Error creating patient profile: " . $conn->error);
                }
                
                // Commit transaction
                $conn->commit();
                
                echo json_encode(['success' => true, 'message' => 'Patient added successfully']);
            } catch (Exception $e) {
                // Rollback transaction on error
                $conn->rollback();
                echo json_encode(['success' => false, 'message' => $e->getMessage()]);
            }
            break;
            
        case 'update_patient':
            // Extract form data
            $id = intval($_POST['id']);
            $first_name = $conn->real_escape_string($_POST['first_name']);
            $last_name = $conn->real_escape_string($_POST['last_name']);
            $email = $conn->real_escape_string($_POST['email']);
            $phone = $conn->real_escape_string($_POST['phone']);
            $treatment_needed = $conn->real_escape_string($_POST['treatment_needed']);
            $medical_history = $conn->real_escape_string($_POST['medical_history']);
            
            // Check if email is being changed and already exists
            $checkQuery = "SELECT id FROM users WHERE email = '$email' AND id != $id";
            $checkResult = $conn->query($checkQuery);
            
            if ($checkResult && $checkResult->num_rows > 0) {
                echo json_encode(['success' => false, 'message' => 'Email already exists']);
                break;
            }
            
            // Begin transaction
            $conn->begin_transaction();
            
            try {
                // Update patient profile
                $patientQuery = "UPDATE patients SET 
                               first_name = '$first_name',
                               last_name = '$last_name',
                               email = '$email',
                               phone = '$phone',
                               treatment_needed = '$treatment_needed',
                               medical_history = '$medical_history'
                               WHERE id = $id";
                
                if (!$conn->query($patientQuery)) {
                    throw new Exception("Error updating patient profile: " . $conn->error);
                }
                
                // Update user account
                $userQuery = "UPDATE users SET 
                             first_name = '$first_name',
                             last_name = '$last_name',
                             email = '$email'
                             WHERE id = $id";
                
                if (!$conn->query($userQuery)) {
                    throw new Exception("Error updating user account: " . $conn->error);
                }
                
                // Commit transaction
                $conn->commit();
                
                echo json_encode(['success' => true, 'message' => 'Patient updated successfully']);
            } catch (Exception $e) {
                // Rollback transaction on error
                $conn->rollback();
                echo json_encode(['success' => false, 'message' => $e->getMessage()]);
            }
            break;
            
        case 'delete_patient':
            $id = intval($_POST['id']);
            
            // Begin transaction
            $conn->begin_transaction();
            
            try {
                // Delete patient profile - should cascade to appointments
                $patientQuery = "DELETE FROM patients WHERE id = $id";
                
                if (!$conn->query($patientQuery)) {
                    throw new Exception("Error deleting patient profile: " . $conn->error);
                }
                
                // Delete user account
                $userQuery = "DELETE FROM users WHERE id = $id";
                
                if (!$conn->query($userQuery)) {
                    throw new Exception("Error deleting user account: " . $conn->error);
                }
                
                // Commit transaction
                $conn->commit();
                
                echo json_encode(['success' => true, 'message' => 'Patient deleted successfully']);
            } catch (Exception $e) {
                // Rollback transaction on error
                $conn->rollback();
                echo json_encode(['success' => false, 'message' => $e->getMessage()]);
            }
            break;
            
        default:
            echo json_encode(['error' => 'Invalid action']);
            break;
    }
    
    exit;
}

// Get dashboard stats for initial page load
$statsQuery = "SELECT 
    (SELECT COUNT(*) FROM patients) AS total_patients,
    (SELECT COUNT(*) FROM patients WHERE treatment_needed = 'Orthopedic Physical Therapy') AS orthopedic_patients,
    (SELECT COUNT(*) FROM appointments) AS total_appointments,
    (SELECT COUNT(*) FROM appointments WHERE status = 'Completed') AS completed_appointments";

$statsResult = $conn->query($statsQuery);
$stats = $statsResult->fetch_assoc();

// Calculate completion rate
$completionRate = ($stats['total_appointments'] > 0) ? 
    round(($stats['completed_appointments'] / $stats['total_appointments']) * 100) : 0;

// Fetch therapists for dropdown
$therapistsQuery = "SELECT id, first_name, last_name, specialization FROM therapists ORDER BY first_name, last_name";
$therapistsResult = $conn->query($therapistsQuery);
$therapists = [];

if ($therapistsResult && $therapistsResult->num_rows > 0) {
    while ($row = $therapistsResult->fetch_assoc()) {
        $therapists[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Patient Management | Thera Care</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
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
    
    <!-- Custom CSS -->
    <style>
        :root {
            --primary: #b5e4ff;
            --primary-dark: #0578ff;
            --success: #10b981;
            --danger: #ef4444;
            --warning: #f59e0b;
            --info: #3b82f6;
        }
        
        body {
            font-family: 'SF Pro Display', -apple-system, BlinkMacSystemFont, system-ui, sans-serif;
            background-color: #f8fafc;
            -webkit-font-smoothing: antialiased;
        }
        
        .ios-card {
            border-radius: 16px;
            box-shadow: 0 4px 24px rgba(5, 120, 255, 0.06);
            transition: all 0.2s ease-in-out;
        }
        
        .ios-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 24px rgba(5, 120, 255, 0.12);
        }
        
        .ios-input {
            border-radius: 12px;
            font-size: 15px;
            padding: 12px 16px;
            transition: all 0.2s ease;
            border: 1px solid #e2e8f0;
        }
        
        .ios-input:focus {
            border-color: var(--primary-dark);
            box-shadow: 0 0 0 4px rgba(5, 120, 255, 0.15);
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
        
        /* Custom scrollbar */
        ::-webkit-scrollbar {
            width: 8px;
            height: 8px;
        }

        ::-webkit-scrollbar-track {
            background: #f1f5f9;
            border-radius: 8px;
        }

        ::-webkit-scrollbar-thumb {
            background: #0082cd;
            border-radius: 8px;
        }

        ::-webkit-scrollbar-thumb:hover {
            background: #0069a7;
        }

        .action-btn {
            width: 2rem;
            height: 2rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        
        /* Modal and Toast Styles */
        .modal-backdrop {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: rgba(0, 0, 0, 0.7);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 50;
            opacity: 0;
            visibility: hidden;
            transition: opacity 0.2s ease, visibility 0.2s ease;
        }
        
        .modal-backdrop.show {
            opacity: 1;
            visibility: visible;
        }
        
        .modal {
            background-color: white;
            border-radius: 0.5rem;
            width: 100%;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.2);
            transform: translateY(20px) scale(0.95);
            opacity: 0;
            transition: transform 0.2s ease, opacity 0.2s ease;
        }
        
        .modal-backdrop.show .modal {
            transform: translateY(0) scale(1);
            opacity: 1;
        }
        
        .toast {
            position: fixed;
            bottom: 1rem;
            right: 1rem;
            width: 350px;
            border-radius: 0.5rem;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            z-index: 100;
            transform: translateY(100px);
            opacity: 0;
            transition: all 0.3s ease;
        }
        .toast.show { transform: translateY(0); opacity: 1; }
        .toast.success { background-color: white; border-left: 4px solid #10b981; }
        .toast.error { background-color: white; border-left: 4px solid #ef4444; }
        .toast-header { border-bottom: 1px solid #e5e7eb; }
        .toast.success .toast-header { color: #10b981; }
        .toast.error .toast-header { color: #ef4444; }
        
        /* Custom Table Styles to match therapist.php */
        #patientsTable {
            border-collapse: separate;
            border-spacing: 0;
            width: 100%;
            color: white;
        }
        
        #patientsTable thead th {
            background-color: #0f172a;
            color: #94a3b8;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            padding: 0.75rem 1rem;
            border-bottom: 1px solid #1e293b;
        }
        
        #patientsTable tbody tr {
            background-color: #0f172a;
            border-bottom: 1px solid #1e293b;
            transition: all 0.2s;
        }
        
        #patientsTable tbody tr:hover {
            background-color: #1e293b;
        }
        
        #patientsTable tbody td {
            padding: 1rem;
            vertical-align: middle;
        }
        
        .dataTables_wrapper .dataTables_length, 
        .dataTables_wrapper .dataTables_filter,
        .dataTables_wrapper .dataTables_info,
        .dataTables_wrapper .dataTables_processing,
        .dataTables_wrapper .dataTables_paginate {
            color: #94a3b8 !important;
            font-size: 0.875rem !important;
            padding: 0.5rem 0;
        }
        
        .dataTables_wrapper .dataTables_length select,
        .dataTables_wrapper .dataTables_filter input {
            background-color: #1e293b !important;
            color: white !important;
            border: 1px solid #334155 !important;
            border-radius: 0.5rem !important;
            padding: 0.5rem 0.75rem !important;
            margin-left: 0.5rem;
            font-size: 0.875rem !important;
        }
        
        .dataTables_wrapper .dataTables_filter input {
            width: 200px !important;
        }
        
        .dataTables_wrapper .dataTables_filter input:focus {
            box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.5) !important;
            outline: none !important;
        }
        
        table.dataTable tbody tr {
            background-color: transparent !important;
            color: white !important;
        }
        
        table.dataTable thead th,
        table.dataTable thead td {
            border-bottom: 1px solid #1e293b !important;
        }
        
        table.dataTable.no-footer {
            border-bottom: 1px solid #1e293b !important;
        }
        
        /* Custom Pagination Styles (matching therapist.php) */
        #paginationContainer {
            display: none; /* Initially hidden, will be shown after table loads */
        }
        
        .pagination-link {
            transition: all 0.2s;
        }
        
        .pagination-link:hover:not(.opacity-50) {
            background-color: #334155;
        }
        
        /* Hide default DataTables pagination but keep functionality */
        .dataTables_paginate {
            visibility: hidden;
            height: 0;
            overflow: hidden;
            margin: 0 !important;
            padding: 0 !important;
        }
        
        /* Custom styles for empty table state */
        .dataTables_empty {
            background-color: #0f172a !important;
            padding: 3rem !important;
        }
    </style>
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
</head>
<body class="font-inter bg-gray-50 min-h-screen">

<div class="flex h-screen">
    <!-- Sidebar -->
    <aside class="w-64 bg-[#0f172a] text-gray-800 flex-shrink-0 border-r border-gray-200">
        <?php include('sidebar.php'); ?>
    </aside>

    <!-- Main Content -->
    <main class="flex-1 bg-gray-50 overflow-y-auto">
        <!-- Header with Bottom Border Line -->
        <div class="px-6 py-4 border-b border-gray-200 w-full">
          <div class="flex items-center justify-between">
            <!-- Left Side -->
            <div class="flex-1 min-w-0">
              <h1 class="text-xl font-semibold text-slate-800 truncate">
                Patient Management
              </h1>
              <p class="text-sm text-slate-500 mt-1">
                Manage patients, appointments, and medical records
              </p>
            </div>
            
            <!-- Right Side -->
            <div class="flex items-center gap-2 sm:gap-3">
              <!-- Notification Button -->
              <div class="relative">
                <button type="button" class="p-2 text-slate-500 hover:bg-slate-100 rounded-full transition-colors relative">
                  <i class="fa-solid fa-bell text-sm"></i>
                  <!-- Notification Indicator -->
                  <span class="absolute top-1.5 right-1.5 block h-2 w-2 rounded-full bg-red-500 ring-2 ring-white"></span>
                </button>
              </div>
              
              <!-- User Avatar -->
              <div class="relative inline-flex">
                <button id="user-dropdown" type="button" class="flex items-center gap-x-2 rounded-full border-2 border-gray-200 p-1 text-slate-700 hover:border-gray-300 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 transition">
                  <img class="size-8 rounded-full object-cover" src="https://images.unsplash.com/photo-1568602471122-7832951cc4c5?ixlib=rb-4.0.3&ixid=MnwxMjA3fDB8MHxwaG90by1wYWdlfHx8fGVufDB8fHx8&auto=format&fit=facearea&facepad=2&w=320&h=320&q=80" alt="User avatar">
                  <span class="hidden md:inline-flex font-medium text-sm">Admin</span>
                </button>
              </div>
            </div>
          </div>
        </div>

        <!-- Stats Cards with Dark Navy Theme -->
        <div class="px-6 py-4">
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                <!-- Total Patients Card -->
                <div class="bg-[#0f172a] rounded-xl border border-[#1e293b] p-4">
                    <div class="flex items-center">
                        <span class="inline-flex items-center justify-center size-8 rounded-full bg-blue-900/40 text-blue-400">
                            <i class="fas fa-users"></i>
                        </span>
                        <div class="ml-4">
                            <p class="text-sm text-slate-400">Total Patients</p>
                            <div class="flex items-center">
                                <h3 class="text-2xl font-bold text-white" id="totalPatients"><?php echo $stats['total_patients']; ?></h3>
                                <span class="text-green-400 text-sm ml-2">
                                    <i class="fas fa-arrow-up"></i> 
                                    <?php echo rand(5, 15); ?>%
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Orthopedic Patients Card -->
                <div class="bg-[#0f172a] rounded-xl border border-[#1e293b] p-4">
                    <div class="flex items-center">
                        <span class="inline-flex items-center justify-center size-8 rounded-full bg-emerald-900/40 text-emerald-400">
                            <i class="fas fa-walking"></i>
                        </span>
                        <div class="ml-4">
                            <p class="text-sm text-slate-400">Orthopedic Patients</p>
                            <div class="flex items-center">
                                <h3 class="text-2xl font-bold text-white" id="orthopedicPatients"><?php echo $stats['orthopedic_patients']; ?></h3>
                                <span class="text-green-400 text-sm ml-2">
                                    <i class="fas fa-arrow-up"></i> 
                                    <?php echo rand(2, 10); ?>%
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Total Appointments Card -->
                <div class="bg-[#0f172a] rounded-xl border border-[#1e293b] p-4">
                    <div class="flex items-center">
                        <span class="inline-flex items-center justify-center size-8 rounded-full bg-purple-900/40 text-purple-400">
                            <i class="fas fa-calendar-check"></i>
                        </span>
                        <div class="ml-4">
                            <p class="text-sm text-slate-400">Total Appointments</p>
                            <div class="flex items-center">
                                <h3 class="text-2xl font-bold text-white" id="totalAppointments"><?php echo $stats['total_appointments']; ?></h3>
                                <span class="text-green-400 text-sm ml-2">
                                    <i class="fas fa-arrow-up"></i> 
                                    <?php echo rand(10, 20); ?>%
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Completion Rate Card -->
                <div class="bg-[#0f172a] rounded-xl border border-[#1e293b] p-4">
                    <div class="flex justify-between items-center mb-2">
                        <p class="text-sm text-slate-400">Completion Rate</p>
                        <span class="text-white font-medium" id="completionRate"><?php echo $completionRate; ?>%</span>
                    </div>
                    <div class="w-full bg-[#1e293b] rounded-full h-2">
                        <div class="bg-blue-500 h-2 rounded-full" style="width: <?php echo $completionRate; ?>%"></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Patient Management Table -->
        <div class="p-4 sm:p-6 md:p-8">
            <div class="bg-[#0f172a] rounded-xl overflow-hidden border border-[#1e293b] mb-8">
                <!-- Header -->
                <div class="p-4">
                    <div class="flex flex-wrap items-center justify-between">
                        <!-- Left side - Title and subtitle -->
                        <div>
                            <div class="flex items-center gap-2">
                                <h2 class="text-xl font-semibold text-white">
                                    Patients
                                </h2>
                                <span class="inline-flex items-center justify-center size-6 rounded-md bg-blue-900/50 text-blue-400 text-sm font-medium" id="patientCount">
                                    <?php echo $stats['total_patients']; ?>
                                </span>
                            </div>
                            <p class="text-sm text-slate-400 mt-0.5">
                                Manage patient records and appointments
                            </p>
                        </div>
                        
                        <!-- Right side - Actions -->
                        <div class="flex items-center gap-2">
                            <!-- Search input -->
                            <div class="relative">
                                <div class="absolute inset-y-0 start-0 flex items-center pointer-events-none z-20 ps-3">
                                    <svg class="h-4 w-4 text-slate-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                                    </svg>
                                </div>
                                <input type="text" id="searchInput" class="py-2 px-3 ps-10 block w-full md:w-64 text-sm rounded-lg bg-[#1e293b] border-transparent text-white placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-blue-500" placeholder="Search patients..." autocomplete="off">
                            </div>
                            
                            <!-- Loading Indicator -->
                            <div id="loadingIndicator" class="animate-spin hidden">
                                <svg class="h-5 w-5 text-slate-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                </svg>
                            </div>
                            
                            <button id="filterBtn" class="px-3 py-2 bg-[#1e293b] text-white rounded-lg hover:bg-slate-700 transition flex items-center">
                                <i class="fas fa-filter mr-2"></i> Filter
                            </button>
                            <button id="exportBtn" class="px-3 py-2 bg-[#1e293b] text-white rounded-lg hover:bg-slate-700 transition flex items-center">
                                <i class="fas fa-download mr-2"></i> Export
                            </button>
                            <button id="addPatientBtn" class="py-2 px-4 inline-flex items-center gap-x-1.5 text-sm font-semibold rounded-lg bg-blue-600 text-white hover:bg-blue-700">
                                <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                                </svg>
                                Add Patient
                            </button>
                        </div>
                    </div>
                </div>
                
                <!-- Table -->
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-[#1e293b]" id="patientsTable">
                        <thead>
                            <tr>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-400">
                                    <div class="flex items-center">
                                        ID
                                        <svg class="h-4 w-4 ml-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 9l4-4 4 4m0 6l-4 4-4-4" />
                                        </svg>
                                    </div>
                                </th>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-400">
                                    <div class="flex items-center">
                                        Name
                                        <svg class="h-4 w-4 ml-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 9l4-4 4 4m0 6l-4 4-4-4" />
                                        </svg>
                                    </div>
                                </th>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-400">
                                    Email
                                </th>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-400">
                                    Contact
                                </th>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-400">
                                    Therapist
                                </th>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-400">
                                    Treatment Needed
                                </th>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-400">
                                    Progress
                                </th>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-400">
                                    Status
                                </th>
                                <th scope="col" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-400">
                                    Actions
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#1e293b]">
                            <!-- Table will be populated by DataTables -->
                        </tbody>
                    </table>
                </div>
                
                <!-- Custom Pagination - Will be populated by JavaScript -->
                <div id="paginationContainer">
                    <div class="px-4 py-3 flex items-center justify-between border-t border-[#1e293b]">
                        <div class="text-sm text-slate-400" id="paginationInfo">
                            Loading...
                        </div>
                        <div class="flex items-center space-x-2" id="paginationLinks">
                            <!-- Pagination links will be added here by JavaScript -->
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>
</div>

<!-- Add Patient Modal -->
<div id="addPatientModal" class="modal-backdrop">
    <div class="modal max-w-2xl rounded-xl">
        <!-- Header -->
        <div class="px-6 py-4 bg-[#0f172a] rounded-t-xl">
            <div class="flex items-start justify-between">
                <div>
                    <h3 class="text-lg font-semibold text-white">
                        Add New Patient
                    </h3>
                    <p class="text-sm text-slate-400 mt-1">
                        Create a new patient record in the system
                    </p>
                </div>
                <button type="button" id="closeAddModalBtn" class="text-slate-400 hover:text-white">
                    <span class="sr-only">Close</span>
                    <i class="fa-solid fa-xmark text-lg"></i>
                </button>
            </div>
        </div>
        
        <!-- Body -->
        <div class="px-6 py-4 bg-[#0f172a] overflow-y-auto max-h-[60vh]">
            <form id="addPatientForm">
                <input type="hidden" name="action" value="add_patient">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                
                <div class="grid grid-cols-1 gap-y-4 gap-x-4 sm:grid-cols-2">
                    <!-- Basic Details -->
                    <div class="sm:col-span-2">
                        <h4 class="text-sm font-medium text-slate-300 mb-3 border-b border-slate-700 pb-1">Basic Information</h4>
                    </div>
                    
                    <div>
                        <label for="first_name" class="block text-sm font-medium text-slate-300 mb-1">First Name</label>
                        <input type="text" name="first_name" id="first_name" class="py-2 px-3 block w-full text-sm rounded-lg bg-[#1e293b] border-transparent text-white placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-blue-500" required>
                    </div>

                    <div>
                        <label for="last_name" class="block text-sm font-medium text-slate-300 mb-1">Last Name</label>
                        <input type="text" name="last_name" id="last_name" class="py-2 px-3 block w-full text-sm rounded-lg bg-[#1e293b] border-transparent text-white placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-blue-500" required>
                    </div>

                    <!-- Contact Details -->
                    <div class="sm:col-span-2 mt-2">
                        <h4 class="text-sm font-medium text-slate-300 mb-3 border-b border-slate-700 pb-1">Contact Information</h4>
                    </div>

                    <div>
                        <label for="email" class="block text-sm font-medium text-slate-300 mb-1">Email Address</label>
                        <input type="email" name="email" id="email" class="py-2 px-3 block w-full text-sm rounded-lg bg-[#1e293b] border-transparent text-white placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-blue-500" required>
                    </div>

                    <div>
                        <label for="phone" class="block text-sm font-medium text-slate-300 mb-1">Phone Number</label>
                        <input type="text" name="phone" id="phone" class="py-2 px-3 block w-full text-sm rounded-lg bg-[#1e293b] border-transparent text-white placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-blue-500">
                    </div>

                    <!-- Medical Details -->
                    <div class="sm:col-span-2 mt-2">
                        <h4 class="text-sm font-medium text-slate-300 mb-3 border-b border-slate-700 pb-1">Medical Information</h4>
                    </div>

                    <div class="sm:col-span-2">
                        <label for="treatment_needed" class="block text-sm font-medium text-slate-300 mb-1">Treatment Needed</label>
                        <select name="treatment_needed" id="treatment_needed" class="py-2 px-3 block w-full text-sm rounded-lg bg-[#1e293b] border-transparent text-white placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-blue-500">
                            <option value="">Select Treatment (Optional)</option>
                            <option value="Orthopedic Physical Therapy">Orthopedic Physical Therapy</option>
                            <option value="Neurological Physical Therapy">Neurological Physical Therapy</option>
                            <option value="Pediatric Physical Therapy">Pediatric Physical Therapy</option>
                            <option value="Geriatric Physical Therapy">Geriatric Physical Therapy</option>
                            <option value="Sports Physical Therapy">Sports Physical Therapy</option>
                            <option value="Cardiopulmonary Physical Therapy">Cardiopulmonary Physical Therapy</option>
                            <option value="Vestibular Rehabilitation">Vestibular Rehabilitation</option>
                            <option value="Pelvic Floor Physical Therapy">Pelvic Floor Physical Therapy</option>
                            <option value="Oncologic Physical Therapy">Oncologic Physical Therapy</option>
                            <option value="Hand Therapy">Hand Therapy</option>
                        </select>
                    </div>

                    <div class="sm:col-span-2">
                        <label for="medical_history" class="block text-sm font-medium text-slate-300 mb-1">Medical History</label>
                        <textarea name="medical_history" id="medical_history" rows="3" class="py-2 px-3 block w-full text-sm rounded-lg bg-[#1e293b] border-transparent text-white placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-blue-500"></textarea>
                    </div>

                    <!-- Account Details -->
                    <div class="sm:col-span-2 mt-2">
                        <h4 class="text-sm font-medium text-slate-300 mb-3 border-b border-slate-700 pb-1">Account Information</h4>
                    </div>

                    <div>
                        <label for="password" class="block text-sm font-medium text-slate-300 mb-1">Password</label>
                        <input type="password" name="password" id="password" class="py-2 px-3 block w-full text-sm rounded-lg bg-[#1e293b] border-transparent text-white placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-blue-500" required minlength="8"
                               pattern="(?=.*\d)(?=.*[a-z])(?=.*[A-Z])(?=.*[!@#$%^&*]).{8,}"
                               title="Must contain 8+ characters, an uppercase letter, a number, and a special character">
                        <p class="mt-1 text-xs text-slate-400">Minimum 8 characters, with uppercase, number, and special character</p>
                    </div>
                    
                    <div>
                        <label for="confirm_password" class="block text-sm font-medium text-slate-300 mb-1">Confirm Password</label>
                        <input type="password" name="confirm_password" id="confirm_password" class="py-2 px-3 block w-full text-sm rounded-lg bg-[#1e293b] border-transparent text-white placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-blue-500" required minlength="8"
                               pattern="(?=.*\d)(?=.*[a-z])(?=.*[A-Z])(?=.*[!@#$%^&*]).{8,}"
                               title="Must contain 8+ characters, an uppercase letter, a number, and a special character">
                    </div>
                </div>
            </form>
        </div>
        
        <!-- Footer -->
        <div class="px-6 py-4 bg-[#0f172a] border-t border-slate-700 rounded-b-xl flex justify-end gap-2">
            <button type="button" id="cancelAddBtn" class="px-4 py-2 bg-[#1e293b] hover:bg-slate-700 text-white text-sm font-medium rounded-lg">
                Cancel
            </button>
            <button type="button" id="savePatientBtn" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium rounded-lg">
                Add Patient
            </button>
        </div>
    </div>
</div>

<!-- Edit Patient Modal -->
<div id="editPatientModal" class="modal-backdrop">
    <div class="modal max-w-2xl rounded-xl">
        <!-- Header -->
        <div class="px-6 py-4 bg-[#0f172a] rounded-t-xl">
            <div class="flex items-start justify-between">
                <div>
                    <h3 class="text-lg font-semibold text-white">
                        Edit Patient
                    </h3>
                    <p class="text-sm text-slate-400 mt-1">
                        Modify patient details and medical information
                    </p>
                </div>
                <button type="button" id="closeEditModalBtn" class="text-slate-400 hover:text-white">
                    <span class="sr-only">Close</span>
                    <i class="fa-solid fa-xmark text-lg"></i>
                </button>
            </div>
        </div>
        
        <!-- Body -->
        <div class="px-6 py-4 bg-[#0f172a] overflow-y-auto max-h-[60vh]">
            <form id="editPatientForm">
                <input type="hidden" name="action" value="update_patient">
                <input type="hidden" name="id" id="edit_id">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                
                <div class="grid grid-cols-1 gap-y-4 gap-x-4 sm:grid-cols-2">
                    <!-- Basic Details -->
                    <div class="sm:col-span-2">
                        <h4 class="text-sm font-medium text-slate-300 mb-3 border-b border-slate-700 pb-1">Basic Information</h4>
                    </div>
                    
                    <div>
                        <label for="edit_first_name" class="block text-sm font-medium text-slate-300 mb-1">First Name</label>
                        <input type="text" name="first_name" id="edit_first_name" class="py-2 px-3 block w-full text-sm rounded-lg bg-[#1e293b] border-transparent text-white placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-blue-500" required>
                    </div>

                    <div>
                        <label for="edit_last_name" class="block text-sm font-medium text-slate-300 mb-1">Last Name</label>
                        <input type="text" name="last_name" id="edit_last_name" class="py-2 px-3 block w-full text-sm rounded-lg bg-[#1e293b] border-transparent text-white placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-blue-500" required>
                    </div>

                    <!-- Contact Details -->
                    <div class="sm:col-span-2 mt-2">
                        <h4 class="text-sm font-medium text-slate-300 mb-3 border-b border-slate-700 pb-1">Contact Information</h4>
                    </div>

                    <div>
                        <label for="edit_email" class="block text-sm font-medium text-slate-300 mb-1">Email Address</label>
                        <input type="email" name="email" id="edit_email" class="py-2 px-3 block w-full text-sm rounded-lg bg-[#1e293b] border-transparent text-white placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-blue-500" required>
                    </div>

                    <div>
                        <label for="edit_phone" class="block text-sm font-medium text-slate-300 mb-1">Phone Number</label>
                        <input type="text" name="phone" id="edit_phone" class="py-2 px-3 block w-full text-sm rounded-lg bg-[#1e293b] border-transparent text-white placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-blue-500">
                    </div>

                    <!-- Medical Details -->
                    <div class="sm:col-span-2 mt-2">
                        <h4 class="text-sm font-medium text-slate-300 mb-3 border-b border-slate-700 pb-1">Medical Information</h4>
                    </div>

                    <div class="sm:col-span-2">
                        <label for="edit_treatment_needed" class="block text-sm font-medium text-slate-300 mb-1">Treatment Needed</label>
                        <select name="treatment_needed" id="edit_treatment_needed" class="py-2 px-3 block w-full text-sm rounded-lg bg-[#1e293b] border-transparent text-white placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-blue-500">
                            <option value="">Select Treatment (Optional)</option>
                            <option value="Orthopedic Physical Therapy">Orthopedic Physical Therapy</option>
                            <option value="Neurological Physical Therapy">Neurological Physical Therapy</option>
                            <option value="Pediatric Physical Therapy">Pediatric Physical Therapy</option>
                            <option value="Geriatric Physical Therapy">Geriatric Physical Therapy</option>
                            <option value="Sports Physical Therapy">Sports Physical Therapy</option>
                            <option value="Cardiopulmonary Physical Therapy">Cardiopulmonary Physical Therapy</option>
                            <option value="Vestibular Rehabilitation">Vestibular Rehabilitation</option>
                            <option value="Pelvic Floor Physical Therapy">Pelvic Floor Physical Therapy</option>
                            <option value="Oncologic Physical Therapy">Oncologic Physical Therapy</option>
                            <option value="Hand Therapy">Hand Therapy</option>
                        </select>
                    </div>

                    <div class="sm:col-span-2">
                        <label for="edit_medical_history" class="block text-sm font-medium text-slate-300 mb-1">Medical History</label>
                        <textarea name="medical_history" id="edit_medical_history" rows="3" class="py-2 px-3 block w-full text-sm rounded-lg bg-[#1e293b] border-transparent text-white placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-blue-500"></textarea>
                    </div>
                </div>
            </form>
        </div>
        
        <!-- Footer -->
        <div class="px-6 py-4 bg-[#0f172a] border-t border-slate-700 rounded-b-xl flex justify-end gap-2">
            <button type="button" id="cancelEditBtn" class="px-4 py-2 bg-[#1e293b] hover:bg-slate-700 text-white text-sm font-medium rounded-lg">
                Cancel
            </button>
            <button type="button" id="updatePatientBtn" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium rounded-lg">
                Update Patient
            </button>
        </div>
    </div>
</div>

<!-- Delete Patient Modal -->
<div id="deletePatientModal" class="modal-backdrop">
    <div class="modal max-w-md rounded-xl">
        <div class="p-6 bg-[#0f172a]">
            <div class="text-center">
                <div class="flex justify-center mb-4">
                    <div class="bg-red-100/10 rounded-full p-4">
                        <svg class="h-8 w-8 text-red-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                        </svg>
                    </div>
                </div>
                
                <h3 class="text-lg font-semibold text-white mb-2">Delete Patient</h3>
                <p class="text-sm text-slate-400">
                    Are you sure you want to delete this patient? This action cannot be undone and will delete all related appointments and medical records.
                </p>
            </div>
            
            <div class="flex justify-center gap-3 mt-6">
                <button type="button" id="cancelDeleteBtn" class="px-4 py-2 bg-[#1e293b] hover:bg-slate-700 text-white text-sm font-medium rounded-lg">
                    Cancel
                </button>
                <button type="button" id="confirmDeleteBtn" class="px-4 py-2 bg-red-600 hover:bg-red-700 text-white text-sm font-medium rounded-lg">
                    Delete
                </button>
            </div>
            
            <form id="deletePatientForm">
                <input type="hidden" name="action" value="delete_patient">
                <input type="hidden" name="id" id="delete_id">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
            </form>
        </div>
    </div>
</div>

<!-- Toast Notifications -->
<div id="successToast" class="toast success">
    <div class="toast-header px-4 py-3 flex items-center">
        <svg class="h-5 w-5 mr-2 text-green-500" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor">
            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
        </svg>
        <span class="font-medium">Success</span>
        <button type="button" class="ml-auto toast-close">
            <svg class="h-4 w-4 text-gray-400 hover:text-gray-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            </svg>
        </button>
    </div>
    <div class="toast-body px-4 py-3 text-sm" id="successToastMessage">Operation completed successfully.</div>
</div>

<div id="errorToast" class="toast error">
    <div class="toast-header px-4 py-3 flex items-center">
        <svg class="h-5 w-5 mr-2 text-red-500" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor">
            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd" />
        </svg>
        <span class="font-medium">Error</span>
        <button type="button" class="ml-auto toast-close">
            <svg class="h-4 w-4 text-gray-400 hover:text-gray-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            </svg>
        </button>
    </div>
    <div class="toast-body px-4 py-3 text-sm" id="errorToastMessage">An error occurred. Please try again.</div>
</div>

<!-- JavaScript Libraries -->
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        // Initialize counters
        let totalPatients = <?php echo $stats['total_patients']; ?>;
        let orthopedicPatients = <?php echo $stats['orthopedic_patients']; ?>;
        let totalAppointments = <?php echo $stats['total_appointments']; ?>;
        let completedAppointments = <?php echo $stats['completed_appointments']; ?>;
        let completionRate = <?php echo $completionRate; ?>;
        
        // Modal elements
        const addPatientModal = document.getElementById('addPatientModal');
        const editPatientModal = document.getElementById('editPatientModal');
        const deletePatientModal = document.getElementById('deletePatientModal');
        
        // Modal control event listeners
        document.getElementById('addPatientBtn').addEventListener('click', () => addPatientModal.classList.add('show'));
        document.getElementById('closeAddModalBtn').addEventListener('click', () => addPatientModal.classList.remove('show'));
        document.getElementById('cancelAddBtn').addEventListener('click', () => addPatientModal.classList.remove('show'));
        
        document.getElementById('closeEditModalBtn').addEventListener('click', () => editPatientModal.classList.remove('show'));
        document.getElementById('cancelEditBtn').addEventListener('click', () => editPatientModal.classList.remove('show'));
        
        document.getElementById('closeDeleteModalBtn')?.addEventListener('click', () => deletePatientModal.classList.remove('show'));
        document.getElementById('cancelDeleteBtn').addEventListener('click', () => deletePatientModal.classList.remove('show'));
        
        // Toast close buttons
        document.querySelectorAll('.toast-close').forEach(button => {
            button.addEventListener('click', function() {
                this.closest('.toast').classList.remove('show');
            });
        });
        
        // Connect search input to DataTable
        $('#searchInput').on('keyup', function() {
            patientsTable.search($(this).val()).draw();
        });
        
        // Initialize DataTable with dark theme
        const patientsTable = $('#patientsTable').DataTable({
            ajax: {
                url: '?action=get_patients',
                dataSrc: function(json) {
                    // Update stats
                    totalPatients = json.data.length;
                    orthopedicPatients = json.data.filter(p => p.treatment_needed === 'Orthopedic Physical Therapy').length;
                    totalAppointments = json.data.reduce((sum, p) => sum + parseInt(p.appointment_count || 0), 0);
                    completedAppointments = json.data.reduce((sum, p) => sum + parseInt(p.completed_appointments || 0), 0);
                    
                    // Update counters in UI
                    document.getElementById('totalPatients').textContent = totalPatients;
                    document.getElementById('orthopedicPatients').textContent = orthopedicPatients;
                    document.getElementById('totalAppointments').textContent = totalAppointments;
                    document.getElementById('patientCount').textContent = totalPatients;
                    
                    // Calculate and update completion rate
                    completionRate = totalAppointments > 0 ? 
                        Math.round((completedAppointments / totalAppointments) * 100) : 0;
                    document.getElementById('completionRate').textContent = completionRate + '%';
                    
                    return json.data;
                }
            },
            columns: [
                { data: 'id' },
                { 
                    data: null,
                    render: function(data, type, row) {
                        const initials = (data.first_name.charAt(0) + data.last_name.charAt(0)).toUpperCase();
                        return `
                            <div class="flex items-center">
                                <div class="flex-shrink-0 h-10 w-10 rounded-full bg-blue-500 text-white flex items-center justify-center text-sm font-semibold">
                                    ${initials}
                                </div>
                                <div class="ml-4">
                                    <div class="text-sm font-medium text-white">${data.first_name} ${data.last_name}</div>
                                    <div class="text-xs text-slate-400">Patient #${data.id}</div>
                                </div>
                            </div>
                        `;
                    }
                },
                { 
                    data: 'email',
                    render: function(data, type, row) {
                        return `<span class="text-sm text-slate-300">${data || 'Not provided'}</span>`;
                    }
                },
                { 
                    data: 'phone',
                    render: function(data, type, row) {
                        return `<span class="text-sm text-slate-300">${data || 'Not provided'}</span>`;
                    }
                },
                { 
                    data: 'therapist_name',
                    render: function(data, type, row) {
                        return `<span class="text-sm text-slate-300">${data || 'Not assigned'}</span>`;
                    }
                },
                { 
                    data: null,
                    render: function(data, type, row) {
                        // Only show specialization if a therapist is assigned
                        if (!data.therapist_name) {
                            return '<span class="text-slate-400">Not assigned yet</span>';
                        }
                        
                        // Show therapist's specialization
                        if (!data.therapist_specialization) {
                            return '<span class="text-slate-400">No specialization</span>';
                        }
                        
                        return `<span class="px-2 py-1 inline-flex text-xs leading-5 font-semibold rounded-full bg-blue-900/30 text-blue-400">${data.therapist_specialization.replace('Physical Therapy', 'PT')}</span>`;
                    }
                },
                { 
                    data: 'completion_rate',
                    render: function(data, type, row) {
                        const totalAppointments = parseInt(row.appointment_count || 0);
                        const completedAppointments = parseInt(row.completed_appointments || 0);
                        
                        if (totalAppointments === 0) {
                            return '<span class="text-xs text-slate-400">No appointments</span>';
                        }
                        
                        return `
                            <div>
                                <div class="w-24 bg-[#1e293b] rounded-full h-1.5">
                                    <div class="bg-blue-600 h-1.5 rounded-full" style="width: ${data}%"></div>
                                </div>
                                <span class="text-xs text-slate-400 mt-1">${completedAppointments}/${totalAppointments} sessions</span>
                            </div>
                        `;
                    }
                },
                {
                    data: null,
                    render: function(data, type, row) {
                        // Determine status based on appointment data
                        const hasAppointments = parseInt(row.appointment_count || 0) > 0;
                        const hasTherapist = data.therapist_name ? true : false;
                        
                        let status, statusClass, statusIcon;
                        
                        if (hasTherapist && hasAppointments) {
                            status = 'Active';
                            statusClass = 'bg-green-900/30 text-green-400';
                            statusIcon = 'fa-check';
                        } else {
                            status = 'New';
                            statusClass = 'bg-blue-900/30 text-blue-400';
                            statusIcon = 'fa-user-plus';
                        }
                        
                        return `
                            <span class="px-2 py-1 inline-flex items-center text-xs rounded-full ${statusClass}">
                                <i class="fa-solid ${statusIcon} mr-1"></i>
                                ${status}
                            </span>
                        `;
                    }
                },
                { 
                    data: null,
                    render: function(data, type, row) {
                        return `
                            <div class="flex items-center justify-end gap-2">
                                <button class="edit-patient p-1 rounded-md bg-[#1e293b] text-blue-400 hover:text-blue-300" data-id="${data.id}">
                                    <svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                    </svg>
                                </button>
                                <button class="delete-patient p-1 rounded-md bg-[#1e293b] text-red-400 hover:text-red-300" data-id="${data.id}">
                                    <svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                    </svg>
                                </button>
                            </div>
                        `;
                    }
                }
            ],
            responsive: true,
            order: [[0, 'desc']],
            language: {
                paginate: {
                    previous: '<i class="fas fa-chevron-left"></i>',
                    next: '<i class="fas fa-chevron-right"></i>'
                },
                search: '',
                searchPlaceholder: 'Search...',
                emptyTable: `
                <div class="flex flex-col items-center py-6">
                    <svg class="h-12 w-12 text-slate-500 mb-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.172 16.172a4 4 0 015.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <h3 class="text-lg font-medium text-white">No patients found</h3>
                    <p class="text-sm text-slate-400 mt-1">No patients have been added yet</p>
                </div>
                `
            },
            pagingType: 'simple',
            lengthChange: false,
            dom: '<"flex justify-between items-center mb-4"l>rt<"flex justify-between items-center mt-4"ip>',
            drawCallback: function(settings) {
                // After table is drawn, update our custom pagination
                updateCustomPagination(this.api());
            }
        });
        
        // Custom Pagination Function
        function updateCustomPagination(api) {
            const info = api.page.info();
            const totalPages = info.pages;
            const currentPage = info.page + 1; // DataTables uses 0-based indexing
            
            // If no pages, hide pagination
            if (totalPages === 0) {
                $('#paginationContainer').hide();
                return;
            }
            
            // Show pagination container
            $('#paginationContainer').show();
            
            // Update info text
            const start = info.start + 1;
            const end = info.end;
            const total = info.recordsDisplay;
            $('#paginationInfo').text(`Showing ${start} to ${end} of ${total} patients`);
            
            // Create pagination links
            let links = '';
            
            // Previous link
            links += `
                <a href="#" class="pagination-link px-3 py-1 rounded-md bg-[#1e293b] text-slate-400 hover:bg-[#334155] flex items-center ${currentPage <= 1 ? 'opacity-50 pointer-events-none' : ''}" data-page="${currentPage - 1}">
                    <svg class="h-4 w-4 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
                    </svg>
                    Prev
                </a>
            `;
            
            // Page number links
            // Show 5 page numbers at most
            const startPage = Math.max(1, currentPage - 2);
            const endPage = Math.min(totalPages, startPage + 4);
            
            for (let i = startPage; i <= endPage; i++) {
                const isActive = i === currentPage;
                links += `
                    <a href="#" class="pagination-link size-8 flex justify-center items-center rounded-md ${isActive ? 'bg-blue-600 text-white' : 'bg-[#1e293b] text-slate-400 hover:bg-[#334155]'}" data-page="${i}">
                        ${i}
                    </a>
                `;
            }
            
            // Next link
            links += `
                <a href="#" class="pagination-link px-3 py-1 rounded-md bg-[#1e293b] text-slate-400 hover:bg-[#334155] flex items-center ${currentPage >= totalPages ? 'opacity-50 pointer-events-none' : ''}" data-page="${currentPage + 1}">
                    Next
                    <svg class="h-4 w-4 ml-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                    </svg>
                </a>
            `;
            
            // Update links container
            $('#paginationLinks').html(links);
            
            // Add event listeners to pagination links
            $('.pagination-link').on('click', function(e) {
                e.preventDefault();
                const page = $(this).data('page');
                api.page(page - 1).draw('page'); // Convert to 0-based index for DataTables
            });
        }
        
        // Add Patient Form Submission
        document.getElementById('savePatientBtn').addEventListener('click', function() {
            const form = document.getElementById('addPatientForm');
            
            // Validate form
            if (!form.checkValidity()) {
                form.reportValidity();
                return;
            }
            
            // Check if passwords match
            const password = document.getElementById('password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            
            if (password !== confirmPassword) {
                showErrorToast('Passwords do not match');
                return;
            }
            
            // Submit form via AJAX
            const formData = new FormData(form);
            
            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showSuccessToast(data.message);
                    form.reset();
                    addPatientModal.classList.remove('show');
                    patientsTable.ajax.reload();
                } else {
                    showErrorToast(data.message);
                }
            })
            .catch(error => {
                showErrorToast('An error occurred. Please try again.');
                console.error('Error:', error);
            });
        });
        
        // Edit Patient - Load Data
        $(document).on('click', '.edit-patient', function() {
            const patientId = $(this).data('id');
            
            fetch(`?action=get_patient&id=${patientId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.error) {
                        showErrorToast(data.error);
                        return;
                    }
                    
                    // Populate form
                    document.getElementById('edit_id').value = data.id;
                    document.getElementById('edit_first_name').value = data.first_name;
                    document.getElementById('edit_last_name').value = data.last_name;
                    document.getElementById('edit_email').value = data.email;
                    document.getElementById('edit_phone').value = data.phone;
                    document.getElementById('edit_treatment_needed').value = data.treatment_needed;
                    document.getElementById('edit_medical_history').value = data.medical_history;
                    
                    editPatientModal.classList.add('show');
                })
                .catch(error => {
                    showErrorToast('An error occurred. Please try again.');
                    console.error('Error:', error);
                });
        });
        
        // Update Patient Form Submission
        document.getElementById('updatePatientBtn').addEventListener('click', function() {
            const form = document.getElementById('editPatientForm');
            
            if (!form.checkValidity()) {
                form.reportValidity();
                return;
            }
            
            const formData = new FormData(form);
            
            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showSuccessToast(data.message);
                    editPatientModal.classList.remove('show');
                    patientsTable.ajax.reload();
                } else {
                    showErrorToast(data.message);
                }
            })
            .catch(error => {
                showErrorToast('An error occurred. Please try again.');
                console.error('Error:', error);
            });
        });
        
        // Delete Patient - Confirmation
        let deletePatientId = null;
        
        $(document).on('click', '.delete-patient', function() {
            deletePatientId = $(this).data('id');
            document.getElementById('delete_id').value = deletePatientId;
            deletePatientModal.classList.add('show');
        });
        
        // Confirm Delete Patient
        document.getElementById('confirmDeleteBtn').addEventListener('click', function() {
            if (!deletePatientId) return;
            
            const formData = new FormData(document.getElementById('deletePatientForm'));
            
            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showSuccessToast(data.message);
                    deletePatientModal.classList.remove('show');
                    patientsTable.ajax.reload();
                } else {
                    showErrorToast(data.message);
                }
            })
            .catch(error => {
                showErrorToast('An error occurred. Please try again.');
                console.error('Error:', error);
            });
        });
        
        // Export functionality
        document.getElementById('exportBtn').addEventListener('click', function() {
            let csvContent = "data:text/csv;charset=utf-8,";
            csvContent += "ID,Name,Email,Phone,Therapist,Specialization,Appointments,Completed\n";
            
            const data = patientsTable.data().toArray();
            
            data.forEach(function(row) {
                const specialization = row.therapist_name ? 
                    (row.therapist_specialization || '') : 
                    '';
                
                csvContent += `${row.id},"${row.first_name} ${row.last_name}","${row.email}","${row.phone || ''}","${row.therapist_name || 'Not assigned'}","${specialization}",${row.appointment_count || 0},${row.completed_appointments || 0}\n`;
            });
            
            const encodedUri = encodeURI(csvContent);
            const link = document.createElement("a");
            link.setAttribute("href", encodedUri);
            link.setAttribute("download", "patients_export_" + new Date().toISOString().slice(0, 10) + ".csv");
            document.body.appendChild(link);
            
            link.click();
            document.body.removeChild(link);
        });
        
        // Filter functionality
        document.getElementById('filterBtn').addEventListener('click', function() {
            const dropdown = document.createElement('div');
            dropdown.className = 'absolute right-0 mt-2 w-56 rounded-md shadow-lg bg-[#1e293b] text-white ring-1 ring-black ring-opacity-5 z-20';
            dropdown.innerHTML = `
                <div class="py-1">
                    <button class="filter-option block w-full text-left px-4 py-2 text-sm text-slate-300 hover:bg-[#334155]" data-filter="all">All Patients</button>
                    <button class="filter-option block w-full text-left px-4 py-2 text-sm text-slate-300 hover:bg-[#334155]" data-filter="Orthopedic">Orthopedic PT</button>
                    <button class="filter-option block w-full text-left px-4 py-2 text-sm text-slate-300 hover:bg-[#334155]" data-filter="Neurological">Neurological PT</button>
                    <button class="filter-option block w-full text-left px-4 py-2 text-sm text-slate-300 hover:bg-[#334155]" data-filter="Pediatric">Pediatric PT</button>
                    <button class="filter-option block w-full text-left px-4 py-2 text-sm text-slate-300 hover:bg-[#334155]" data-filter="Geriatric">Geriatric PT</button>
                    <button class="filter-option block w-full text-left px-4 py-2 text-sm text-slate-300 hover:bg-[#334155]" data-filter="Sports">Sports PT</button>
                </div>
            `;
            
            this.parentNode.style.position = 'relative';
            this.parentNode.appendChild(dropdown);
            
            document.querySelectorAll('.filter-option').forEach(option => {
                option.addEventListener('click', function() {
                    const filter = this.getAttribute('data-filter');
                    
                    if (filter === 'all') {
                        patientsTable.search('').draw();
                    } else {
                        patientsTable.search(filter).draw();
                    }
                    
                    dropdown.remove();
                });
            });
            
            document.addEventListener('click', function closeDropdown(e) {
                if (!e.target.closest('#filterBtn') && !e.target.closest('.filter-option')) {
                    if (dropdown.parentNode) dropdown.remove();
                    document.removeEventListener('click', closeDropdown);
                }
            });
        });
        
        // Toast helper functions
        function showSuccessToast(message) {
            const toast = document.getElementById('successToast');
            document.getElementById('successToastMessage').textContent = message;
            
            toast.classList.add('show');
            
            setTimeout(() => {
                toast.classList.remove('show');
            }, 5000);
        }
        
        function showErrorToast(message) {
            const toast = document.getElementById('errorToast');
            document.getElementById('errorToastMessage').textContent = message;
            
            toast.classList.add('show');
            
            setTimeout(() => {
                toast.classList.remove('show');
            }, 5000);
        }
        
        // Auto-refresh data every 30 seconds
        setInterval(() => patientsTable.ajax.reload(null, false), 30000);
    });
</script>

<?php
// Close connection
$conn->close();
?>
</body>
</html>
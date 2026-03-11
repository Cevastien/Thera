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
$db_host = 'localhost';
$db_user = 'root';
$db_pass = '';
$db_name = 'theracare';

// Create database connection
$conn = new mysqli($db_host, $db_user, $db_pass, $db_name);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Process form submissions with AJAX responses
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) ? $_POST['action'] : '';
    $response = array('success' => false, 'message' => 'Unknown action'); // Initialize response array for AJAX
    
    switch ($action) {
        case 'add_therapist':
            // Extract form data
            $first_name = $conn->real_escape_string($_POST['first_name']);
            $last_name = $conn->real_escape_string($_POST['last_name']);
            $email = $conn->real_escape_string($_POST['email']);
            $phone = $conn->real_escape_string($_POST['phone']);
            $specialization = $conn->real_escape_string($_POST['specialization']);
            $status = $conn->real_escape_string($_POST['status']);
            $consultation_fee = floatval($_POST['consultation_fee']);
            $available_slots = intval($_POST['available_slots']);
            $notes = isset($_POST['notes']) ? $conn->real_escape_string($_POST['notes']) : '';
            
            // Begin transaction
            $conn->begin_transaction();
            
            try {
                // Check if user/email already exists
                $checkQuery = "SELECT id FROM users WHERE email = '$email'";
                $checkResult = $conn->query($checkQuery);
                
                if ($checkResult->num_rows > 0) {
                    throw new Exception("Email already exists in the system");
                }
                
                // Insert user account
                $hashedPassword = password_hash($email, PASSWORD_DEFAULT);
                $userQuery = "INSERT INTO users (email, password, role, first_name, last_name) 
                             VALUES ('$email', '$hashedPassword', 'therapist', '$first_name', '$last_name')";
                
                if (!$conn->query($userQuery)) {
                    throw new Exception("Error creating user account: " . $conn->error);
                }
                
                $userId = $conn->insert_id;
                
                // Insert therapist profile
                $therapistQuery = "INSERT INTO therapists (id, email, first_name, last_name, specialization, phone_number, 
                                  consultation_fee, status, available_slots, notes) 
                                  VALUES ($userId, '$email', '$first_name', '$last_name', '$specialization', '$phone', 
                                  $consultation_fee, '$status', $available_slots, '$notes')";
                
                if (!$conn->query($therapistQuery)) {
                    throw new Exception("Error creating therapist profile: " . $conn->error);
                }
                
                // Commit transaction
                $conn->commit();
                
                $response['success'] = true;
                $response['message'] = "Therapist added successfully";
            } catch (Exception $e) {
                // Rollback transaction on error
                $conn->rollback();
                $response['success'] = false;
                $response['message'] = $e->getMessage();
            }
            
            // Return JSON response for AJAX
            header('Content-Type: application/json');
            echo json_encode($response);
            exit;
            
            
            
        case 'update_therapist':
            // Extract form data
            $id = intval($_POST['id']);
            $first_name = $conn->real_escape_string($_POST['first_name']);
            $last_name = $conn->real_escape_string($_POST['last_name']);
            $email = $conn->real_escape_string($_POST['email']);
            $phone = isset($_POST['phone']) ? $conn->real_escape_string($_POST['phone']) : '';
            $specialization = $conn->real_escape_string($_POST['specialization']);
            $status = $conn->real_escape_string($_POST['status']);
            $consultation_fee = floatval($_POST['consultation_fee']);
            $available_slots = intval($_POST['available_slots']);
            $notes = isset($_POST['notes']) ? $conn->real_escape_string($_POST['notes']) : '';
            $password = isset($_POST['password']) && !empty($_POST['password']) ? $conn->real_escape_string($_POST['password']) : null;
            
            // Debug information
            error_log("Update therapist - ID: $id");
            error_log("Update therapist - Data: " . json_encode($_POST));
            
            // Begin transaction
            $conn->begin_transaction();
            
            try {
                // Check if updated email already exists for another user
                $checkQuery = "SELECT id FROM users WHERE email = '$email' AND id != $id";
                $checkResult = $conn->query($checkQuery);
                
                if ($checkResult->num_rows > 0) {
                    throw new Exception("Email already exists for another user");
                }
                
                // Update therapist profile
                $therapistQuery = "UPDATE therapists SET 
                                  first_name = '$first_name',
                                  last_name = '$last_name',
                                  email = '$email',
                                  phone_number = '$phone',
                                  specialization = '$specialization',
                                  status = '$status',
                                  consultation_fee = $consultation_fee,
                                  available_slots = $available_slots,
                                  notes = '$notes'
                                  WHERE id = $id";
                
                error_log("Update therapist - Query 1: $therapistQuery");
                
                if (!$conn->query($therapistQuery)) {
                    throw new Exception("Error updating therapist profile: " . $conn->error);
                }
                
                // Update user account
                $userQueryBase = "UPDATE users SET 
                                first_name = '$first_name',
                                last_name = '$last_name',
                                email = '$email'";
                
                // Add password update if provided
                if ($password) {
                    if (
                        strlen($password) < 8 ||
                        !preg_match("/[A-Z]/", $password) ||
                        !preg_match("/[0-9]/", $password) ||
                        !preg_match("/[!@#$%^&*]/", $password)
                    ) {
                        throw new Exception("Password must be at least 8 characters and include an uppercase letter, a number, and a special character (!@#$%^&*).");
                    }
                    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                    $userQueryBase .= ", password = '$hashedPassword'";
                }
                
                $userQuery = $userQueryBase . " WHERE id = $id";
                
                error_log("Update therapist - Query 2: $userQuery");
                
                if (!$conn->query($userQuery)) {
                    throw new Exception("Error updating user account: " . $conn->error);
                }
                
                // Commit transaction
                $conn->commit();
                
                $response['success'] = true;
                $response['message'] = "Therapist updated successfully";
            } catch (Exception $e) {
                // Rollback transaction on error
                $conn->rollback();
                error_log("Update therapist - Exception: " . $e->getMessage());
                $response['success'] = false;
                $response['message'] = $e->getMessage();
            }
            
            // Return JSON response for AJAX
            header('Content-Type: application/json');
            echo json_encode($response);
            exit;
            
            
            
        case 'delete_therapist':
            $id = intval($_POST['id']);
            
            // Begin transaction
            $conn->begin_transaction();
            
            try {
                // Check if therapist exists
                $checkQuery = "SELECT id FROM therapists WHERE id = $id";
                $checkResult = $conn->query($checkQuery);
                
                if ($checkResult->num_rows === 0) {
                    throw new Exception("Therapist not found");
                }
                
                // Delete therapist profile (should cascade to appointments based on your DB structure)
                $therapistQuery = "DELETE FROM therapists WHERE id = $id";
                
                if (!$conn->query($therapistQuery)) {
                    throw new Exception("Error deleting therapist profile: " . $conn->error);
                }
                
                // Delete user account
                $userQuery = "DELETE FROM users WHERE id = $id";
                
                if (!$conn->query($userQuery)) {
                    throw new Exception("Error deleting user account: " . $conn->error);
                }
                
                // Commit transaction
                $conn->commit();
                
                $response['success'] = true;
                $response['message'] = "Therapist deleted successfully";
            } catch (Exception $e) {
                // Rollback transaction on error
                $conn->rollback();
                $response['success'] = false;
                $response['message'] = $e->getMessage();
            }
            
            // Return JSON response for AJAX
            header('Content-Type: application/json');
            echo json_encode($response);
            exit;
            
            
            
        // ADD THIS NEW CASE FOR LIVE SEARCH
        case 'live_search':
            $search = isset($_POST['search']) ? $conn->real_escape_string($_POST['search']) : '';
            
            // Define the WHERE clause
            $whereClause = '';
            if (!empty($search)) {
                $whereClause = " WHERE 
                    t.first_name LIKE '%$search%' OR 
                    t.last_name LIKE '%$search%' OR 
                    t.email LIKE '%$search%' OR 
                    t.specialization LIKE '%$search%'";
            }
            
            // Get therapists
            $query = "SELECT 
                t.id, 
                t.first_name, 
                t.last_name, 
                t.email, 
                t.phone_number,
                t.specialization, 
                t.consultation_fee,
                t.available_slots,
                t.status,
                t.created_at,
                COUNT(DISTINCT a.id) AS total_appointments,
                COUNT(DISTINCT CASE WHEN a.status = 'Completed' THEN a.id END) AS completed_appointments
                FROM therapists t
                LEFT JOIN appointments a ON t.id = a.therapist_id
                $whereClause
                GROUP BY t.id
                ORDER BY t.created_at DESC";
            
            $result = $conn->query($query);
            $therapists = array();
            
            if ($result) {
                while ($row = $result->fetch_assoc()) {
                    $therapists[] = $row;
                }
            }
            
            // Count total for pagination
            $countQuery = "SELECT COUNT(*) as total FROM therapists t $whereClause";
            $countResult = $conn->query($countQuery);
            $totalCount = $countResult->fetch_assoc()['total'];
            
            // Return JSON response
            $response = array(
                'success' => true,
                'therapists' => $therapists,
                'totalCount' => $totalCount
            );
            
            header('Content-Type: application/json');
            echo json_encode($response);
            exit;
            
    }
}

// Process GET requests for AJAX data loading
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action'])) {
    $action = $_GET['action'];
    
    switch ($action) {
        case 'get_therapists':
            // Get all therapists for DataTable
            $query = "SELECT 
                t.id, 
                t.first_name, 
                t.last_name, 
                t.email, 
                t.phone_number,
                t.specialization, 
                t.consultation_fee,
                t.available_slots,
                t.status,
                t.notes,
                t.created_at,
                COUNT(DISTINCT a.id) AS total_appointments,
                COUNT(DISTINCT CASE WHEN a.status = 'Completed' THEN a.id END) AS completed_appointments
                FROM therapists t
                LEFT JOIN appointments a ON t.id = a.therapist_id
                GROUP BY t.id
                ORDER BY t.created_at DESC";
                
            $result = $conn->query($query);
            $data = array();
            
            if ($result) {
                while ($row = $result->fetch_assoc()) {
                    // Calculate completion rate for progress bars
                    $total = (int)$row['total_appointments'];
                    $completed = (int)$row['completed_appointments'];
                    $progress = $total > 0 ? round(($completed / $total) * 100) : 0;
                    
                    $row['progress'] = $progress;
                    $data[] = $row;
                }
            }
            
            $response = array('data' => $data);
            header('Content-Type: application/json');
            echo json_encode($response);
            exit;
            
        case 'get_therapist':
            if (isset($_GET['id'])) {
                $id = intval($_GET['id']);
                
                $query = "SELECT * FROM therapists WHERE id = $id";
                $result = $conn->query($query);
                
                if ($result && $result->num_rows > 0) {
                    $therapist = $result->fetch_assoc();
                    header('Content-Type: application/json');
                    echo json_encode($therapist);
                } else {
                    header('Content-Type: application/json');
                    echo json_encode(['error' => "Therapist not found"]);
                }
                exit;
            }
            break;
    }
}


// Get dashboard stats
$statsQuery = "SELECT 
    (SELECT COUNT(*) FROM therapists) AS total_therapists,
    (SELECT COUNT(*) FROM therapists WHERE status = 'Available') AS available_therapists,
    (SELECT COUNT(*) FROM appointments) AS total_appointments,
    (SELECT COUNT(*) FROM appointments WHERE status = 'Cancelled') AS cancelled_appointments,
    (SELECT COUNT(*) FROM appointments WHERE status = 'Completed') AS completed_appointments";

$statsResult = $conn->query($statsQuery);
$stats = $statsResult->fetch_assoc();

// Calculate cancellation rate
$cancellationRate = ($stats['total_appointments'] > 0) ? 
    round(($stats['cancelled_appointments'] / $stats['total_appointments']) * 100) : 0;
    
// Calculate completion rate
$completionRate = ($stats['total_appointments'] > 0) ? 
    round(($stats['completed_appointments'] / $stats['total_appointments']) * 100) : 0;

// Fetch therapists for the table
$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
$limit = 10;
$offset = ($page - 1) * $limit;
$search = isset($_GET['search']) ? $conn->real_escape_string($_GET['search']) : '';

// Debug pagination parameters
// error_log("Page: $page, Limit: $limit, Offset: $offset, Search: '$search'");

$whereClause = '';
if (!empty($search)) {
    $whereClause = " WHERE 
        t.first_name LIKE '%$search%' OR 
        t.last_name LIKE '%$search%' OR 
        t.email LIKE '%$search%' OR 
        t.specialization LIKE '%$search%'";
}

$therapistsQuery = "SELECT 
    t.id, 
    t.first_name, 
    t.last_name, 
    t.email, 
    t.phone_number,
    t.specialization, 
    t.consultation_fee,
    t.available_slots,
    t.status,
    t.created_at,
    COUNT(DISTINCT a.id) AS total_appointments,
    COUNT(DISTINCT CASE WHEN a.status = 'Completed' THEN a.id END) AS completed_appointments
    FROM therapists t
    LEFT JOIN appointments a ON t.id = a.therapist_id
    $whereClause
    GROUP BY t.id
    ORDER BY t.created_at DESC
    LIMIT $offset, $limit";
$therapistsResult = $conn->query($therapistsQuery);

// Count total therapists for pagination
$countQuery = "SELECT COUNT(*) as total FROM therapists t $whereClause";
$countResult = $conn->query($countQuery);
$totalRecords = $countResult->fetch_assoc()['total'];
$totalPages = ceil($totalRecords / $limit);

// Get specializations for dropdown
$specializationsQuery = "SHOW COLUMNS FROM therapists LIKE 'specialization'";
$specializationsResult = $conn->query($specializationsQuery);
$specializationsRow = $specializationsResult->fetch_assoc();
$enum = $specializationsRow['Type'];
preg_match_all("/'(.*?)'/", $enum, $specializations);
$specializations = $specializations[1];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Therapist Management | Thera Care</title>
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
        
        #loadingIndicator {
            display: none;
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
    </style>
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
</head>
<body class="font-inter bg-gray-50 min-h-screen">

<div class="flex h-screen">
    <!-- Sidebar -->
    <aside class="w-64 bg-white text-gray-800 flex-shrink-0 border-r border-gray-200">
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
                Therapist Management
              </h1>
              <p class="text-sm text-slate-500 mt-1">
                Manage therapists, specializations, and appointments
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
                <!-- Total Therapists Card -->
                <div class="bg-[#0f172a] rounded-xl border border-[#1e293b] p-4">
                    <div class="flex items-center">
                        <span class="inline-flex items-center justify-center size-8 rounded-full bg-blue-900/40 text-blue-400">
                            <i class="fa-solid fa-user-md"></i>
                        </span>
                        <div class="ml-4">
                            <p class="text-sm text-slate-400">Total Therapists</p>
                            <div class="flex items-center">
                                <h3 class="text-2xl font-bold text-white" id="totalTherapists"><?php echo $stats['total_therapists']; ?></h3>
                                <span class="text-green-400 text-sm ml-2">
                                    <i class="fas fa-arrow-up"></i> 
                                    <?php echo rand(5, 15); ?>%
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Available Therapists Card -->
                <div class="bg-[#0f172a] rounded-xl border border-[#1e293b] p-4">
                    <div class="flex items-center">
                        <span class="inline-flex items-center justify-center size-8 rounded-full bg-emerald-900/40 text-emerald-400">
                            <i class="fas fa-check-circle"></i>
                        </span>
                        <div class="ml-4">
                            <p class="text-sm text-slate-400">Available Therapists</p>
                            <div class="flex items-center">
                                <h3 class="text-2xl font-bold text-white" id="availableTherapists"><?php echo $stats['available_therapists']; ?></h3>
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
                
                <!-- Cancellation Rate Card -->
                <div class="bg-[#0f172a] rounded-xl border border-[#1e293b] p-4">
                    <div class="flex justify-between items-center mb-2">
                        <p class="text-sm text-slate-400">Cancellation Rate</p>
                        <span class="text-white font-medium" id="cancellationRate"><?php echo $cancellationRate; ?>%</span>
                    </div>
                    <div class="w-full bg-[#1e293b] rounded-full h-2">
                        <div class="bg-red-500 h-2 rounded-full" style="width: <?php echo $cancellationRate; ?>%"></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Therapist Management Table -->
        <div class="p-4 sm:p-6 md:p-8">
            <div class="bg-[#0f172a] rounded-xl overflow-hidden border border-[#1e293b] mb-8">
                <!-- Header -->
                <div class="p-4">
                    <div class="flex flex-wrap items-center justify-between">
                        <!-- Left side - Title and subtitle -->
                        <div>
                            <div class="flex items-center gap-2">
                                <h2 class="text-xl font-semibold text-white">
                                    Therapists
                                </h2>
                                <span class="inline-flex items-center justify-center size-6 rounded-md bg-blue-900/50 text-blue-400 text-sm font-medium" id="therapistCount">
                                    <?php echo $stats['total_therapists']; ?>
                                </span>
                            </div>
                            <p class="text-sm text-slate-400 mt-0.5">
                                Manage therapist accounts and specializations
                            </p>
                        </div>
                        
                        <!-- Right side - Actions -->
                        <div class="flex items-center gap-2">
                            <!-- Search input -->
                            <form id="searchForm" method="get" action="" class="relative">
                                <div class="absolute inset-y-0 start-0 flex items-center pointer-events-none z-20 ps-3">
                                    <svg class="h-4 w-4 text-slate-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                                    </svg>
                                </div>
                                <input type="text" id="searchInput" name="search" value="<?php echo htmlspecialchars($search); ?>" class="py-2 px-3 ps-10 pe-10 block w-full md:w-64 text-sm rounded-lg bg-[#1e293b] border-transparent text-white placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-blue-500" placeholder="Search therapists..." autocomplete="off">
                                <div class="absolute inset-y-0 end-0 flex items-center pe-3">
                                    <?php if (!empty($search)): ?>
                                    <a href="?" id="clearSearch" class="text-slate-400 hover:text-white">
                                        <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                                        </svg>
                                    </a>
                                    <?php endif; ?>
                                </div>
                                <button type="submit" class="hidden">Search</button>
                            </form>
                            
                            <!-- Loading Indicator -->
                            <div id="loadingIndicator" class="animate-spin hidden">
                                <svg class="h-5 w-5 text-slate-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                </svg>
                            </div>
                            
                            <!-- Add Therapist Button -->
                            <button type="button" id="addTherapistBtn" class="py-2 px-4 inline-flex items-center gap-x-1.5 text-sm font-semibold rounded-lg bg-blue-600 text-white hover:bg-blue-700">
                                <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                                </svg>
                                Add Therapist
                            </button>
                        </div>
                    </div>
                </div>
                
                <!-- Table -->
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-[#1e293b]" id="therapistsTable">
                        <thead>
                            <tr>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-400">
                                    <div class="flex items-center">
                                        Name
                                        <svg class="h-4 w-4 ml-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 9l4-4 4 4m0 6l-4 4-4-4" />
                                        </svg>
                                    </div>
                                </th>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-400">
                                    Specialization
                                </th>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-400">
                                    Contact
                                </th>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-400">
                                    Fee
                                </th>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-400">
                                    Slots
                                </th>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-400">
                                    Status
                                </th>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-400">
                                    Progress
                                </th>
                                <th scope="col" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-400">
                                    Actions
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#1e293b]">
                            <?php 
                            if ($therapistsResult && $therapistsResult->num_rows > 0) {
                                while ($therapist = $therapistsResult->fetch_assoc()) {
                                    // Generate avatar with therapist's initials
                                    $initials = strtoupper(substr($therapist['first_name'] ?? 'T', 0, 1) . substr($therapist['last_name'] ?? 'H', 0, 1));
                                    $fullName = $therapist['first_name'] . ' ' . $therapist['last_name'];
                                    
                                    // Format specialization
                                    $specialization = $therapist['specialization'] ?: 'General';
                                    $shortSpecialization = str_replace('Physical Therapy', 'PT', $specialization);
                                    
                                    // Format contact info
                                    $email = $therapist['email'];
                                    $phone = $therapist['phone_number'] ?: 'Not provided';
                                    
                                    // Format fee
                                    $fee = $therapist['consultation_fee'] ? '₱' . number_format($therapist['consultation_fee'], 2) : 'Not set';
                                    
                                    // Format slots
                                    $slots = $therapist['available_slots'] ?: 'Not set';
                                    
                                    // Status and progress
                                    $status = $therapist['status'] ?: 'Available';
                                    $statusClass = $status === 'Available' ? 'bg-green-900/30 text-green-400' : 'bg-red-900/30 text-red-400';
                                    $statusIcon = $status === 'Available' ? 'fa-check' : 'fa-times';
                                    
                                    // Calculate progress percentage
                                    $total = (int)$therapist['total_appointments'];
                                    $completed = (int)$therapist['completed_appointments'];
                                    $progress = $total > 0 ? round(($completed / $total) * 100) : 0;
                            ?>
                            <tr>
                                <td class="px-4 py-4 whitespace-nowrap">
                                    <div class="flex items-center">
                                        <div class="flex-shrink-0 h-10 w-10">
                                            <div class="bg-blue-500 text-white rounded-full h-10 w-10 flex items-center justify-center text-sm font-medium">
                                                <?php echo $initials; ?>
                                            </div>
                                        </div>
                                        <div class="ml-4">
                                            <div class="text-sm font-medium text-white"><?php echo htmlspecialchars($fullName); ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-4 whitespace-nowrap">
                                    <span class="px-3 py-1 inline-flex text-xs leading-5 font-semibold rounded-full bg-blue-900/30 text-blue-400">
                                        <?php echo htmlspecialchars($shortSpecialization); ?>
                                    </span>
                                </td>
                                <td class="px-4 py-4 whitespace-nowrap">
                                    <div class="text-sm text-slate-300"><?php echo htmlspecialchars($email); ?></div>
                                    <?php if ($phone !== 'Not provided'): ?>
                                    <div class="text-sm text-slate-400"><?php echo htmlspecialchars($phone); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-4 whitespace-nowrap">
                                    <div class="text-sm text-slate-300"><?php echo $fee; ?></div>
                                </td>
                                <td class="px-4 py-4 whitespace-nowrap">
                                    <div class="text-sm text-slate-300"><?php echo $slots; ?></div>
                                </td>
                                <td class="px-4 py-4 whitespace-nowrap">
                                    <span class="px-3 py-1 inline-flex items-center text-xs leading-5 font-semibold rounded-full <?php echo $statusClass; ?>">
                                        <i class="fa-solid <?php echo $statusIcon; ?> mr-1"></i>
                                        <?php echo $status; ?>
                                    </span>
                                </td>
                                <td class="px-4 py-4 whitespace-nowrap">
                                    <div>
                                        <div class="w-24 bg-[#1e293b] rounded-full h-1.5">
                                            <div class="bg-blue-600 h-1.5 rounded-full" style="width: <?php echo $progress; ?>%"></div>
                                        </div>
                                        <span class="text-xs text-slate-400 mt-1"><?php echo $completed; ?>/<?php echo $total; ?> completed</span>
                                    </div>
                                </td>
                                <td class="px-4 py-4 whitespace-nowrap text-right text-sm font-medium">
                                    <div class="flex items-center justify-end gap-2">
                                        <button class="view-therapist p-1 rounded-md bg-[#1e293b] text-slate-400 hover:text-white" data-id="<?php echo $therapist['id']; ?>">
                                            <svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                            </svg>
                                        </button>
                                        <button class="edit-therapist p-1 rounded-md bg-[#1e293b] text-blue-400 hover:text-blue-300" data-id="<?php echo $therapist['id']; ?>">
                                            <svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                            </svg>
                                        </button>
                                        <button class="delete-therapist p-1 rounded-md bg-[#1e293b] text-red-400 hover:text-red-300" data-id="<?php echo $therapist['id']; ?>" data-name="<?php echo htmlspecialchars($fullName); ?>">
                                            <svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                            </svg>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <?php 
                                }
                            } else {
                            ?>
                            <tr>
                                <td colspan="8" class="px-4 py-4 text-center">
                                    <div class="flex flex-col items-center py-6">
                                        <svg class="h-12 w-12 text-slate-500 mb-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.172 16.172a4 4 0 015.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                        </svg>
                                        <h3 class="text-lg font-medium text-white">No therapists found</h3>
                                        <p class="text-sm text-slate-400 mt-1">
                                            <?php echo empty($search) ? 'No therapists have been added yet' : 'No therapists match your search criteria'; ?>
                                        </p>
                                        <?php if (!empty($search)): ?>
                                        <a href="?" class="mt-3 inline-flex items-center px-4 py-2 border border-transparent text-sm font-medium rounded-md text-white bg-blue-600 hover:bg-blue-700">
                                            Clear Search
                                        </a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- Pagination -->
                <div id="paginationContainer">
                    <?php if ($totalPages > 1): ?>
                    <div class="px-4 py-3 flex items-center justify-between border-t border-[#1e293b]">
                        <div class="text-sm text-slate-400">
                            Showing <?php echo min(($page-1)*$limit+1, $totalRecords); ?> to <?php echo min($page*$limit, $totalRecords); ?> of <?php echo $totalRecords; ?> therapists
                        </div>
                        <div class="flex items-center space-x-2">
                            <a href="?page=<?php echo max(1, $page - 1); ?><?php echo !empty($search) ? '&search='.urlencode($search) : ''; ?>" class="pagination-link px-3 py-1 rounded-md bg-[#1e293b] text-slate-400 hover:bg-[#334155] flex items-center <?php echo ($page <= 1) ? 'opacity-50 pointer-events-none' : ''; ?>">
                                <svg class="h-4 w-4 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
                                </svg>
                                Prev
                            </a>
                            
                            <?php
                            // Display pagination links
                            $startPage = max(1, $page - 2);
                            $endPage = min($totalPages, $startPage + 4);
                            
                            for ($i = $startPage; $i <= $endPage; $i++) {
                                $isActive = $i == $page;
                                $searchParam = !empty($search) ? '&search='.urlencode($search) : '';
                            ?>
                            <a href="?page=<?php echo $i; ?><?php echo $searchParam; ?>" class="pagination-link size-8 flex justify-center items-center rounded-md <?php echo $isActive ? 'bg-blue-600 text-white' : 'bg-[#1e293b] text-slate-400 hover:bg-[#334155]'; ?>">
                                <?php echo $i; ?>
                            </a>
                            <?php } ?>
                            
                            <a href="?page=<?php echo min($totalPages, $page + 1); ?><?php echo !empty($search) ? '&search='.urlencode($search) : ''; ?>" class="pagination-link px-3 py-1 rounded-md bg-[#1e293b] text-slate-400 hover:bg-[#334155] flex items-center <?php echo ($page >= $totalPages) ? 'opacity-50 pointer-events-none' : ''; ?>">
                                Next
                                <svg class="h-4 w-4 ml-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                                </svg>
                            </a>
                        </div>
                    </div>
                    <?php else: ?>
                    <!-- Always show pagination container for consistency, even with only one page -->
                    <div class="px-4 py-3 flex items-center justify-between border-t border-[#1e293b]">
                        <div class="text-sm text-slate-400">
                            Showing <?php echo $totalRecords; ?> therapist<?php echo $totalRecords != 1 ? 's' : ''; ?>
                        </div>
                        <div class="flex items-center space-x-2">
                            <span class="px-3 py-1 rounded-md bg-[#1e293b] text-slate-500 opacity-50 pointer-events-none flex items-center">
                                <svg class="h-4 w-4 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
                                </svg>
                                Prev
                            </span>
                            
                            <span class="size-8 flex justify-center items-center rounded-md bg-blue-600 text-white">
                                1
                            </span>
                            
                            <span class="px-3 py-1 rounded-md bg-[#1e293b] text-slate-500 opacity-50 pointer-events-none flex items-center">
                                Next
                                <svg class="h-4 w-4 ml-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                                </svg>
                            </span>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
</div>

<!-- Add Therapist Modal - Updated design to match the images provided -->
<div id="addTherapistModal" class="modal-backdrop">
    <div class="modal max-w-2xl rounded-xl">
        <!-- Header -->
        <div class="px-6 py-4 bg-[#0f172a] rounded-t-xl">
            <div class="flex items-start justify-between">
                <div>
                    <h3 class="text-lg font-semibold text-white">
                        Add Therapist
                    </h3>
                    <p class="text-sm text-slate-400 mt-1">
                        Create a new therapist account in the system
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
            <form id="addTherapistForm">
                <input type="hidden" name="action" value="add_therapist">
                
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

                    <!-- Credentials -->
                    <div class="sm:col-span-2 mt-2">
                        <h4 class="text-sm font-medium text-slate-300 mb-3 border-b border-slate-700 pb-1">Credentials & Contact</h4>
                    </div>

                    <div>
                        <label for="email" class="block text-sm font-medium text-slate-300 mb-1">Email Address</label>
                        <input type="email" name="email" id="email" class="py-2 px-3 block w-full text-sm rounded-lg bg-[#1e293b] border-transparent text-white placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-blue-500" required>
                        <small class="text-slate-400 mt-1 block">The therapist's default password will be their email address.</small>
                    </div>

                    <div>
                        <label for="phone" class="block text-sm font-medium text-slate-300 mb-1">Phone Number</label>
                        <input type="text" name="phone" id="phone" class="py-2 px-3 block w-full text-sm rounded-lg bg-[#1e293b] border-transparent text-white placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-blue-500" required>
                    </div>

                    <!-- Professional Details -->
                    <div class="sm:col-span-2 mt-2">
                        <h4 class="text-sm font-medium text-slate-300 mb-3 border-b border-slate-700 pb-1">Professional Details</h4>
                    </div>

                    <div>
                        <label for="specialization" class="block text-sm font-medium text-slate-300 mb-1">Specialization</label>
                        <select name="specialization" id="specialization" class="py-2 px-3 block w-full text-sm rounded-lg bg-[#1e293b] border-transparent text-white placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-blue-500" required>
                            <option value="">Select Specialization</option>
                            <?php foreach($specializations as $spec): ?>
                            <option value="<?php echo $spec; ?>"><?php echo $spec; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label for="status" class="block text-sm font-medium text-slate-300 mb-1">Status</label>
                        <select name="status" id="status" class="py-2 px-3 block w-full text-sm rounded-lg bg-[#1e293b] border-transparent text-white placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-blue-500" required>
                            <option value="Available">Available</option>
                            <option value="Busy">Busy</option>
                        </select>
                    </div>

                    <div>
                        <label for="consultation_fee" class="block text-sm font-medium text-slate-300 mb-1">Consultation Fee (₱)</label>
                        <input type="number" name="consultation_fee" id="consultation_fee" class="py-2 px-3 block w-full text-sm rounded-lg bg-[#1e293b] border-transparent text-white placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-blue-500" required min="0" step="0.01">
                    </div>

                    <div>
                        <label for="available_slots" class="block text-sm font-medium text-slate-300 mb-1">Available Slots</label>
                        <input type="number" name="available_slots" id="available_slots" class="py-2 px-3 block w-full text-sm rounded-lg bg-[#1e293b] border-transparent text-white placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-blue-500" required min="0">
                    </div>

                    <div class="sm:col-span-2">
                        <label for="notes" class="block text-sm font-medium text-slate-300 mb-1">Additional Notes</label>
                        <textarea name="notes" id="notes" rows="3" class="py-2 px-3 block w-full text-sm rounded-lg bg-[#1e293b] border-transparent text-white placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-blue-500"></textarea>
                    </div>
                </div>
            </form>
        </div>
        
        <!-- Footer -->
        <div class="px-6 py-4 bg-[#0f172a] border-t border-slate-700 rounded-b-xl flex justify-end gap-2">
            <button type="button" id="cancelAddBtn" class="px-4 py-2 bg-[#1e293b] hover:bg-slate-700 text-white text-sm font-medium rounded-lg">
                Cancel
            </button>
            <button type="button" id="saveTherapistBtn" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium rounded-lg">
                Add Therapist
            </button>
        </div>
    </div>
</div>

<!-- Edit Therapist Modal - Updated to match the design in image #1 -->
<div id="editTherapistModal" class="modal-backdrop">
    <div class="modal max-w-2xl rounded-xl">
        <!-- Header -->
        <div class="px-6 py-4 bg-[#0f172a] rounded-t-xl">
            <div class="flex items-start justify-between">
                <div>
                    <h3 class="text-lg font-semibold text-white">
                        Edit Therapist
                    </h3>
                    <p class="text-sm text-slate-400 mt-1">
                        Modify therapist account details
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
            <form id="editTherapistForm">
                <input type="hidden" name="action" value="update_therapist">
                <input type="hidden" name="id" id="edit_id">
                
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

                    <!-- Credentials -->
                    <div class="sm:col-span-2 mt-2">
                        <h4 class="text-sm font-medium text-slate-300 mb-3 border-b border-slate-700 pb-1">Credentials & Contact</h4>
                    </div>

                    <div>
                        <label for="edit_email" class="block text-sm font-medium text-slate-300 mb-1">Email Address</label>
                        <input type="email" name="email" id="edit_email" class="py-2 px-3 block w-full text-sm rounded-lg bg-[#1e293b] border-transparent text-white placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-blue-500" required>
                    </div>

                    <div>
                        <label for="edit_phone" class="block text-sm font-medium text-slate-300 mb-1">Phone Number</label>
                        <input type="text" name="phone" id="edit_phone" class="py-2 px-3 block w-full text-sm rounded-lg bg-[#1e293b] border-transparent text-white placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-blue-500" required>
                    </div>

                    <div>
                        <label for="edit_password" class="block text-sm font-medium text-slate-300 mb-1">New Password (leave blank to keep current)</label>
                        <input type="password" name="password" id="edit_password" class="py-2 px-3 block w-full text-sm rounded-lg bg-[#1e293b] border-transparent text-white placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-blue-500"
                               pattern="(?=.*\d)(?=.*[a-z])(?=.*[A-Z])(?=.*[!@#$%^&*]).{8,}"
                               title="Must contain 8+ characters, an uppercase letter, a number, and a special character">
                    </div>

                    <!-- Professional Details -->
                    <div class="sm:col-span-2 mt-2">
                        <h4 class="text-sm font-medium text-slate-300 mb-3 border-b border-slate-700 pb-1">Professional Details</h4>
                    </div>

                    <div>
                        <label for="edit_specialization" class="block text-sm font-medium text-slate-300 mb-1">Specialization</label>
                        <select name="specialization" id="edit_specialization" class="py-2 px-3 block w-full text-sm rounded-lg bg-[#1e293b] border-transparent text-white placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-blue-500" required>
                            <option value="">Select Specialization</option>
                            <?php foreach($specializations as $spec): ?>
                            <option value="<?php echo $spec; ?>"><?php echo $spec; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label for="edit_status" class="block text-sm font-medium text-slate-300 mb-1">Status</label>
                        <select name="status" id="edit_status" class="py-2 px-3 block w-full text-sm rounded-lg bg-[#1e293b] border-transparent text-white placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-blue-500" required>
                            <option value="Available">Available</option>
                            <option value="Busy">Busy</option>
                        </select>
                    </div>

                    <div>
                        <label for="edit_consultation_fee" class="block text-sm font-medium text-slate-300 mb-1">Consultation Fee (₱)</label>
                        <input type="number" name="consultation_fee" id="edit_consultation_fee" class="py-2 px-3 block w-full text-sm rounded-lg bg-[#1e293b] border-transparent text-white placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-blue-500" required min="0" step="0.01">
                    </div>

                    <div>
                        <label for="edit_available_slots" class="block text-sm font-medium text-slate-300 mb-1">Available Slots</label>
                        <input type="number" name="available_slots" id="edit_available_slots" class="py-2 px-3 block w-full text-sm rounded-lg bg-[#1e293b] border-transparent text-white placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-blue-500" required min="0">
                    </div>

                    <div class="sm:col-span-2">
                        <label for="edit_notes" class="block text-sm font-medium text-slate-300 mb-1">Additional Notes</label>
                        <textarea name="notes" id="edit_notes" rows="3" class="py-2 px-3 block w-full text-sm rounded-lg bg-[#1e293b] border-transparent text-white placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-blue-500"></textarea>
                    </div>
                </div>
            </form>
        </div>
        
        <!-- Footer -->
        <div class="px-6 py-4 bg-[#0f172a] border-t border-slate-700 rounded-b-xl flex justify-end gap-2">
            <button type="button" id="cancelEditBtn" class="px-4 py-2 bg-[#1e293b] hover:bg-slate-700 text-white text-sm font-medium rounded-lg">
                Cancel
            </button>
            <button type="button" id="updateTherapistBtn" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium rounded-lg">
                Update Therapist
            </button>
        </div>
    </div>
</div>

<!-- Delete Therapist Modal - Updated to match the design in image #2 -->
<div id="deleteTherapistModal" class="modal-backdrop">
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
                
                <h3 class="text-lg font-semibold text-white mb-2">Delete Therapist</h3>
                <p class="text-sm text-slate-400" id="deleteConfirmText">
                    Are you sure you want to delete this therapist? This action cannot be undone.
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
            
            <form id="deleteTherapistForm">
                <input type="hidden" name="action" value="delete_therapist">
                <input type="hidden" name="id" id="delete_id">
            </form>
        </div>
    </div>
</div>

<!-- View Therapist Modal -->
<div id="viewTherapistModal" class="modal-backdrop">
    <div class="modal max-w-2xl rounded-xl">
        <!-- Header -->
        <div class="px-6 py-4 bg-[#0f172a] rounded-t-xl">
            <div class="flex items-start justify-between">
                <div>
                    <h3 class="text-lg font-semibold text-white">
                        Therapist Details
                    </h3>
                    <p class="text-sm text-slate-400 mt-1">
                        View complete information about this therapist
                    </p>
                </div>
                <button type="button" id="closeViewModalBtn" class="text-slate-400 hover:text-white">
                    <span class="sr-only">Close</span>
                    <i class="fa-solid fa-xmark text-lg"></i>
                </button>
            </div>
        </div>
        
        <!-- Body -->
        <div class="px-6 py-4 bg-[#0f172a] overflow-y-auto max-h-[60vh]">
            <div class="flex items-center mb-6">
                <div id="view_avatar" class="size-20 flex-shrink-0 bg-blue-500 text-white rounded-full flex items-center justify-center text-xl font-medium mr-4">
                    TH
                </div>
                <div>
                    <h4 id="view_name" class="text-xl font-semibold text-white">Therapist Name</h4>
                    <p id="view_specialization" class="text-sm text-slate-400 mt-1">Specialization</p>
                </div>
            </div>
            
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                <!-- Contact Information -->
                <div class="bg-[#1e293b] rounded-xl p-4">
                    <h5 class="text-sm font-medium text-white mb-3 pb-2 border-b border-slate-700">Contact Information</h5>
                    <div class="space-y-3">
                        <div>
                            <p class="text-xs text-slate-400">Email Address</p>
                            <p id="view_email" class="text-sm text-white">email@example.com</p>
                        </div>
                        <div>
                            <p class="text-xs text-slate-400">Phone Number</p>
                            <p id="view_phone" class="text-sm text-white">+1 234 567 890</p>
                        </div>
                    </div>
                </div>
                
                <!-- Professional Details -->
                <div class="bg-[#1e293b] rounded-xl p-4">
                    <h5 class="text-sm font-medium text-white mb-3 pb-2 border-b border-slate-700">Professional Details</h5>
                    <div class="space-y-3">
                        <div>
                            <p class="text-xs text-slate-400">Consultation Fee</p>
                            <p id="view_fee" class="text-sm text-white">₱120.00</p>
                        </div>
                        <div>
                            <p class="text-xs text-slate-400">Available Slots</p>
                            <p id="view_slots" class="text-sm text-white">10</p>
                        </div>
                        <div>
                            <p class="text-xs text-slate-400">Status</p>
                            <p id="view_status" class="text-sm">
                                <span class="px-2 py-1 inline-flex items-center text-xs rounded-full bg-green-900/30 text-green-400">
                                    <i class="fa-solid fa-check mr-1"></i> Available
                                </span>
                            </p>
                        </div>
                    </div>
                </div>
                
                <!-- Additional Information -->
                <div class="sm:col-span-2 bg-[#1e293b] rounded-xl p-4">
                    <h5 class="text-sm font-medium text-white mb-3 pb-2 border-b border-slate-700">Additional Information</h5>
                    <div class="space-y-3">
                        <div>
                            <p class="text-xs text-slate-400">Notes</p>
                            <p id="view_notes" class="text-sm text-white whitespace-pre-line">No additional information provided.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Footer -->
        <div class="px-6 py-4 bg-[#0f172a] border-t border-slate-700 rounded-b-xl flex justify-end gap-2">
            <button type="button" id="closeViewBtn" class="px-4 py-2 bg-[#1e293b] hover:bg-slate-700 text-white text-sm font-medium rounded-lg">
                Close
            </button>
            <button type="button" id="viewEditBtn" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium rounded-lg">
                Edit
            </button>
        </div>
    </div>
</div>

<!-- Toast Notifications -->
<div id="toast" class="toast">
    <div class="p-4">
        <div class="flex items-center">
            <div id="toastIcon" class="flex-shrink-0 mr-3">
                <svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                </svg>
            </div>
            <div class="flex-1 pr-3">
                <h4 id="toastTitle" class="text-sm font-medium"></h4>
                <p id="toastMessage" class="text-sm text-gray-600 mt-1"></p>
            </div>
            <div class="flex-shrink-0">
                <button type="button" id="closeToastBtn" class="text-gray-400 hover:text-gray-500 focus:outline-none">
                    <span class="sr-only">Close</span>
                    <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Scripts -->
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script>
    $(document).ready(function() {
        // Initialize variables
        let deleteTherapistId = null;
        let viewTherapistId = null;
        let editTherapistId = null;
        let searchTimeout = null;
        
        // Show toast notification
        function showToast(type, title, message) {
            const toast = $('#toast');
            const toastTitle = $('#toastTitle');
            const toastMessage = $('#toastMessage');
            const toastIcon = $('#toastIcon');
            
            // Set toast content
            toastTitle.text(title);
            toastMessage.text(message);
            
            // Set toast type
            toast.removeClass('success error');
            toast.addClass(type);
            
            // Set icon based on type
            if (type === 'success') {
                toastIcon.html('<svg class="h-5 w-5 text-green-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" /></svg>');
            } else if (type === 'error') {
                toastIcon.html('<svg class="h-5 w-5 text-red-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" /></svg>');
            }
            
            // Show toast
            toast.addClass('show');
            
            // Auto hide after 5 seconds
            setTimeout(() => {
                toast.removeClass('show');
            }, 5000);
        }
        
        // Close toast on button click
        $('#closeToastBtn').on('click', function() {
            $('#toast').removeClass('show');
        });
        
        // Live search functionality
        $('#searchInput').on('input', function() {
            const query = $(this).val().trim();
            
            // Show loading indicator
            $('#loadingIndicator').show();
            
            // Clear previous timeout
            if (searchTimeout) {
                clearTimeout(searchTimeout);
            }
            
            // Set new timeout for delayed search
            searchTimeout = setTimeout(function() {
                // If search is empty, reload the page to reset
                if (query === '') {
                    window.location.href = window.location.pathname;
                    return;
                }
                
                // AJAX request for live search
                $.ajax({
                    url: '',
                    type: 'POST',
                    data: {
                        action: 'live_search',
                        search: query
                    },
                    dataType: 'json',
                    success: function(response) {
                        if (response.success) {
                            // Update table with search results
                            updateTable(response.therapists);
                            
                            // Update count
                            $('#therapistCount').text(response.totalCount);
                            
                            // Update pagination (simplified for now)
                            $('#paginationContainer').hide();
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error('Search error:', error);
                        showToast('error', 'Search Error', 'An error occurred while searching. Please try again.');
                    },
                    complete: function() {
                        // Hide loading indicator
                        $('#loadingIndicator').hide();
                    }
                });
            }, 500); // Delay for 500ms
        });
        
        // Clear search
        $('#clearSearch').on('click', function(e) {
            e.preventDefault();
            window.location.href = window.location.pathname;
        });
        
        // Update table with new data
        function updateTable(therapists) {
            const tableBody = $('#therapistsTable tbody');
            tableBody.empty();
            
            if (therapists.length === 0) {
                // No results
                tableBody.html(`
                <tr>
                    <td colspan="8" class="px-4 py-4 text-center">
                        <div class="flex flex-col items-center py-6">
                            <svg class="h-12 w-12 text-slate-500 mb-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.172 16.172a4 4 0 015.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <h3 class="text-lg font-medium text-white">No therapists found</h3>
                            <p class="text-sm text-slate-400 mt-1">
                                No therapists match your search criteria
                            </p>
                            <a href="?" class="mt-3 inline-flex items-center px-4 py-2 border border-transparent text-sm font-medium rounded-md text-white bg-blue-600 hover:bg-blue-700">
                                Clear Search
                            </a>
                        </div>
                    </td>
                </tr>
                `);
                return;
            }
            
            // Add rows for each therapist
            therapists.forEach(function(therapist) {
                // Generate initials
                const initials = (therapist.first_name.charAt(0) + therapist.last_name.charAt(0)).toUpperCase();
                const fullName = therapist.first_name + ' ' + therapist.last_name;
                
                // Format specialization
                const specialization = therapist.specialization || 'General';
                const shortSpecialization = specialization.replace('Physical Therapy', 'PT');
                
                // Format fee
                const fee = therapist.consultation_fee ? '₱' + parseFloat(therapist.consultation_fee).toFixed(2) : 'Not set';
                
                // Format slots
                const slots = therapist.available_slots || 'Not set';
                
                // Status and progress
                const status = therapist.status || 'Available';
                const statusClass = status === 'Available' ? 'bg-green-900/30 text-green-400' : 'bg-red-900/30 text-red-400';
                const statusIcon = status === 'Available' ? 'fa-check' : 'fa-times';
                
                // Calculate progress percentage
                const total = parseInt(therapist.total_appointments) || 0;
                const completed = parseInt(therapist.completed_appointments) || 0;
                const progress = total > 0 ? Math.round((completed / total) * 100) : 0;
                
                // Create row
                const row = `
                <tr>
                    <td class="px-4 py-4 whitespace-nowrap">
                        <div class="flex items-center">
                            <div class="flex-shrink-0 h-10 w-10">
                                <div class="bg-blue-500 text-white rounded-full h-10 w-10 flex items-center justify-center text-sm font-medium">
                                    ${initials}
                                </div>
                            </div>
                            <div class="ml-4">
                                <div class="text-sm font-medium text-white">${fullName}</div>
                            </div>
                        </div>
                    </td>
                    <td class="px-4 py-4 whitespace-nowrap">
                        <span class="px-3 py-1 inline-flex text-xs leading-5 font-semibold rounded-full bg-blue-900/30 text-blue-400">
                            ${shortSpecialization}
                        </span>
                    </td>
                    <td class="px-4 py-4 whitespace-nowrap">
                        <div class="text-sm text-slate-300">${therapist.email}</div>
                        ${therapist.phone_number ? `<div class="text-sm text-slate-400">${therapist.phone_number}</div>` : ''}
                    </td>
                    <td class="px-4 py-4 whitespace-nowrap">
                        <div class="text-sm text-slate-300">${fee}</div>
                    </td>
                    <td class="px-4 py-4 whitespace-nowrap">
                        <div class="text-sm text-slate-300">${slots}</div>
                    </td>
                    <td class="px-4 py-4 whitespace-nowrap">
                        <span class="px-3 py-1 inline-flex items-center text-xs leading-5 font-semibold rounded-full ${statusClass}">
                            <i class="fa-solid ${statusIcon} mr-1"></i>
                            ${status}
                        </span>
                    </td>
                    <td class="px-4 py-4 whitespace-nowrap">
                        <div>
                            <div class="w-24 bg-[#1e293b] rounded-full h-1.5">
                                <div class="bg-blue-600 h-1.5 rounded-full" style="width: ${progress}%"></div>
                            </div>
                            <span class="text-xs text-slate-400 mt-1">${completed}/${total} completed</span>
                        </div>
                    </td>
                    <td class="px-4 py-4 whitespace-nowrap text-right text-sm font-medium">
                        <div class="flex items-center justify-end gap-2">
                            <button class="view-therapist p-1 rounded-md bg-[#1e293b] text-slate-400 hover:text-white" data-id="${therapist.id}">
                                <svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                </svg>
                            </button>
                            <button class="edit-therapist p-1 rounded-md bg-[#1e293b] text-blue-400 hover:text-blue-300" data-id="${therapist.id}">
                                <svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                </svg>
                            </button>
                            <button class="delete-therapist p-1 rounded-md bg-[#1e293b] text-red-400 hover:text-red-300" data-id="${therapist.id}" data-name="${fullName}">
                                <svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                </svg>
                            </button>
                        </div>
                    </td>
                </tr>
                `;
                
                tableBody.append(row);
            });
            
            // Reinitialize event handlers
            initEventHandlers();
        }
        
        // Initialize event handlers
        function initEventHandlers() {
            // View therapist button click
            $('.view-therapist').off('click').on('click', function() {
                const id = $(this).data('id');
                viewTherapistId = id;
                loadTherapistDetails(id, 'view');
            });
            
            // Edit therapist button click
            $('.edit-therapist').off('click').on('click', function() {
                const id = $(this).data('id');
                editTherapistId = id;
                loadTherapistDetails(id, 'edit');
            });
            
            // Delete therapist button click
            $('.delete-therapist').off('click').on('click', function() {
                const id = $(this).data('id');
                const name = $(this).data('name');
                deleteTherapistId = id;
                
                // Update delete modal text
                $('#deleteConfirmText').text(`Are you sure you want to delete ${name}? This action cannot be undone.`);
                $('#delete_id').val(id);
                
                // Show modal
                $('#deleteTherapistModal').addClass('show');
            });
        }
        
        // Load therapist details for view or edit
        function loadTherapistDetails(id, mode) {
            $.ajax({
                url: '?action=get_therapist&id=' + id,
                type: 'GET',
                dataType: 'json',
                success: function(data) {
                    if (data.error) {
                        showToast('error', 'Error', data.error);
                        return;
                    }
                    
                    if (mode === 'view') {
                        // Set view modal data
                        const initials = (data.first_name.charAt(0) + data.last_name.charAt(0)).toUpperCase();
                        $('#view_avatar').text(initials);
                        $('#view_name').text(`${data.first_name} ${data.last_name}`);
                        $('#view_specialization').text(data.specialization || 'General');
                        $('#view_email').text(data.email);
                        $('#view_phone').text(data.phone_number || 'Not provided');
                        $('#view_fee').text(data.consultation_fee ? `$${parseFloat(data.consultation_fee).toFixed(2)}` : 'Not set');
                        $('#view_slots').text(data.available_slots || 'Not set');
                        
                        // Set status with appropriate color
                        const status = data.status || 'Available';
                        const statusClass = status === 'Available' ? 'bg-green-900/30 text-green-400' : 'bg-red-900/30 text-red-400';
                        const statusIcon = status === 'Available' ? 'fa-check' : 'fa-times';
                        $('#view_status').html(`
                            <span class="px-2 py-1 inline-flex items-center text-xs rounded-full ${statusClass}">
                                <i class="fa-solid ${statusIcon} mr-1"></i> ${status}
                            </span>
                        `);
                        
                        $('#view_notes').text(data.notes || 'No additional notes provided.');
                        
                        // Show modal
                        $('#viewTherapistModal').addClass('show');
                    } else if (mode === 'edit') {
                        // Set edit form data
                        $('#edit_id').val(data.id);
                        $('#edit_first_name').val(data.first_name);
                        $('#edit_last_name').val(data.last_name);
                        $('#edit_email').val(data.email);
                        $('#edit_phone').val(data.phone_number || '');
                        $('#edit_specialization').val(data.specialization);
                        $('#edit_status').val(data.status || 'Available');
                        $('#edit_consultation_fee').val(data.consultation_fee || '');
                        $('#edit_available_slots').val(data.available_slots || '');
                        $('#edit_notes').val(data.notes || '');
                        $('#edit_password').val(''); // Clear password field
                        
                        // Show modal
                        $('#editTherapistModal').addClass('show');
                    }
                },
                error: function(xhr, status, error) {
                    showToast('error', 'Error', 'Failed to load therapist details. Please try again.');
                    console.error('Load error:', error);
                }
            });
        }
        
        // Add new therapist - show modal
        $('#addTherapistBtn').on('click', function() {
            // Clear form
            $('#addTherapistForm')[0].reset();
            
            // Show modal
            $('#addTherapistModal').addClass('show');
        });
        
        // Save new therapist
        $('#saveTherapistBtn').on('click', function() {
            // Validate form
            const form = $('#addTherapistForm');
            if (!form[0].checkValidity()) {
                form[0].reportValidity();
                return;
            }
            
            // Submit form via AJAX
            $.ajax({
                url: '',
                type: 'POST',
                data: form.serialize(),
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        // Show success toast
                        showToast('success', 'Success', response.message);
                        
                        // Close modal
                        $('#addTherapistModal').removeClass('show');
                        
                        // Reload page after delay
                        setTimeout(function() {
                            window.location.reload();
                        }, 1000);
                    } else {
                        // Show error toast
                        showToast('error', 'Error', response.message);
                    }
                },
                error: function(xhr, status, error) {
                    showToast('error', 'Error', 'An unexpected error occurred. Please try again.');
                    console.error('Save error:', error);
                }
            });
        });
        
        // Update therapist
        $('#updateTherapistBtn').on('click', function() {
            // Validate form
            const form = $('#editTherapistForm');
            if (!form[0].checkValidity()) {
                form[0].reportValidity();
                return;
            }
            
            // Submit form via AJAX
            $.ajax({
                url: '',
                type: 'POST',
                data: form.serialize(),
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        // Show success toast
                        showToast('success', 'Success', response.message);
                        
                        // Close modal
                        $('#editTherapistModal').removeClass('show');
                        
                        // Reload page after delay
                        setTimeout(function() {
                            window.location.reload();
                        }, 1000);
                    } else {
                        // Show error toast
                        showToast('error', 'Error', response.message);
                    }
                },
                error: function(xhr, status, error) {
                    showToast('error', 'Error', 'An unexpected error occurred. Please try again.');
                    console.error('Update error:', error);
                }
            });
        });
        
        // Delete therapist
        $('#confirmDeleteBtn').on('click', function() {
            // Submit form via AJAX
            $.ajax({
                url: '',
                type: 'POST',
                data: $('#deleteTherapistForm').serialize(),
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        // Show success toast
                        showToast('success', 'Success', response.message);
                        
                        // Close modal
                        $('#deleteTherapistModal').removeClass('show');
                        
                        // Reload page after delay
                        setTimeout(function() {
                            window.location.reload();
                        }, 1000);
                    } else {
                        // Show error toast
                        showToast('error', 'Error', response.message);
                    }
                },
                error: function(xhr, status, error) {
                    showToast('error', 'Error', 'An unexpected error occurred. Please try again.');
                    console.error('Delete error:', error);
                }
            });
        });
        
        // Edit from view modal
        $('#viewEditBtn').on('click', function() {
            // Close view modal
            $('#viewTherapistModal').removeClass('show');
            
            // Open edit modal with the same ID
            loadTherapistDetails(viewTherapistId, 'edit');
        });
        
        // Modal close buttons
        $('#closeAddModalBtn, #cancelAddBtn').on('click', function() {
            $('#addTherapistModal').removeClass('show');
        });
        
        $('#closeEditModalBtn, #cancelEditBtn').on('click', function() {
            $('#editTherapistModal').removeClass('show');
        });
        
        $('#cancelDeleteBtn').on('click', function() {
            $('#deleteTherapistModal').removeClass('show');
        });
        
        $('#closeViewModalBtn, #closeViewBtn').on('click', function() {
            $('#viewTherapistModal').removeClass('show');
        });
        
        // Initialize event handlers
        initEventHandlers();
    });
</script>
</body>
</html>
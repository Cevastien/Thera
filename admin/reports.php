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

// Analytics queries

// 1. Overall stats
$overallStatsQuery = "SELECT 
    (SELECT COUNT(*) FROM patients) AS total_patients,
    (SELECT COUNT(*) FROM therapists) AS total_therapists,
    (SELECT COUNT(*) FROM appointments) AS total_appointments,
    (SELECT COUNT(*) FROM appointments WHERE status = 'Completed') AS completed_appointments,
    (SELECT COUNT(*) FROM appointments WHERE status = 'Cancelled') AS cancelled_appointments,
    (SELECT COUNT(*) FROM appointments WHERE status = 'Scheduled') AS scheduled_appointments,
    (SELECT COUNT(*) FROM appointments WHERE status = 'Pending') AS pending_appointments,
    (SELECT SUM(t.consultation_fee) 
        FROM appointments a 
        JOIN therapists t ON a.therapist_id = t.id 
        WHERE a.status = 'Completed' AND t.consultation_fee IS NOT NULL) AS total_revenue";

$overallResult = $conn->query($overallStatsQuery);
$stats = $overallResult->fetch_assoc();

// Calculate completion rate
$completionRate = ($stats['total_appointments'] > 0) ? 
    round(($stats['completed_appointments'] / $stats['total_appointments']) * 100) : 0;

// 2. Patients by specialization - FIX: Using treatment_needed instead of specialization
$patientsBySpecQuery = "SELECT 
    treatment_needed as specialization, 
    COUNT(*) as count 
    FROM patients 
    WHERE treatment_needed IS NOT NULL 
    GROUP BY treatment_needed 
    ORDER BY count DESC";

$patientsBySpecResult = $conn->query($patientsBySpecQuery);
$patientsBySpec = [];

if ($patientsBySpecResult && $patientsBySpecResult->num_rows > 0) {
    while ($row = $patientsBySpecResult->fetch_assoc()) {
        $patientsBySpec[] = $row;
    }
}

// 3. Appointment status distribution
$appointmentStatusChart = [
    ['label' => 'Completed', 'value' => (int)$stats['completed_appointments']],
    ['label' => 'Scheduled', 'value' => (int)$stats['scheduled_appointments']],
    ['label' => 'Pending', 'value' => (int)$stats['pending_appointments']],
    ['label' => 'Cancelled', 'value' => (int)$stats['cancelled_appointments']]
];

// 4. Monthly growth - Compare current month with previous month
$monthlyGrowthQuery = "SELECT
    (SELECT COUNT(*) FROM patients WHERE MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE())) as current_month_patients,
    (SELECT COUNT(*) FROM patients WHERE MONTH(created_at) = MONTH(DATE_SUB(CURDATE(), INTERVAL 1 MONTH)) AND YEAR(created_at) = YEAR(DATE_SUB(CURDATE(), INTERVAL 1 MONTH))) as prev_month_patients,
    (SELECT COUNT(*) FROM appointments WHERE MONTH(date) = MONTH(CURDATE()) AND YEAR(date) = YEAR(CURDATE())) as current_month_appointments,
    (SELECT COUNT(*) FROM appointments WHERE MONTH(date) = MONTH(DATE_SUB(CURDATE(), INTERVAL 1 MONTH)) AND YEAR(date) = YEAR(DATE_SUB(CURDATE(), INTERVAL 1 MONTH))) as prev_month_appointments";
$monthlyGrowthResult = $conn->query($monthlyGrowthQuery);
$monthlyGrowth = $monthlyGrowthResult->fetch_assoc();

// Calculate growth percentages
$patientGrowth = ($monthlyGrowth['prev_month_patients'] > 0) ?
    round((($monthlyGrowth['current_month_patients'] - $monthlyGrowth['prev_month_patients']) / $monthlyGrowth['prev_month_patients']) * 100) : 0;
$appointmentGrowth = ($monthlyGrowth['prev_month_appointments'] > 0) ?
    round((($monthlyGrowth['current_month_appointments'] - $monthlyGrowth['prev_month_appointments']) / $monthlyGrowth['prev_month_appointments']) * 100) : 0;

// 5. Get all therapists with their assigned patients
$therapistsQuery = "SELECT 
    t.id,
    t.first_name,
    t.last_name,
    t.specialization,
    t.email,
    t.phone_number,
    t.consultation_fee,
    COUNT(DISTINCT a.patient_id) as patient_count,
    COUNT(a.id) as appointment_count
    FROM therapists t
    LEFT JOIN appointments a ON t.id = a.therapist_id
    GROUP BY t.id
    ORDER BY t.first_name, t.last_name";

$therapistsResult = $conn->query($therapistsQuery);
$therapists = [];

if ($therapistsResult && $therapistsResult->num_rows > 0) {
    while ($row = $therapistsResult->fetch_assoc()) {
        $therapists[] = $row;
    }
}

// Format monetary values
$totalRevenue = $stats['total_revenue'] ? '₱' . number_format((float)$stats['total_revenue'], 2) : '₱0.00';

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Analytics & Reports | Thera Care</title>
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
    
    <!-- Chart.js Library -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    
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
        
        .dashboard-card {
            border-radius: 16px;
            box-shadow: 0 4px 24px rgba(5, 120, 255, 0.06);
            transition: all 0.2s ease-in-out;
            overflow: hidden;
        }
        
        .dashboard-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 24px rgba(5, 120, 255, 0.12);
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
        
        /* Date Range Picker Styles */
        .date-picker {
            background-color: #1e293b;
            border: 1px solid #334155;
            color: white;
            border-radius: 0.5rem;
            padding: 0.5rem 0.75rem;
        }
        
        .date-picker:focus {
            outline: none;
            border-color: #0082cd;
            box-shadow: 0 0 0 2px rgba(0, 130, 205, 0.2);
        }
        
        /* Print styles */
        @media print {
            body {
                background-color: #fff;
                color: #000;
            }
            
            .no-print {
                display: none !important;
            }
            
            .print-only {
                display: block !important;
            }
            
            .dashboard-card {
                box-shadow: none;
                border: 1px solid #ddd;
                page-break-inside: avoid;
            }
            
            .print-container {
                width: 100%;
                margin: 0;
                padding: 0;
            }
        }
        
        .print-only {
            display: none;
        }
    </style>
</head>
<body class="font-inter bg-gray-50 min-h-screen">

<div class="flex h-screen">
    <!-- Sidebar -->
    <aside class="w-64 bg-[#0f172a] text-gray-800 flex-shrink-0 border-r border-gray-200 no-print">
        <?php include('sidebar.php'); ?>
    </aside>

    <!-- Main Content -->
    <main class="flex-1 bg-gray-50 overflow-y-auto">
        <!-- Header with Bottom Border Line -->
        <div class="px-6 py-4 border-b border-gray-200 w-full no-print">
          <div class="flex items-center justify-between">
            <!-- Left Side -->
            <div class="flex-1 min-w-0">
              <h1 class="text-xl font-semibold text-slate-800 truncate">
                Analytics & Reports
              </h1>
              <p class="text-sm text-slate-500 mt-1">
                Analytics dashboard and therapist patient assignments
              </p>
            </div>
            
            <!-- Right Side -->
            <div class="flex items-center gap-4">
              <!-- Date Range Selector -->
              <div class="flex items-center gap-2">
                <div class="relative">
                  <select id="reportPeriod" class="py-2 px-3 block w-40 text-sm rounded-lg bg-[#1e293b] border-transparent text-white focus:outline-none focus:ring-1 focus:ring-blue-500">
                    <option value="7">Last 7 days</option>
                    <option value="30" selected>Last 30 days</option>
                    <option value="90">Last 90 days</option>
                    <option value="365">Last year</option>
                    <option value="custom">Custom range</option>
                  </select>
                </div>
              </div>
              
              <!-- Export Dashboard Button -->
              <button id="exportDashboardBtn" class="px-4 py-2 bg-[#1e293b] text-white rounded-lg hover:bg-slate-700 transition flex items-center">
                  <i class="fas fa-download mr-2"></i> Export Dashboard
              </button>
            </div>
          </div>
        </div>

        <!-- Stats Overview Cards -->
        <div class="px-6 py-4 no-print">
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                <!-- Total Patients Card -->
                <div class="bg-[#0f172a] rounded-xl border border-[#1e293b] p-4 dashboard-card">
                    <div class="flex items-center">
                        <span class="inline-flex items-center justify-center size-8 rounded-full bg-blue-900/40 text-blue-400">
                            <i class="fas fa-users"></i>
                        </span>
                        <div class="ml-4">
                            <p class="text-sm text-slate-400">Total Patients</p>
                            <div class="flex items-center">
                                <h3 class="text-2xl font-bold text-white" id="totalPatients"><?php echo $stats['total_patients']; ?></h3>
                                <span class="text-<?php echo $patientGrowth >= 0 ? 'green' : 'red'; ?>-400 text-sm ml-2" id="patientGrowth">
                                    <i class="fas fa-arrow-<?php echo $patientGrowth >= 0 ? 'up' : 'down'; ?>"></i> 
                                    <?php echo abs($patientGrowth); ?>%
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Total Therapists Card -->
                <div class="bg-[#0f172a] rounded-xl border border-[#1e293b] p-4 dashboard-card">
                    <div class="flex items-center">
                        <span class="inline-flex items-center justify-center size-8 rounded-full bg-emerald-900/40 text-emerald-400">
                            <i class="fas fa-user-md"></i>
                        </span>
                        <div class="ml-4">
                            <p class="text-sm text-slate-400">Total Therapists</p>
                            <div class="flex items-center">
                                <h3 class="text-2xl font-bold text-white" id="totalTherapists"><?php echo $stats['total_therapists']; ?></h3>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Total Appointments Card -->
                <div class="bg-[#0f172a] rounded-xl border border-[#1e293b] p-4 dashboard-card">
                    <div class="flex items-center">
                        <span class="inline-flex items-center justify-center size-8 rounded-full bg-purple-900/40 text-purple-400">
                            <i class="fas fa-calendar-check"></i>
                        </span>
                        <div class="ml-4">
                            <p class="text-sm text-slate-400">Appointments</p>
                            <div class="flex items-center">
                                <h3 class="text-2xl font-bold text-white" id="totalAppointments"><?php echo $stats['total_appointments']; ?></h3>
                                <span class="text-<?php echo $appointmentGrowth >= 0 ? 'green' : 'red'; ?>-400 text-sm ml-2" id="appointmentGrowth">
                                    <i class="fas fa-arrow-<?php echo $appointmentGrowth >= 0 ? 'up' : 'down'; ?>"></i> 
                                    <?php echo abs($appointmentGrowth); ?>%
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Revenue Card -->
                <div class="bg-[#0f172a] rounded-xl border border-[#1e293b] p-4 dashboard-card">
                    <div class="flex items-center">
                        <span class="inline-flex items-center justify-center size-8 rounded-full bg-yellow-900/40 text-yellow-400">
                            <i class="fas fa-dollar-sign"></i>
                        </span>
                        <div class="ml-4">
                            <p class="text-sm text-slate-400">Total Revenue</p>
                            <div class="flex items-center">
                                <h3 class="text-2xl font-bold text-white" id="totalRevenue"><?php echo $totalRevenue; ?></h3>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Charts and Analytics Section - Simplified -->
        <div class="p-6 grid grid-cols-1 lg:grid-cols-2 gap-6 no-print">
            <!-- Appointment Status Distribution -->
            <div class="bg-[#0f172a] rounded-xl border border-[#1e293b] p-4 dashboard-card">
                <div class="mb-4">
                    <h3 class="text-lg font-semibold text-white">Appointment Status</h3>
                    <p class="text-sm text-slate-400">Distribution by current status</p>
                </div>
                <div class="h-64">
                    <canvas id="appointmentStatusChart"></canvas>
                </div>
            </div>
            
            <!-- Specialization Distribution -->
            <div class="bg-[#0f172a] rounded-xl border border-[#1e293b] p-4 dashboard-card">
                <div class="mb-4">
                    <h3 class="text-lg font-semibold text-white">Patient Specialization</h3>
                    <p class="text-sm text-slate-400">Patients by treatment type</p>
                </div>
                <div class="h-64">
                    <canvas id="patientSpecializationChart"></canvas>
                </div>
            </div>
        </div>
        
        <!-- Therapist Assignments Section -->
        <div class="p-6">
            <div class="bg-[#0f172a] rounded-xl border border-[#1e293b] overflow-hidden dashboard-card mb-6">
                <div class="p-4 flex justify-between items-center border-b border-[#1e293b]">
                    <div>
                        <h3 class="text-lg font-semibold text-white">Therapist Assignments</h3>
                        <p class="text-sm text-slate-400">Export patient lists by therapist</p>
                    </div>
                </div>
                
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-[#1e293b]">
                        <thead>
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-slate-400 uppercase tracking-wider">Therapist</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-slate-400 uppercase tracking-wider">Specialization</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-slate-400 uppercase tracking-wider">Contact</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-slate-400 uppercase tracking-wider">Patients</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-slate-400 uppercase tracking-wider">Appointments</th>
                                <th class="px-6 py-3 text-right text-xs font-medium text-slate-400 uppercase tracking-wider no-print">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#1e293b]">
                            <?php foreach($therapists as $therapist): ?>
                                <tr>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="flex items-center">
                                            <div class="flex-shrink-0 h-10 w-10 rounded-full bg-blue-500 text-white flex items-center justify-center text-sm font-semibold">
                                                <?php 
                                                    $initials = mb_substr($therapist['first_name'], 0, 1) . mb_substr($therapist['last_name'], 0, 1);
                                                    echo strtoupper($initials);
                                                ?>
                                            </div>
                                            <div class="ml-4">
                                                <div class="text-sm font-medium text-white"><?php echo $therapist['first_name'] . ' ' . $therapist['last_name']; ?></div>
                                                <div class="text-xs text-slate-400 no-print">ID: <?php echo $therapist['id']; ?></div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <span class="px-2 py-1 inline-flex text-xs leading-5 font-semibold rounded-full bg-blue-900/30 text-blue-400">
                                            <?php echo $therapist['specialization'] ? str_replace('Physical Therapy', 'PT', $therapist['specialization']) : 'General'; ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="text-sm text-slate-300"><?php echo $therapist['email']; ?></div>
                                        <div class="text-xs text-slate-400"><?php echo $therapist['phone_number'] ?: 'No phone'; ?></div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-white">
                                        <?php echo $therapist['patient_count'] ?: '0'; ?> assigned
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-white">
                                        <?php echo $therapist['appointment_count'] ?: '0'; ?> total
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium no-print">
                                        <div class="flex items-center justify-end space-x-2">
                                            <button class="view-patients px-2 py-1 text-xs bg-blue-600 text-white rounded hover:bg-blue-700 transition" 
                                                    data-id="<?php echo $therapist['id']; ?>"
                                                    data-name="<?php echo $therapist['first_name'] . ' ' . $therapist['last_name']; ?>">
                                                <i class="fas fa-eye mr-1"></i> View
                                            </button>
                                            <button class="export-patients px-2 py-1 text-xs bg-green-600 text-white rounded hover:bg-green-700 transition"
                                                    data-id="<?php echo $therapist['id']; ?>"
                                                    data-name="<?php echo $therapist['first_name'] . ' ' . $therapist['last_name']; ?>">
                                                <i class="fas fa-print mr-1"></i> Print
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            
                            <?php if(count($therapists) === 0): ?>
                                <tr>
                                    <td class="px-6 py-4 text-center text-slate-400" colspan="6">
                                        No therapists found in the system
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        
        <!-- Print container for therapist patients -->
        <div id="printContainer" class="hidden print-only">
            <!-- Content will be filled by JavaScript -->
        </div>
    </main>
</div>

<!-- Therapist Patients Modal -->
<div id="patientsModal" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 hidden no-print">
    <div class="bg-[#0f172a] rounded-xl max-w-4xl w-full max-h-[90vh] overflow-hidden">
        <div class="p-4 border-b border-[#1e293b] flex justify-between items-center">
            <h3 class="text-lg font-semibold text-white" id="modalTitle">Patients for Therapist</h3>
            <button id="closeModalBtn" class="text-slate-400 hover:text-white">
                <i class="fas fa-times"></i>
            </button>
        </div>
        
        <div class="p-4 overflow-y-auto max-h-[calc(90vh-8rem)]">
            <div class="mb-4" id="patientSearchContainer">
                <div class="relative">
                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                        <i class="fas fa-search text-slate-400"></i>
                    </div>
                    <input type="text" id="patientSearch" class="pl-10 py-2 px-3 block w-full text-sm rounded-lg bg-[#1e293b] border-transparent text-white placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-blue-500" placeholder="Search patients...">
                </div>
            </div>
            
            <div id="patientsList" class="space-y-2">
                <!-- Patients will be loaded here -->
                <div class="text-center py-8 text-slate-400">
                    <div class="inline-flex items-center justify-center w-12 h-12 rounded-full bg-slate-800 mb-3">
                        <i class="fas fa-spinner fa-spin text-slate-400"></i>
                    </div>
                    <p>Loading patients...</p>
                </div>
            </div>
        </div>
        
        <div class="p-4 border-t border-[#1e293b] flex justify-end">
            <button id="printPatientsBtn" class="px-3 py-2 bg-green-600 text-white text-sm rounded-lg hover:bg-green-700 transition flex items-center">
                <i class="fas fa-print mr-2"></i> Print Patient List
            </button>
        </div>
    </div>
</div>

<!-- JavaScript for Charts and Therapist Functions -->
<script>
    document.addEventListener('DOMContentLoaded', function() {
        // Chart color scheme
        const colors = {
            blue: 'rgba(0, 130, 205, 1)',
            blueTransparent: 'rgba(0, 130, 205, 0.2)',
            green: 'rgba(16, 185, 129, 1)', 
            greenTransparent: 'rgba(16, 185, 129, 0.2)',
            red: 'rgba(239, 68, 68, 1)',
            redTransparent: 'rgba(239, 68, 68, 0.2)',
            yellow: 'rgba(245, 158, 11, 1)',
            yellowTransparent: 'rgba(245, 158, 11, 0.2)',
            purple: 'rgba(139, 92, 246, 1)',
            purpleTransparent: 'rgba(139, 92, 246, 0.2)',
            orange: 'rgba(249, 115, 22, 1)',
            orangeTransparent: 'rgba(249, 115, 22, 0.2)',
            pink: 'rgba(236, 72, 153, 1)',
            pinkTransparent: 'rgba(236, 72, 153, 0.2)',
            teal: 'rgba(20, 184, 166, 1)',
            tealTransparent: 'rgba(20, 184, 166, 0.2)',
            indigo: 'rgba(99, 102, 241, 1)',
            indigoTransparent: 'rgba(99, 102, 241, 0.2)',
            lime: 'rgba(132, 204, 22, 1)',
            limeTransparent: 'rgba(132, 204, 22, 0.2)',
        };
        
        // Chart.js global configuration
        Chart.defaults.color = '#94a3b8';
        Chart.defaults.font.family = "'Inter', 'Helvetica', 'Arial', sans-serif";
        Chart.defaults.font.size = 12;
        Chart.defaults.plugins.legend.position = 'bottom';
        Chart.defaults.plugins.legend.labels.usePointStyle = true;
        Chart.defaults.plugins.legend.labels.boxWidth = 6;
        Chart.defaults.plugins.legend.labels.padding = 15;
        
        // 1. Appointment Status Pie Chart
        const appointmentStatusData = <?php echo json_encode($appointmentStatusChart); ?>;
        const appointmentStatusCtx = document.getElementById('appointmentStatusChart').getContext('2d');
        
        new Chart(appointmentStatusCtx, {
            type: 'doughnut',
            data: {
                labels: appointmentStatusData.map(item => item.label),
                datasets: [{
                    data: appointmentStatusData.map(item => item.value),
                    backgroundColor: [
                        colors.green,
                        colors.blue,
                        colors.yellow,
                        colors.red
                    ],
                    borderColor: '#0f172a',
                    borderWidth: 2,
                    hoverOffset: 6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            color: '#94a3b8',
                            padding: 15
                        }
                    },
                    tooltip: {
                        backgroundColor: '#0f172a',
                        titleColor: '#fff',
                        bodyColor: '#fff',
                        borderColor: '#1e293b',
                        borderWidth: 1,
                        cornerRadius: 8,
                        padding: 12,
                        callbacks: {
                            label: function(context) {
                                const label = context.label || '';
                                const value = context.raw || 0;
                                const total = context.dataset.data.reduce((acc, val) => acc + val, 0);
                                const percentage = Math.round((value / total) * 100);
                                return `${label}: ${value} (${percentage}%)`;
                            }
                        }
                    }
                },
                cutout: '60%'
            }
        });
        
        // 2. Patient Specialization Chart
        const patientSpecData = <?php echo json_encode(array_map(function($item) {
            return [
                'label' => str_replace('Physical Therapy', 'PT', $item['specialization']), 
                'value' => (int)$item['count']
            ];
        }, $patientsBySpec)); ?>;
        
        const patientSpecCtx = document.getElementById('patientSpecializationChart').getContext('2d');
        
        new Chart(patientSpecCtx, {
            type: 'polarArea',
            data: {
                labels: patientSpecData.map(item => item.label),
                datasets: [{
                    data: patientSpecData.map(item => item.value),
                    backgroundColor: [
                        colors.blue,
                        colors.purple,
                        colors.orange,
                        colors.green,
                        colors.red,
                        colors.yellow,
                        colors.pink,
                        colors.teal,
                        colors.indigo,
                        colors.lime
                    ],
                    borderColor: '#0f172a',
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    r: {
                        ticks: {
                            display: false
                        },
                        grid: {
                            color: 'rgba(255, 255, 255, 0.05)'
                        },
                        angleLines: {
                            color: 'rgba(255, 255, 255, 0.05)'
                        }
                    }
                },
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            color: '#94a3b8',
                            padding: 15
                        }
                    },
                    tooltip: {
                        backgroundColor: '#0f172a',
                        titleColor: '#fff',
                        bodyColor: '#fff',
                        borderColor: '#1e293b',
                        borderWidth: 1,
                        cornerRadius: 8,
                        padding: 12
                    }
                }
            }
        });
        
        // Function to fetch patients for a specific therapist
        async function fetchTherapistPatients(therapistId) {
            try {
                const response = await fetch(`fetch_therapist_patients.php?therapist_id=${therapistId}`);
                if (!response.ok) {
                    throw new Error('Network response was not ok');
                }
                return await response.json();
            } catch (error) {
                console.error('Error fetching patients:', error);
                return { success: false, message: 'Failed to load patients data', data: [] };
            }
        }
        
        // Function to generate the patient list HTML
        function generatePatientListHTML(patients, therapistName) {
            if (!patients || patients.length === 0) {
                return `
                    <div class="text-center py-8 text-slate-400">
                        <div class="inline-flex items-center justify-center w-12 h-12 rounded-full bg-slate-800 mb-3">
                            <i class="fas fa-user-slash text-slate-400"></i>
                        </div>
                        <p>No patients assigned to ${therapistName}</p>
                    </div>
                `;
            }
            
            let html = '';
            
            patients.forEach(patient => {
                const appointmentStatus = patient.latest_appointment_status || 'None';
                let statusClass = '';
                
                switch (appointmentStatus) {
                    case 'Completed': statusClass = 'text-green-400'; break;
                    case 'Scheduled': statusClass = 'text-blue-400'; break;
                    case 'Pending': statusClass = 'text-yellow-400'; break;
                    case 'Cancelled': statusClass = 'text-red-400'; break;
                    default: statusClass = 'text-slate-400';
                }
                
                html += `
                    <div class="bg-[#1e293b] rounded-lg p-4 hover:bg-slate-700 transition">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center">
                                <div class="flex-shrink-0 h-10 w-10 rounded-full bg-blue-600/30 text-blue-400 flex items-center justify-center text-sm font-semibold">
                                    ${patient.first_name.charAt(0)}${patient.last_name.charAt(0)}
                                </div>
                                <div class="ml-4">
                                    <div class="text-sm font-medium text-white">${patient.first_name} ${patient.last_name}</div>
                                    <div class="text-xs text-slate-400 no-print">ID: ${patient.id}</div>
                                </div>
                            </div>
                            <div class="text-right">
                                <div class="text-xs ${statusClass}">
                                    ${appointmentStatus}
                                </div>
                                <div class="text-xs text-slate-400">
                                    ${patient.appointment_count || 0} appointments
                                </div>
                            </div>
                        </div>
                        
                        <div class="mt-3 grid grid-cols-2 gap-2 text-xs">
                            <div>
                                <span class="text-slate-400">Email:</span>
                                <span class="text-slate-300 ml-1">${patient.email || 'Not provided'}</span>
                            </div>
                            <div>
                                <span class="text-slate-400">Phone:</span>
                                <span class="text-slate-300 ml-1">${patient.phone || 'Not provided'}</span>
                            </div>
                            <div class="col-span-2">
                                <span class="text-slate-400">Specialization:</span>
                                <span class="text-slate-300 ml-1">${patient.treatment_needed || 'General'}</span>
                            </div>
                            ${patient.latest_appointment_date ? `
                                <div class="col-span-2">
                                    <span class="text-slate-400">Latest Appointment:</span>
                                    <span class="text-slate-300 ml-1">${patient.latest_appointment_date}</span>
                                </div>
                            ` : ''}
                        </div>
                    </div>
                `;
            });
            
            return html;
        }
        
        // Function to generate the printable patient list HTML
        function generatePrintableHTML(patients, therapistData) {
            const date = new Date().toLocaleDateString();
            
            let html = `
                <div class="print-container p-8">
                    <div class="mb-6 text-center">
                        <h1 class="text-2xl font-bold mb-1">TheraCare Patient Assignment</h1>
                        <h2 class="text-xl mb-1">Therapist: ${therapistData.name}</h2>
                        <p class="text-sm">Generated on ${date}</p>
                    </div>
                    
                    <div class="flex justify-between mb-6">
                        <div>
                            <p><strong>Therapist ID:</strong> ${therapistData.id}</p>
                            <p><strong>Specialization:</strong> ${therapistData.specialization || 'General'}</p>
                        </div>
                        <div>
                            <p><strong>Total Patients:</strong> ${patients.length}</p>
                        </div>
                    </div>
            `;
            
            if (!patients || patients.length === 0) {
                html += `
                    <div class="text-center py-8 border-t border-b">
                        <p class="text-lg">No patients currently assigned to this therapist</p>
                    </div>
                `;
            } else {
                html += `
                    <table class="w-full border-collapse">
                        <thead>
                            <tr>
                                <th class="border p-2 text-left">Patient Name</th>
                                <th class="border p-2 text-left">Contact</th>
                                <th class="border p-2 text-left">Specialization</th>
                                <th class="border p-2 text-left">Appointments</th>
                                <th class="border p-2 text-left">Latest Status</th>
                            </tr>
                        </thead>
                        <tbody>
                `;
                
                patients.forEach(patient => {
                    html += `
                        <tr>
                            <td class="border p-2">${patient.first_name} ${patient.last_name}</td>
                            <td class="border p-2">
                                ${patient.email || 'N/A'}<br>
                                ${patient.phone || 'No phone'}
                            </td>
                            <td class="border p-2">${patient.treatment_needed || 'General'}</td>
                            <td class="border p-2">${patient.appointment_count || 0}</td>
                            <td class="border p-2">${patient.latest_appointment_status || 'None'}</td>
                        </tr>
                    `;
                });
                
                html += `
                        </tbody>
                    </table>
                `;
            }
            
            html += `
                <div class="mt-8">
                    <p class="text-sm"><em>This report is for internal use only. Confidential patient information.</em></p>
                </div>
            </div>
            `;
            
            return html;
        }
        
        // MOCK API for example purposes (replace with actual endpoint)
        // In a real implementation, you would have a fetch_therapist_patients.php endpoint
        // that returns this data from the database
        window.fetchTherapistPatients = async function(therapistId) {
            console.log(`Fetching patients for therapist ID: ${therapistId}`);
            
            // For demo purposes, return mock data
            // In production, this would be an actual fetch call
            return {
                success: true,
                data: [
                    {
                        id: 35,
                        first_name: "cev",
                        last_name: "Planas",
                        email: "cev@gmail.com",
                        phone: null,
                        treatment_needed: "Orthopedic Physical Therapy",
                        appointment_count: 3,
                        latest_appointment_date: "2025-03-25",
                        latest_appointment_status: "Completed"
                    },
                    {
                        id: 42,
                        first_name: "cxczxcz",
                        last_name: "zxczxczxc",
                        email: "cczxcz@gmail.com",
                        phone: "09568141099",
                        treatment_needed: "Orthopedic Physical Therapy",
                        appointment_count: 1,
                        latest_appointment_date: "2025-03-09",
                        latest_appointment_status: "Scheduled"
                    },
                    {
                        id: 43,
                        first_name: "jiiji",
                        last_name: "juju",
                        email: "jiji@gmail.com",
                        phone: "09568141099",
                        treatment_needed: "Orthopedic Physical Therapy",
                        appointment_count: 1,
                        latest_appointment_date: "2025-03-11",
                        latest_appointment_status: "Scheduled"
                    }
                ],
                therapist: {
                    id: therapistId,
                    name: "Kiarra Guradillo",
                    specialization: "Sports Physical Therapy"
                }
            };
        };

        // Modal Elements
        const patientsModal = document.getElementById('patientsModal');
        const modalTitle = document.getElementById('modalTitle');
        const patientsList = document.getElementById('patientsList');
        const closeModalBtn = document.getElementById('closeModalBtn');
        const patientSearch = document.getElementById('patientSearch');
        const printPatientsBtn = document.getElementById('printPatientsBtn');
        const printContainer = document.getElementById('printContainer');
        
        // Current therapist data for modal
        let currentTherapistData = {
            id: null,
            name: '',
            patients: [],
            specialization: ''
        };
        
        // Show/Hide Modal Functions
        function showModal() {
            patientsModal.classList.remove('hidden');
        }
        
        function hideModal() {
            patientsModal.classList.add('hidden');
        }
        
        // Close modal with button
        closeModalBtn.addEventListener('click', hideModal);
        
        // Close modal with escape key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && !patientsModal.classList.contains('hidden')) {
                hideModal();
            }
        });
        
        // Click outside to close
        patientsModal.addEventListener('click', function(e) {
            if (e.target === patientsModal) {
                hideModal();
            }
        });
        
        // Patient search functionality
        patientSearch.addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase();
            const filteredPatients = currentTherapistData.patients.filter(patient => {
                return (
                    patient.first_name.toLowerCase().includes(searchTerm) ||
                    patient.last_name.toLowerCase().includes(searchTerm) ||
                    patient.email?.toLowerCase().includes(searchTerm) ||
                    patient.phone?.toLowerCase().includes(searchTerm) ||
                    patient.treatment_needed?.toLowerCase().includes(searchTerm)
                );
            });
            
            // Update the list with filtered patients
            patientsList.innerHTML = generatePatientListHTML(filteredPatients, currentTherapistData.name);
        });
        
        // View Patients button click handlers
        document.querySelectorAll('.view-patients').forEach(button => {
            button.addEventListener('click', async function() {
                const therapistId = this.dataset.id;
                const therapistName = this.dataset.name;
                
                // Show loading state
                patientsList.innerHTML = `
                    <div class="text-center py-8 text-slate-400">
                        <div class="inline-flex items-center justify-center w-12 h-12 rounded-full bg-slate-800 mb-3">
                            <i class="fas fa-spinner fa-spin text-slate-400"></i>
                        </div>
                        <p>Loading patients...</p>
                    </div>
                `;
                
                modalTitle.textContent = `Patients assigned to ${therapistName}`;
                showModal();
                
                // Fetch patients data
                try {
                    const result = await window.fetchTherapistPatients(therapistId);
                    
                    if (result.success) {
                        // Store current therapist data
                        currentTherapistData = {
                            id: therapistId,
                            name: therapistName,
                            patients: result.data,
                            specialization: result.therapist?.specialization || ''
                        };
                        
                        // Update patients list
                        patientsList.innerHTML = generatePatientListHTML(result.data, therapistName);
                        
                        // Clear search
                        patientSearch.value = '';
                    } else {
                        patientsList.innerHTML = `
                            <div class="text-center py-8 text-slate-400">
                                <div class="inline-flex items-center justify-center w-12 h-12 rounded-full bg-slate-800 mb-3">
                                    <i class="fas fa-exclamation-triangle text-slate-400"></i>
                                </div>
                                <p>${result.message || 'Failed to load patients data'}</p>
                            </div>
                        `;
                    }
                } catch (error) {
                    console.error('Error:', error);
                    patientsList.innerHTML = `
                        <div class="text-center py-8 text-slate-400">
                            <div class="inline-flex items-center justify-center w-12 h-12 rounded-full bg-slate-800 mb-3">
                                <i class="fas fa-exclamation-triangle text-slate-400"></i>
                            </div>
                            <p>An error occurred while loading patients.</p>
                        </div>
                    `;
                }
            });
        });
        
        // Print patients list
        printPatientsBtn.addEventListener('click', function() {
            if (!currentTherapistData.id || !currentTherapistData.patients) {
                alert('No patient data available to print.');
                return;
            }
            
            // Generate and set the print content
            const therapistData = {
                id: currentTherapistData.id,
                name: currentTherapistData.name,
                specialization: currentTherapistData.specialization
            };
            
            printContainer.innerHTML = generatePrintableHTML(currentTherapistData.patients, therapistData);
            
            // Hide modal for printing
            hideModal();
            
            // Trigger print
            setTimeout(() => {
                window.print();
            }, 200);
        });
        
        // Direct print from export button
        document.querySelectorAll('.export-patients').forEach(button => {
            button.addEventListener('click', async function() {
                const therapistId = this.dataset.id;
                const therapistName = this.dataset.name;
                
                try {
                    const result = await window.fetchTherapistPatients(therapistId);
                    
                    if (result.success) {
                        // Generate and set the print content
                        const therapistData = {
                            id: therapistId,
                            name: therapistName,
                            specialization: result.therapist?.specialization || ''
                        };
                        
                        printContainer.innerHTML = generatePrintableHTML(result.data, therapistData);
                        
                        // Trigger print
                        setTimeout(() => {
                            window.print();
                        }, 200);
                    } else {
                        alert('Failed to load patients data for printing.');
                    }
                } catch (error) {
                    console.error('Error:', error);
                    alert('An error occurred while loading patient data for printing.');
                }
            });
        });
        
        // Export Dashboard button
        document.getElementById('exportDashboardBtn').addEventListener('click', function() {
            // Create a CSV of basic stats
            let csvContent = "data:text/csv;charset=utf-8,";
            csvContent += "TheraCare Analytics Dashboard Report\n";
            csvContent += "Generated on," + new Date().toLocaleDateString() + "\n\n";
            
            csvContent += "Metric,Value\n";
            csvContent += `Total Patients,${<?php echo $stats['total_patients']; ?>}\n`;
            csvContent += `Total Therapists,${<?php echo $stats['total_therapists']; ?>}\n`;
            csvContent += `Total Appointments,${<?php echo $stats['total_appointments']; ?>}\n`;
            csvContent += `Completed Appointments,${<?php echo $stats['completed_appointments']; ?>}\n`;
            csvContent += `Scheduled Appointments,${<?php echo $stats['scheduled_appointments']; ?>}\n`;
            csvContent += `Pending Appointments,${<?php echo $stats['pending_appointments']; ?>}\n`;
            csvContent += `Cancelled Appointments,${<?php echo $stats['cancelled_appointments']; ?>}\n`;
            csvContent += `Completion Rate,${<?php echo $completionRate; ?>}%\n`;
            csvContent += `Total Revenue,${<?php echo json_encode($totalRevenue); ?>}\n\n`;
            
            // Add patient specialization breakdown
            csvContent += "Patient Specialization Breakdown\n";
            csvContent += "Specialization,Count\n";
            <?php foreach($patientsBySpec as $spec): ?>
            csvContent += `"<?php echo $spec['specialization']; ?>",<?php echo $spec['count']; ?>\n`;
            <?php endforeach; ?>
            
            csvContent += "\nReport generated by TheraCare Analytics System";
            
            const encodedUri = encodeURI(csvContent);
            const link = document.createElement("a");
            link.setAttribute("href", encodedUri);
            link.setAttribute("download", "theracare_analytics_" + new Date().toISOString().slice(0, 10) + ".csv");
            document.body.appendChild(link);
            
            link.click();
            document.body.removeChild(link);
        });

        // Period selector
        document.getElementById('reportPeriod').addEventListener('change', function() {
            // In a real app, this would update the dashboard data for the selected period
            alert(`Reporting period changed to: ${this.options[this.selectedIndex].text}`);
        });
    });
</script>

<!-- Add separate PHP file to handle therapist patient data calls -->
<?php
// Create fetch_therapist_patients.php with this content
$phpCode = <<<'EOD'
<?php
// Database connection
$servername = "localhost";
$username = "root"; // Change if needed
$password = ""; // Change if needed
$dbname = "theracare";

// Create connection
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Database connection failed']);
    exit;
}

// Get therapist ID from request
$therapistId = isset($_GET['therapist_id']) ? intval($_GET['therapist_id']) : 0;

if ($therapistId <= 0) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Invalid therapist ID']);
    exit;
}

// Get therapist details
$therapistQuery = "SELECT id, first_name, last_name, specialization FROM therapists WHERE id = ?";
$stmt = $conn->prepare($therapistQuery);
$stmt->bind_param("i", $therapistId);
$stmt->execute();
$therapistResult = $stmt->get_result();
$therapist = $therapistResult->fetch_assoc();

if (!$therapist) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Therapist not found']);
    exit;
}

// Get patients assigned to this therapist
$patientsQuery = "SELECT DISTINCT 
    p.id,
    p.first_name,
    p.last_name,
    p.email,
    p.phone,
    p.treatment_needed,
    p.medical_history,
    (SELECT COUNT(*) FROM appointments WHERE patient_id = p.id AND therapist_id = ?) AS appointment_count,
    (SELECT DATE_FORMAT(date, '%Y-%m-%d') FROM appointments 
        WHERE patient_id = p.id AND therapist_id = ? 
        ORDER BY date DESC, time DESC LIMIT 1) AS latest_appointment_date,
    (SELECT status FROM appointments 
        WHERE patient_id = p.id AND therapist_id = ? 
        ORDER BY date DESC, time DESC LIMIT 1) AS latest_appointment_status
    FROM patients p
    JOIN appointments a ON p.id = a.patient_id
    WHERE a.therapist_id = ?
    ORDER BY p.last_name, p.first_name";

$stmt = $conn->prepare($patientsQuery);
$stmt->bind_param("iiii", $therapistId, $therapistId, $therapistId, $therapistId);
$stmt->execute();
$patientsResult = $stmt->get_result();

$patients = [];
while ($row = $patientsResult->fetch_assoc()) {
    $patients[] = $row;
}

// Return data
header('Content-Type: application/json');
echo json_encode([
    'success' => true,
    'data' => $patients,
    'therapist' => [
        'id' => $therapist['id'],
        'name' => $therapist['first_name'] . ' ' . $therapist['last_name'],
        'specialization' => $therapist['specialization']
    ]
]);

// Close connection
$stmt->close();
$conn->close();
?>
EOD;

// Write this to a file for actual implementation
// file_put_contents('fetch_therapist_patients.php', $phpCode);
?>

</body>
</html>
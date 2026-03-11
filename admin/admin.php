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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | Thera Care</title>
    <!-- Back-button bypass guard -->
    <script>
      window.addEventListener('pageshow', function(e) {
        if (e.persisted) { window.location.reload(); }
      });
    </script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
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
        
        .dark body {
            background-color: #0f172a;
        }
        
        .ios-card {
            border-radius: 16px;
            box-shadow: 0 4px 24px rgba(5, 120, 255, 0.06);
            transition: all 0.2s ease-in-out;
        }
        
        .dark .ios-card {
            box-shadow: 0 4px 24px rgba(0, 0, 0, 0.25);
            background-color: #1e293b;
            border: 1px solid #334155;
        }
        
        .ios-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 24px rgba(5, 120, 255, 0.12);
        }
        
        .dark .ios-card:hover {
            box-shadow: 0 12px 24px rgba(0, 0, 0, 0.4);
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
        
        .dark .ios-input {
            background-color: #1e293b;
            border-color: #334155;
        }
        
        .dark .ios-input:focus {
            box-shadow: 0 0 0 4px rgba(5, 120, 255, 0.25);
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

        .dark ::-webkit-scrollbar-track {
            background: #1e293b;
        }

        .dark ::-webkit-scrollbar-thumb {
            background: #0082cd;
        }

        .appointment-item {
            transition: all 0.2s ease;
        }

        .appointment-item:hover {
            transform: translateX(4px);
        }

        .activity-dot {
            position: relative;
        }

        .activity-dot::before {
            content: '';
            position: absolute;
            left: -29px;
            top: 10px;
            width: 10px;
            height: 10px;
            border-radius: 50%;
            background-color: #0082cd;
        }

        .activity-line {
            position: absolute;
            left: -25px;
            top: 15px;
            bottom: -15px;
            width: 2px;
            background-color: #e2e8f0;
        }

        .dark .activity-line {
            background-color: #334155;
        }

        .modal {
            transition: all 0.3s ease;
        }
        
        /* Improved modal styles */
        .modal-container {
            max-height: 90vh;
            max-width: 600px;
            margin: 0 auto;
        }
        
        .modal-content {
            overflow-y: auto;
            max-height: calc(90vh - 100px);
        }
        
        /* Compact table styles */
        .compact-table th,
        .compact-table td {
            padding-top: 0.5rem;
            padding-bottom: 0.5rem;
            padding-left: 0.75rem;
            padding-right: 0.75rem;
        }
        
        .compact-table .compact-cell {
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: 180px;
        }
        
        /* Improved button styles */
        .action-btn {
            width: 2rem;
            height: 2rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        /* Toast notification styles */
        #toast-container {
            position: fixed;
            top: 1rem;
            right: 1rem;
            z-index: 9999;
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }

        .toast {
            padding: 0.75rem 1rem;
            border-radius: 0.5rem;
            background-color: #fff;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            max-width: 300px;
            min-width: 250px;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            animation: toast-in 0.3s ease, toast-out 0.3s ease 2.7s forwards;
            overflow: hidden;
        }

        .toast.success {
            border-left: 4px solid #10b981;
        }

        .toast.error {
            border-left: 4px solid #ef4444;
        }

        .toast.info {
            border-left: 4px solid #3b82f6;
        }

        .toast-icon {
            flex-shrink: 0;
            width: 1.5rem;
            height: 1.5rem;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
        }

        .toast.success .toast-icon {
            background-color: rgba(16, 185, 129, 0.1);
            color: #10b981;
        }

        .toast.error .toast-icon {
            background-color: rgba(239, 68, 68, 0.1);
            color: #ef4444;
        }

        .toast.info .toast-icon {
            background-color: rgba(59, 130, 246, 0.1);
            color: #3b82f6;
        }

        .toast-content {
            flex-grow: 1;
        }

        .toast-title {
            font-weight: 600;
            font-size: 0.875rem;
            margin-bottom: 0.125rem;
        }

        .toast-message {
            font-size: 0.75rem;
            color: #64748b;
        }

        .dark .toast {
            background-color: #1e293b;
            color: #f1f5f9;
        }

        .dark .toast-message {
            color: #94a3b8;
        }

        @keyframes toast-in {
            from {
                transform: translateX(100%);
                opacity: 0;
            }
            to {
                transform: translateX(0);
                opacity: 1;
            }
        }

        @keyframes toast-out {
            from {
                transform: translateX(0);
                opacity: 1;
            }
            to {
                transform: translateX(100%);
                opacity: 0;
            }
        }

        /* Data refresh animation */
        @keyframes pulse {
            0% { opacity: 1; }
            50% { opacity: 0.5; }
            100% { opacity: 1; }
        }
        
        .refresh-pulse {
            animation: pulse 1.5s infinite;
        }
    </style>
</head>

<body class="font-inter bg-gray-50 dark:bg-white-900 min-h-screen">
    <!-- Toast container for notifications -->
    <div id="toast-container"></div>

    <!-- Sidebar -->
    <?php include 'sidebar.php'; ?>
    <!-- End Sidebar -->
    
    <!-- Header -->
    <?php include 'header.php'; ?>
    <!-- End Header -->
    
    <!-- Main Content -->
    <div class="w-full lg:ps-64">
        <div class="p-4 sm:p-6 md:p-8">
            <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
                <!-- Main Content Column -->
                <div class="xl:col-span-2">
                    <!-- Cards-->
                    <?php include 'admin_cards.php'; ?>
                    <!-- End of Cards-->
                    
                    <!-- Users Section -->
                    <div class="bg-white ios-card overflow-hidden border border-slate-200 dark:border-slate-700 dark:bg-slate-900 mb-8">
                        <!-- Header -->
                        <div class="px-4 py-4 border-b border-slate-200 dark:border-slate-700">
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <!-- Left side - Title and subtitle -->
                                <div>
                                    <div class="flex items-center gap-2">
                                        <h2 class="text-lg font-semibold text-slate-800 dark:text-white">
                                            System Users
                                        </h2>
                                        <span id="userCount" class="inline-flex items-center justify-center size-5 rounded-full bg-blue-100 text-blue-700 dark:bg-blue-800/30 dark:text-blue-500 text-xs font-medium">
                                            --
                                        </span>
                                    </div>
                                    <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">
                                    View all registered users in the system
                                    </p>
                                </div>
                                
                                <!-- Right side - Actions -->
                                <div class="flex flex-wrap items-center gap-2">
                                    <!-- Search input -->
                                    <div class="relative">
                                        <div class="absolute inset-y-0 start-0 flex items-center pointer-events-none z-20 ps-3">
                                            <i class="fa-solid fa-search text-slate-400 dark:text-slate-500 text-sm"></i>
                                        </div>
                                        <input type="text" id="searchInput" name="search" class="ios-input ps-9 pe-9 py-2 block w-full md:w-64 text-sm dark:bg-slate-800 dark:border-slate-700 dark:text-slate-300" placeholder="Search users..." autocomplete="off">
                                        <div class="absolute inset-y-0 end-0 flex items-center px-3">
                                            <div id="loadingIndicator" class="animate-spin">
                                                <i class="fa-solid fa-circle-notch text-blue-500 text-sm"></i>
                                            </div>
                                            <button id="clearSearch" class="text-slate-400 hover:text-red-500 dark:hover:text-red-400">
                                                <i class="fa-solid fa-times text-sm"></i>
                                            </button>
                                        </div>
                                    </div>
                                    
                                    <!-- Refresh Button -->
                                    <button type="button" onclick="refreshUserTable()" class="ios-btn py-2 px-3 inline-flex items-center gap-x-1.5 text-sm font-semibold rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 disabled:opacity-50 disabled:pointer-events-none dark:bg-slate-800 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-700">
                                        <i id="refreshIcon" class="fa-solid fa-arrows-rotate text-xs"></i>
                                        Refresh
                                    </button>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Table -->
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700 compact-table">
                                <thead class="bg-slate-50 dark:bg-slate-800">
                                    <tr>
                                        <th scope="col" class="ps-4 pe-3 py-3 text-start">
                                            <div class="flex items-center gap-x-2">
                                                <span class="text-xs font-semibold uppercase tracking-wide text-slate-800 dark:text-slate-200">
                                                    Name
                                                </span>
                                                <i class="fa-solid fa-arrow-up-wide-short text-slate-400 text-xs"></i>
                                            </div>
                                        </th>
                                        
                                        <th scope="col" class="px-3 py-3 text-start">
                                            <span class="text-xs font-semibold uppercase tracking-wide text-slate-800 dark:text-slate-200">
                                                Email
                                            </span>
                                        </th>
                                        
                                        <th scope="col" class="px-3 py-3 text-start">
                                            <span class="text-xs font-semibold uppercase tracking-wide text-slate-800 dark:text-slate-200">
                                                Role
                                            </span>
                                        </th>
                                        
                                        <th scope="col" class="px-3 py-3 text-start">
                                            <span class="text-xs font-semibold uppercase tracking-wide text-slate-800 dark:text-slate-200">
                                                Created
                                            </span>
                                        </th>
                                    </tr>
                                </thead>
                                
                                <tbody class="divide-y divide-slate-200 dark:divide-slate-700" id="userTableBody">
                                    <?php
                                    // Database connection
                                    $conn = mysqli_connect("localhost", "root", "", "theracare");
                                    
                                    // Check connection
                                    if (!$conn) {
                                        die("Connection failed: " . mysqli_connect_error());
                                    }
                                    
                                    // Set timezone to ensure accurate time calculations
                                    date_default_timezone_set('Asia/Manila'); // Adjust to your timezone
                                    
                                    // Pagination setup
                                    $results_per_page = 10; // Show 10 users per page
                                    
                                    // Determine current page
                                    if (isset($_GET['page']) && is_numeric($_GET['page'])) {
                                        $page = $_GET['page'];
                                    } else {
                                        $page = 1;
                                    }
                                    
                                    $start_from = ($page - 1) * $results_per_page;
                                    
                                    // Fetch users from database with search functionality
                                    $sql = "SELECT *, CONCAT(first_name, ' ', last_name) AS full_name FROM users";

                                    // If search parameter is set, modify the query
                                    if (isset($_GET['search']) && !empty($_GET['search'])) {
                                        $search = mysqli_real_escape_string($conn, $_GET['search']);
                                        $sql = "SELECT *, CONCAT(first_name, ' ', last_name) AS full_name FROM users 
                                                WHERE 
                                                CONCAT(first_name, ' ', last_name) LIKE '%$search%' OR 
                                                email LIKE '%$search%' OR 
                                                role LIKE '%$search%'";
                                    }

                                    // Add ORDER BY created_at DESC to show newest users first
                                    $sql .= " ORDER BY created_at DESC";

                                    // Get total records for pagination
                                    $result_count = mysqli_query($conn, $sql);
                                    $userCount = mysqli_num_rows($result_count);

                                    // Add pagination limit
                                    $sql .= " LIMIT $start_from, $results_per_page";
                                    
                                    $result = mysqli_query($conn, $sql);
                                    
                                    if (mysqli_num_rows($result) > 0) {
                                        while($row = mysqli_fetch_assoc($result)) {
                                            // Determine badge color based on role
                                            $roleBadgeClass = "";
                                            $badgeIcon = "";
                                            $avatarUrl = "https://ui-avatars.com/api/?name=" . urlencode($row['first_name'] . ' ' . $row['last_name']) . "&background=random&color=fff&size=128";
                                            
                                            switch($row['role']) {
                                                case 'admin':
                                                    $roleBadgeClass = "bg-red-100 text-red-800 dark:bg-red-500/10 dark:text-red-500";
                                                    $badgeIcon = "fa-solid fa-shield-halved";
                                                    break;
                                                case 'patient':
                                                    $roleBadgeClass = "bg-emerald-100 text-emerald-800 dark:bg-emerald-500/10 dark:text-emerald-500";
                                                    $badgeIcon = "fa-solid fa-user";
                                                    break;
                                                case 'therapist':
                                                    $roleBadgeClass = "bg-blue-100 text-blue-800 dark:bg-blue-500/10 dark:text-blue-500";
                                                    $badgeIcon = "fa-solid fa-stethoscope";
                                                    break;
                                            }
                                    ?>
                                    
                                    <tr class="table-row hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                        <td class="whitespace-nowrap">
                                            <div class="ps-4 pe-3 py-2">
                                                <div class="flex items-center gap-x-2">
                                                    <img class="inline-block size-8 rounded-full ring-2 ring-white dark:ring-slate-800" src="<?php echo $avatarUrl; ?>" alt="Avatar">
                                                    <div class="grow">
                                                        <span class="block text-sm font-semibold text-slate-800 dark:text-slate-200">
                                                            <?php echo htmlspecialchars($row['first_name'] . ' ' . $row['last_name']); ?>
                                                        </span>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                        
                                        <td class="whitespace-nowrap">
                                            <div class="px-3 py-2">
                                                <span class="block text-sm text-slate-600 dark:text-slate-400 compact-cell"><?php echo htmlspecialchars($row['email']); ?></span>
                                            </div>
                                        </td>
                                        
                                        <td class="whitespace-nowrap">
                                            <div class="px-3 py-2">
                                                <span class="ios-badge <?php echo $roleBadgeClass; ?> py-1 px-2 text-xs">
                                                    <i class="<?php echo $badgeIcon; ?> size-3"></i>
                                                    <?php echo ucfirst($row['role']); ?>
                                                </span>
                                            </div>
                                        </td>
                                        
                                        <td class="whitespace-nowrap">
                                            <div class="px-3 py-2">
                                                <span class="text-sm text-slate-600 dark:text-slate-400">
                                                    <?php echo date('M d, Y', strtotime($row['created_at'])); ?>
                                                </span>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php
                                        }
                                    } else {
                                    ?>
                                    <tr>
                                        <td colspan="4" class="px-4 py-6 text-center text-slate-500 dark:text-slate-400">
                                            <div class="flex flex-col items-center">
                                                <i class="fa-solid fa-users-slash text-3xl text-slate-300 dark:text-slate-600 mb-2"></i>
                                                <h3 class="text-base font-medium text-slate-700 dark:text-slate-300">No users found</h3>
                                                <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">Try adjusting your search criteria</p>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php
                                    }
                                    ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <!-- Pagination -->
                        <div class="px-4 py-3 grid gap-2 md:flex md:justify-between md:items-center border-t border-slate-200 dark:border-slate-700">
                            <div>
                                <p class="text-sm text-slate-600 dark:text-slate-400">
                                    <span class="font-semibold text-slate-800 dark:text-slate-200"><?php echo $userCount; ?></span> results
                                </p>
                            </div>
                            
                            <div class="flex items-center gap-1">
                                <?php
                                $total_pages = ceil($userCount / $results_per_page);
                                
                                // Previous button
                                if ($page > 1) {
                                    echo '<a href="?page='.($page-1).'" class="ios-btn py-1.5 px-2.5 inline-flex items-center gap-x-1.5 text-sm font-medium rounded-lg border border-slate-200 bg-white text-slate-800 shadow-sm hover:bg-slate-50 dark:bg-slate-900 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"><i class="fa-solid fa-chevron-left size-3"></i> Prev</a>';
                                } else {
                                    echo '<button disabled class="ios-btn py-1.5 px-2.5 inline-flex items-center gap-x-1.5 text-sm font-medium rounded-lg border border-slate-200 bg-white text-slate-800 shadow-sm disabled:opacity-50 disabled:pointer-events-none dark:bg-slate-900 dark:border-slate-700 dark:text-slate-300"><i class="fa-solid fa-chevron-left size-3"></i> Prev</button>';
                                }
                                
                                // Page buttons
                                echo '<div class="flex items-center gap-1">';
                                
                                // Calculate range of pages to show
                                $start_page = max(1, $page - 2);
                                $end_page = min($total_pages, $start_page + 4);
                                
                                if ($start_page > 1) {
                                    echo '<a href="?page=1" class="size-7 flex justify-center items-center text-sm font-medium rounded-lg border border-slate-200 bg-white text-slate-800 hover:bg-slate-50 dark:bg-slate-900 dark:border-slate-700 dark:text-slate-300">1</a>';
                                    if ($start_page > 2) {
                                        echo '<span class="size-7 flex justify-center items-center text-sm font-medium text-slate-500 dark:text-slate-400">...</span>';
                                    }
                                }
                                
                                for ($i = $start_page; $i <= $end_page; $i++) {
                                    if ($i == $page) {
                                        echo '<span class="size-7 flex justify-center items-center text-sm font-medium rounded-lg border border-transparent bg-blue-100 text-blue-600 dark:bg-blue-900/30 dark:text-blue-500">'.$i.'</span>';
                                    } else {
                                        echo '<a href="?page='.$i.'" class="size-7 flex justify-center items-center text-sm font-medium rounded-lg border border-slate-200 bg-white text-slate-800 hover:bg-slate-50 dark:bg-slate-900 dark:border-slate-700 dark:text-slate-300">'.$i.'</a>';
                                    }
                                }
                                
                                if ($end_page < $total_pages) {
                                    if ($end_page < $total_pages - 1) {
                                        echo '<span class="size-7 flex justify-center items-center text-sm font-medium text-slate-500 dark:text-slate-400">...</span>';
                                    }
                                    echo '<a href="?page='.$total_pages.'" class="size-7 flex justify-center items-center text-sm font-medium rounded-lg border border-slate-200 bg-white text-slate-800 hover:bg-slate-50 dark:bg-slate-900 dark:border-slate-700 dark:text-slate-300">'.$total_pages.'</a>';
                                }
                                
                                echo '</div>';
                                
                                // Next button
                                if ($page < $total_pages) {
                                    echo '<a href="?page='.($page+1).'" class="ios-btn py-1.5 px-2.5 inline-flex items-center gap-x-1.5 text-sm font-medium rounded-lg border border-slate-200 bg-white text-slate-800 shadow-sm hover:bg-slate-50 dark:bg-slate-900 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">Next <i class="fa-solid fa-chevron-right size-3"></i></a>';
                                } else {
                                    echo '<button disabled class="ios-btn py-1.5 px-2.5 inline-flex items-center gap-x-1.5 text-sm font-medium rounded-lg border border-slate-200 bg-white text-slate-800 shadow-sm disabled:opacity-50 disabled:pointer-events-none dark:bg-slate-900 dark:border-slate-700 dark:text-slate-300">Next <i class="fa-solid fa-chevron-right size-3"></i></button>';
                                }
                                ?>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Sidebar Column -->
                <div class="space-y-6">
                    <!-- Today's Schedule -->
                    <div class="bg-white ios-card overflow-hidden border border-slate-200 dark:border-slate-700 dark:bg-slate-900">
                        <div class="px-4 py-4 border-b border-slate-200 dark:border-slate-700">
                            <div class="flex items-center justify-between">
                                <div>
                                    <h2 class="text-lg font-semibold text-slate-800 dark:text-white">Today's Schedule</h2>
                                    <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">
                                        <?php echo date('F d, Y'); ?>
                                    </p>
                                </div>
                                <span class="inline-flex items-center justify-center size-8 rounded-full bg-blue-100 text-blue-700 dark:bg-blue-800/30 dark:text-blue-500">
                                    <i class="fa-solid fa-calendar-day"></i>
                                </span>
                            </div>
                        </div>
                        
                        <div class="px-4 py-3">
                            <?php
                            // Fetch today's appointments
                            $today = date('Y-m-d');
                            $appointments_sql = "SELECT a.id, a.date, a.time, a.visit_type, a.status, 
                                                p.first_name AS patient_first_name, p.last_name AS patient_last_name, 
                                                t.first_name AS therapist_first_name, t.last_name AS therapist_last_name 
                                                FROM appointments a 
                                                JOIN patients p ON a.patient_id = p.id 
                                                JOIN therapists t ON a.therapist_id = t.id 
                                                WHERE a.date = '$today' 
                                                ORDER BY a.time ASC 
                                                LIMIT 5";
                            
                            $appointments_result = mysqli_query($conn, $appointments_sql);
                            
                            if (mysqli_num_rows($appointments_result) > 0) {
                                while($appointment = mysqli_fetch_assoc($appointments_result)) {
                                    // Set status color
                                    $statusClass = "";
                                    switch($appointment['status']) {
                                        case 'Pending':
                                            $statusClass = "bg-amber-100 text-amber-800 dark:bg-amber-500/10 dark:text-amber-500";
                                            break;
                                        case 'Scheduled':
                                            $statusClass = "bg-blue-100 text-blue-800 dark:bg-blue-500/10 dark:text-blue-500";
                                            break;
                                        case 'Completed':
                                            $statusClass = "bg-emerald-100 text-emerald-800 dark:bg-emerald-500/10 dark:text-emerald-500";
                                            break;
                                        case 'Cancelled':
                                            $statusClass = "bg-red-100 text-red-800 dark:bg-red-500/10 dark:text-red-500";
                                            break;
                                        case 'Rescheduled':
                                            $statusClass = "bg-purple-100 text-purple-800 dark:bg-purple-500/10 dark:text-purple-500";
                                            break;
                                    }
                            ?>
                            <div class="appointment-item flex items-center justify-between p-2.5 rounded-lg border border-slate-100 dark:border-slate-800 mb-2.5 hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                <div class="flex items-center gap-2">
                                    <div class="size-8 flex-shrink-0 rounded-full bg-blue-100 flex items-center justify-center text-blue-700 dark:bg-blue-800/30 dark:text-blue-500">
                                        <i class="fa-solid fa-user-clock text-sm"></i>
                                    </div>
                                    <div>
                                        <p class="text-sm font-medium text-slate-700 dark:text-slate-200">
                                            <?php echo date('h:i A', strtotime($appointment['time'])); ?> - <?php echo $appointment['visit_type']; ?>
                                        </p>
                                        <p class="text-xs text-slate-500 dark:text-slate-400">
                                            Patient: <?php echo htmlspecialchars($appointment['patient_first_name'] . ' ' . $appointment['patient_last_name']); ?>
                                        </p>
                                        <p class="text-xs text-slate-500 dark:text-slate-400">
                                            Therapist: <?php echo htmlspecialchars($appointment['therapist_first_name'] . ' ' . $appointment['therapist_last_name']); ?>
                                        </p>
                                    </div>
                                </div>
                                <span class="ios-badge <?php echo $statusClass; ?> py-1 px-2 text-xs">
                                    <?php echo $appointment['status']; ?>
                                </span>
                            </div>
                            <?php 
                                }
                            } else {
                            ?>
                            <div class="text-center py-5">
                                <div class="inline-flex items-center justify-center size-14 rounded-full bg-blue-100/50 text-blue-500 mb-3">
                                    <i class="fa-solid fa-calendar-xmark text-xl"></i>
                                </div>
                                <h3 class="text-base font-medium text-slate-700 dark:text-slate-300">No appointments today</h3>
                                <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">Enjoy your free day!</p>
                            </div>
                            <?php
                            }
                            ?>
                        </div>
                    </div>
                    
                    <!-- Recent Activities -->
                    <div class="bg-white ios-card overflow-hidden border border-slate-200 dark:border-slate-700 dark:bg-slate-900">
                        <div class="px-4 py-4 border-b border-slate-200 dark:border-slate-700">
                            <div class="flex items-center justify-between">
                                <div>
                                    <h2 class="text-lg font-semibold text-slate-800 dark:text-white">Recent Activities</h2>
                                    <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">
                                        System activity log
                                    </p>
                                </div>
                                <span class="inline-flex items-center justify-center size-8 rounded-full bg-blue-100 text-blue-700 dark:bg-blue-800/30 dark:text-blue-500">
                                    <i class="fa-solid fa-clock-rotate-left"></i>
                                </span>
                            </div>
                        </div>
                        
                        <div class="px-4 py-3">
                            <div class="relative pl-8">
                                <?php
                                // Get recent user registrations
                                $recent_users_sql = "SELECT id, first_name, last_name, email, role, created_at FROM users ORDER BY created_at DESC LIMIT 3";
                                $recent_users_result = mysqli_query($conn, $recent_users_sql);
                                
                                // Get recent appointments
                                $recent_appointments_sql = "SELECT a.id, a.date, a.time, a.visit_type, a.status, a.created_at,
                                                          p.first_name AS patient_first_name, p.last_name AS patient_last_name
                                                          FROM appointments a 
                                                          JOIN patients p ON a.patient_id = p.id
                                                          ORDER BY a.created_at DESC LIMIT 3";
                                $recent_appointments_result = mysqli_query($conn, $recent_appointments_sql);
                                
                                // Combine and sort by created_at
                                $activities = array();
                                
                                while($user = mysqli_fetch_assoc($recent_users_result)) {
                                    $activities[] = array(
                                        'type' => 'user',
                                        'data' => $user,
                                        'created_at' => strtotime($user['created_at'])
                                    );
                                }
                                
                                while($appointment = mysqli_fetch_assoc($recent_appointments_result)) {
                                    $activities[] = array(
                                        'type' => 'appointment',
                                        'data' => $appointment,
                                        'created_at' => strtotime($appointment['created_at'])
                                    );
                                }
                                
                                // Sort by created_at descending
                                usort($activities, function($a, $b) {
                                    return $b['created_at'] - $a['created_at'];
                                });
                                
                                // Take top 5 activities
                                $activities = array_slice($activities, 0, 5);
                                
                                if (count($activities) > 0) {
                                    foreach($activities as $index => $activity) {
                                        // Last item doesn't need a line
                                        $has_line = $index < count($activities) - 1;
                                        
                                        if ($activity['type'] == 'user') {
                                            $user = $activity['data'];
                                            $roleBadgeClass = "";
                                            
                                            switch($user['role']) {
                                                case 'admin':
                                                    $roleBadgeClass = "bg-red-100 text-red-800 dark:bg-red-500/10 dark:text-red-500";
                                                    break;
                                                case 'patient':
                                                    $roleBadgeClass = "bg-emerald-100 text-emerald-800 dark:bg-emerald-500/10 dark:text-emerald-500";
                                                    break;
                                                case 'therapist':
                                                    $roleBadgeClass = "bg-blue-100 text-blue-800 dark:bg-blue-500/10 dark:text-blue-500";
                                                    break;
                                            }
                                ?>
                                <div class="relative mb-5 activity-dot">
                                    <?php if ($has_line) { ?>
                                    <div class="activity-line"></div>
                                    <?php } ?>
                                    <h3 class="text-sm font-medium text-slate-800 dark:text-slate-200">New user registered</h3>
                                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                                        <?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?> 
                                        <span class="ios-badge <?php echo $roleBadgeClass; ?> py-1 px-2 text-xs ml-1">
                                            <?php echo ucfirst($user['role']); ?>
                                        </span>
                                    </p>
                                    <p class="text-xs text-slate-400 dark:text-slate-500 mt-0.5">
                                        <?php 
                                        // Timestamp display that shows correct time differences
                                        $timestamp = strtotime($user['created_at']);
                                        $now = time();
                                        $diff = $now - $timestamp;
                                        
                                        if ($diff < 60) {
                                            echo "Just now";
                                        } elseif ($diff < 3600) {
                                            $minutes = floor($diff / 60);
                                            echo $minutes . ($minutes == 1 ? " minute" : " minutes") . " ago";
                                        } elseif ($diff < 86400) {
                                            $hours = floor($diff / 3600);
                                            echo $hours . ($hours == 1 ? " hour" : " hours") . " ago";
                                        } elseif ($diff < 604800) { // Less than a week
                                            $days = floor($diff / 86400);
                                            echo $days . ($days == 1 ? " day" : " days") . " ago";
                                        } else {
                                            echo date('M d, Y', $timestamp);
                                        }
                                        ?>
                                    </p>
                                </div>
                                <?php
                                        } else {
                                            $appointment = $activity['data'];
                                            $statusClass = "";
                                            
                                            switch($appointment['status']) {
                                                case 'Pending':
                                                    $statusClass = "bg-amber-100 text-amber-800 dark:bg-amber-500/10 dark:text-amber-500";
                                                    break;
                                                case 'Scheduled':
                                                    $statusClass = "bg-blue-100 text-blue-800 dark:bg-blue-500/10 dark:text-blue-500";
                                                    break;
                                                case 'Completed':
                                                    $statusClass = "bg-emerald-100 text-emerald-800 dark:bg-emerald-500/10 dark:text-emerald-500";
                                                    break;
                                                case 'Cancelled':
                                                    $statusClass = "bg-red-100 text-red-800 dark:bg-red-500/10 dark:text-red-500";
                                                    break;
                                                case 'Rescheduled':
                                                    $statusClass = "bg-purple-100 text-purple-800 dark:bg-purple-500/10 dark:text-purple-500";
                                                    break;
                                            }
                                ?>
                                <div class="relative mb-5 activity-dot">
                                    <?php if ($has_line) { ?>
                                    <div class="activity-line"></div>
                                    <?php } ?>
                                    <h3 class="text-sm font-medium text-slate-800 dark:text-slate-200">New appointment created</h3>
                                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                                        <?php echo date('M d, Y', strtotime($appointment['date'])); ?> at <?php echo date('h:i A', strtotime($appointment['time'])); ?> 
                                        <span class="ios-badge <?php echo $statusClass; ?> py-1 px-2 text-xs ml-1">
                                            <?php echo $appointment['status']; ?>
                                        </span>
                                    </p>
                                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                                        Patient: <?php echo htmlspecialchars($appointment['patient_first_name'] . ' ' . $appointment['patient_last_name']); ?>
                                    </p>
                                    <p class="text-xs text-slate-400 dark:text-slate-500 mt-0.5">
                                        <?php 
                                        // Timestamp display for appointments
                                        $timestamp = strtotime($appointment['created_at']);
                                        $now = time();
                                        $diff = $now - $timestamp;
                                        
                                        if ($diff < 60) {
                                            echo "Just now";
                                        } elseif ($diff < 3600) {
                                            $minutes = floor($diff / 60);
                                            echo $minutes . ($minutes == 1 ? " minute" : " minutes") . " ago";
                                        } elseif ($diff < 86400) {
                                            $hours = floor($diff / 3600);
                                            echo $hours . ($hours == 1 ? " hour" : " hours") . " ago";
                                        } elseif ($diff < 604800) { // Less than a week
                                            $days = floor($diff / 86400);
                                            echo $days . ($days == 1 ? " day" : " days") . " ago";
                                        } else {
                                            echo date('M d, Y', $timestamp);
                                        }
                                        ?>
                                    </p>
                                </div>
                                <?php
                                        }
                                    }
                                } else {
                                ?>
                                <div class="text-center py-5">
                                    <div class="inline-flex items-center justify-center size-14 rounded-full bg-blue-100/50 text-blue-500 mb-3">
                                        <i class="fa-solid fa-hourglass-empty text-xl"></i>
                                    </div>
                                    <h3 class="text-base font-medium text-slate-700 dark:text-slate-300">No recent activity</h3>
                                    <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">System activities will appear here</p>
                                </div>
                                <?php
                                }
                                ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <!-- End Content -->
    
    <!-- No modal needed as user management is removed -->
    
    <!-- JS Implementing Plugins -->
    <script src="https://cdn.jsdelivr.net/npm/preline/dist/preline.min.js"></script>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        // Get DOM elements
        const searchInput = document.getElementById('searchInput');
        const loadingIndicator = document.getElementById('loadingIndicator');
        const clearSearchBtn = document.getElementById('clearSearch');
        const userCountElement = document.getElementById('userCount');
        
        // Initially hide the loading indicator
        loadingIndicator.style.display = 'none';
        
        // Function to perform the search
        function performSearch(query) {
            // Show loading indicator
            loadingIndicator.style.display = 'block';
            
            // Convert query to lowercase for case-insensitive search
            query = query.toLowerCase();
            
            // Get all table rows (getting them here ensures we have the latest rows)
            const tableBody = document.querySelector('tbody');
            const tableRows = tableBody.querySelectorAll('tr');
            
            let visibleCount = 0;
            
            // Loop through all table rows
            tableRows.forEach(row => {
                // Get the text content we want to search in
                // We need to be careful with the cell selection because of the structure
                const nameCell = row.querySelector('td:nth-child(1)');
                const emailCell = row.querySelector('td:nth-child(2)');
                const roleCell = row.querySelector('td:nth-child(3)');
                
                // Skip the "No users found" row
                if (!nameCell || !emailCell || !roleCell) {
                    row.style.display = query ? 'none' : '';
                    return;
                }
                
                // Extract text content, being careful to get the actual text, not just the first element
                const name = nameCell.textContent.toLowerCase();
                const email = emailCell.textContent.toLowerCase();
                const role = roleCell.textContent.toLowerCase();
                
                // Check if any cell contains the search query
                if (name.includes(query) || email.includes(query) || role.includes(query)) {
                    row.style.display = ''; // Show the row
                    visibleCount++;
                } else {
                    row.style.display = 'none'; // Hide the row
                }
            });
            
            // Show the "No results" row if needed
            if (visibleCount === 0 && query !== '') {
                // If no matching rows and there isn't already a "no results" row
                const noResultsRow = tableBody.querySelector('.no-results-row');
                if (!noResultsRow) {
                    const newRow = document.createElement('tr');
                    newRow.className = 'no-results-row';
                    newRow.innerHTML = `
                        <td colspan="4" class="px-4 py-6 text-center text-slate-500 dark:text-slate-400">
                            <div class="flex flex-col items-center">
                                <i class="fa-solid fa-users-slash text-3xl text-slate-300 dark:text-slate-600 mb-2"></i>
                                <h3 class="text-base font-medium text-slate-700 dark:text-slate-300">No users found</h3>
                                <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">Try adjusting your search criteria</p>
                            </div>
                        </td>
                    `;
                    tableBody.appendChild(newRow);
                } else {
                    noResultsRow.style.display = '';
                }
            } else {
                // Hide the "no results" row if it exists
                const noResultsRow = tableBody.querySelector('.no-results-row');
                if (noResultsRow) {
                    noResultsRow.style.display = 'none';
                }
            }
            
            // Update the count
            if (userCountElement) {
                userCountElement.textContent = visibleCount;
            }
            
            // Hide loading indicator after a slight delay to make it visible
            setTimeout(function() {
                loadingIndicator.style.display = 'none';
            }, 300);
        }
        
        // Add event listener for input changes
        if (searchInput) {
            searchInput.addEventListener('input', function() {
                const query = this.value;
                performSearch(query);
            });
        } else {
            console.error("Search input element not found!");
        }
        
        // Handle clear button click
        if (clearSearchBtn) {
            clearSearchBtn.addEventListener('click', function() {
                if (searchInput) {
                    searchInput.value = '';
                    performSearch(''); // Search with empty string to show all rows
                    searchInput.focus();
                }
            });
        } else {
            console.error("Clear button element not found!");
        }
        
        // Set initial count
        const initialRows = document.querySelectorAll('tbody tr:not(.no-results-row)');
        if (userCountElement && initialRows.length > 0) {
            userCountElement.textContent = initialRows.length;
        }
        
        console.log("Search functionality initialized");
    });

    // Toast notification function
    function showToast(message, type = 'success') {
        // Toast container
        const toastContainer = document.getElementById('toast-container');
        
        // Create toast
        const toast = document.createElement('div');
        toast.className = `toast ${type}`;
        
        let icon = 'fa-check-circle';
        let title = 'Success';
        
        if (type === 'error') {
            icon = 'fa-exclamation-circle';
            title = 'Error';
        } else if (type === 'info') {
            icon = 'fa-info-circle';
            title = 'Information';
        }
        
        toast.innerHTML = `
            <div class="toast-icon">
                <i class="fa-solid ${icon}"></i>
            </div>
            <div class="toast-content">
                <div class="toast-title">${title}</div>
                <div class="toast-message">${message}</div>
            </div>
        `;
        
        // Add to container
        toastContainer.appendChild(toast);
        
        // Remove after animation completes
        setTimeout(() => {
            toast.remove();
        }, 3000);
    }

    // No modal functions needed as user management is removed
    
    // Refresh User Table
    function refreshUserTable() {
        // Show refresh animation
        const refreshIcon = document.getElementById('refreshIcon');
        refreshIcon.classList.add('refresh-pulse');
        
        // Reload the page data
        fetch(window.location.pathname + '?refresh=1')
            .then(response => response.text())
            .then(html => {
                // Create a temporary DOM element to parse the HTML
                const tempDiv = document.createElement('div');
                tempDiv.innerHTML = html;
                
                // Extract the table body content
                const newTableBody = tempDiv.querySelector('#userTableBody');
                if (newTableBody) {
                    // Replace the existing table body with the new one
                    const currentTableBody = document.getElementById('userTableBody');
                    currentTableBody.innerHTML = newTableBody.innerHTML;
                    
                    // Update the user count
                    const userCount = tempDiv.querySelector('#userCount');
                    if (userCount) {
                        document.getElementById('userCount').textContent = userCount.textContent;
                    }
                    
                    // Show success toast
                    showToast('User list refreshed successfully');
                }
                
                // Remove refresh animation
                refreshIcon.classList.remove('refresh-pulse');
            })
            .catch(error => {
                console.error('Error refreshing user table:', error);
                showToast('Failed to refresh user list', 'error');
                
                // Remove refresh animation
                refreshIcon.classList.remove('refresh-pulse');
            });
    }
    
    // No form submission handlers needed as user management is removed
    
    // Auto-refresh on load
    window.addEventListener('load', function() {
        // Set up auto-refresh every 2 minutes (120000 ms)
        setInterval(function() {
            refreshUserTable();
        }, 120000);
    });
    </script>
</body>
</html>
<?php
// header.php - Start session and include database connection

// Database connection
$host = 'localhost';
$username = 'root';
$password = '';
$database = 'theracare';

// Create connection
$conn = new mysqli($host, $username, $password, $database);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

/**
 * Get count of unread notifications for current user
 * @return int Number of notifications
 */
function getNotificationCount() {
    global $conn;
    
    // Check if user is logged in
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
        return 0;
    }
    
    $userId = $_SESSION['user_id'];
    $userRole = $_SESSION['role'];
    
    if ($userRole === 'admin') {
        // Admins see all new appointments and status changes
        $sql = "SELECT COUNT(*) as count FROM appointments 
                WHERE (status = 'Pending' OR status = 'Cancelled' OR status = 'Rescheduled')
                AND DATE(created_at) >= DATE_SUB(CURRENT_DATE, INTERVAL 7 DAY)";
        $result = $conn->query($sql);
        $row = $result->fetch_assoc();
        return $row['count'];
    } 
    elseif ($userRole === 'therapist') {
        // Get therapist ID from email
        $email = $_SESSION['email'] ?? '';
        $sql = "SELECT id FROM therapists WHERE email = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($row = $result->fetch_assoc()) {
            $therapistId = $row['id'];
            
            // Get upcoming appointments for this therapist
            $sql = "SELECT COUNT(*) as count FROM appointments 
                    WHERE therapist_id = ? 
                    AND (status = 'Pending' OR status = 'Scheduled')
                    AND (DATE(date) = CURRENT_DATE OR DATE(date) = DATE_ADD(CURRENT_DATE, INTERVAL 1 DAY))";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param('i', $therapistId);
            $stmt->execute();
            $result = $stmt->get_result();
            $row = $result->fetch_assoc();
            return $row['count'];
        }
    } 
    elseif ($userRole === 'patient') {
        // Get patient ID from email
        $email = $_SESSION['email'] ?? '';
        $sql = "SELECT id FROM patients WHERE email = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($row = $result->fetch_assoc()) {
            $patientId = $row['id'];
            
            // Get upcoming appointments for this patient
            $sql = "SELECT COUNT(*) as count FROM appointments 
                    WHERE patient_id = ? 
                    AND (status = 'Scheduled' OR status = 'Rescheduled')
                    AND date >= CURRENT_DATE";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param('i', $patientId);
            $stmt->execute();
            $result = $stmt->get_result();
            $row = $result->fetch_assoc();
            return $row['count'];
        }
    }
    
    return 0;
}

/**
 * Get notifications for current user
 * @return array Notification data
 */
function getNotifications() {
    global $conn;
    $notifications = [];
    
    // Check if user is logged in
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
        return $notifications;
    }
    
    $userId = $_SESSION['user_id'];
    $userRole = $_SESSION['role'];
    $limit = 5; // Maximum notifications to show
    
    if ($userRole === 'admin') {
        // Admins see all new appointments, cancellations, etc.
        $sql = "SELECT a.id, a.date, a.time, a.status, a.visit_type, 
                p.first_name as patient_first_name, p.last_name as patient_last_name,
                t.first_name as therapist_first_name, t.last_name as therapist_last_name
                FROM appointments a
                JOIN patients p ON a.patient_id = p.id
                JOIN therapists t ON a.therapist_id = t.id
                WHERE (a.status = 'Pending' OR a.status = 'Cancelled' OR a.status = 'Rescheduled')
                AND DATE(a.created_at) >= DATE_SUB(CURRENT_DATE, INTERVAL 7 DAY)
                ORDER BY a.created_at DESC
                LIMIT ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('i', $limit);
        $stmt->execute();
        $result = $stmt->get_result();
        
        while ($row = $result->fetch_assoc()) {
            $text = "";
            if ($row['status'] === 'Pending') {
                $text = "New appointment: {$row['patient_first_name']} {$row['patient_last_name']} with {$row['therapist_first_name']} {$row['therapist_last_name']}";
            } elseif ($row['status'] === 'Cancelled') {
                $text = "Cancelled: {$row['patient_first_name']} {$row['patient_last_name']} with {$row['therapist_first_name']} {$row['therapist_last_name']}";
            } else {
                $text = "Rescheduled: {$row['patient_first_name']} {$row['patient_last_name']} with {$row['therapist_first_name']} {$row['therapist_last_name']}";
            }
            
            $notifications[] = [
                'id' => $row['id'],
                'text' => $text,
                'date' => $row['date'],
                'time' => $row['time']
            ];
        }
    } 
    elseif ($userRole === 'therapist') {
        // Get therapist ID from email
        $email = $_SESSION['email'] ?? '';
        $sql = "SELECT id FROM therapists WHERE email = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($row = $result->fetch_assoc()) {
            $therapistId = $row['id'];
            
            $sql = "SELECT a.id, a.date, a.time, a.status, a.visit_type,
                    p.first_name as patient_first_name, p.last_name as patient_last_name
                    FROM appointments a
                    JOIN patients p ON a.patient_id = p.id
                    WHERE a.therapist_id = ?
                    AND (a.status = 'Pending' OR a.status = 'Scheduled')
                    AND (DATE(a.date) = CURRENT_DATE OR DATE(a.date) = DATE_ADD(CURRENT_DATE, INTERVAL 1 DAY))
                    ORDER BY a.date, a.time
                    LIMIT ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param('ii', $therapistId, $limit);
            $stmt->execute();
            $result = $stmt->get_result();
            
            while ($row = $result->fetch_assoc()) {
                $text = "";
                if ($row['status'] === 'Pending') {
                    $text = "New request: {$row['patient_first_name']} {$row['patient_last_name']}";
                } else {
                    $text = "Upcoming: {$row['patient_first_name']} {$row['patient_last_name']} on " . date('M d', strtotime($row['date']));
                }
                
                $notifications[] = [
                    'id' => $row['id'],
                    'text' => $text,
                    'date' => $row['date'],
                    'time' => $row['time']
                ];
            }
        }
    } 
    elseif ($userRole === 'patient') {
        // Get patient ID from email
        $email = $_SESSION['email'] ?? '';
        $sql = "SELECT id FROM patients WHERE email = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($row = $result->fetch_assoc()) {
            $patientId = $row['id'];
            
            $sql = "SELECT a.id, a.date, a.time, a.status, a.visit_type,
                    t.first_name as therapist_first_name, t.last_name as therapist_last_name
                    FROM appointments a
                    JOIN therapists t ON a.therapist_id = t.id
                    WHERE a.patient_id = ?
                    AND (a.status = 'Scheduled' OR a.status = 'Rescheduled')
                    AND a.date >= CURRENT_DATE
                    ORDER BY a.date, a.time
                    LIMIT ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param('ii', $patientId, $limit);
            $stmt->execute();
            $result = $stmt->get_result();
            
            while ($row = $result->fetch_assoc()) {
                $text = "";
                if ($row['status'] === 'Scheduled') {
                    $text = "Confirmed: {$row['therapist_first_name']} {$row['therapist_last_name']} on " . date('M d', strtotime($row['date']));
                } else {
                    $text = "Rescheduled: {$row['therapist_first_name']} {$row['therapist_last_name']} to " . date('M d', strtotime($row['date']));
                }
                
                $notifications[] = [
                    'id' => $row['id'],
                    'text' => $text,
                    'date' => $row['date'],
                    'time' => $row['time']
                ];
            }
        }
    }
    
    return $notifications;
}

// Get notification count
$notificationCount = getNotificationCount();

// Handle marking notifications as read via AJAX
if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['mark_read']) && $_POST['mark_read'] === 'true') {
        // In a real implementation, you would update a database table
        // For now, we'll just use a session variable
        $_SESSION['notifications_read_time'] = time();
        
        // Return JSON response
        header('Content-Type: application/json');
        echo json_encode(['success' => true]);
        exit;
    }
}
?>
<header class="sticky top-0 inset-x-0 z-50 w-full bg-white/95 backdrop-blur-sm border-b border-gray-200 shadow-sm transition-all duration-300 lg:ps-64">
  <nav class="mx-auto w-full px-4 sm:px-6 md:px-8 py-3">
    <div class="flex items-center justify-between">
      <!-- Page Title and Description -->
      <div class="flex-1 min-w-0">
        <h1 id="page-title" class="text-xl font-semibold text-slate-800 truncate">
          Dashboard
        </h1>
        <p id="page-description" class="text-sm text-slate-500 mt-1 hidden sm:block">
          Overview of system statistics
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
          <button id="notification-button" type="button" class="p-2 text-slate-500 hover:bg-slate-100 rounded-full transition-colors relative">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
            </svg>
            
            <!-- Notification Indicator -->
            <?php if ($notificationCount > 0): ?>
            <span class="absolute top-1.5 right-1.5 flex items-center justify-center h-5 w-5 rounded-full bg-red-500 text-white text-xs"><?php echo $notificationCount; ?></span>
            <?php else: ?>
            <span class="absolute top-1.5 right-1.5 hidden h-2 w-2 rounded-full bg-red-500 ring-2 ring-white"></span>
            <?php endif; ?>
            
            <span class="sr-only">Notifications</span>
          </button>
          
          <!-- Notification Dropdown -->
          <div id="notification-dropdown" class="absolute right-0 mt-2 w-80 bg-white rounded-md shadow-lg py-1 ring-1 ring-black ring-opacity-5 hidden z-50">
            <div class="px-4 py-2 border-b border-gray-100">
              <h3 class="text-sm font-semibold text-gray-900">Notifications</h3>
            </div>
            <div class="max-h-60 overflow-y-auto">
              <?php $notifications = getNotifications(); ?>
              <?php if (count($notifications) > 0): ?>
                <?php foreach ($notifications as $notification): ?>
                  <a href="appointment-details.php?id=<?php echo $notification['id']; ?>" class="block px-4 py-3 hover:bg-gray-50 transition-colors border-b border-gray-100">
                    <p class="text-sm text-gray-700"><?php echo htmlspecialchars($notification['text']); ?></p>
                    <p class="text-xs text-gray-500 mt-1">
                      <?php echo date('M d, Y', strtotime($notification['date'])); ?> at 
                      <?php echo date('h:i A', strtotime($notification['time'])); ?>
                    </p>
                  </a>
                <?php endforeach; ?>
              <?php else: ?>
                <div class="px-4 py-3 text-sm text-gray-500">
                  No new notifications
                </div>
              <?php endif; ?>
            </div>
            <?php if (count($notifications) > 0): ?>
            <div class="px-4 py-2 border-t border-gray-100">
              <a href="all-notifications.php" class="text-xs text-blue-500 hover:text-blue-700">View all notifications</a>
            </div>
            <?php endif; ?>
          </div>
        </div>

        <!-- User Dropdown -->
        <div class="relative inline-flex">
          <button id="user-dropdown" type="button" class="flex items-center gap-x-2 rounded-full border-2 border-gray-200 p-1 text-slate-700 hover:border-gray-300 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 transition">
            <img class="size-8 rounded-full object-cover" src="https://images.unsplash.com/photo-1568602471122-7832951cc4c5?ixlib=rb-4.0.3&ixid=MnwxMjA3fDB8MHxwaG90by1wYWdlfHx8fGVufDB8fHx8&auto=format&fit=facearea&facepad=2&w=320&h=320&q=80" alt="User avatar">
            <span class="hidden md:inline-flex font-medium text-sm">
              <?php echo isset($_SESSION['first_name']) ? htmlspecialchars($_SESSION['first_name']) : (isset($_SESSION['role']) ? htmlspecialchars($_SESSION['role']) : 'User'); ?>
            </span>
          </button>
        </div>
      </div>
    </div>
  </nav>
</header>

<script>
  document.addEventListener("DOMContentLoaded", function () {
    // Existing section handling
    const sections = {
      "dashboard": { title: "Dashboard", description: "Overview of system statistics" },
      "appointments": { title: "Appointments", description: "Manage appointment schedules" },
      "therapists": { title: "Therapists", description: "View and manage therapists" },
      "patients": { title: "Patients", description: "Manage patient records" },
      "reports": { title: "Reports", description: "View system reports" },
      "settings": { title: "Settings", description: "Manage system settings" },
    };

    function updateHeader(section) {
      const pageTitle = document.getElementById("page-title");
      const pageDescription = document.getElementById("page-description");
      if (sections[section]) {
        pageTitle.textContent = sections[section].title;
        pageDescription.textContent = sections[section].description;
      }
    }

    document.querySelectorAll("[data-section]").forEach(link => {
      link.addEventListener("click", function () {
        const section = this.getAttribute("data-section");
        updateHeader(section);
      });
    });

    // Set initial section based on active link
    const activeLink = document.querySelector("[data-section].active");
    if (activeLink) {
      updateHeader(activeLink.getAttribute("data-section"));
    }
    
    // Notification dropdown functionality
    const notificationButton = document.getElementById("notification-button");
    const notificationDropdown = document.getElementById("notification-dropdown");
    
    if (notificationButton && notificationDropdown) {
      // Toggle dropdown when notification button is clicked
      notificationButton.addEventListener("click", function(e) {
        e.stopPropagation();
        notificationDropdown.classList.toggle("hidden");
        
        // If dropdown is visible, mark notifications as read
        if (!notificationDropdown.classList.contains("hidden")) {
          // Create form data
          const formData = new FormData();
          formData.append('mark_read', 'true');
          
          // Send AJAX request
          fetch(window.location.href, {
            method: "POST",
            body: formData
          })
          .then(response => response.json())
          .then(data => {
            if (data.success) {
              // Hide notification indicator
              const notificationIndicator = notificationButton.querySelector("span.bg-red-500");
              if (notificationIndicator) {
                notificationIndicator.classList.add("hidden");
              }
            }
          })
          .catch(error => console.error("Error marking notifications as read:", error));
        }
      });
      
      // Close dropdown when clicking elsewhere
      document.addEventListener("click", function(e) {
        if (!notificationButton.contains(e.target) && !notificationDropdown.contains(e.target)) {
          notificationDropdown.classList.add("hidden");
        }
      });
    }
  });
</script>
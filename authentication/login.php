<?php
// Import required files
include_once "config.php";

// Prevent browser from caching this page
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: Sat, 01 Jan 2000 00:00:00 GMT");

// Generate CSRF token if not exists
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Clear old error/success messages after 5 minutes
if (isset($_SESSION['message_time']) && (time() - $_SESSION['message_time'] > 300)) {
    unset($_SESSION['error']);
    unset($_SESSION['success']);
    unset($_SESSION['message_time']);
}

// ==========================================
// Database Integrity Check
// ==========================================

/**
 * Ensures required tables exist in the database
 */
function ensureDatabaseTables($conn) {
    try {
        // Check if auth_tokens table exists
        $result = $conn->query("SHOW TABLES LIKE 'auth_tokens'");
        if ($result->num_rows == 0) {
            // Table doesn't exist, create it
            $conn->query("CREATE TABLE `auth_tokens` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `user_id` int(11) NOT NULL,
                `token` varchar(255) NOT NULL,
                `expires_at` datetime NOT NULL,
                `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
                PRIMARY KEY (`id`),
                KEY `user_id` (`user_id`),
                CONSTRAINT `auth_tokens_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
            
            error_log("Created auth_tokens table");
        }
        
        return true;
    } catch (Exception $e) {
        error_log("Database integrity check failed: " . $e->getMessage());
        return false;
    }
}

// Run the database check
$dbIntegrityStatus = ensureDatabaseTables($conn);

// Ensure login_attempts table exists for brute-force protection
$_loginAttemptsTableOk = $conn->query("CREATE TABLE IF NOT EXISTS login_attempts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(255) NOT NULL,
    attempted_at DATETIME DEFAULT CURRENT_TIMESTAMP
)");
if (!$_loginAttemptsTableOk) {
    error_log("THERACARE DEBUG: Failed to create login_attempts table: " . $conn->error);
} else {
    // Confirm the table exists and log row count for visibility
    $_checkTable = $conn->query("SELECT COUNT(*) AS total FROM login_attempts");
    if ($_checkTable) {
        $_tableRow = $_checkTable->fetch_assoc();
        error_log("THERACARE DEBUG: login_attempts table OK — total rows: " . $_tableRow['total']);
    }
}

// ==========================================
// Authentication Functions
// ==========================================
$forceLogin = isset($_GET['force_login']) && $_GET['force_login'] === '1';

/**
 * Check if a user is already authenticated through remember token
 */
function checkRememberToken($conn) {
    if (!isset($_COOKIE['remember_token'])) {
        return ['success' => false];
    }

    $token = $_COOKIE['remember_token'];

    try {
        // Scan all non-expired tokens and find a matching hash
        $sql = "SELECT * FROM auth_tokens WHERE expires_at > NOW()";
        $result = $conn->query($sql);

        if ($result) {
            while ($row = $result->fetch_assoc()) {
                if (password_verify($token, $row['token'])) {
                    $userId = (int)$row['user_id'];

                    // Get user data
                    $userSql = "SELECT * FROM users WHERE id = ?";
                    $userStmt = $conn->prepare($userSql);
                    $userStmt->bind_param("i", $userId);
                    $userStmt->execute();
                    $userResult = $userStmt->get_result();
                    
                    if ($userData = $userResult->fetch_assoc()) {
                        // Set session variables - using first_name and last_name from database
                        $_SESSION['user_id'] = $userData['id'];
                        
                        // Handle either full_name field or first_name/last_name fields
                        if (isset($userData['full_name'])) {
                            $_SESSION['user_name'] = $userData['full_name'];
                        } else {
                            $_SESSION['user_name'] = $userData['first_name'] . ' ' . $userData['last_name'];
                        }
                        
                        $_SESSION['role'] = $userData['role'];
                        
                        // Refresh the token
                        $newToken = bin2hex(random_bytes(32));
                        $hashedNewToken = password_hash($newToken, PASSWORD_DEFAULT);
                        $tokenExpiry = date('Y-m-d H:i:s', time() + (30 * 24 * 60 * 60));
                        
                        // Update token in database
                        $updateSql = "UPDATE auth_tokens SET token = ?, expires_at = ? WHERE id = ?";
                        $updateStmt = $conn->prepare($updateSql);
                        $updateStmt->bind_param("ssi", $hashedNewToken, $tokenExpiry, $row['id']);
                        $updateStmt->execute();
                        
                        // Update cookie
                        setcookie('remember_token', $newToken, time() + (30 * 24 * 60 * 60), '/', '', true, true);
                        
                        return [
                            'success' => true,
                            'role' => $userData['role'],
                            'user_id' => $userData['id']
                        ];
                    }
                }
            }
        }
        
        // If we got here, token is invalid - clear cookies
        setcookie('remember_token', '', time() - 3600, '/', '', true, true);
        
        return ['success' => false];
    } catch (Exception $e) {
        error_log("Remember token check failed: " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Brute-force protection helpers
 */
function isAccountLocked($conn, $email) {
    try {
        $sql = "SELECT COUNT(*) AS attempts FROM login_attempts 
                WHERE email = ? 
                  AND attempted_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            error_log("THERACARE DEBUG: isAccountLocked prepare failed: " . $conn->error);
            return false;
        }
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $attempts = (int)$row['attempts'];
        error_log("THERACARE DEBUG: isAccountLocked for [$email] — recent attempts: $attempts");

        return $attempts >= 5;
    } catch (Exception $e) {
        error_log("Failed to check account lock status: " . $e->getMessage());
        return false;
    }
}

function logFailedAttempt($conn, $email) {
    try {
        $sql = "INSERT INTO login_attempts (email) VALUES (?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $email);
        $stmt->execute();
    } catch (Exception $e) {
        error_log("Failed to log failed login attempt: " . $e->getMessage());
    }
}

function clearFailedAttempts($conn, $email) {
    try {
        $sql = "DELETE FROM login_attempts WHERE email = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $email);
        $stmt->execute();
    } catch (Exception $e) {
        error_log("Failed to clear login attempts: " . $e->getMessage());
    }
}

/**
 * Set a message in session
 */
function setMessage($type, $message) {
    $_SESSION[$type] = $message;
    $_SESSION['message_time'] = time();
}

/**
 * Validate actual user role by checking presence in role-specific tables
 * This ensures roles are consistent between users table and role tables
 */
function validateUserRole($userId, $role, $conn) {
    // If the role is already admin, no need to check further
    if ($role === 'admin') {
        return 'admin';
    }
    
    // Check if user exists in therapists table
    $stmt = $conn->prepare("SELECT id FROM therapists WHERE id = ?");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $isTherapist = $result->num_rows > 0;
    $stmt->close();
    
    // Check if user exists in patients table
    $stmt = $conn->prepare("SELECT id FROM patients WHERE id = ?");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $isPatient = $result->num_rows > 0;
    $stmt->close();
    
    // Prioritize therapist role if user exists in therapists table
    if ($isTherapist) {
        // If role doesn't match, update it in the database
        if ($role !== 'therapist') {
            $stmt = $conn->prepare("UPDATE users SET role = 'therapist' WHERE id = ?");
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $stmt->close();
            
            // Update session role
            $_SESSION['role'] = 'therapist';
        }
        return 'therapist';
    } 
    // If only in patients table or not in any role-specific table, return patient
    else if ($isPatient || $role === 'patient') {
        return 'patient';
    }
    
    // Default fallback
    return $role;
}

/**
 * Redirect user based on role
 */
function redirectByRole($role, $userId, $conn) {
    // Validate and potentially correct role based on presence in role-specific tables
    $validatedRole = validateUserRole($userId, $role, $conn);
    
    switch($validatedRole) {
        case 'admin':
            header("Location: ../admin/admin.php");
            break;
        case 'therapist':
            header("Location: ../therapist/dashboard.php");
            break;
        case 'patient':
            header("Location: ../patients/dashboard.php");
            break;
        default:
            // Log unexpected role for debugging
            error_log("Unexpected role encountered: " . $validatedRole);
            header("Location: login.php");
    }
    exit();
}

/**
 * Function to attempt login
 */
function attemptLogin($conn, $email, $password, $remember = false) {
    try {
        // Check if account is locked due to too many failed attempts
        if (isAccountLocked($conn, $email)) {
            return [
                'success' => false,
                'message' => 'Account locked. Try again in 15 minutes.'
            ];
        }
        
        $sql = "SELECT * FROM users WHERE email = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($row = $result->fetch_assoc()) {
            if (password_verify($password, $row['password'])) {
                // Clear failed attempts on successful login
                clearFailedAttempts($conn, $email);

                // Set session variables - using first_name and last_name from database
                $_SESSION['user_id'] = $row['id'];
                
                // Handle either full_name field or first_name/last_name fields
                if (isset($row['full_name'])) {
                    $_SESSION['user_name'] = $row['full_name'];
                } else {
                    $_SESSION['user_name'] = $row['first_name'] . ' ' . $row['last_name'];
                }
                
                $_SESSION['role'] = $row['role'];
                
                // Handle "Remember me" functionality
                if ($remember) {
                    // Generate a secure token
                    $token = bin2hex(random_bytes(32));
                    $hashedToken = password_hash($token, PASSWORD_DEFAULT);
                    
                    // Store token in database with user ID and expiration (30 days)
                    $tokenExpiry = date('Y-m-d H:i:s', time() + (30 * 24 * 60 * 60));
                    
                    $sql = "INSERT INTO auth_tokens (user_id, token, expires_at) VALUES (?, ?, ?)";
                    $stmt = $conn->prepare($sql);
                    $stmt->bind_param("iss", $row['id'], $hashedToken, $tokenExpiry);
                    $stmt->execute();
                    
                    // Set cookie with token (30 days)
                    setcookie('remember_token', $token, time() + (30 * 24 * 60 * 60), '/', '', true, true);
                }
                
                // Validate/correct role based on user tables
                $validatedRole = validateUserRole($row['id'], $row['role'], $conn);
                
                return [
                    'success' => true, 
                    'role' => $validatedRole, 
                    'user_id' => $row['id']
                ];
            } else {
                // Log failed login attempt
                logFailedAttempt($conn, $email);
                return ['success' => false, 'message' => 'Invalid email or password.'];
            }
        } else {
            // Log failed attempt even if email does not exist (to prevent enumeration)
            logFailedAttempt($conn, $email);
            return ['success' => false, 'message' => 'Invalid email or password.'];
        }
    } catch (Exception $e) {
        error_log("Login error: " . $e->getMessage());
        return ['success' => false, 'message' => 'An error occurred during login. Please try again later.', 'error' => $e->getMessage()];
    }
}

/**
 * Logout the current user
 */
function logoutUser($conn) {
    try {
        // Clear session
        $_SESSION = array();
        
        // Invalidate session cookie
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params["path"], $params["domain"],
                $params["secure"], $params["httponly"]
            );
        }
        
        // Destroy session
        session_destroy();
        
        // If remember token exists, delete the matching token from database
        if (isset($_COOKIE['remember_token'])) {
            $token = $_COOKIE['remember_token'];

            try {
                $sql = "SELECT * FROM auth_tokens WHERE expires_at > NOW()";
                $result = $conn->query($sql);

                if ($result) {
                    while ($row = $result->fetch_assoc()) {
                        if (password_verify($token, $row['token'])) {
                            $deleteSql = "DELETE FROM auth_tokens WHERE id = ?";
                            $stmt = $conn->prepare($deleteSql);
                            $stmt->bind_param("i", $row['id']);
                            $stmt->execute();
                            break;
                        }
                    }
                }
            } catch (Exception $e) {
                error_log("Error deleting remember token on logout: " . $e->getMessage());
            }

            // Clear cookie
            setcookie('remember_token', '', time() - 3600, '/', '', true, true);
        }
        
        return true;
    } catch (Exception $e) {
        error_log("Logout error: " . $e->getMessage());
        return false;
    }
}

/**
 * Sanitize user input
 */
function sanitizeInput($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data);
    return $data;
}

// ==========================================
// Main Logic - Form Processing
// ==========================================

// Handle database integrity errors
if (!$dbIntegrityStatus) {
    setMessage('error', 'There was a problem with the database setup. Please contact support.');
}

// Handle errors from database connection (from config.php)
if (isset($conn_error)) {
    setMessage('error', 'Database connection error. Please try again later or contact support.');
}

// Handle session timeout message
if (isset($_GET['reason']) && $_GET['reason'] === 'timeout'
    && !isset($_SESSION['error'])) {
    $_SESSION['error'] = 'Your session expired after 30 minutes.';
}

// Check if user has a valid remember token
if (!$forceLogin) {
    $tokenCheck = checkRememberToken($conn);
    if ($tokenCheck['success']) {
        // User is already authenticated, redirect based on role
        redirectByRole($tokenCheck['role'], $tokenCheck['user_id'], $conn);
        exit();
    }
}

// Handle form submission
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Verify CSRF token
    if (
        !isset($_POST['csrf_token']) ||
        !isset($_SESSION['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        setMessage('error', 'Security validation failed. Please try again.');
    } else {
        $email = sanitizeInput($_POST['email']);
        $password = trim($_POST['password']); // Don't sanitize password to preserve special chars
        $remember = isset($_POST['remember']) ? true : false;

        // Validate inputs
        if (empty($email) || empty($password)) {
            setMessage('error', 'Please enter both email and password.');
        } else if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            setMessage('error', 'Please enter a valid email address.');
        } else {
            // Attempt login
            $result = attemptLogin($conn, $email, $password, $remember);
            
            if ($result['success']) {
                // Redirect based on role
                redirectByRole($result['role'], $result['user_id'], $conn);
                exit();
            } else {
                setMessage('error', $result['message']);
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - TheraCare</title>
    <!-- Back-button bypass guard -->
    <script>
      window.addEventListener('pageshow', function(e) {
        if (e.persisted) { window.location.reload(); }
      });
    </script>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        'inter': ['Inter', 'sans-serif']
                    },
                    colors: {
                        primary: {
                            DEFAULT: '#0e4991',
                            light: '#1565c0',
                            dark: '#0d3c77',
                            50: '#e3f2fd',
                            100: '#bbdefb',
                            200: '#90caf9',
                            300: '#64b5f6',
                            400: '#42a5f5',
                            500: '#1565c0',
                            600: '#0d47a1',
                            700: '#0c3d88',
                            800: '#0a326e',
                            900: '#072654',
                        },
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
                    },
                    boxShadow: {
                        'inner-lg': 'inset 0 2px 4px 0 rgba(0, 0, 0, 0.06)',
                        'soft': '0 4px 20px rgba(0, 0, 0, 0.05)',
                        'glow': '0 0 15px rgba(66, 153, 225, 0.5)',
                    },
                    animation: {
                        'pulse-light': 'pulse 3s cubic-bezier(0.4, 0, 0.6, 1) infinite',
                    }
                }
            }
        }
    </script>
</head>
<body class="font-inter bg-gradient-to-b from-gray-100 to-gray-200 min-h-screen">
    <!-- Background design -->
    <div class="fixed inset-0 z-0 opacity-70">
        <div class="absolute inset-0 bg-gradient-to-br from-primary-700 via-primary-500 to-primary-900"></div>
        <div class="absolute inset-0 bg-[url('data:image/svg+xml,%3Csvg width=\"60\" height=\"60\" viewBox=\"0 0 60 60\" xmlns=\"http://www.w3.org/2000/svg\"%3E%3Cg fill=\"none\" fill-rule=\"evenodd\"%3E%3Cg fill=\"%23ffffff\" fill-opacity=\"0.05\"%3E%3Cpath d=\"M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z\"/%3E%3C/g%3E%3C/g%3E%3C/svg%3E')] opacity-10"></div>
    </div>

    <div class="relative z-10 min-h-screen flex items-center justify-center p-4 sm:p-6 lg:p-8">
        <div class="w-full max-w-md">
            <!-- Healthcare branding element -->
            <div class="mb-8 text-center">
                <div class="inline-flex items-center justify-center w-16 h-16 rounded-full bg-white shadow-soft mb-4">
                    <i class="fas fa-heartbeat text-3xl text-primary-500"></i>
                </div>
                <h1 class="text-white text-3xl font-bold tracking-tight">TheraCare</h1>
                <p class="text-primary-100 text-sm mt-1">Healthcare at your fingertips</p>
            </div>
            
            <div class="bg-white rounded-2xl shadow-xl overflow-hidden transform transition-all hover:shadow-glow">
                <!-- Blue accent line at top -->
                <div class="h-1.5 bg-gradient-to-r from-primary-400 to-primary-600"></div>
                
                <div class="px-6 sm:px-8 pt-8 pb-8">
                    <h2 class="text-center text-2xl font-semibold text-gray-800 mb-8">Welcome Back</h2>
                    
                    <!-- Error message placeholder -->
                    <?php if (isset($_SESSION['error'])): ?>
                        <div class="bg-red-50 text-red-600 p-4 rounded-lg text-sm mb-6 flex items-center border-l-4 border-red-500 animate-pulse-light">
                            <i class="fas fa-exclamation-circle text-lg mr-3"></i>
                            <span>
                                <?php 
                                    echo htmlspecialchars($_SESSION['error']);
                                    unset($_SESSION['error']);
                                ?>
                            </span>
                        </div>
                    <?php endif; ?>

                    <!-- Success message placeholder -->
                    <?php if (isset($_SESSION['success'])): ?>
                        <div class="bg-green-50 text-green-600 p-4 rounded-lg text-sm mb-6 flex items-center border-l-4 border-green-500">
                            <i class="fas fa-check-circle text-lg mr-3"></i>
                            <span>
                                <?php 
                                    echo htmlspecialchars($_SESSION['success']);
                                    unset($_SESSION['success']);
                                ?>
                            </span>
                        </div>
                    <?php endif; ?>

                    <!-- Form -->
                    <form method="POST" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" id="login-form" novalidate class="space-y-6">
                        <!-- CSRF token -->
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                        
                        <!-- Email -->
                        <div>
                            <label for="email" class="block text-sm font-medium text-gray-700 mb-1">Email Address</label>
                            <div class="relative group">
                                <span class="absolute inset-y-0 left-0 flex items-center pl-3 text-gray-400 group-focus-within:text-primary-500 transition-colors duration-200">
                                    <i class="fas fa-envelope"></i>
                                </span>
                                <input type="email" id="email" name="email" required
                                       class="pl-10 w-full py-3 px-4 border border-gray-300 rounded-lg focus:ring-primary-500 focus:border-primary-500 text-gray-700 text-base transition-all duration-200 bg-gray-50 focus:bg-white shadow-inner-lg"
                                       placeholder="Enter your email">
                            </div>
                            <div id="email-error" class="mt-1.5 text-sm text-red-500 hidden">
                                <i class="fas fa-info-circle mr-1"></i>
                                Please enter a valid email address
                            </div>
                        </div>

                        <!-- Password -->
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <label for="password" class="block text-sm font-medium text-gray-700">Password</label>
                                <a href="forgot_password.php" class="text-xs text-primary-500 hover:text-primary-700 hover:underline transition-colors duration-200">
                                    Forgot Password?
                                </a>
                            </div>
                            <div class="relative group">
                                <span class="absolute inset-y-0 left-0 flex items-center pl-3 text-gray-400 group-focus-within:text-primary-500 transition-colors duration-200">
                                    <i class="fas fa-lock"></i>
                                </span>
                                <input type="password" id="password" name="password" required
                                       class="pl-10 w-full py-3 px-4 border border-gray-300 rounded-lg focus:ring-primary-500 focus:border-primary-500 text-gray-700 text-base transition-all duration-200 bg-gray-50 focus:bg-white shadow-inner-lg"
                                       placeholder="Enter your password">
                                <button type="button" id="toggle-password" class="absolute inset-y-0 right-0 flex items-center pr-3 text-gray-400 hover:text-gray-600 transition-colors duration-200">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                            <div id="password-error" class="mt-1.5 text-sm text-red-500 hidden">
                                <i class="fas fa-info-circle mr-1"></i>
                                Please enter your password
                            </div>
                        </div>

                        <!-- Remember me checkbox -->
                        <div class="flex items-center">
                            <div class="relative flex items-start">
                                <div class="flex items-center h-5">
                                    <input type="checkbox" id="remember" name="remember"
                                           class="h-4 w-4 text-primary-600 border-gray-300 rounded focus:ring-primary-500 transition-colors duration-200">
                                </div>
                                <div class="ml-2 text-sm">
                                    <label for="remember" class="font-medium text-gray-700">
                                        Remember me
                                    </label>
                                    <p class="text-gray-400 text-xs">Keep me signed in for 30 days</p>
                                </div>
                            </div>
                        </div>

                        <!-- Submit button -->
                        <button type="submit" id="login-btn" 
                                class="w-full flex justify-center items-center py-3 px-4 border border-transparent rounded-lg shadow-sm text-base font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-all duration-200 transform hover:-translate-y-0.5">
                            <i class="fas fa-sign-in-alt mr-2"></i> 
                            Sign In
                        </button>

                        <!-- Sign up link -->
                        <div class="text-center mt-6">
                            <p class="text-sm text-gray-600">
                                Don't have an account? 
                                <a href="signup.php" class="text-primary-600 font-medium hover:text-primary-800 hover:underline transition-colors duration-200">
                                    Create Account
                                </a>
                            </p>
                        </div>
                    </form>
                </div>
            </div>
            
            <!-- Footer links -->
            <div class="text-center mt-8">
                <p class="text-sm text-white flex items-center justify-center space-x-4">
                    <a href="help.php" class="hover:underline flex items-center">
                        <i class="fas fa-question-circle mr-1 opacity-70"></i>
                        <span>Help Center</span>
                    </a>
                    <span class="text-primary-200">•</span>
                    <a href="contact.php" class="hover:underline flex items-center">
                        <i class="fas fa-headset mr-1 opacity-70"></i>
                        <span>Support</span>
                    </a>
                    <span class="text-primary-200">•</span>
                    <a href="terms.php" class="hover:underline flex items-center">
                        <i class="fas fa-shield-alt mr-1 opacity-70"></i>
                        <span>Privacy</span>
                    </a>
                </p>
                <p class="text-xs text-primary-100 mt-4 opacity-70">
                    © <?php echo date('Y'); ?> TheraCare. All rights reserved.
                </p>
            </div>
        </div>
    </div>

    <script>
        // Toggle password visibility
        document.getElementById('toggle-password').addEventListener('click', function() {
            const passwordInput = document.getElementById('password');
            const icon = this.querySelector('i');
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                passwordInput.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        });
        
        // Form validation and submission
        document.getElementById('login-form').addEventListener('submit', function(e) {
            let isValid = true;
            const email = document.getElementById('email');
            const password = document.getElementById('password');
            const emailError = document.getElementById('email-error');
            const passwordError = document.getElementById('password-error');
            
            // Validate email
            if (!email.value.trim() || !email.value.includes('@')) {
                emailError.classList.remove('hidden');
                email.classList.add('border-red-500');
                email.classList.add('bg-red-50');
                isValid = false;
            } else {
                emailError.classList.add('hidden');
                email.classList.remove('border-red-500');
                email.classList.remove('bg-red-50');
            }
            
            // Validate password
            if (!password.value.trim()) {
                passwordError.classList.remove('hidden');
                password.classList.add('border-red-500');
                password.classList.add('bg-red-50');
                isValid = false;
            } else {
                passwordError.classList.add('hidden');
                password.classList.remove('border-red-500');
                password.classList.remove('bg-red-50');
            }
            
            if (!isValid) {
                e.preventDefault();
                return;
            }
            
            // Show loading indicator
            const submitBtn = document.getElementById('login-btn');
            submitBtn.innerHTML = `
                <svg class="animate-spin -ml-1 mr-3 h-5 w-5 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg>
                Signing in...
            `;
            submitBtn.disabled = true;
            submitBtn.classList.add('bg-primary-400');
            submitBtn.classList.remove('hover:bg-primary-700');
            submitBtn.classList.remove('hover:-translate-y-0.5');
        });
        
        // Auto-fill remembered user if cookie exists
        document.addEventListener('DOMContentLoaded', function() {
            function getCookie(name) {
                const value = `; ${document.cookie}`;
                const parts = value.split(`; ${name}=`);
                if (parts.length === 2) return parts.pop().split(';').shift();
            }
            
            const rememberToken = getCookie('remember_token');
            if (rememberToken) {
                document.getElementById('remember').checked = true;
            }
            
            // Focus on email field by default
            document.getElementById('email').focus();
        });
    </script>
</body>
</html>
<?php
include_once "config.php"; // Make sure the path is correct
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Prevent browser from caching this page
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: Sat, 01 Jan 2000 00:00:00 GMT");

// Generate CSRF token if not exists
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Verify CSRF token
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['error'] = "Security validation failed. Please try again.";
    } else {
        $first_name = trim($_POST['first_name']);
        $last_name = trim($_POST['last_name']);
        $email = trim($_POST['email']);
        $password = trim($_POST['password']);
        $confirm_password = trim($_POST['confirm_password']);

        // Validate inputs
        if (empty($first_name) || empty($last_name) || empty($email) || empty($password) || empty($confirm_password)) {
            $_SESSION['error'] = "All fields are required.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $_SESSION['error'] = "Please enter a valid email address.";
        } elseif (
            strlen($password) < 8 ||
            !preg_match("/[A-Z]/", $password) ||
            !preg_match("/[0-9]/", $password) ||
            !preg_match("/[!@#$%^&*]/", $password)
        ) {
            $_SESSION['error'] = "Password must be at least 8 characters and include an uppercase letter, a number, and a special character (!@#$%^&*).";
        } elseif ($password !== $confirm_password) {
            $_SESSION['error'] = "Passwords do not match.";
        } elseif (!isset($_POST['terms'])) {
            $_SESSION['error'] = "You must agree to the Terms and Conditions.";
        } else {
            // Proceed with registration
            
            // Hash password
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);

            try {
                // Check if email already exists
                $check_email = "SELECT id FROM users WHERE email = ?";
                $stmt = $conn->prepare($check_email);
                $stmt->bind_param("s", $email);
                $stmt->execute();
                $stmt->store_result();

                if ($stmt->num_rows > 0) {
                    $_SESSION['error'] = "Email already registered.";
                    $stmt->close();
                    // Don't continue with insertion, just redirect back
                } else {
                    $stmt->close();

                    // Default role is patient
                    $role = "patient";

                    // Begin transaction for related database operations
                    $conn->begin_transaction();

                    try {
                        // Insert user into database
                        $sql = "INSERT INTO users (first_name, last_name, email, password, role) VALUES (?, ?, ?, ?, ?)";
                        $stmt = $conn->prepare($sql);
                        $stmt->bind_param("sssss", $first_name, $last_name, $email, $hashed_password, $role);
                        $stmt->execute();
                        
                        // Get the user's ID to create a patient record
                        $user_id = $conn->insert_id;
                        
                        // FIXED: Changed 'specialization' to 'treatment_needed'
                        $patient_sql = "INSERT INTO patients (id, email, first_name, last_name, treatment_needed) VALUES (?, ?, ?, ?, ?)";
                        $patient_stmt = $conn->prepare($patient_sql);
                        
                        // Default treatment needed
                        $treatment_needed = "Orthopedic Physical Therapy"; 
                        
                        $patient_stmt->bind_param("issss", $user_id, $email, $first_name, $last_name, $treatment_needed);
                        $patient_stmt->execute();
                        $patient_stmt->close();
                        
                        // Commit the transaction
                        $conn->commit();
                        
                        $_SESSION['success'] = "Registration successful! Please login.";
                        header("Location: login.php");
                        exit();
                    } catch (mysqli_sql_exception $e) {
                        // Rollback the transaction if any query fails
                        $conn->rollback();
                        $_SESSION['error'] = "Registration failed: " . $e->getMessage();
                    }

                    if (isset($stmt) && $stmt) {
                        $stmt->close();
                    }
                }
            } catch (mysqli_sql_exception $e) {
                $_SESSION['error'] = "Database error: " . $e->getMessage();
            }
        }
    }
}
// The rest of your HTML code remains the same...
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <!-- Back-button bypass guard -->
    <script>
      window.addEventListener('pageshow', function(e) {
        if (e.persisted) { window.location.reload(); }
      });
    </script>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign Up - TheraCare</title>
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
                    <h2 class="text-center text-2xl font-semibold text-gray-800 mb-6">Create Your Account</h2>
                    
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
                    
                    <!-- Form -->
                    <form method="POST" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" id="signup-form" class="space-y-5" novalidate>
                        <!-- CSRF token -->
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                        
                        <!-- Name fields in two columns -->
                        <div class="grid grid-cols-2 gap-4">
                            <!-- First Name -->
                            <div>
                                <label for="first_name" class="block text-sm font-medium text-gray-700 mb-1">First Name</label>
                                <div class="relative group">
                                    <span class="absolute inset-y-0 left-0 flex items-center pl-3 text-gray-400 group-focus-within:text-primary-500 transition-colors duration-200">
                                        <i class="fas fa-user"></i>
                                    </span>
                                    <input type="text" id="first_name" name="first_name" required
                                           class="pl-10 w-full py-3 px-4 border border-gray-300 rounded-lg focus:ring-primary-500 focus:border-primary-500 text-gray-700 text-sm transition-all duration-200 bg-gray-50 focus:bg-white shadow-inner-lg"
                                           placeholder="Enter first name">
                                </div>
                            </div>

                            <!-- Last Name -->
                            <div>
                                <label for="last_name" class="block text-sm font-medium text-gray-700 mb-1">Last Name</label>
                                <div class="relative group">
                                    <span class="absolute inset-y-0 left-0 flex items-center pl-3 text-gray-400 group-focus-within:text-primary-500 transition-colors duration-200">
                                        <i class="fas fa-user"></i>
                                    </span>
                                    <input type="text" id="last_name" name="last_name" required
                                           class="pl-10 w-full py-3 px-4 border border-gray-300 rounded-lg focus:ring-primary-500 focus:border-primary-500 text-gray-700 text-sm transition-all duration-200 bg-gray-50 focus:bg-white shadow-inner-lg"
                                           placeholder="Enter last name">
                                </div>
                            </div>
                        </div>

                        <!-- Email -->
                        <div>
                            <label for="email" class="block text-sm font-medium text-gray-700 mb-1">Email Address</label>
                            <div class="relative group">
                                <span class="absolute inset-y-0 left-0 flex items-center pl-3 text-gray-400 group-focus-within:text-primary-500 transition-colors duration-200">
                                    <i class="fas fa-envelope"></i>
                                </span>
                                <input type="email" id="email" name="email" required
                                       class="pl-10 w-full py-3 px-4 border border-gray-300 rounded-lg focus:ring-primary-500 focus:border-primary-500 text-gray-700 text-sm transition-all duration-200 bg-gray-50 focus:bg-white shadow-inner-lg"
                                       placeholder="Enter your email">
                            </div>
                        </div>

                        <!-- Password -->
                        <div>
                            <label for="password" class="block text-sm font-medium text-gray-700 mb-1">Password</label>
                            <div class="relative group">
                                <span class="absolute inset-y-0 left-0 flex items-center pl-3 text-gray-400 group-focus-within:text-primary-500 transition-colors duration-200">
                                    <i class="fas fa-lock"></i>
                                </span>
                                <input type="password" id="password" name="password" required
                                       minlength="8" pattern="(?=.*\d)(?=.*[a-z])(?=.*[A-Z])(?=.*[!@#$%^&*]).{8,}"
                                       title="Must contain 8+ characters, an uppercase letter, a number, and a special character"
                                       class="pl-10 pr-10 w-full py-3 px-4 border border-gray-300 rounded-lg focus:ring-primary-500 focus:border-primary-500 text-gray-700 text-sm transition-all duration-200 bg-gray-50 focus:bg-white shadow-inner-lg"
                                       placeholder="Minimum 8 characters">
                                <button type="button" id="toggle-password" class="absolute inset-y-0 right-0 flex items-center pr-3 text-gray-400 hover:text-gray-600 transition-colors duration-200">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                            
                            <!-- Password strength meter -->
                            <div class="flex items-center space-x-2 mt-2">
                                <div class="h-1.5 flex-grow bg-gray-200 rounded-full overflow-hidden">
                                    <div id="password-meter" class="h-full w-0 bg-red-500 transition-all duration-300"></div>
                                </div>
                                <span id="password-strength-text" class="text-xs text-gray-500 whitespace-nowrap">Strength</span>
                            </div>
                        </div>

                        <!-- Confirm Password -->
                        <div>
                            <label for="confirm_password" class="block text-sm font-medium text-gray-700 mb-1">Confirm Password</label>
                            <div class="relative group">
                                <span class="absolute inset-y-0 left-0 flex items-center pl-3 text-gray-400 group-focus-within:text-primary-500 transition-colors duration-200">
                                    <i class="fas fa-lock"></i>
                                </span>
                                <input type="password" id="confirm_password" name="confirm_password" required
                                       class="pl-10 pr-10 w-full py-3 px-4 border border-gray-300 rounded-lg focus:ring-primary-500 focus:border-primary-500 text-gray-700 text-sm transition-all duration-200 bg-gray-50 focus:bg-white shadow-inner-lg"
                                       placeholder="Re-enter your password"
                                       pattern="(?=.*\d)(?=.*[a-z])(?=.*[A-Z])(?=.*[!@#$%^&*]).{8,}"
                                       title="Must contain 8+ characters, an uppercase letter, a number, and a special character">
                                <button type="button" id="toggle-confirm-password" class="absolute inset-y-0 right-0 flex items-center pr-3 text-gray-400 hover:text-gray-600 transition-colors duration-200">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                        </div>

                        <!-- Terms checkbox -->
                        <div class="flex items-start">
                            <div class="flex items-center h-5">
                                <input type="checkbox" id="terms" name="terms" required
                                       class="h-4 w-4 text-primary-600 border-gray-300 rounded focus:ring-primary-500 transition-colors duration-200">
                            </div>
                            <div class="ml-3 text-sm">
                                <label for="terms" class="font-medium text-gray-700">
                                    I agree to the <a href="#" id="terms-modal-trigger" class="text-primary-500 hover:text-primary-700 hover:underline transition-colors duration-200">Terms and Conditions</a>
                                </label>
                                <p class="text-gray-500 text-xs mt-1">By creating an account, you agree to our privacy policy</p>
                            </div>
                        </div>

                        <!-- Submit button -->
                        <button type="submit" id="signup-btn" 
                                class="w-full flex justify-center items-center py-3 px-4 border border-transparent rounded-lg shadow-sm text-sm font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-all duration-200 transform hover:-translate-y-0.5">
                            <i class="fas fa-user-plus mr-2"></i> 
                            Create Account
                        </button>

                        <!-- Login link -->
<!-- Login link with proper onclick behavior -->
<div class="text-center">
    <p class="text-sm text-gray-600">
        Already have an account? 
        <a href="login.php?force_login=1" class="text-primary-600 font-medium hover:text-primary-800 hover:underline transition-colors duration-200">
    Sign In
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

    <!-- Terms and Conditions Modal -->
    <div id="terms-modal" class="hidden fixed inset-0 z-50 overflow-y-auto" aria-labelledby="terms-modal-title" role="dialog" aria-modal="true">
        <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
            <!-- Background overlay -->
            <div id="terms-modal-backdrop" class="fixed inset-0 bg-gray-900 bg-opacity-75 transition-opacity" aria-hidden="true"></div>
            
            <!-- Modal positioning -->
            <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>
            
            <!-- Modal content -->
            <div class="inline-block align-bottom bg-white rounded-xl text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full">
                <!-- Blue accent line at top -->
                <div class="h-1.5 bg-gradient-to-r from-primary-400 to-primary-600"></div>
                
                <!-- Modal header -->
                <div class="bg-white px-4 pt-5 pb-4 sm:p-6 sm:pb-4">
                    <div class="sm:flex sm:items-start">
                        <div class="mx-auto flex-shrink-0 flex items-center justify-center h-12 w-12 rounded-full bg-primary-100 sm:mx-0 sm:h-10 sm:w-10">
                            <i class="fas fa-file-contract text-primary-600"></i>
                        </div>
                        <div class="mt-3 text-center sm:mt-0 sm:ml-4 sm:text-left">
                            <h3 class="text-lg leading-6 font-semibold text-gray-900" id="terms-modal-title">
                                Terms and Conditions
                            </h3>
                            <div class="mt-2">
                                <p class="text-sm text-gray-500">
                                    Please read these terms carefully before using our service.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Modal body -->
                <div class="bg-gray-50 px-4 py-5 sm:p-6 max-h-96 overflow-y-auto">
                    <div class="prose prose-sm max-w-none text-gray-700">
                        <h4 class="font-bold text-gray-900">1. Introduction</h4>
                        <p>Welcome to TheraCare. By using our service, you agree to these Terms and Conditions, which constitute a legally binding agreement.</p>
                        
                        <h4 class="font-bold text-gray-900 mt-4">2. Definitions</h4>
                        <p>"Service" refers to the TheraCare platform, accessible via our website.</p>
                        <p>"User" refers to individuals who create an account on our platform.</p>
                        
                        <h4 class="font-bold text-gray-900 mt-4">3. Account Registration</h4>
                        <p>To use our services, you must create an account with accurate information. You are responsible for maintaining the confidentiality of your account credentials.</p>
                        
                        <h4 class="font-bold text-gray-900 mt-4">4. Privacy Policy</h4>
                        <p>Your use of the Service is subject to our Privacy Policy, which describes how we collect, use, and protect your personal information.</p>
                        
                        <h4 class="font-bold text-gray-900 mt-4">5. User Content</h4>
                        <p>Any content you submit to the Service remains your intellectual property, but you grant us a license to use it for the purpose of providing our services.</p>
                        
                        <h4 class="font-bold text-gray-900 mt-4">6. Acceptable Use</h4>
                        <p>You agree not to use the Service for any illegal, harmful, or unauthorized purposes. We reserve the right to terminate accounts that violate these terms.</p>
                        
                        <h4 class="font-bold text-gray-900 mt-4">7. Healthcare Disclaimer</h4>
                        <p>The TheraCare platform is not a substitute for professional medical advice, diagnosis, or treatment. Always seek the advice of your physician with any questions regarding a medical condition.</p>
                        
                        <h4 class="font-bold text-gray-900 mt-4">8. Limitation of Liability</h4>
                        <p>To the maximum extent permitted by law, TheraCare shall not be liable for any indirect, incidental, special, consequential, or punitive damages resulting from your use of the Service.</p>
                        
                        <h4 class="font-bold text-gray-900 mt-4">9. Changes to Terms</h4>
                        <p>We may modify these Terms at any time. It's your responsibility to review the Terms periodically. Your continued use of the Service after any changes constitutes acceptance of those changes.</p>
                        
                        <h4 class="font-bold text-gray-900 mt-4">10. Governing Law</h4>
                        <p>These Terms shall be governed by and construed in accordance with the laws of the jurisdiction in which TheraCare operates, without regard to its conflict of law provisions.</p>
                    </div>
                </div>
                
                <!-- Modal footer -->
                <div class="bg-white px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse">
                    <button type="button" id="terms-modal-close" class="w-full inline-flex justify-center rounded-lg border border-transparent shadow-sm px-4 py-2 bg-primary-600 text-base font-medium text-white hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 sm:ml-3 sm:w-auto sm:text-sm transition-colors duration-200">
                        I Understand
                    </button>
                </div>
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
        
        document.getElementById('toggle-confirm-password').addEventListener('click', function() {
            const confirmPasswordInput = document.getElementById('confirm_password');
            const icon = this.querySelector('i');
            
            if (confirmPasswordInput.type === 'password') {
                confirmPasswordInput.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                confirmPasswordInput.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        });

        // Password validation and strength meter
        document.getElementById('password').addEventListener('input', function() {
            var password = this.value;
            var confirmPassword = document.getElementById('confirm_password');
            var meter = document.getElementById('password-meter');
            var strengthText = document.getElementById('password-strength-text');
            
            // Check password match
            if (confirmPassword.value && password !== confirmPassword.value) {
                confirmPassword.classList.add('border-red-500');
                confirmPassword.classList.add('bg-red-50');
            } else if (confirmPassword.value) {
                confirmPassword.classList.remove('border-red-500');
                confirmPassword.classList.remove('bg-red-50');
            }
            
            // Check password strength
            var strength = 0;
            if (password.match(/[a-z]+/)) {
                strength += 1;
            }
            if (password.match(/[A-Z]+/)) {
                strength += 1;
            }
            if (password.match(/[0-9]+/)) {
                strength += 1;
            }
            if (password.match(/[^a-zA-Z0-9]+/)) {
                strength += 1;
            }
            
            // Update strength meter
            meter.className = 'h-full transition-all duration-300';
            
            if (password.length === 0) {
                meter.classList.add('w-0');
                meter.classList.remove('w-1/4', 'w-1/2', 'w-3/4', 'w-full', 'bg-red-500', 'bg-yellow-500', 'bg-green-500');
                strengthText.textContent = 'Strength';
                strengthText.className = 'text-xs text-gray-500 whitespace-nowrap';
            } else if (password.length < 8) {
                meter.classList.add('w-1/4', 'bg-red-500');
                meter.classList.remove('w-0', 'w-1/2', 'w-3/4', 'w-full', 'bg-yellow-500', 'bg-green-500');
                strengthText.textContent = 'Weak';
                strengthText.className = 'text-xs text-red-500 whitespace-nowrap';
            } else if (strength < 3) {
                meter.classList.add('w-1/2', 'bg-yellow-500');
                meter.classList.remove('w-0', 'w-1/4', 'w-3/4', 'w-full', 'bg-red-500', 'bg-green-500');
                strengthText.textContent = 'Fair';
                strengthText.className = 'text-xs text-yellow-600 whitespace-nowrap';
            } else {
                meter.classList.add('w-full', 'bg-green-500');
                meter.classList.remove('w-0', 'w-1/4', 'w-1/2', 'w-3/4', 'bg-red-500', 'bg-yellow-500');
                strengthText.textContent = 'Strong';
                strengthText.className = 'text-xs text-green-600 whitespace-nowrap';
            }
        });

        document.getElementById('confirm_password').addEventListener('input', function() {
            var password = document.getElementById('password').value;
            if (this.value !== password) {
                this.classList.add('border-red-500');
                this.classList.add('bg-red-50');
            } else {
                this.classList.remove('border-red-500');
                this.classList.remove('bg-red-50');
            }
        });
        
        // Form validation and submission
        document.getElementById('signup-form').addEventListener('submit', function(e) {
            let isValid = true;
            const firstName = document.getElementById('first_name');
            const lastName = document.getElementById('last_name');
            const email = document.getElementById('email');
            const password = document.getElementById('password');
            const confirmPassword = document.getElementById('confirm_password');
            const terms = document.getElementById('terms');
            
            // Basic validation
            if (!firstName.value.trim() || !lastName.value.trim() || !email.value.trim() || 
                !password.value.trim() || !confirmPassword.value.trim() || !terms.checked) {
                isValid = false;
            }
            
            // Validate email format
            if (!email.value.includes('@')) {
                email.classList.add('border-red-500');
                email.classList.add('bg-red-50');
                isValid = false;
            } else {
                email.classList.remove('border-red-500');
                email.classList.remove('bg-red-50');
            }
            
            // Validate password
            if (password.value.length < 8 || !password.value.match(/[A-Z]/) || 
                !password.value.match(/[a-z]/) || !password.value.match(/[0-9]/)) {
                password.classList.add('border-red-500');
                password.classList.add('bg-red-50');
                isValid = false;
            } else {
                password.classList.remove('border-red-500');
                password.classList.remove('bg-red-50');
            }
            
            // Validate password match
            if (password.value !== confirmPassword.value) {
                confirmPassword.classList.add('border-red-500');
                confirmPassword.classList.add('bg-red-50');
                isValid = false;
            } else {
                confirmPassword.classList.remove('border-red-500');
                confirmPassword.classList.remove('bg-red-50');
            }
            
            if (!isValid) {
                e.preventDefault();
                return;
            }
            
            // Show loading indicator
            const submitBtn = document.getElementById('signup-btn');
            submitBtn.innerHTML = `
                <svg class="animate-spin -ml-1 mr-3 h-5 w-5 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg>
                Creating your account...
            `;
            submitBtn.disabled = true;
            submitBtn.classList.add('bg-primary-400');
            submitBtn.classList.remove('hover:bg-primary-700');
            submitBtn.classList.remove('hover:-translate-y-0.5');
        });
        
        // Terms and Conditions Modal functionality
        const modal = document.getElementById('terms-modal');
        const modalBackdrop = document.getElementById('terms-modal-backdrop');
        const modalTrigger = document.getElementById('terms-modal-trigger');
        const modalClose = document.getElementById('terms-modal-close');
        
        function openModal() {
            modal.classList.remove('hidden');
            document.body.classList.add('overflow-hidden');
            
            // Add animation classes
            setTimeout(() => {
                modalBackdrop.classList.add('opacity-100');
                modalBackdrop.classList.remove('opacity-0');
                modal.querySelector('div > div:nth-child(2)').classList.add('opacity-100', 'translate-y-0', 'sm:scale-100');
                modal.querySelector('div > div:nth-child(2)').classList.remove('opacity-0', 'translate-y-4', 'sm:translate-y-0', 'sm:scale-95');
            }, 10);
        }
        
        function closeModal() {
            // Add animation classes
            modalBackdrop.classList.add('opacity-0');
            modalBackdrop.classList.remove('opacity-100');
            modal.querySelector('div > div:nth-child(2)').classList.add('opacity-0', 'translate-y-4', 'sm:translate-y-0', 'sm:scale-95');
            modal.querySelector('div > div:nth-child(2)').classList.remove('opacity-100', 'translate-y-0', 'sm:scale-100');
            
            // Hide modal after animation
            setTimeout(() => {
                modal.classList.add('hidden');
                document.body.classList.remove('overflow-hidden');
            }, 300);
        }
        
        modalTrigger.addEventListener('click', function(e) {
            e.preventDefault();
            openModal();
        });
        
        modalClose.addEventListener('click', closeModal);
        modalBackdrop.addEventListener('click', closeModal);
        
        // Close modal with escape key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && !modal.classList.contains('hidden')) {
                closeModal();
            }
        });
        
        // Focus on first name field by default
        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('first_name').focus();
        });
    </script>
</body>
</html>
<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: /TheraCare/authentication/login.php");
    exit();
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $full_name = isset($_POST['full_name']) ? trim($_POST['full_name']) : '';
    $email    = isset($_POST['email'])     ? trim($_POST['email'])     : '';
    $password = isset($_POST['password'])  ? $_POST['password']        : '';

    // Password complexity policy
    if (
        strlen($password) < 8 ||
        !preg_match("/[A-Z]/", $password) ||
        !preg_match("/[0-9]/", $password) ||
        !preg_match("/[!@#$%^&*]/", $password)
    ) {
        echo "<script>alert('Password must be at least 8 characters and include an uppercase letter, a number, and a special character (!@#$%^&*).'); window.location.href='/TheraCare/admin/admin.php';</script>";
        exit();
    }

    // Automatically hash the password
    $hashed_password = password_hash($password, PASSWORD_DEFAULT);

    include_once '../authentication/config.php';

    $check_email = $conn->prepare("SELECT id FROM users WHERE email = ?");
    $check_email->bind_param("s", $email);
    $check_email->execute();
    $check_email->store_result();

    if ($check_email->num_rows > 0) {
        echo "<script>alert('Email already exists!'); window.location.href='/TheraCare/admin/admin.php';</script>";
        exit();
    }

    $check_email->close();

    // Set role as 'doctor'
    $role = "doctor";

    $stmt = $conn->prepare("INSERT INTO users (full_name, email, password, role) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("ssss", $full_name, $email, $hashed_password, $role);

    if ($stmt->execute()) {
        echo "<script>alert('Doctor added successfully!'); window.location.href='/TheraCare/admin/admin.php';</script>";
    } else {
        echo "<script>alert('Error adding doctor. Try again.');</script>";
    }

    $stmt->close();
    $conn->close();
}
?>

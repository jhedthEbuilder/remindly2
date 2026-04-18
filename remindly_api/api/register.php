<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

$host = 'localhost';
$db = 'remindlydb';
$user = 'root';
$password = '';

$conn = new mysqli($host, $user, $password, $db);

if ($conn->connect_error) {
    http_response_code(500);
    die(json_encode(['success' => false, 'message' => 'Database connection failed']));
}

$data = json_decode(file_get_contents("php://input"), true);

$name = trim($data['name'] ?? '');
$username = trim($data['username'] ?? '');
$email = trim($data['email'] ?? '');
$password_plain = $data['password'] ?? '';

// Validation
if (empty($name) || empty($username) || empty($email) || empty($password_plain)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'All fields are required']);
    exit;
}

if (strlen($password_plain) < 6) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Password must be at least 6 characters']);
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid email format']);
    exit;
}

// Check if username exists
$check_sql = "SELECT id FROM users WHERE username = ? OR email = ?";
$check_stmt = $conn->prepare($check_sql);
$check_stmt->bind_param("ss", $username, $email);
$check_stmt->execute();
$check_result = $check_stmt->get_result();

if ($check_result->num_rows > 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Username or email already exists']);
    exit;
}

// Generate unique verification token
$verification_token = bin2hex(random_bytes(32));
$token_expires = date('Y-m-d H:i:s', strtotime('+24 hours'));

// Hash password
$hashed_password = password_hash($password_plain, PASSWORD_DEFAULT);

// Insert user with unverified status
$insert_sql = "INSERT INTO users (name, username, email, password, verification_token, token_expires_at, is_verified, created_at) VALUES (?, ?, ?, ?, ?, ?, 0, NOW())";
$insert_stmt = $conn->prepare($insert_sql);
$insert_stmt->bind_param("ssssss", $name, $username, $email, $hashed_password, $verification_token, $token_expires);

if ($insert_stmt->execute()) {
    // Send verification email
    $verification_link = "http://192.168.100.5/remindly_api/verify.php?token=" . $verification_token;
    // CHANGE THIS URL to your domain if using production
    
    $subject = "Remindly - Verify Your Email";
    $message = "
    <h2>Welcome to Remindly!</h2>
    <p>Hello $name,</p>
    <p>Thank you for signing up. Please verify your email address by clicking the link below:</p>
    <p><a href='" . $verification_link . "'>Verify Email Address</a></p>
    <p>This link will expire in 24 hours.</p>
    <p>If you didn't create this account, please ignore this email.</p>
    <br>
    <p>Best regards,<br>Remindly Team</p>
    ";
    
    $headers = "MIME-Version: 1.0" . "\r\n";
    $headers .= "Content-type: text/html; charset=UTF-8" . "\r\n";
    $headers .= "From: kyleperezgomez11@gmail.com" . "\r\n";
    
    mail($email, $subject, $message, $headers);
    
    http_response_code(201);
    echo json_encode(['success' => true, 'message' => 'Account created. Check your email to verify.']);
} else {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Registration failed']);
}

$check_stmt->close();
$insert_stmt->close();
$conn->close();
?>
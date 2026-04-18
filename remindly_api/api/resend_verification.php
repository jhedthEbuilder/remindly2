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
$email = trim($data['email'] ?? '');

if (empty($email)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Email is required']);
    exit;
}

// Check if user exists and is not verified
$check_sql = "SELECT id, name FROM users WHERE email = ? AND is_verified = 0";
$check_stmt = $conn->prepare($check_sql);
$check_stmt->bind_param("s", $email);
$check_stmt->execute();
$check_result = $check_stmt->get_result();

if ($check_result->num_rows == 0) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Email not found or already verified']);
    exit;
}

$user_row = $check_result->fetch_assoc();
$user_id = $user_row['id'];
$name = $user_row['name'];

// Generate new verification token
$verification_token = bin2hex(random_bytes(32));
$token_expires = date('Y-m-d H:i:s', strtotime('+24 hours'));

// Update user with new token
$update_sql = "UPDATE users SET verification_token = ?, token_expires_at = ? WHERE id = ?";
$update_stmt = $conn->prepare($update_sql);
$update_stmt->bind_param("ssi", $verification_token, $token_expires, $user_id);
$update_stmt->execute();

// Send verification email
$verification_link = "http://192.168.100.42/remindly_api/verify.php?token=" . $verification_token;
// CHANGE THIS URL to your domain if using production

$subject = "Remindly - Verify Your Email";
$message = "
<h2>Email Verification</h2>
<p>Hello $name,</p>
<p>Please verify your email address by clicking the link below:</p>
<p><a href='" . $verification_link . "'>Verify Email Address</a></p>
<p>This link will expire in 24 hours.</p>
<p>If you didn't request this, please ignore this email.</p>
<br>
<p>Best regards,<br>Remindly Team</p>
";

$headers = "MIME-Version: 1.0" . "\r\n";
$headers .= "Content-type: text/html; charset=UTF-8" . "\r\n";
$headers .= "From: kyleperezgomez11@gmail.com" . "\r\n";

if (mail($email, $subject, $message, $headers)) {
    http_response_code(200);
    echo json_encode(['success' => true, 'message' => 'Verification email sent']);
} else {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to send email']);
}

$check_stmt->close();
$update_stmt->close();
$conn->close();
?>
<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header("Content-Type: application/json");

require_once '../config/db.php';

class UserController {
    private $db;

    public function __construct($db) {
        $this->db = $db;
    }

    // ✅ Function to validate strong password
    // ✅ Function to validate strong password (Minimum 8 characters, one uppercase, one lowercase, one number, one special character)
private function isStrongPassword($password) {
    $pattern = "/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])[A-Za-z\d@$!%*?&]{8,}$/";
    return preg_match($pattern, $password);
}


    // ✅ User Registration with password validation
    public function register($data) {
        try {
            if (!isset($data['username'], $data['email'], $data['password'])) {
                http_response_code(400);
                echo json_encode(["status" => "error", "message" => "Missing required fields"]);
                return;
            }

            $username = htmlspecialchars(strip_tags($data['username']));
            $email = filter_var($data['email'], FILTER_VALIDATE_EMAIL);
            $password = $data['password'];

            if (!$email) {
                http_response_code(400);
                echo json_encode(["status" => "error", "message" => "Invalid email format"]);
                return;
            }

            // ✅ Check for strong password
            if (!$this->isStrongPassword($password)) {
                http_response_code(400);
                echo json_encode([
                    "status" => "error",
                    "message" => "Password must be at least 12 characters long and include uppercase, lowercase, number, and special character."
                ]);
                return;
            }

            // Hashing password after validation
            $passwordHash = password_hash($password, PASSWORD_BCRYPT);

            // Check if email already exists
            $stmt = $this->db->prepare("SELECT id FROM users WHERE email = ?");
            $stmt->execute([$email]);

            if ($stmt->rowCount() > 0) {
                http_response_code(409);
                echo json_encode(["status" => "error", "message" => "Email already exists"]);
                return;
            }

            // Insert new user
            $stmt = $this->db->prepare("INSERT INTO users (username, email, password) VALUES (?, ?, ?)");
            if ($stmt->execute([$username, $email, $passwordHash])) {
                http_response_code(201);
                echo json_encode(["status" => "success", "message" => "User registered successfully"]);
            } else {
                http_response_code(500);
                echo json_encode(["status" => "error", "message" => "Registration failed"]);
            }

        } catch (Exception $e) {
            error_log("Error in register: " . $e->getMessage());
            http_response_code(500);
            echo json_encode(["status" => "error", "message" => "Server error"]);
        }
    }

    // ✅ User Login (unchanged)
    public function login($data) {
        try {
            if (!isset($data['email'], $data['password'])) {
                http_response_code(400);
                echo json_encode(["status" => "error", "message" => "Email and Password required"]);
                return;
            }

            $email = filter_var($data['email'], FILTER_VALIDATE_EMAIL);
            if (!$email) {
                http_response_code(400);
                echo json_encode(["status" => "error", "message" => "Invalid email format"]);
                return;
            }

            // Fetch user from database
            $stmt = $this->db->prepare("SELECT id, username, password, email FROM users WHERE email = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            // Check if password matches (using password_verify)
            if ($user && password_verify($data['password'], $user['password'])) {
                http_response_code(200);
                echo json_encode([
                    "status" => "success",
                    "message" => "Login successful",
                    "user" => [
                        "id" => $user['id'],
                        "username" => $user['username'],
                        "email" => $user['email']
                    ]
                ]);
            } else {
                http_response_code(401);
                echo json_encode(["status" => "error", "message" => "Invalid credentials"]);
            }
        } catch (Exception $e) {
            error_log("Error in login: " . $e->getMessage());
            http_response_code(500);
            echo json_encode(["status" => "error", "message" => "Server error"]);
        }
    }
}
?>

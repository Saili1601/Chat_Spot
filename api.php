<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Content-Type: application/json");


// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


require_once '../config/db.php';
require_once '../controllers/UserController.php';


try {
    // Database connection
    $database = new Database();
    $db = $database->connect();


    // Controllers initialization
    $userController = new UserController($db);


    // Retrieve the requested action (if any)
    $action = isset($_GET['action']) ? $_GET['action'] : '';


    // Handle OPTIONS Request (for CORS Preflight)
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        http_response_code(200);
        exit;
    }


    // Validate action
    if (empty($action)) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "No action specified"]);
        exit;
    }


    // Read raw POST data
    $inputData = json_decode(file_get_contents("php://input"), true);


    // Handle POST Requests
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        switch ($action) {
            case 'register':
                $userController->register($inputData);
                break;
            case 'login':
                $userController->login($inputData);
                break;
            default:
                http_response_code(400);
                echo json_encode(["status" => "error", "message" => "Invalid POST action"]);
        }
        exit;
    }


    // Default response for unsupported request methods
    http_response_code(405);
    echo json_encode(["status" => "error", "message" => "Method Not Allowed"]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Server error: " . $e->getMessage()]);
}
?>

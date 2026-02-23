<?php
require_once '../config/db.php';
require_once '../models/Reaction.php';

header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST");
header("Access-Control-Allow-Headers: Content-Type");
header("Content-Type: application/json");

$database = new Database();
$db = $database->connect();
$reaction = new Reaction($db);

// Get JSON data
$data = json_decode(file_get_contents("php://input"));

if (!isset($data->emoji) || !isset($data->sender)) {
    echo json_encode(["status" => "error", "message" => "Invalid request"]);
    exit;
}

$emoji = $data->emoji;
$sender = $data->sender;

if ($reaction->addReaction($emoji, $sender)) {
    echo json_encode(["status" => "success", "message" => "Reaction saved"]);
} else {
    echo json_encode(["status" => "error", "message" => "Failed to save reaction"]);
}
?>

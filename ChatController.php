<?php
include '../config/db.php';
include '../models/Message.php';

class ChatController {
    private $db;
    private $message;
    private $banned_words = ['badword1', 'badword2', 'offensive', 'spam', 'threat']; // Add more words
    private $strike_limit = 3; // Warnings before mute

    public function __construct($db) {
        $this->db = $db;
        $this->message = new Message($db);
    }

    // ✅ Filter message and replace bad words
    private function filterMessage($message) {
        $bad_word_found = false;
        foreach ($this->banned_words as $word) {
            $pattern = "/\b" . preg_quote($word, '/') . "\b/i"; // Match whole word, case-insensitive
            if (preg_match($pattern, $message)) {
                $message = preg_replace($pattern, str_repeat('*', strlen($word)), $message);
                $bad_word_found = true;
            }
        }
        return [$message, $bad_word_found];
    }

    // ✅ Check if user is muted
    private function checkUserWarnings($user_id) {
        $query = "SELECT warnings, is_muted FROM users WHERE id = ?";
        $stmt = $this->db->prepare($query);
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();

        return ($user && $user['is_muted'] == 1) ? true : false;
    }

    // ✅ Add warnings and mute user if needed
    private function addUserWarning($user_id) {
        $query = "SELECT warnings FROM users WHERE id = ?";
        $stmt = $this->db->prepare($query);
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();

        $new_warnings = $user ? $user['warnings'] + 1 : 1;

        if ($new_warnings >= $this->strike_limit) {
            $query = "UPDATE users SET is_muted = 1 WHERE id = ?";
            $stmt = $this->db->prepare($query);
            $stmt->bind_param("i", $user_id);
        } else {
            $query = "UPDATE users SET warnings = ? WHERE id = ?";
            $stmt = $this->db->prepare($query);
            $stmt->bind_param("ii", $new_warnings, $user_id);
        }
        $stmt->execute();
    }

    // ✅ Send message
    public function sendMessage() {
        $data = json_decode(file_get_contents("php://input"), true);

        if (!isset($data['user_id']) || !isset($data['message']) || empty(trim($data['message']))) {
            echo json_encode(["status" => "error", "message" => "User ID and message are required."]);
            return;
        }

        $user_id = intval($data['user_id']);
        $message = htmlspecialchars(strip_tags($data['message']));

        // 🚨 Check if user is muted
        if ($this->checkUserWarnings($user_id)) {
            echo json_encode(["status" => "error", "message" => "You are muted due to multiple violations."]);
            return;
        }

        // 🚨 Filter bad words
        list($filtered_message, $bad_word_detected) = $this->filterMessage($message);

        if ($bad_word_detected) {
            $this->addUserWarning($user_id);
            echo json_encode(["status" => "warning", "message" => "Your message contained inappropriate words and was modified."]);
            return;
        }

        // ✅ Save message
        if ($this->message->sendMessage($user_id, $filtered_message)) {
            echo json_encode(["status" => "success", "message" => "Message sent successfully!"]);
        } else {
            echo json_encode(["status" => "error", "message" => "Failed to send message."]);
        }
    }
}
?>

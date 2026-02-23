<?php
class Message {
    private $conn;

    public function __construct($db) {
        $this->conn = $db;
    }

    // ✅ Send a message
    public function sendMessage($user_id, $message) {
        $message = htmlspecialchars(strip_tags($message));

        $stmt = $this->conn->prepare("INSERT INTO messages (user_id, message, created_at, is_editable) VALUES (?, ?, NOW(), 1)");
        if ($stmt->execute([$user_id, $message])) {
            return ["status" => "success", "message" => "Message sent successfully!"];
        }
        return ["status" => "error", "message" => "Failed to send message."];
    }

    // ✅ Get all messages of a user
    public function getMessages($user_id) {
        $stmt = $this->conn->prepare("SELECT * FROM messages WHERE user_id = ? ORDER BY created_at ASC");
        $stmt->execute([$user_id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // ✅ Edit a message (only if editable)
    public function updateMessage($message_id, $user_id, $new_message) {
        $new_message = htmlspecialchars(strip_tags($new_message));

        $stmt = $this->conn->prepare("UPDATE messages SET message = ?, edited_at = NOW() WHERE id = ? AND user_id = ? AND is_editable = 1");
        if ($stmt->execute([$new_message, $message_id, $user_id])) {
            return ["status" => "success", "message" => "Message updated successfully!"];
        }
        return ["status" => "error", "message" => "Message update failed or editing is disabled."];
    }

    // ✅ Delete a message (only if the user is the owner)
    public function removeMessage($message_id, $user_id) {
        $stmt = $this->conn->prepare("DELETE FROM messages WHERE id = ? AND user_id = ?");
        if ($stmt->execute([$message_id, $user_id])) {
            return ["status" => "success", "message" => "Message deleted successfully!"];
        }
        return ["status" => "error", "message" => "Failed to delete message."];
    }
}
?>

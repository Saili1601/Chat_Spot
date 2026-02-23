<?php
class Reaction {
    private $conn;
    private $table = "reactions";

    public function __construct($db) {
        $this->conn = $db;
    }

    public function addReaction($emoji, $sender) {
        $sql = "INSERT INTO " . $this->table . " (emoji, sender) VALUES (?, ?)";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param("ss", $emoji, $sender);
        
        return $stmt->execute();
    }
}
?>

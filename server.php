<?php

require 'vendor/autoload.php';

use Ratchet\MessageComponentInterface;
use Ratchet\ConnectionInterface;

class ChatServer implements MessageComponentInterface {
    protected $clients;
    protected $users = [];

    public function __construct() {
        $this->clients = new \SplObjectStorage;
    }

    public function onOpen(ConnectionInterface $conn) {
        $this->clients->attach($conn);
        echo "New connection! ({$conn->resourceId})\n";
    }

    public function onMessage(ConnectionInterface $from, $msg) {
        $data = json_decode($msg, true);

        if (!is_array($data) || !isset($data['type'])) {
            echo "Invalid JSON received\n";
            return;
        }

        switch ($data['type']) {
            case "join":
                if (!isset($data['interests'])) {
                    echo "Error: Missing interests field in join request\n";
                    return;
                }

                $this->users[$from->resourceId] = [
                    "id" => $from->resourceId,
                    "connection" => $from,
                    "interests" => (array) $data['interests'],
                    "matchedWith" => null,
                    "is_anonymous" => $data['is_anonymous'] ?? false,
                    "joined_at" => time()
                ];

                $this->matchUsers($from);
                break;

            case "message":
                $this->sendMessage($from, $data);
                break;

            case "typing":
                $this->sendTypingIndicator($from);
                break;
            
            case "next":
                $this->disconnectUser($from);
                $this->matchUsers($from);
                break;
            
            case "offer":
            case "answer":
            case "candidate":
                $this->handleWebRTCSignal($from, $data);
                break;
        }
    }

    private function sendMessage($from, $data) {
        if (!isset($data['message']) || !isset($this->users[$from->resourceId])) {
            echo "Error: Invalid message request\n";
            return;
        }

        $user = $this->users[$from->resourceId];
        if ($user["matchedWith"] === null || !isset($this->users[$user["matchedWith"]])) {
            echo "Error: User is not matched\n";
            return;
        }

        $partnerId = $user["matchedWith"];
        $filteredMessage = htmlspecialchars(trim($data['message']), ENT_QUOTES, 'UTF-8');

        $this->users[$partnerId]["connection"]->send(json_encode([
            "type" => "message",
            "message" => $filteredMessage
        ]));
    }

    private function sendTypingIndicator($from) {
        if (!isset($this->users[$from->resourceId])) {
            return;
        }

        $user = $this->users[$from->resourceId];
        if ($user["matchedWith"] === null || !isset($this->users[$user["matchedWith"]])) {
            return;
        }

        $partnerId = $user["matchedWith"];

        $this->users[$partnerId]["connection"]->send(json_encode([
            "type" => "typing",
            "user" => "User " . $from->resourceId
        ]));
    }

    public function handleWebRTCSignal($from, $data) {
        if (!isset($this->users[$from->resourceId]["matchedWith"])) {
            return;
        }

        $partnerId = $this->users[$from->resourceId]["matchedWith"];
        if (!isset($this->users[$partnerId])) {
            return;
        }

        $this->users[$partnerId]["connection"]->send(json_encode($data));
    }

    public function matchUsers($userConn) {
        $userId = $userConn->resourceId;

        if (!isset($this->users[$userId])) {
            echo "Error: User not found for matching\n";
            return;
        }

        $userInterests = $this->users[$userId]['interests'];
        $isAnonymous = $this->users[$userId]['is_anonymous'];

        foreach ($this->users as &$user) {
            if ($user['id'] !== $userId && $user['matchedWith'] === null && $user['is_anonymous'] === $isAnonymous) {
                $commonInterests = array_intersect($userInterests, $user['interests']);
                if (!empty($commonInterests)) {
                    $this->pairUsers($userConn, $user['connection']);
                    return;
                }
            }
        }

        $userConn->send(json_encode(["type" => "status", "message" => "Waiting for a match..."]));
    }

    private function pairUsers($userConn1, $userConn2) {
        $id1 = $userConn1->resourceId;
        $id2 = $userConn2->resourceId;

        if (!isset($this->users[$id1]) || !isset($this->users[$id2])) {
            echo "Error: One or both users are no longer available\n";
            return;
        }

        $this->users[$id1]['matchedWith'] = $id2;
        $this->users[$id2]['matchedWith'] = $id1;

        $userConn1->send(json_encode(["type" => "match", "message" => "Matched! You can now start chatting and video calling."]));
        $userConn2->send(json_encode(["type" => "match", "message" => "Matched! You can now start chatting and video calling."]));
    }

    public function disconnectUser(ConnectionInterface $conn) {
        $userId = $conn->resourceId;

        if (!isset($this->users[$userId])) {
            return;
        }

        $partnerId = $this->users[$userId]['matchedWith'];
        if ($partnerId && isset($this->users[$partnerId])) {
            $this->users[$partnerId]['connection']->send(json_encode(["type" => "partner_left"]));
            $this->users[$partnerId]['matchedWith'] = null;
            $this->matchUsers($this->users[$partnerId]['connection']);
        }

        unset($this->users[$userId]);
    }

    public function onClose(ConnectionInterface $conn) {
        $this->disconnectUser($conn);
        $this->clients->detach($conn);
        echo "Connection {$conn->resourceId} has disconnected\n";
    }

    public function onError(ConnectionInterface $conn, \Exception $e) {
        echo "An error occurred: {$e->getMessage()}\n";
        $conn->close();
    }
}

use Ratchet\Server\IoServer;
use Ratchet\Http\HttpServer;
use Ratchet\WebSocket\WsServer;

$server = IoServer::factory(
    new HttpServer(
        new WsServer(
            new ChatServer()
        )
    ),
    8080
);

echo "WebSocket server running on ws://localhost:8080\n";
$server->run();

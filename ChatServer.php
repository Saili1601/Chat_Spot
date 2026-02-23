<?php

error_reporting(E_ALL);
set_time_limit(0);
ob_implicit_flush();

$host = "0.0.0.0";
$port = 8080;
$clients = [];
$waitingUsers = [];
$matchedPairs = [];

$serverSocket = socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
socket_set_option($serverSocket, SOL_SOCKET, SO_REUSEADDR, 1);
socket_bind($serverSocket, $host, $port);
socket_listen($serverSocket);

echo "WebSocket Server started at ws://$host:$port\n";

// === WebSocket Handshake ===
function performWebSocketHandshake($clientSocket) {
    $request = socket_read($clientSocket, 5000);
    if (preg_match("/Sec-WebSocket-Key: (.*)\r\n/", $request, $matches)) {
        $key = trim($matches[1]);
        $acceptKey = base64_encode(pack('H*', sha1($key . '258EAFA5-E914-47DA-95CA-C5AB0DC85B11')));
        $upgrade = "HTTP/1.1 101 Switching Protocols\r\n" .
                   "Upgrade: websocket\r\n" .
                   "Connection: Upgrade\r\n" .
                   "Sec-WebSocket-Accept: $acceptKey\r\n\r\n";
        socket_write($clientSocket, $upgrade, strlen($upgrade));
    }
}

// === WebSocket Data Encoding/Decoding ===
function decodeWebSocketFrame($data) {
    $length = ord($data[1]) & 127;
    if ($length == 126) {
        $masks = substr($data, 4, 4);
        $data = substr($data, 8);
    } elseif ($length == 127) {
        $masks = substr($data, 10, 4);
        $data = substr($data, 14);
    } else {
        $masks = substr($data, 2, 4);
        $data = substr($data, 6);
    }
    $text = '';
    for ($i = 0; $i < strlen($data); ++$i) {
        $text .= $data[$i] ^ $masks[$i % 4];
    }
    return $text;
}

function encodeWebSocketFrame($text) {
    $b1 = 0x81;
    $length = strlen($text);
    if ($length <= 125) {
        return chr($b1) . chr($length) . $text;
    } elseif ($length <= 65535) {
        return chr($b1) . chr(126) . pack("n", $length) . $text;
    } else {
        return chr($b1) . chr(127) . pack("J", $length) . $text;
    }
}

// === Main Loop ===
while (true) {
    $readSockets = $clients;
    $readSockets[] = $serverSocket;
    $write = null;
    $except = null;

    socket_select($readSockets, $write, $except, null);

    foreach ($readSockets as $socket) {
        if ($socket === $serverSocket) {
            // New client connection
            $clientSocket = socket_accept($serverSocket);
            performWebSocketHandshake($clientSocket);
            $clients[] = $clientSocket;
            echo "New client connected.\n";
        } else {
            // Existing client message
            $data = @socket_read($socket, 2048);
            if ($data === false) {
                // Client disconnected
                echo "Client disconnected.\n";
                handleDisconnect($socket);
                continue;
            }

            $data = trim($data);
            if (!empty($data)) {
                $decodedData = json_decode(decodeWebSocketFrame($data), true);
                if ($decodedData) {
                    handleClientMessage($socket, $decodedData);
                }
            }
        }
    }
}

// === Handle Client Message ===
function handleClientMessage($socket, $decodedData) {
    global $waitingUsers, $matchedPairs;

    switch ($decodedData['type']) {
        case "join":
            echo "User joined, searching for match...\n";
            matchOrQueueUser($socket, $decodedData);
            break;

        case "message":
            echo "Message from client: " . $decodedData['message'] . "\n";
            forwardMessageToPartner($socket, $decodedData['message']);
            break;

        case "leave":
            echo "User left the chat.\n";
            notifyPartnerLeft($socket);
            break;
    }
}

// === Matchmaking Logic ===
function matchOrQueueUser($client, $userData) {
    global $waitingUsers, $matchedPairs;

    if (!empty($waitingUsers)) {
        // Found a waiting user to pair
        $partner = array_shift($waitingUsers);
        $matchedPairs[(int)$client] = $partner;
        $matchedPairs[(int)$partner] = $client;

        $matchMessage = encodeWebSocketFrame(json_encode(["type" => "match", "message" => "You are now connected!"]));
        socket_write($client, $matchMessage, strlen($matchMessage));
        socket_write($partner, $matchMessage, strlen($matchMessage));
        echo "Users matched!\n";
    } else {
        // No available user, add to waiting
        $waitingUsers[] = $client;
        echo "No match found, user queued.\n";
    }
}

// === Forward Message to Partner ===
function forwardMessageToPartner($sender, $message) {
    global $matchedPairs;
    if (isset($matchedPairs[(int)$sender])) {
        $receiver = $matchedPairs[(int)$sender];
        $msg = encodeWebSocketFrame(json_encode(["type" => "message", "message" => $message]));
        socket_write($receiver, $msg, strlen($msg));
    }
}

// === Handle Partner Left ===
function notifyPartnerLeft($socket) {
    global $matchedPairs;
    if (isset($matchedPairs[(int)$socket])) {
        $partner = $matchedPairs[(int)$socket];
        $leaveMsg = encodeWebSocketFrame(json_encode(["type" => "partner_left", "message" => "Your partner has left."]));
        socket_write($partner, $leaveMsg, strlen($leaveMsg));
        unset($matchedPairs[(int)$socket], $matchedPairs[(int)$partner]);
    }
}

// === Clean up on Disconnect ===
function handleDisconnect($socket) {
    global $clients, $waitingUsers, $matchedPairs;

    // Remove from client list
    $index = array_search($socket, $clients);
    if ($index !== false) unset($clients[$index]);

    // Remove from waiting list
    $waitingUsers = array_filter($waitingUsers, fn($w) => $w !== $socket);

    // Notify partner and clean matched pairs
    notifyPartnerLeft($socket);
    socket_close($socket);
}

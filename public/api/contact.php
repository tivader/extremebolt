<?php
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid JSON']);
    exit;
}

$name    = trim($input['name'] ?? '');
$phone   = trim($input['phone'] ?? '');
$email   = trim($input['email'] ?? '');
$message = trim($input['message'] ?? '');

if ($name === '' || $phone === '') {
    http_response_code(400);
    echo json_encode(['error' => 'Имя и телефон обязательны']);
    exit;
}

$config = require __DIR__ . '/config.php';
$smtp_host = $config['smtp_host'];
$smtp_port = $config['smtp_port'];
$smtp_user = $config['smtp_user'];
$smtp_pass = $config['smtp_pass'];
$to        = $config['to'];

$subject = '=?UTF-8?B?' . base64_encode("Заявка: $name — $phone") . '?=';

$body  = "<h2>Новая заявка с сайта extremebolt.ru</h2>";
$body .= "<table style='border-collapse:collapse; font-family:sans-serif;'>";
$body .= "<tr><td style='padding:8px 16px 8px 0; font-weight:bold;'>Имя:</td><td style='padding:8px 0;'>" . htmlspecialchars($name) . "</td></tr>";
$body .= "<tr><td style='padding:8px 16px 8px 0; font-weight:bold;'>Телефон:</td><td style='padding:8px 0;'>" . htmlspecialchars($phone) . "</td></tr>";
if ($email !== '') {
    $body .= "<tr><td style='padding:8px 16px 8px 0; font-weight:bold;'>Email:</td><td style='padding:8px 0;'>" . htmlspecialchars($email) . "</td></tr>";
}
if ($message !== '') {
    $body .= "<tr><td style='padding:8px 16px 8px 0; font-weight:bold; vertical-align:top;'>Сообщение:</td><td style='padding:8px 0;'>" . nl2br(htmlspecialchars($message)) . "</td></tr>";
}
$body .= "</table>";

$boundary = md5(uniqid(time()));

$headers  = "From: =?UTF-8?B?" . base64_encode("ЭкстримБолт — сайт") . "?= <postmaster@nonmass.ru>\r\n";
$headers .= "Reply-To: " . ($email !== '' ? $email : 'postmaster@nonmass.ru') . "\r\n";
$headers .= "MIME-Version: 1.0\r\n";
$headers .= "Content-Type: text/html; charset=UTF-8\r\n";

// SMTP через fsockopen
$result = smtp_send($smtp_host, $smtp_port, $smtp_user, $smtp_pass, $smtp_user, $to, $subject, $body, $headers);

if ($result === true) {
    echo json_encode(['ok' => true]);
} else {
    http_response_code(500);
    echo json_encode(['error' => 'Ошибка отправки', 'detail' => $result]);
}

function smtp_send($host, $port, $user, $pass, $from, $to, $subject, $html_body, $headers) {
    $socket = @fsockopen("tcp://$host", $port, $errno, $errstr, 10);
    if (!$socket) {
        return "Connection failed: $errstr ($errno)";
    }

    $resp = smtp_read($socket);

    smtp_write($socket, "EHLO extremebolt.ru\r\n");
    $resp = smtp_read($socket);

    smtp_write($socket, "STARTTLS\r\n");
    $resp = smtp_read($socket);
    if (strpos($resp, '220') !== 0) {
        fclose($socket);
        return "STARTTLS failed: $resp";
    }

    $crypto = stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT);
    if (!$crypto) {
        fclose($socket);
        return "TLS handshake failed";
    }

    smtp_write($socket, "EHLO extremebolt.ru\r\n");
    $resp = smtp_read($socket);

    smtp_write($socket, "AUTH LOGIN\r\n");
    $resp = smtp_read($socket);

    smtp_write($socket, base64_encode($user) . "\r\n");
    $resp = smtp_read($socket);

    smtp_write($socket, base64_encode($pass) . "\r\n");
    $resp = smtp_read($socket);
    if (strpos($resp, '235') !== 0) {
        fclose($socket);
        return "Auth failed: $resp";
    }

    smtp_write($socket, "MAIL FROM:<$from>\r\n");
    $resp = smtp_read($socket);

    smtp_write($socket, "RCPT TO:<$to>\r\n");
    $resp = smtp_read($socket);

    smtp_write($socket, "DATA\r\n");
    $resp = smtp_read($socket);

    $msg  = "To: $to\r\n";
    $msg .= "Subject: $subject\r\n";
    $msg .= $headers;
    $msg .= "\r\n";
    $msg .= $html_body;
    $msg .= "\r\n.\r\n";

    smtp_write($socket, $msg);
    $resp = smtp_read($socket);

    smtp_write($socket, "QUIT\r\n");
    fclose($socket);

    if (strpos($resp, '250') === 0) {
        return true;
    }
    return "Send failed: $resp";
}

function smtp_write($socket, $data) {
    fwrite($socket, $data);
}

function smtp_read($socket) {
    $response = '';
    while ($line = fgets($socket, 515)) {
        $response .= $line;
        if (substr($line, 3, 1) === ' ') break;
    }
    return $response;
}

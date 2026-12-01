<?php
// Contact & quote form mailer for Graceforte Business Links Ltd.
// Supports direct authenticated SSL SMTP (port 465) with automatic fallback to local mail().

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');

// Email Configuration
const SMTP_HOST  = 'graceforteltd.com';
const SMTP_PORT  = 465;
const SMTP_USER  = 'info@graceforteltd.com';

const TO_EMAIL   = 'info@graceforteltd.com';
const BACKUP_TO  = 'graceforteltd@gmail.com';
const FROM_EMAIL = 'info@graceforteltd.com';
const FROM_NAME  = 'Graceforte Website';

function getSmtpPassword(): string {
    $secretFile = dirname(__DIR__) . '/.graceforte-smtp.php';
    if (is_readable($secretFile)) {
        $cfg = require $secretFile;
        if (is_string($cfg) && $cfg !== '') {
            return $cfg;
        }
        if (is_array($cfg) && !empty($cfg['pass'])) {
            return (string)$cfg['pass'];
        }
    }
    return (string)(getenv('SMTP_PASS') ?: '');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON']);
    exit;
}

// Honeypot field (bots fill this in; pretend success)
if (!empty($input['website'])) {
    echo json_encode(['ok' => true]);
    exit;
}

$slice = fn(string $s, int $max): string => function_exists('mb_substr') ? mb_substr($s, 0, $max, 'UTF-8') : substr($s, 0, $max);
$clean = fn(string $k, int $max = 200): string => trim($slice(str_replace(["\r", "\n"], ' ', (string)($input[$k] ?? '')), $max));

$name    = $clean('name');
$email   = filter_var(trim((string)($input['email'] ?? '')), FILTER_VALIDATE_EMAIL);
$phone   = $clean('phone', 50);
$company = $clean('company');
$topic   = $clean('topic');
$message = trim($slice((string)($input['message'] ?? ''), 5000));

if (!$name || !$email || !$message) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Please provide your name, a valid email address, and a message.']);
    exit;
}

$subject = 'Website Enquiry' . ($topic !== '' ? ": $topic" : '') . " from $name";

$plainBody = "NEW WEBSITE ENQUIRY\n"
           . "----------------------------------------\n"
           . "Name:     {$name}\n"
           . "Email:    {$email}\n"
           . "Phone:    " . ($phone ?: 'Not provided') . "\n"
           . "Company:  " . ($company ?: 'Not provided') . "\n"
           . "Service:  " . ($topic ?: 'General Enquiry') . "\n"
           . "Date:     " . date('r') . "\n"
           . "----------------------------------------\n\n"
           . "Message:\n{$message}\n";

$htmlBody = '<!DOCTYPE html><html><body style="font-family: Arial, sans-serif; line-height: 1.6; color: #1e293b; background: #f8fafc; padding: 20px;">'
          . '<div style="max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 12px; overflow: hidden; border: 1px solid #e2e8f0; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1);">'
          . '<div style="background: #1550B3; color: #ffffff; padding: 20px 24px;">'
          . '<h2 style="margin: 0; font-size: 20px;">Graceforte Business Links Ltd</h2>'
          . '<p style="margin: 4px 0 0; opacity: 0.85; font-size: 14px;">New Website Contact / Quote Request</p>'
          . '</div>'
          . '<div style="padding: 24px;">'
          . '<table style="width: 100%; border-collapse: collapse; margin-bottom: 20px;">'
          . '<tr><td style="padding: 8px 0; color: #64748b; width: 120px;"><strong>Name:</strong></td><td style="padding: 8px 0;">' . htmlspecialchars($name) . '</td></tr>'
          . '<tr><td style="padding: 8px 0; color: #64748b;"><strong>Email:</strong></td><td style="padding: 8px 0;"><a href="mailto:' . htmlspecialchars($email) . '" style="color: #1550B3;">' . htmlspecialchars($email) . '</a></td></tr>'
          . '<tr><td style="padding: 8px 0; color: #64748b;"><strong>Phone:</strong></td><td style="padding: 8px 0;">' . htmlspecialchars($phone ?: 'Not provided') . '</td></tr>'
          . '<tr><td style="padding: 8px 0; color: #64748b;"><strong>Company:</strong></td><td style="padding: 8px 0;">' . htmlspecialchars($company ?: 'Not provided') . '</td></tr>'
          . '<tr><td style="padding: 8px 0; color: #64748b;"><strong>Interest:</strong></td><td style="padding: 8px 0; font-weight: bold; color: #1550B3;">' . htmlspecialchars($topic ?: 'General Enquiry') . '</td></tr>'
          . '</table>'
          . '<div style="background: #f1f5f9; padding: 16px; border-radius: 8px; border-left: 4px solid #1550B3;">'
          . '<strong style="display: block; margin-bottom: 8px; color: #0f172a;">Message:</strong>'
          . '<div style="white-space: pre-wrap; color: #334155;">' . htmlspecialchars($message) . '</div>'
          . '</div>'
          . '</div>'
          . '<div style="background: #f8fafc; padding: 12px 24px; font-size: 12px; color: #94a3b8; text-align: center; border-top: 1px solid #e2e8f0;">'
          . 'Sent from graceforteltd.com &bull; ' . date('Y-m-d H:i:s')
          . '</div>'
          . '</div></body></html>';

function sendSmtp(string $to, string $subject, string $html, string $plain, string $replyToEmail, string $replyToName): bool {
    $smtpPass = getSmtpPassword();
    if ($smtpPass === '') {
        return false;
    }

    $timeout = 10;
    $context = stream_context_create([
        'ssl' => [
            'verify_peer' => false,
            'verify_peer_name' => false,
            'allow_self_signed' => true,
        ],
    ]);

    $socket = @stream_socket_client('ssl://' . SMTP_HOST . ':' . SMTP_PORT, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $context);
    if (!$socket) {
        return false;
    }

    $expect = function($code) use ($socket) {
        $res = '';
        while ($line = fgets($socket, 512)) {
            $res .= $line;
            if (isset($line[3]) && $line[3] === ' ') break;
        }
        return substr($res, 0, 3) === (string)$code;
    };

    $send = function($cmd, $code) use ($socket, $expect) {
        fputs($socket, $cmd . "\r\n");
        return $expect($code);
    };

    if (!$expect(220)) { fclose($socket); return false; }
    if (!$send('EHLO ' . (gethostname() ?: SMTP_HOST), 250)) { fclose($socket); return false; }
    if (!$send('AUTH LOGIN', 334)) { fclose($socket); return false; }
    if (!$send(base64_encode(SMTP_USER), 334)) { fclose($socket); return false; }
    if (!$send(base64_encode($smtpPass), 235)) { fclose($socket); return false; }

    if (!$send('MAIL FROM:<' . SMTP_USER . '>', 250)) { fclose($socket); return false; }
    if (!$send('RCPT TO:<' . $to . '>', 250)) { fclose($socket); return false; }
    if (!empty(BACKUP_TO) && BACKUP_TO !== $to) {
        @$send('RCPT TO:<' . BACKUP_TO . '>', 250);
    }

    if (!$send('DATA', 354)) { fclose($socket); return false; }

    $boundary = 'b1_' . md5((string)microtime(true));
    $headers = [
        'Date: ' . date('r'),
        'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . SMTP_HOST . '>',
        'To: <' . $to . '>',
        'From: ' . FROM_NAME . ' <' . FROM_EMAIL . '>',
        'Reply-To: ' . $replyToName . ' <' . $replyToEmail . '>',
        'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
    ];

    $raw = implode("\r\n", $headers) . "\r\n\r\n"
         . "--{$boundary}\r\n"
         . "Content-Type: text/plain; charset=UTF-8\r\n"
         . "Content-Transfer-Encoding: 8bit\r\n\r\n"
         . $plain . "\r\n\r\n"
         . "--{$boundary}\r\n"
         . "Content-Type: text/html; charset=UTF-8\r\n"
         . "Content-Transfer-Encoding: 8bit\r\n\r\n"
         . $html . "\r\n\r\n"
         . "--{$boundary}--";

    // Normalize line endings to CRLF and dot-stuff leading periods per RFC 5321
    $normalized = preg_replace("/\r\n|\r|\n/", "\r\n", $raw);
    $stuffed = preg_replace('/^\./m', '..', $normalized);

    fputs($socket, $stuffed . "\r\n.\r\n");
    $ok = $expect(250);
    $send('QUIT', 221);
    fclose($socket);

    return $ok;
}

function sendMailFallback(string $to, string $subject, string $html, string $plain, string $replyToEmail, string $replyToName): bool {
    $boundary = 'b2_' . md5((string)microtime(true));
    $headers = [
        'From: ' . FROM_NAME . ' <' . FROM_EMAIL . '>',
        'Reply-To: ' . $replyToName . ' <' . $replyToEmail . '>',
        'Cc: ' . BACKUP_TO,
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
    ];

    $body = "--{$boundary}\r\n"
          . "Content-Type: text/plain; charset=UTF-8\r\n"
          . "Content-Transfer-Encoding: 8bit\r\n\r\n"
          . $plain . "\r\n\r\n"
          . "--{$boundary}\r\n"
          . "Content-Type: text/html; charset=UTF-8\r\n"
          . "Content-Transfer-Encoding: 8bit\r\n\r\n"
          . $html . "\r\n\r\n"
          . "--{$boundary}--";

    return @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, implode("\r\n", $headers));
}

// Attempt SMTP first; if SMTP not configured or unsuccessful, fallback to mail()
$sent = sendSmtp(TO_EMAIL, $subject, $htmlBody, $plainBody, $email, $name);
if (!$sent) {
    $sent = sendMailFallback(TO_EMAIL, $subject, $htmlBody, $plainBody, $email, $name);
}

http_response_code($sent ? 200 : 500);
echo json_encode([
    'ok' => $sent,
    'message' => $sent ? 'Thank you! Your message has been received.' : 'Could not send message at this time.',
]);

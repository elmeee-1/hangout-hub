<?php
declare(strict_types=1);

function smtp_send(string $to, string $subject, string $text): void
{
    $host = env_value('SMTP_HOST');
    $username = env_value('SMTP_USER');
    $password = env_value('SMTP_PASS');
    if (!$host || !$username || !$password) {
        throw new RuntimeException('Email delivery is not configured.');
    }

    $port = (int)env_value('SMTP_PORT', '465');
    if ($port < 1 || $port > 65535 || str_contains($host, "\r") || str_contains($host, "\n")) {
        throw new RuntimeException('Invalid SMTP host or port configuration.');
    }
    $secure = filter_var(env_value('SMTP_SECURE', 'true'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    if ($secure === null) {
        throw new RuntimeException('SMTP_SECURE must be true or false.');
    }
    $transport = $secure ? 'ssl://' : 'tcp://';
    $socketHost = str_contains($host, ':') && !str_starts_with($host, '[') ? '[' . $host . ']' : $host;
    $socket = stream_socket_client($transport . $socketHost . ':' . $port, $errorCode, $errorMessage, 10);
    if (!$socket) {
        throw new RuntimeException('Could not connect to the email provider: ' . $errorMessage, $errorCode);
    }

    stream_set_timeout($socket, 10);
    try {
        smtp_expect($socket, [220]);
        $helo = env_value('SMTP_EHLO_DOMAIN');
        if (!$helo) {
            $appHost = parse_url(app_url(), PHP_URL_HOST) ?: 'localhost';
            $helo = filter_var($appHost, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
                ? '[' . $appHost . ']'
                : $appHost;
        }
        if (!preg_match('/^(?:[A-Za-z0-9.-]+|\[[A-Fa-f0-9:.]+\])$/', $helo)) {
            throw new RuntimeException('SMTP_EHLO_DOMAIN must be a hostname or IP address.');
        }
        smtp_command($socket, 'EHLO ' . $helo, [250]);
        if (!$secure) {
            smtp_command($socket, 'STARTTLS', [220]);
            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('Could not establish secure email connection.');
            }
            smtp_command($socket, 'EHLO ' . $helo, [250]);
        }

        smtp_command($socket, 'AUTH LOGIN', [334]);
        smtp_command($socket, base64_encode($username), [334]);
        smtp_command($socket, base64_encode($password), [235]);
        $from = smtp_format_from(env_value('MAIL_FROM', $username));
        $fromAddress = smtp_extract_address($from);
        if (!filter_var($to, FILTER_VALIDATE_EMAIL) || !filter_var($fromAddress, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('The sender or recipient email address is invalid.');
        }
        smtp_command($socket, 'MAIL FROM:<' . $fromAddress . '>', [250]);
        smtp_command($socket, 'RCPT TO:<' . $to . '>', [250, 251]);
        smtp_command($socket, 'DATA', [354]);

        $safeSubject = preg_replace('/[\r\n]+/', ' ', $subject) ?? 'Hangout Hub';
        if (preg_match('/[^\x20-\x7E]/', $safeSubject)) {
            $safeSubject = '=?UTF-8?B?' . base64_encode($safeSubject) . '?=';
        }
        $headers = [
            'From: ' . $from,
            'To: ' . $to,
            'Subject: ' . $safeSubject,
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
        ];
        $message = implode("\r\n", $headers) . "\r\n\r\n" . str_replace(["\r\n", "\r", "\n"], "\r\n", $text);
        $message = preg_replace('/(^|\r\n)\./', '$1..', $message) ?? $message;
        smtp_write_all($socket, $message . "\r\n.\r\n");
        smtp_expect($socket, [250]);
        smtp_command($socket, 'QUIT', [221]);
    } finally {
        fclose($socket);
    }
}

function smtp_command($socket, string $command, array $expected): string
{
    smtp_write_all($socket, $command . "\r\n");
    return smtp_expect($socket, $expected);
}

function smtp_write_all($socket, string $data): void
{
    $offset = 0;
    $length = strlen($data);
    while ($offset < $length) {
        $written = fwrite($socket, substr($data, $offset));
        if ($written === false || $written === 0) {
            throw new RuntimeException('Could not write to the email provider.');
        }
        $offset += $written;
    }
}

function smtp_expect($socket, array $expected): string
{
    $response = '';
    do {
        $line = fgets($socket, 515);
        if ($line === false) {
            throw new RuntimeException('Email provider closed the connection unexpectedly.');
        }
        $response .= $line;
    } while (isset($line[3]) && $line[3] === '-');

    if (!preg_match('/^(\d{3})[ -]/', $response, $matches)) {
        throw new RuntimeException('Email provider returned an invalid response: ' . trim($response));
    }
    $code = (int)$matches[1];
    if (!in_array($code, $expected, true)) {
        throw new RuntimeException('Email provider rejected the request: ' . trim($response));
    }
    return $response;
}

function smtp_format_from(string $from): string
{
    $from = trim(preg_replace('/[\r\n]+/', ' ', $from) ?? '');
    if (!preg_match('/^(.*?)\s*<([^<>]+)>$/', $from, $matches)) {
        return $from;
    }

    $name = trim($matches[1], " \t\"'");
    if (preg_match('/[^\x20-\x7E]/', $name)) {
        $name = '=?UTF-8?B?' . base64_encode($name) . '?=';
    } elseif ($name !== '') {
        $name = '"' . addcslashes($name, "\\\"") . '"';
    }
    return ($name !== '' ? $name . ' ' : '') . '<' . trim($matches[2]) . '>';
}

function smtp_extract_address(string $from): string
{
    if (preg_match('/<([^<>]+)>/', $from, $matches)) {
        return $matches[1];
    }
    return $from;
}

function mail_sender_identity(): array
{
    $from = trim(preg_replace('/[\r\n]+/', ' ', env_value('MAIL_FROM', env_value('SMTP_USER', ''))) ?? '');
    if (preg_match('/^(.*?)\s*<([^<>]+)>$/u', $from, $matches)) {
        $name = trim($matches[1], " \t\"'");
        $email = trim($matches[2]);
    } else {
        $name = 'Hangout Hub';
        $email = $from;
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('MAIL_FROM must contain a valid sender email address.');
    }
    return ['name' => $name, 'email' => $email];
}

function brevo_send(string $to, string $subject, string $text): void
{
    $apiKey = env_value('BREVO_API_KEY');
    if (!$apiKey) {
        throw new RuntimeException('Brevo is selected, but BREVO_API_KEY is not configured.');
    }
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('The recipient email address is invalid.');
    }

    $sender = mail_sender_identity();
    $payload = json_encode([
        'sender' => $sender,
        'to' => [['email' => $to]],
        'subject' => preg_replace('/[\r\n]+/', ' ', $subject) ?? 'Hangout Hub',
        'textContent' => $text,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

    $context = stream_context_create(['http' => [
        'method' => 'POST',
        'header' => "api-key: " . $apiKey . "\r\nAccept: application/json\r\nContent-Type: application/json\r\n",
        'content' => $payload,
        'ignore_errors' => true,
        'follow_location' => 0,
        'timeout' => 15,
    ]]);

    set_error_handler(static function (int $severity, string $message): never {
        throw new ErrorException($message, 0, $severity);
    });
    try {
        $responseBody = file_get_contents('https://api.brevo.com/v3/smtp/email', false, $context);
    } catch (Throwable $error) {
        throw new RuntimeException('Could not connect to the Brevo email API: ' . $error->getMessage(), 0, $error);
    } finally {
        restore_error_handler();
    }

    $status = $http_response_header[0] ?? '';
    if ($responseBody === false || !preg_match('/\s(?:201|202)\s/', $status)) {
        $response = is_string($responseBody) ? json_decode($responseBody, true) : null;
        $reason = is_array($response) ? clean_text($response['message'] ?? $response['code'] ?? '', 300) : '';
        throw new RuntimeException(
            'Brevo rejected the email request' . ($status !== '' ? ' (' . trim($status) . ')' : '') .
            ($reason !== '' ? ': ' . $reason : '.')
        );
    }
}

function send_transactional_email(string $to, string $subject, string $text): void
{
    $provider = strtolower(trim(env_value('MAIL_PROVIDER', 'smtp')));
    if ($provider === 'brevo') {
        brevo_send($to, $subject, $text);
        return;
    }
    if ($provider !== 'smtp') {
        throw new RuntimeException('MAIL_PROVIDER must be smtp or brevo.');
    }
    smtp_send($to, $subject, $text);
}

function send_otp(string $channel, string $target, string $code, string $name): void
{
    $expiry = 10;
    if ($channel === 'WHATSAPP') {
        $sid = env_value('TWILIO_ACCOUNT_SID');
        $token = env_value('TWILIO_AUTH_TOKEN');
        $from = env_value('TWILIO_WHATSAPP_FROM');
        if (!$sid || !$token || !$from) {
            throw new RuntimeException('WhatsApp provider is not configured.');
        }

        $fields = http_build_query([
            'From' => $from,
            'To' => 'whatsapp:' . $target,
            'Body' => 'Your Hangout Hub code is ' . $code . '. It expires in ' . $expiry . ' minutes.',
        ]);
        $context = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => "Authorization: Basic " . base64_encode($sid . ':' . $token) . "\r\nContent-Type: application/x-www-form-urlencoded\r\n",
            'content' => $fields,
            'ignore_errors' => true,
            'timeout' => 10,
        ]]);
        $result = file_get_contents('https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode($sid) . '/Messages.json', false, $context);
        $status = $http_response_header[0] ?? '';
        if ($result === false || !preg_match('/\s2\d\d\s/', $status)) {
            throw new RuntimeException('WhatsApp provider could not deliver the code.');
        }
        return;
    }

    send_transactional_email(
        $target,
        'Your Hangout Hub verification code',
        'Hi ' . $name . ",\n\nYour Hangout Hub code is " . $code . "\nIt expires in " . $expiry . " minutes.\n\nIf you did not request it, ignore this email."
    );
}

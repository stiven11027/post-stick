<?php

function gmail_send_email(string $to, string $subject, string $html): bool
{
    $user = trim((string)getenv('GMAIL_USER'));
    // Google muestra las contraseñas de aplicación agrupadas con espacios.
    // SMTP espera la clave continua, sin separadores.
    $password = preg_replace('/\s+/', '', (string)getenv('GMAIL_APP_PASSWORD'));
    $from = trim((string)(getenv('GMAIL_FROM') ?: $user));
    if ($user === '' || $password === '' || !filter_var($to, FILTER_VALIDATE_EMAIL) || $from === '') {
        return false;
    }

    $socket = null;
    $smtpTlsImplicit = false;
    $connectionErrors = [];
    foreach ([
        ['ssl://smtp.gmail.com:465', true],
        ['tcp://smtp.gmail.com:587', false],
    ] as [$endpoint, $implicitTls]) {
        $errno = 0;
        $error = '';
        $candidate = @stream_socket_client($endpoint, $errno, $error, 8);
        if ($candidate) {
            $socket = $candidate;
            $smtpTlsImplicit = $implicitTls;
            break;
        }
        $connectionErrors[] = $endpoint . ' (' . $errno . ' ' . $error . ')';
    }
    if (!$socket) {
        error_log('Gmail SMTP connection failed: ' . implode('; ', $connectionErrors));
        return false;
    }
    stream_set_timeout($socket, 15);

    $read = static function () use ($socket): string {
        $response = '';
        while (($line = fgets($socket)) !== false) {
            $response .= $line;
            if (isset($line[3]) && $line[3] === ' ') break;
        }
        return $response;
    };
    $write = static function (string $command) use ($socket): void {
        fwrite($socket, $command . "\r\n");
    };
    $expect = static function (string $response, array $codes): bool {
        foreach ($codes as $code) {
            if (str_starts_with($response, (string)$code)) return true;
        }
        return false;
    };

    try {
        if (!$expect($read(), [220])) throw new RuntimeException('SMTP greeting failed');
        $write('EHLO post-stick.local');
        if (!$expect($read(), [250])) throw new RuntimeException('SMTP EHLO failed');
        if (!$smtpTlsImplicit) {
            $write('STARTTLS');
            if (!$expect($read(), [220]) || !stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('SMTP TLS negotiation failed');
            }
        }
        $write('EHLO post-stick.local');
        if (!$expect($read(), [250])) throw new RuntimeException('SMTP EHLO after TLS failed');
        $write('AUTH LOGIN');
        if (!$expect($read(), [334])) throw new RuntimeException('SMTP auth challenge failed');
        $write(base64_encode($user));
        if (!$expect($read(), [334])) throw new RuntimeException('SMTP user rejected');
        $write(base64_encode($password));
        if (!$expect($read(), [235])) throw new RuntimeException('SMTP password rejected');
        $write('MAIL FROM:<' . $user . '>');
        if (!$expect($read(), [250])) throw new RuntimeException('SMTP sender rejected');
        $write('RCPT TO:<' . $to . '>');
        if (!$expect($read(), [250, 251])) throw new RuntimeException('SMTP recipient rejected');
        $write('DATA');
        if (!$expect($read(), [354])) throw new RuntimeException('SMTP data rejected');

        $safeSubject = str_replace(["\r", "\n"], '', $subject);
        $safeFrom = str_replace(["\r", "\n"], '', $from);
        $message = 'From: ' . $safeFrom . "\r\n"
            . 'To: ' . $to . "\r\n"
            . 'Subject: =?UTF-8?B?' . base64_encode($safeSubject) . "?=\r\n"
            . "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\n\r\n"
            . preg_replace('/^\./m', '..', $html) . "\r\n.";
        fwrite($socket, $message . "\r\n");
        if (!$expect($read(), [250])) throw new RuntimeException('SMTP message rejected');
        $write('QUIT');
        $read();
        fclose($socket);
        return true;
    } catch (Throwable $error) {
        fclose($socket);
        error_log('Gmail SMTP delivery failed: ' . $error->getMessage());
        return false;
    }
}

function resend_send_email(string $to, string $subject, string $html, ?string $idempotencyKey = null): bool
{
    if (getenv('GMAIL_USER') && getenv('GMAIL_APP_PASSWORD')) {
        if (gmail_send_email($to, $subject, $html)) return true;
        // Si SMTP falla temporalmente y Resend está configurado, intenta el
        // proveedor alternativo sin bloquear la operación principal.
    }
    $apiKey = trim((string)getenv('RESEND_API_KEY'));
    if ($apiKey === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $from = trim((string)(getenv('MAIL_FROM') ?: 'Post Stick <onboarding@resend.dev>'));
    $payload = json_encode([
        'from' => $from,
        'to' => [$to],
        'subject' => $subject,
        'html' => $html,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $headers = [
        'Authorization: Bearer ' . $apiKey,
        'Content-Type: application/json',
    ];
    if ($idempotencyKey) {
        $headers[] = 'Idempotency-Key: ' . $idempotencyKey;
    }

    $curl = curl_init('https://api.resend.com/emails');
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_TIMEOUT => 10,
    ]);
    $response = curl_exec($curl);
    $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $error = curl_error($curl);
    curl_close($curl);

    if ($status < 200 || $status >= 300) {
        error_log('Resend error: HTTP ' . $status . ' ' . ($error ?: (string)$response));
        return false;
    }
    return true;
}

function resend_order_email(string $email, string $name, string $number, string $status, string $kind = 'invoice'): bool
{
    $site = rtrim((string)(getenv('SITE_URL') ?: 'http://localhost/post-stick'), '/');
    $safeName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
    $safeNumber = htmlspecialchars($number, ENT_QUOTES, 'UTF-8');
    $safeStatus = htmlspecialchars($status, ENT_QUOTES, 'UTF-8');
    $tracking = $site . '/pedido-confirmado.php?pedido=' . rawurlencode($number);
    $invoice = $site . '/factura.php?pedido=' . rawurlencode($number);
    $isInvoice = $kind === 'invoice';
    $subject = $isInvoice ? 'Factura de tu pedido ' . $number : 'Actualización de tu pedido ' . $number;
    $title = $isInvoice ? '¡Pedido recibido!' : 'Estado actualizado';
    $message = $isInvoice
        ? 'Recibimos tu pedido correctamente. Puedes consultar la factura y el seguimiento en estos enlaces:'
        : 'El estado de tu pedido cambió. Consulta el seguimiento actualizado aquí:';
    $html = '<div style="font-family:Arial,sans-serif;color:#351b20;max-width:620px;margin:auto">'
        . '<h1 style="color:#d71942">🍓 Post Stick</h1>'
        . '<h2>' . $title . '</h2>'
        . '<p>Hola ' . $safeName . ',</p>'
        . '<p>' . $message . '</p>'
        . '<p><strong>Pedido:</strong> #' . $safeNumber . '<br><strong>Estado:</strong> ' . $safeStatus . '</p>'
        . '<p><a href="' . htmlspecialchars($tracking, ENT_QUOTES, 'UTF-8') . '" style="background:#d71942;color:#fff;padding:12px 18px;border-radius:24px;text-decoration:none">Ver seguimiento</a></p>'
        . ($isInvoice ? '<p><a href="' . htmlspecialchars($invoice, ENT_QUOTES, 'UTF-8') . '">Ver factura digital</a></p>' : '')
        . '<p>Gracias por elegir Post Stick.</p></div>';
    return resend_send_email($email, $subject, $html, 'pedido-' . $number . '-' . ($isInvoice ? 'factura' : strtolower(str_replace(' ', '-', $status))));
}

function resend_replacement_email(string $email, string $name, string $number, string $status): bool
{
    $site = rtrim((string)(getenv('SITE_URL') ?: 'http://localhost/post-stick'), '/');
    $tracking = $site . '/pedido-confirmado.php?pedido=' . rawurlencode($number);
    $safeName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
    $safeNumber = htmlspecialchars($number, ENT_QUOTES, 'UTF-8');
    $safeStatus = htmlspecialchars($status, ENT_QUOTES, 'UTF-8');
    $html = '<div style="font-family:Arial,sans-serif;color:#351b20;max-width:620px;margin:auto">'
        . '<h1 style="color:#d71942">🍓 Post Stick</h1><h2>Actualización de tu pedido</h2>'
        . '<p>Hola ' . $safeName . ', necesitamos tu respuesta sobre un reemplazo para el pedido <strong>#' . $safeNumber . '</strong>.</p>'
        . '<p><strong>Estado:</strong> ' . $safeStatus . '</p>'
        . '<p><a href="' . htmlspecialchars($tracking, ENT_QUOTES, 'UTF-8') . '" style="background:#d71942;color:#fff;padding:12px 18px;border-radius:24px;text-decoration:none">Revisar pedido</a></p></div>';
    return resend_send_email($email, 'Reemplazo pendiente en tu pedido ' . $number, $html, 'reemplazo-' . $number . '-' . strtolower($status));
}

/** Envía una notificación sin permitir que un fallo de correo bloquee la operación. */
function notificar_pedido_por_email(array $pedido, string $estado, string $tipo = 'status'): void
{
    $recipients = [];
    foreach ([(string)($pedido['email_cliente'] ?? ''), (string)getenv('GMAIL_TO')] as $configured) {
        foreach (preg_split('/[,;\s]+/', $configured, -1, PREG_SPLIT_NO_EMPTY) as $email) {
            $email = trim($email);
            if (filter_var($email, FILTER_VALIDATE_EMAIL) && !in_array(strtolower($email), array_map('strtolower', $recipients), true)) {
                $recipients[] = $email;
            }
        }
    }
    if (!$recipients) {
        error_log('Correo omitido: no hay destinatarios válidos para el pedido ' . (string)($pedido['numero_pedido'] ?? ''));
        return;
    }

    $sent = 0;
    foreach ($recipients as $email) {
        $ok = $tipo === 'invoice'
            ? resend_order_email($email, (string)($pedido['nombre_cliente'] ?? 'Cliente'), (string)($pedido['numero_pedido'] ?? ''), $estado, 'invoice')
            : resend_order_email($email, (string)($pedido['nombre_cliente'] ?? 'Cliente'), (string)($pedido['numero_pedido'] ?? ''), $estado, 'status');
        if ($ok) $sent++;
    }
    if ($sent < count($recipients)) {
        error_log('Correo de pedido parcialmente entregado: ' . $sent . '/' . count($recipients) . ' destinatarios, pedido ' . (string)($pedido['numero_pedido'] ?? ''));
    }
}

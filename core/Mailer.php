<?php
declare(strict_types=1);

require_once CONFIG_PATH . '/config.php';

class Mailer
{
    /**
     * Send a high-risk batch summary email to the pharmacy owner using Gmail SMTP (STARTTLS on port 587).
     *
     * @param string $toEmail
     * @param array  $batches
     * @return array{success: bool, message: string}
     */
    public static function sendHighRiskAlert(string $toEmail, array $batches): array
    {
        if (!MAIL_ENABLED) {
            return ['success' => false, 'message' => 'Email alerts are disabled in configuration.'];
        }

        $toEmail = trim($toEmail);
        if ($toEmail === '' || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Invalid or missing recipient email address (set in Account Settings or .env).'];
        }

        $smtpHost = trim(SMTP_HOST);
        $smtpPort = SMTP_PORT > 0 ? SMTP_PORT : 587;
        $smtpUser = trim(SMTP_USER);
        $smtpPass = SMTP_PASS;

        if ($smtpHost === '' || $smtpUser === '' || $smtpPass === '') {
            return ['success' => false, 'message' => 'SMTP credentials (SMTP_USER / SMTP_PASS) are not configured in .env.'];
        }

        $count = count($batches);
        if ($count === 0) {
            $subject = 'PillPoint Inventory Status Summary: All Clear (0 At-Risk Batches)';
            $body = self::buildAllClearBody();
        } else {
            $subject = "PillPoint Alert: {$count} Expiring / At-Risk Batch" . ($count === 1 ? '' : 'es');
            $body = self::buildPlainTextBody($batches);
        }

        return self::sendSmtp($smtpHost, $smtpPort, $smtpUser, $smtpPass, $smtpUser, $toEmail, $subject, $body);
    }

    /**
     * Build a clean plain-text All-Clear summary email when 0 batches are flagged.
     */
    private static function buildAllClearBody(): string
    {
        $lines = [
            'PillPoint Pharmacy - Inventory Status Summary',
            'Date: ' . date('Y-m-d H:i:s'),
            str_repeat('-', 60),
            'All Clear: 0 active batches were flagged as High Risk, Medium Risk, or expiring within 60 days.',
            '',
            'No immediate expiry action is required at this time.',
            str_repeat('-', 60),
            'This notification was sent by PillPoint Pharmacy Management System.',
        ];

        return implode("\r\n", $lines);
    }

    /**
     * Build a clean plain-text summary email body.
     */
    private static function buildPlainTextBody(array $batches): string
    {
        $lines = [
            'PillPoint Pharmacy - Expiry & Risk Alert',
            'Date: ' . date('Y-m-d H:i:s'),
            str_repeat('-', 60),
            'The following active medicine batches were flagged as High/Medium Risk or expiring within 60 days:',
            '',
        ];

        foreach ($batches as $index => $b) {
            $num = $index + 1;
            $name = $b['product_name'] ?? 'Unknown Medicine';
            $code = $b['batch_number'] ?? '-';
            $tier = $b['risk_tier'] ?? 'High';
            $stock = (int)($b['current_stock'] ?? 0);
            $expiry = $b['expiry_date'] ?? '-';
            $action = $b['ai_recommendation'] ?? ($b['recommendation'] ?? 'Prioritize sale or review stock.');

            $lines[] = "{$num}. Medicine: {$name} [{$tier} Risk]";
            $lines[] = "   Batch Code: {$code}";
            $lines[] = "   Remaining Stock: {$stock} units";
            $lines[] = "   Expiry Date: {$expiry}";
            $lines[] = "   Recommended Action: {$action}";
            $lines[] = '';
        }

        $lines[] = str_repeat('-', 60);
        $lines[] = 'This automated alert was sent by PillPoint Pharmacy Management System.';

        return implode("\r\n", $lines);
    }

    /**
     * Send a low-stock reorder alert (or All Clear summary) email using Gmail SMTP.
     */
    public static function sendLowStockAlert(string $toEmail, array $lowStockItems): array
    {
        if (!MAIL_ENABLED) {
            return ['success' => false, 'message' => 'Email alerts are disabled in configuration.'];
        }

        $toEmail = trim($toEmail);
        if ($toEmail === '' || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Invalid or missing recipient email address (set in Account Settings or .env).'];
        }

        $smtpHost = trim(SMTP_HOST);
        $smtpPort = SMTP_PORT > 0 ? SMTP_PORT : 587;
        $smtpUser = trim(SMTP_USER);
        $smtpPass = SMTP_PASS;

        if ($smtpHost === '' || $smtpUser === '' || $smtpPass === '') {
            return ['success' => false, 'message' => 'SMTP credentials (SMTP_USER / SMTP_PASS) are not configured in .env.'];
        }

        $count = count($lowStockItems);
        if ($count === 0) {
            $subject = 'PillPoint Stock Status Summary: Stock Levels Healthy (0 Low-Stock Items)';
            $body = self::buildLowStockAllClearBody();
        } else {
            $subject = "PillPoint Low-Stock Reorder Alert: {$count} Medicine" . ($count === 1 ? '' : 's') . ' Need Restocking';
            $body = self::buildLowStockBody($lowStockItems);
        }

        return self::sendSmtp($smtpHost, $smtpPort, $smtpUser, $smtpPass, $smtpUser, $toEmail, $subject, $body);
    }

    private static function buildLowStockAllClearBody(): string
    {
        $lines = [
            'PillPoint Pharmacy - Stock Levels Healthy',
            'Date: ' . date('Y-m-d H:i:s'),
            str_repeat('-', 60),
            'All Clear: 0 medicines are currently at or below their reorder threshold.',
            '',
            'No immediate restocking is required at this time.',
            str_repeat('-', 60),
            'This notification was sent by PillPoint Pharmacy Management System.',
        ];

        return implode("\r\n", $lines);
    }

    private static function buildLowStockBody(array $items): string
    {
        $lines = [
            'PillPoint Pharmacy - Low-Stock Reorder Alert',
            'Date: ' . date('Y-m-d H:i:s'),
            str_repeat('-', 60),
            'The following medicines are at or below their reorder threshold:',
            '',
        ];

        foreach ($items as $index => $item) {
            $num = $index + 1;
            $name = $item['product_name'] ?? 'Unknown Medicine';
            $generic = !empty($item['generic_name']) ? $item['generic_name'] : 'N/A';
            $stock = (int)($item['total_stock'] ?? 0);
            $threshold = (int)($item['reorder_threshold'] ?? 20);
            $status = ($stock <= 0) ? 'Out of Stock' : 'Low Stock';
            $guidance = $item['expiry_guidance'] ?? 'Reorder normally.';

            $lines[] = "{$num}. Medicine: {$name} [{$status}]";
            $lines[] = "   Generic Name: {$generic}";
            $lines[] = "   Current Stock: {$stock} units (Reorder Threshold: {$threshold})";
            $lines[] = "   Guidance: {$guidance}";
            $lines[] = '';
        }

        $lines[] = str_repeat('-', 60);
        $lines[] = 'This automated alert was sent by PillPoint Pharmacy Management System.';

        return implode("\r\n", $lines);
    }

    /**
     * Lightweight raw SMTP client supporting STARTTLS (port 587) and SSL (port 465).
     */
    private static function sendSmtp(
        string $host,
        int $port,
        string $username,
        string $password,
        string $fromEmail,
        string $toEmail,
        string $subject,
        string $body
    ): array {
        $scheme = ($port === 465) ? 'ssl://' : 'tcp://';
        $errno = 0;
        $errstr = '';

        $context = stream_context_create([
            'ssl' => [
                'verify_peer'       => true,
                'verify_peer_name'  => true,
                'allow_self_signed' => false,
            ]
        ]);

        $socket = @stream_socket_client(
            "{$scheme}{$host}:{$port}",
            $errno,
            $errstr,
            12,
            STREAM_CLIENT_CONNECT,
            $context
        );

        if (!$socket) {
            return ['success' => false, 'message' => "SMTP connection failed ({$errno}): {$errstr}"];
        }

        stream_set_timeout($socket, 12);

        try {
            self::expectCode($socket, [220]);

            $ehloHost = $_SERVER['SERVER_NAME'] ?? 'localhost';
            self::sendCommand($socket, "EHLO {$ehloHost}", [250]);

            if ($port !== 465) {
                self::sendCommand($socket, 'STARTTLS', [220]);
                $cryptoOk = @stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
                if (!$cryptoOk) {
                    throw new RuntimeException('Failed to enable STARTTLS encryption.');
                }
                self::sendCommand($socket, "EHLO {$ehloHost}", [250]);
            }

            self::sendCommand($socket, 'AUTH LOGIN', [334]);
            self::sendCommand($socket, base64_encode($username), [334]);
            self::sendCommand($socket, base64_encode($password), [235]);

            self::sendCommand($socket, "MAIL FROM:<{$fromEmail}>", [250]);
            self::sendCommand($socket, "RCPT TO:<{$toEmail}>", [250, 251]);
            self::sendCommand($socket, 'DATA', [354]);

            $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
            $headers = [
                'Date: ' . date('r'),
                "From: PillPoint Pharmacy <{$fromEmail}>",
                "To: <{$toEmail}>",
                "Subject: {$encodedSubject}",
                'MIME-Version: 1.0',
                'Content-Type: text/plain; charset=UTF-8',
                'Content-Transfer-Encoding: 8bit',
            ];

            // Normalize line endings and dot-stuff lines starting with '.'
            $normalizedBody = str_replace(["\r\n", "\r"], "\n", $body);
            $bodyLines = explode("\n", $normalizedBody);
            foreach ($bodyLines as &$line) {
                if (str_starts_with($line, '.')) {
                    $line = '.' . $line;
                }
            }
            unset($line);

            $payload = implode("\r\n", $headers) . "\r\n\r\n" . implode("\r\n", $bodyLines) . "\r\n.";
            self::sendCommand($socket, $payload, [250]);

            @fwrite($socket, "QUIT\r\n");
            @fclose($socket);

            return ['success' => true, 'message' => 'Email sent successfully.'];
        } catch (Throwable $e) {
            @fclose($socket);
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    private static function sendCommand($socket, string $command, array $expectedCodes): string
    {
        $written = @fwrite($socket, $command . "\r\n");
        if ($written === false) {
            throw new RuntimeException('Failed writing to SMTP socket.');
        }
        return self::expectCode($socket, $expectedCodes);
    }

    private static function expectCode($socket, array $expectedCodes): string
    {
        $response = '';
        while (($line = fgets($socket, 515)) !== false) {
            $response .= $line;
            if (strlen($line) < 4 || $line[3] !== '-') {
                break;
            }
        }

        if ($response === '') {
            throw new RuntimeException('Empty response from SMTP server.');
        }

        $code = (int)substr($response, 0, 3);
        if (!in_array($code, $expectedCodes, true)) {
            $clean = trim($response);
            throw new RuntimeException("SMTP error ({$code}): {$clean}");
        }

        return $response;
    }
}

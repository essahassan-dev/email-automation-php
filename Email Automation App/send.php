<?php
require_once 'config.php';
require_once 'db.php';

header('Content-Type: application/json');
set_time_limit(0); // no timeout for bulk sending

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
    exit;
}

$action = $_POST['action'] ?? 'send';

// ── Step 1: Create queue job ──────────────────────────────────────────────────
if ($action === 'send') {
    $subject  = trim($_POST['subject'] ?? '');
    $body     = trim($_POST['body'] ?? '');
    $selected = $_POST['clients'] ?? [];

    if (!$subject || !$body) {
        echo json_encode(['success' => false, 'message' => 'Subject and body are required.']);
        exit;
    }

    $clients = getClients();
    if (!empty($selected) && $selected[0] !== 'all') {
        $clients = array_filter($clients, fn($c) => in_array((string)$c['id'], array_map('strval', $selected)));
    }

    if (empty($clients)) {
        echo json_encode(['success' => false, 'message' => 'No clients selected.']);
        exit;
    }

    $jobId = uniqid('job_', true);
    $clientIds = array_column(array_values($clients), 'id');
    createQueue($jobId, $clientIds, $subject, $body);

    echo json_encode([
        'success'  => true,
        'queued'   => true,
        'job_id'   => $jobId,
        'total'    => count($clientIds),
        'message'  => 'Queue created. Starting to send...',
    ]);
    exit;
}

// ── Step 2: Process a batch ───────────────────────────────────────────────────
if ($action === 'process') {
    $jobId = trim($_POST['job_id'] ?? '');
    if (!$jobId) {
        echo json_encode(['success' => false, 'message' => 'Missing job_id']);
        exit;
    }

    $batch = getPendingBatch($jobId, BATCH_SIZE);

    if (empty($batch)) {
        // All done — finalize
        $progress = getQueueProgress($jobId);
        $status   = $progress['failed'] === 0 ? 'success' : ($progress['sent'] > 0 ? 'partial' : 'failed');

        // Get subject from queue (already processed rows)
        $db   = getDB();
        $stmt = $db->prepare("SELECT subject FROM email_queue WHERE job_id = ? LIMIT 1");
        $stmt->execute([$jobId]);
        $subject = $stmt->fetchColumn() ?: 'Campaign';

        logEmail($subject, $progress['sent'], $status);
        cleanQueue($jobId);

        echo json_encode([
            'success'  => true,
            'done'     => true,
            'sent'     => $progress['sent'],
            'failed'   => $progress['failed'],
            'errors'   => $progress['errors'],
            'message'  => "Done! Sent: {$progress['sent']}, Failed: {$progress['failed']}",
        ]);
        exit;
    }

    $sentIds = [];
    foreach ($batch as $item) {
        $personalizedBody = str_replace('{name}', htmlspecialchars($item['name']), $item['body']);
        $result = sendMail($item['email'], $item['name'], $item['subject'], $personalizedBody);
        if ($result === true) {
            markQueueItem((int)$item['queue_id'], 'sent');
            $sentIds[] = (int)$item['id'];
        } else {
            markQueueItem((int)$item['queue_id'], 'failed', $item['email'] . ': ' . $result);
        }
    }

    if (!empty($sentIds)) markEmailed($sentIds);

    $progress = getQueueProgress($jobId);

    echo json_encode([
        'success'    => true,
        'done'       => false,
        'sent'       => $progress['sent'],
        'failed'     => $progress['failed'],
        'total'      => $progress['total'],
        'remaining'  => $progress['total'] - $progress['sent'] - $progress['failed'],
        'message'    => "Sent: {$progress['sent']} / {$progress['total']}",
    ]);
    exit;
}

echo json_encode(['success' => false, 'message' => 'Unknown action']);

// ── Helpers ───────────────────────────────────────────────────────────────────
function readSmtp($socket): string {
    $data = '';
    while ($line = fgets($socket, 512)) {
        $data .= $line;
        if (strlen($line) < 4 || $line[3] !== '-') break;
    }
    return $data;
}

// ── Mailer ────────────────────────────────────────────────────────────────────
function sendMail(string $to, string $toName, string $subject, string $body): bool|string {
    $host     = SMTP_HOST;
    $port     = SMTP_PORT;
    $user     = SMTP_USER;
    $pass     = SMTP_PASS;
    $from     = SMTP_USER;
    $fromName = SMTP_FROM_NAME;

    $socket = @fsockopen("tcp://$host", $port, $errno, $errstr, 15);
    if (!$socket) return "Connection failed: $errstr";

    stream_set_timeout($socket, 15);

    $read = readSmtp($socket);
    if (substr($read, 0, 3) !== '220') { fclose($socket); return "SMTP greeting failed"; }

    fwrite($socket, "EHLO localhost\r\n");
    $resp = readSmtp($socket);
    if (substr($resp, 0, 3) !== '250') { fclose($socket); return "EHLO failed"; }

    fwrite($socket, "STARTTLS\r\n");
    $resp = readSmtp($socket);
    if (substr($resp, 0, 3) !== '220') { fclose($socket); return "STARTTLS failed"; }

    stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);

    $authSteps = [
        ["EHLO localhost\r\n",             '250'],
        ["AUTH LOGIN\r\n",                 '334'],
        [base64_encode($user) . "\r\n",    '334'],
        [base64_encode($pass) . "\r\n",    '235'],
        ["MAIL FROM:<$from>\r\n",          '250'],
        ["RCPT TO:<$to>\r\n",              '250'],
        ["DATA\r\n",                       '354'],
    ];

    foreach ($authSteps as [$cmd, $expect]) {
        fwrite($socket, $cmd);
        $resp = readSmtp($socket);
        if (substr($resp, 0, 3) !== $expect) {
            fclose($socket);
            return "Auth step failed: $cmd => $resp";
        }
    }

    $boundary = md5(uniqid());
    $headers  = "From: =?UTF-8?B?" . base64_encode($fromName) . "?= <$from>\r\n"
              . "To: =?UTF-8?B?" . base64_encode($toName) . "?= <$to>\r\n"
              . "Subject: =?UTF-8?B?" . base64_encode($subject) . "?=\r\n"
              . "MIME-Version: 1.0\r\n"
              . "Content-Type: multipart/alternative; boundary=\"$boundary\"\r\n"
              . "Date: " . date('r') . "\r\n";

    $htmlBody = nl2br(htmlspecialchars($body));
    $message  = $headers . "\r\n"
              . "--$boundary\r\n"
              . "Content-Type: text/plain; charset=UTF-8\r\n\r\n"
              . $body . "\r\n"
              . "--$boundary\r\n"
              . "Content-Type: text/html; charset=UTF-8\r\n\r\n"
              . "<html><body style='font-family:sans-serif;line-height:1.6'>$htmlBody</body></html>\r\n"
              . "--$boundary--\r\n"
              . "\r\n.\r\n";

    fwrite($socket, $message);
    $resp = fgets($socket, 512);
    if (substr($resp, 0, 3) !== '250') { fclose($socket); return "Message rejected: $resp"; }

    fwrite($socket, "QUIT\r\n");
    fclose($socket);
    return true;
}

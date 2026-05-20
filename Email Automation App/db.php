<?php
require_once 'config.php';

function getDB(): PDO {
    $db = new PDO('sqlite:' . DB_FILE);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->exec("CREATE TABLE IF NOT EXISTS clients (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        email TEXT NOT NULL UNIQUE,
        emailed INTEGER DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )");
    // Add emailed column if it doesn't exist (for existing databases)
    try { $db->exec("ALTER TABLE clients ADD COLUMN emailed INTEGER DEFAULT 0"); } catch (Exception $e) {}
    $db->exec("CREATE TABLE IF NOT EXISTS email_logs (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        subject TEXT,
        recipients INTEGER,
        sent_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        status TEXT
    )");
    $db->exec("CREATE TABLE IF NOT EXISTS email_queue (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        job_id TEXT NOT NULL,
        client_id INTEGER NOT NULL,
        subject TEXT NOT NULL,
        body TEXT NOT NULL,
        status TEXT DEFAULT 'pending',
        error TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )");
    return $db;
}

function getClients(): array {
    return getDB()->query("SELECT * FROM clients ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
}

function addClient(string $name, string $email): bool {
    try {
        $stmt = getDB()->prepare("INSERT INTO clients (name, email) VALUES (?, ?)");
        return $stmt->execute([$name, $email]);
    } catch (Exception $e) {
        return false;
    }
}

function deleteClient(int $id): void {
    $stmt = getDB()->prepare("DELETE FROM clients WHERE id = ?");
    $stmt->execute([$id]);
}

function logEmail(string $subject, int $recipients, string $status): void {
    $stmt = getDB()->prepare("INSERT INTO email_logs (subject, recipients, status) VALUES (?, ?, ?)");
    $stmt->execute([$subject, $recipients, $status]);
}

function markEmailed(array $ids): void {
    if (empty($ids)) return;
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = getDB()->prepare("UPDATE clients SET emailed = 1 WHERE id IN ($placeholders)");
    $stmt->execute($ids);
}

function getClientStats(): array {
    $db = getDB();
    return $db->query("
        SELECT c.id, c.name, c.email, c.created_at,
               c.emailed AS sent_count,
               NULL AS last_sent
        FROM clients c
        ORDER BY c.name
    ")->fetchAll(PDO::FETCH_ASSOC);
}

// ── Queue functions ───────────────────────────────────────────────────────────
function createQueue(string $jobId, array $clientIds, string $subject, string $body): void {
    $db = getDB();
    $stmt = $db->prepare("INSERT INTO email_queue (job_id, client_id, subject, body) VALUES (?, ?, ?, ?)");
    foreach ($clientIds as $id) {
        $stmt->execute([$jobId, $id, $subject, $body]);
    }
}

function getQueueProgress(string $jobId): array {
    $db = getDB();
    $total   = $db->prepare("SELECT COUNT(*) FROM email_queue WHERE job_id = ?");
    $total->execute([$jobId]);
    $sent    = $db->prepare("SELECT COUNT(*) FROM email_queue WHERE job_id = ? AND status = 'sent'");
    $sent->execute([$jobId]);
    $failed  = $db->prepare("SELECT COUNT(*) FROM email_queue WHERE job_id = ? AND status = 'failed'");
    $failed->execute([$jobId]);
    $errors  = $db->prepare("SELECT error FROM email_queue WHERE job_id = ? AND status = 'failed'");
    $errors->execute([$jobId]);
    return [
        'total'   => (int)$total->fetchColumn(),
        'sent'    => (int)$sent->fetchColumn(),
        'failed'  => (int)$failed->fetchColumn(),
        'errors'  => array_column($errors->fetchAll(PDO::FETCH_ASSOC), 'error'),
    ];
}

function getPendingBatch(string $jobId, int $limit): array {
    $db = getDB();
    $stmt = $db->prepare("
        SELECT q.id as queue_id, q.subject, q.body, c.id, c.name, c.email
        FROM email_queue q
        JOIN clients c ON c.id = q.client_id
        WHERE q.job_id = ? AND q.status = 'pending'
        LIMIT ?
    ");
    $stmt->execute([$jobId, $limit]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function markQueueItem(int $queueId, string $status, string $error = ''): void {
    $db = getDB();
    $stmt = $db->prepare("UPDATE email_queue SET status = ?, error = ? WHERE id = ?");
    $stmt->execute([$status, $error, $queueId]);
}

function cleanQueue(string $jobId): void {
    $db = getDB();
    $stmt = $db->prepare("DELETE FROM email_queue WHERE job_id = ?");
    $stmt->execute([$jobId]);
}

function getLogs(): array {
    return getDB()->query("SELECT * FROM email_logs ORDER BY sent_at DESC LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);
}

function deleteLog(int $id): void {
    $stmt = getDB()->prepare("DELETE FROM email_logs WHERE id = ?");
    $stmt->execute([$id]);
}

function clearAllLogs(): void {
    getDB()->exec("DELETE FROM email_logs");
}

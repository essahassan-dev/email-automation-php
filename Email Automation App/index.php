<?php
require_once 'db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['delete_log'])) {
        deleteLog((int)$_POST['log_id']);
    } elseif (isset($_POST['clear_logs'])) {
        clearAllLogs();
    }
    header('Location: index.php');
    exit;
}

$clients   = getClients();
$logs      = getLogs();
$total     = count($clients);
$totalSent = array_sum(array_column($logs, 'recipients'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Dashboard – Email Automation</title>
<link rel="stylesheet" href="style.css">
</head>
<body>
<nav>
  <span class="brand">📧 EmailBlast</span>
  <a href="index.php" class="active">Dashboard</a>
  <a href="clients.php">Clients</a>
  <a href="compose.php">Compose</a>
  <a href="tracking.php">Tracking</a>
</nav>
<div class="container">

  <div class="stats">
    <div class="stat-card"><div class="num"><?= $total ?></div><div class="lbl">Total Clients</div></div>
    <div class="stat-card"><div class="num"><?= count($logs) ?></div><div class="lbl">Campaigns Sent</div></div>
    <div class="stat-card"><div class="num"><?= $totalSent ?></div><div class="lbl">Emails Delivered</div></div>
  </div>

  <div class="card">
    <h2>Quick Actions</h2>
    <div style="display:flex;gap:12px;flex-wrap:wrap">
      <a href="compose.php" class="btn btn-primary">✉️ Send New Campaign</a>
      <a href="clients.php" class="btn btn-primary" style="background:#34a853">👤 Manage Clients</a>
    </div>
  </div>

  <div class="card">
    <h2>Recent Campaigns</h2>
    <?php if (empty($logs)): ?>
      <p style="color:#888;font-size:14px">No campaigns sent yet.</p>
    <?php else: ?>
    <div style="display:flex;justify-content:flex-end;margin-bottom:12px">
      <form method="POST" onsubmit="return confirm('Clear all campaign history?')">
        <button name="clear_logs" class="btn btn-danger btn-sm" type="submit">🗑 Clear All</button>
      </form>
    </div>
    <table>
      <thead><tr><th>Subject</th><th>Recipients</th><th>Status</th><th>Date</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($logs as $log): ?>
        <tr>
          <td><?= htmlspecialchars($log['subject']) ?></td>
          <td><?= $log['recipients'] ?></td>
          <td><span class="badge badge-<?= $log['status'] ?>"><?= ucfirst($log['status']) ?></span></td>
          <td><?= date('M j, Y H:i', strtotime($log['sent_at'])) ?></td>
          <td>
            <form method="POST" onsubmit="return confirm('Delete this record?')">
              <input type="hidden" name="log_id" value="<?= $log['id'] ?>">
              <button name="delete_log" class="btn btn-danger btn-sm" type="submit">Delete</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>

</div>
</body>
</html>

<?php
require_once 'db.php';
$stats  = getClientStats();
$sent   = array_filter($stats, fn($c) => $c['sent_count'] > 0);
$unsent = array_filter($stats, fn($c) => $c['sent_count'] == 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Tracking – Email Automation</title>
<link rel="stylesheet" href="style.css">
</head>
<body>
<nav>
  <span class="brand">📧 EmailBlast</span>
  <a href="index.php">Dashboard</a>
  <a href="clients.php">Clients</a>
  <a href="compose.php">Compose</a>
  <a href="tracking.php" class="active">Tracking</a>
</nav>
<div class="container">

  <div class="stats">
    <div class="stat-card">
      <div class="num"><?= count($stats) ?></div>
      <div class="lbl">Total Clients</div>
    </div>
    <div class="stat-card" style="border-left-color:#28a745">
      <div class="num" style="color:#28a745"><?= count($sent) ?></div>
      <div class="lbl">Emailed</div>
    </div>
    <div class="stat-card" style="border-left-color:#ff4d4d">
      <div class="num" style="color:#ff4d4d"><?= count($unsent) ?></div>
      <div class="lbl">Never Emailed</div>
    </div>
  </div>

  <div class="card">
    <h2 style="color:#1a7a3c">✅ Clients Emailed (<?= count($sent) ?>)</h2>
    <?php if (empty($sent)): ?>
      <p style="color:#888;font-size:14px">No emails sent yet.</p>
    <?php else: ?>
    <table>
      <thead><tr><th>Name</th><th>Email</th><th>Status</th><th>Added On</th></tr></thead>
      <tbody>
        <?php foreach ($sent as $c): ?>
        <tr>
          <td><strong><?= htmlspecialchars($c['name']) ?></strong></td>
          <td style="color:#4f8ef7"><?= htmlspecialchars($c['email']) ?></td>
          <td><span class="badge badge-success">✔ Emailed</span></td>
          <td style="color:#aaa;font-size:13px"><?= date('M j, Y', strtotime($c['created_at'])) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>

  <div class="card">
    <h2 style="color:#c0392b">❌ Never Emailed (<?= count($unsent) ?>)</h2>
    <?php if (empty($unsent)): ?>
      <p style="color:#888;font-size:14px">🎉 All clients have been emailed!</p>
    <?php else: ?>
    <table>
      <thead><tr><th>Name</th><th>Email</th><th>Added On</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($unsent as $c): ?>
        <tr>
          <td><strong><?= htmlspecialchars($c['name']) ?></strong></td>
          <td style="color:#4f8ef7"><?= htmlspecialchars($c['email']) ?></td>
          <td style="color:#aaa;font-size:13px"><?= date('M j, Y', strtotime($c['created_at'])) ?></td>
          <td><a href="compose.php" class="btn btn-primary btn-sm">✉️ Send Now</a></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>

</div>
</body>
</html>

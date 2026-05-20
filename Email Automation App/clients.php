<?php
require_once 'db.php';

$message = '';
$msgType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        if ($_POST['action'] === 'add') {
            $name  = trim($_POST['name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            if ($name && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                if (addClient($name, $email)) {
                    $message = "Client \"$name\" added successfully.";
                    $msgType = 'success';
                } else {
                    $message = "Email already exists.";
                    $msgType = 'error';
                }
            } else {
                $message = "Please enter a valid name and email.";
                $msgType = 'error';
            }
        } elseif ($_POST['action'] === 'delete') {
            deleteClient((int)$_POST['id']);
            $message = "Client removed.";
            $msgType = 'success';
        }
    }
}

$clients = getClients();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Clients – Email Automation</title>
<link rel="stylesheet" href="style.css">
</head>
<body>
<nav>
  <span class="brand">📧Essa's Email Automation App</span>
  <a href="index.php">Dashboard</a>
  <a href="clients.php" class="active">Clients</a>
  <a href="compose.php">Compose</a>
  <a href="tracking.php">Tracking</a>
</nav>
<div class="container">

  <?php if ($message): ?>
    <div class="alert alert-<?= $msgType ?>"><?= htmlspecialchars($message) ?></div>
  <?php endif; ?>

  <div class="card">
    <h2>Add Client</h2>
    <form method="POST">
      <input type="hidden" name="action" value="add">
      <div class="row">
        <div class="field">
          <label>Full Name</label>
          <input type="text" name="name" placeholder="John Doe" required>
        </div>
        <div class="field">
          <label>Email Address</label>
          <input type="email" name="email" placeholder="john@example.com" required>
        </div>
        <div class="field" style="flex:0;align-self:flex-end">
          <button class="btn btn-primary" type="submit">Add Client</button>
        </div>
      </div>
    </form>
  </div>

  <div class="card">
    <h2>All Clients (<?= count($clients) ?>)</h2>
    <?php if (empty($clients)): ?>
      <p style="color:#888;font-size:14px">No clients yet. Add one above.</p>
    <?php else: ?>
    <table>
      <thead><tr><th>#</th><th>Name</th><th>Email</th><th>Added</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($clients as $i => $c): ?>
        <tr>
          <td><?= $i + 1 ?></td>
          <td><?= htmlspecialchars($c['name']) ?></td>
          <td><?= htmlspecialchars($c['email']) ?></td>
          <td><?= date('M j, Y', strtotime($c['created_at'])) ?></td>
          <td>
            <form method="POST" onsubmit="return confirm('Remove this client?')">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= $c['id'] ?>">
              <button class="btn btn-danger btn-sm" type="submit">Remove</button>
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

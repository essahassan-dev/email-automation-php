<?php
require_once 'db.php';
$clients = getClients();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Compose – Email Automation</title>
<link rel="stylesheet" href="style.css">
</head>
<body>
<nav>
  <span class="brand">📧 EmailBlast</span>
  <a href="index.php">Dashboard</a>
  <a href="clients.php">Clients</a>
  <a href="compose.php" class="active">Compose</a>
  <a href="tracking.php">Tracking</a>
</nav>
<div class="container">
  <div class="card">
    <h2>Compose & Send Email</h2>
    <?php if (empty($clients)): ?>
      <div class="alert alert-info">No clients found. <a href="clients.php">Add clients first →</a></div>
    <?php else: ?>
    <form id="composeForm">
      <div class="row">
        <div class="field" style="flex:2">
          <label>Subject</label>
          <input type="text" id="subject" placeholder="Your email subject" required>
        </div>
        <div class="field" style="flex:1">
          <label>Filter Recipients</label>
          <select id="recipientFilter" onchange="applyFilter()">
            <option value="all">All Clients</option>
            <option value="never">Never Emailed</option>
            <option value="emailed">Already Emailed</option>
          </select>
        </div>
      </div>
      <div class="row">
        <div class="field">
          <label>Recipients</label>
          <div class="select-all-row">
            <input type="checkbox" id="selectAll" checked>
            <label for="selectAll" style="margin:0;font-weight:600">Select All (<?= count($clients) ?> clients)</label>
          </div>
          <div class="client-list">
            <?php foreach ($clients as $c): ?>
            <label>
              <input type="checkbox" class="client-cb" value="<?= $c['id'] ?>" data-emailed="<?= $c['emailed'] ?? 0 ?>" checked>
              <?= htmlspecialchars($c['name']) ?> &lt;<?= htmlspecialchars($c['email']) ?>&gt;
              <?php if (!empty($c['emailed'])): ?><span class="badge-emailed">✔ Emailed</span><?php endif; ?>
            </label>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
      <div class="row">
        <div class="field">
          <label>Message Body</label>
          <textarea id="body" placeholder="Write your message here...&#10;&#10;Tip: use {name} to personalize." required></textarea>
          <p class="hint">Use <strong>{name}</strong> to insert each client's name automatically.</p>
        </div>
      </div>
      <button class="btn btn-primary" type="submit" id="sendBtn">Send Emails</button>
    </form>

    <!-- Progress UI -->
    <div id="progressBox" style="display:none;margin-top:20px">
      <div style="display:flex;justify-content:space-between;margin-bottom:6px">
        <span id="progressLabel" style="font-size:14px;font-weight:600;color:#555">Sending...</span>
        <span id="progressCount" style="font-size:13px;color:#888"></span>
      </div>
      <div style="background:#eee;border-radius:8px;height:14px;overflow:hidden">
        <div id="progressBar" style="height:100%;width:0%;background:#1a73e8;border-radius:8px;transition:width .4s ease"></div>
      </div>
    </div>

    <div id="sendStatus"></div>
    <?php endif; ?>
  </div>
</div>
<script>
const selectAll = document.getElementById('selectAll');
const cbs = () => document.querySelectorAll('.client-cb');

function applyFilter() {
  const filter = document.getElementById('recipientFilter').value;
  cbs().forEach(cb => {
    const emailed = cb.dataset.emailed === '1';
    if (filter === 'never')        cb.checked = !emailed;
    else if (filter === 'emailed') cb.checked = emailed;
    else                           cb.checked = true;
  });
  updateSelectAll();
}

function updateSelectAll() {
  selectAll.checked = [...cbs()].every(c => c.checked);
}

selectAll.addEventListener('change', () => cbs().forEach(cb => cb.checked = selectAll.checked));
cbs().forEach(cb => cb.addEventListener('change', updateSelectAll));

document.getElementById('composeForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const btn         = document.getElementById('sendBtn');
  const status      = document.getElementById('sendStatus');
  const progressBox = document.getElementById('progressBox');
  const progressBar = document.getElementById('progressBar');
  const progressLbl = document.getElementById('progressLabel');
  const progressCnt = document.getElementById('progressCount');
  const selected    = [...cbs()].filter(c => c.checked).map(c => c.value);

  if (!selected.length) {
    status.innerHTML = '<div class="alert alert-error">Please select at least one recipient.</div>';
    return;
  }

  btn.disabled     = true;
  btn.innerHTML    = '<span class="spinner"></span>Queuing...';
  status.innerHTML = '';

  // Step 1: create queue
  const fd = new FormData();
  fd.append('action', 'send');
  fd.append('subject', document.getElementById('subject').value);
  fd.append('body', document.getElementById('body').value);
  selected.forEach(id => fd.append('clients[]', id));

  let jobId, total;
  try {
    const res  = await fetch('send.php', { method: 'POST', body: fd });
    const data = await res.json();
    if (!data.success) {
      status.innerHTML = `<div class="alert alert-error">${data.message}</div>`;
      btn.disabled = false; btn.innerHTML = 'Send Emails';
      return;
    }
    jobId = data.job_id;
    total = data.total;
  } catch {
    status.innerHTML = '<div class="alert alert-error">Unexpected error. Check server logs.</div>';
    btn.disabled = false; btn.innerHTML = 'Send Emails';
    return;
  }

  // Step 2: process batches with progress bar
  progressBox.style.display = 'block';
  btn.innerHTML = '<span class="spinner"></span>Sending...';

  const processBatch = async () => {
    const pfd = new FormData();
    pfd.append('action', 'process');
    pfd.append('job_id', jobId);

    try {
      const res  = await fetch('send.php', { method: 'POST', body: pfd });
      const data = await res.json();

      const sent    = data.sent    || 0;
      const failed  = data.failed  || 0;
      const done    = data.done    || false;
      const pct     = total > 0 ? Math.round(((sent + failed) / total) * 100) : 0;

      progressBar.style.width = pct + '%';
      progressBar.style.background = failed > 0 ? '#e67e22' : '#1a73e8';
      progressLbl.textContent = done ? 'Complete!' : `Sending batch...`;
      progressCnt.textContent = `${sent + failed} / ${total} (${pct}%)`;

      if (done) {
        progressBar.style.background = failed === (sent + failed) ? '#e53935' : (failed > 0 ? '#e67e22' : '#34a853');
        const type = data.success ? (failed > 0 ? 'partial' : 'success') : 'error';
        const alertClass = type === 'success' ? 'alert-success' : type === 'partial' ? 'alert-partial' : 'alert-error';
        let html = `<div class="alert ${alertClass}">${data.message}`;
        if (data.errors?.length) html += '<ul style="margin-top:8px">' + data.errors.slice(0,10).map(e => `<li>${e}</li>`).join('') + (data.errors.length > 10 ? `<li>...and ${data.errors.length - 10} more</li>` : '') + '</ul>';
        html += '</div>';
        status.innerHTML = html;
        btn.disabled  = false;
        btn.innerHTML = 'Send Emails';
      } else {
        // wait BATCH_DELAY seconds then process next batch
        setTimeout(processBatch, <?= BATCH_DELAY * 1000 ?>);
      }
    } catch {
      status.innerHTML = '<div class="alert alert-error">Error during batch processing.</div>';
      btn.disabled  = false;
      btn.innerHTML = 'Send Emails';
    }
  };

  processBatch();
});
</script>
</body>
</html>

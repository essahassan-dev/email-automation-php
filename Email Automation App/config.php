<?php
// SMTP Configuration - update these with your mail server details
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_USER', 'essahasaan134@gmail.com');
define('SMTP_PASS', 'xhrw eoxn fqzw tjxx');
define('SMTP_FROM_NAME', 'Your Name');
define('DB_FILE', __DIR__ . '/clients.db');

// Bulk sending settings
define('BATCH_SIZE', 20);        // emails per batch
define('BATCH_DELAY', 2);        // seconds between batches

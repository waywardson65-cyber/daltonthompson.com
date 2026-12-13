<?php
/**
 * Copy this file to config.php (same folder) and fill it in.
 * config.php is git-ignored — never commit it (the repo is public).
 */
return [
    // MySQL — create the database in the FatCow control panel (MySQL Databases).
    // The host is shown there; on FatCow it is usually NOT "localhost".
    'db_host' => 'yourdb.fatcowmysql.com',
    'db_port' => 3306,
    'db_name' => 'dalton_mail',
    'db_user' => 'dalton_mail',
    'db_pass' => 'CHANGE-ME',

    // Shared secret with the Mail Guardian agent (WEB_INGEST_SECRET in its .env).
    // At least 32 random characters.
    'ingest_secret' => 'CHANGE-ME-to-a-long-random-string',

    // Needed once, on setup.php, to set Dalton's password.
    'setup_code' => 'CHANGE-ME',

    'timezone' => 'America/New_York',

    // Refuse ingest over plain HTTP (Cloudflare's HTTPS is detected automatically).
    'require_https' => true,

    // Limits for incoming messages.
    'max_request_bytes' => 12 * 1024 * 1024,
    'max_attachment_bytes' => 5 * 1024 * 1024,
    'allowed_mime' => [
        'image/jpeg', 'image/png', 'image/gif', 'image/webp',
        'application/pdf', 'text/plain',
    ],
];

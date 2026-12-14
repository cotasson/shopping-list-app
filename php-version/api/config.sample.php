<?php
/**
 * Copy this file to config.php and fill in your MySQL details.
 * config.php is git-ignored, so the real password is never committed.
 */
return [
    'db_host' => 'localhost',          // often "localhost" on shared hosting
    'db_port' => 3306,
    'db_name' => 'your_database_name',
    'db_user' => 'your_database_user',
    'db_pass' => 'your_database_password',

    // Only needed if list.html is served from a DIFFERENT domain than this API.
    // Example: 'https://shopping-list-app-nine-ruddy.vercel.app'
    // Leave empty when the page and the API are on the same domain.
    'allowed_origin' => '',
];

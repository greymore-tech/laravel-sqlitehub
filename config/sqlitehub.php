<?php

// SQLiteHub platform API, for the sqlitehub:* artisan commands and SQLiteHub\Laravel\Platform\Platform.
// Database connections themselves are configured in config/database.php (driver "sqlitehub").
return [
    // An API key from the SQLiteHub console (Settings -> API keys). It manages databases and tokens; keep it out of git.
    'api_key' => env('SQLITEHUB_API_KEY'),

    'api_url' => env('SQLITEHUB_API_URL', 'https://app.sqlitehub.in/api/v1'),
];

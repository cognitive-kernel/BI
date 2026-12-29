<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

if (!current_user()) redirect('login.php');
if (!can('store_settings', true) && !can('project_settings', true)) {
    http_response_code(403);
    exit('مجوز مدیریت تنظیمات پرسنل را ندارید.');
}

// Staff assignments have one source of truth: the website settings stored in SQLite.
// Keep this legacy BI URL as a route to the shared settings page, not a second editor.
redirect('settings.php?report=store');

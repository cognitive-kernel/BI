<?php
declare(strict_types=1);
require dirname(__DIR__) . '/bootstrap.php';

if (!current_user()) redirect('login.php');

$destinations = [
    'store_report' => 'store.php',
    'project_report' => 'project.php',
    'store_settings' => 'settings.php?report=store',
    'project_settings' => 'settings.php?report=project',
    'users' => 'users.php',
    'diagnostics' => 'diagnostics.php',
];

foreach ($destinations as $page => $url) {
    if (can($page, $page === 'users')) redirect($url);
}

http_response_code(403);
layout_header('دسترسی تعریف نشده');
echo '<section class="empty-report"><strong>برای حساب شما هنوز دسترسی صفحه‌ای تعریف نشده است.</strong><p>از مدیر سامانه بخواهید دسترسی لازم را در بخش مدیریت کاربران ثبت کند.</p></section>';
layout_footer();

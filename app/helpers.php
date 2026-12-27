<?php
declare(strict_types=1);
function e(mixed $v): string { return htmlspecialchars((string)$v, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'); }
function redirect(string $path): never { header('Location: '.$path); exit; }
function csrf_token(): string { if(empty($_SESSION['_csrf']))$_SESSION['_csrf']=bin2hex(random_bytes(32));return $_SESSION['_csrf']; }
function csrf_check(): void { if(!hash_equals((string)($_SESSION['_csrf']??''),(string)($_POST['_csrf']??''))){http_response_code(419);exit('درخواست نامعتبر است؛ صفحه را تازه‌سازی کنید.');} }
function current_user(): ?array { return $_SESSION['user']??null; }
function require_login(): void { if(!current_user())redirect('login.php'); }
function can(string $page,bool $manage=false): bool { global $pdo;$u=current_user();if(!$u)return false;if(($u['is_admin']??false)===true)return true;$q=$pdo->prepare('SELECT can_view,can_manage FROM user_page_permissions WHERE user_id=? AND page_key=?');$q->execute([$u['id'],$page]);$p=$q->fetch();return $p&&(int)$p[$manage?'can_manage':'can_view']===1; }
function require_page(string $page,bool $manage=false): void { require_login();if(!can($page,$manage)){http_response_code(403);exit('شما به این صفحه دسترسی ندارید.');} }
function jalali_now(): array { if(class_exists('IntlCalendar')){$c=IntlCalendar::createInstance(new DateTimeZone('Asia/Tehran'),'fa_IR@calendar=persian');return ['year'=>$c->get(IntlCalendar::FIELD_YEAR),'month'=>$c->get(IntlCalendar::FIELD_MONTH)+1];}return ['year'=>(int)date('Y'),'month'=>(int)date('m')]; }
function layout_header(string $title): void { $u=current_user();echo '<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e($title).'</title><link rel="stylesheet" href="assets/app.css"><script src="https://cdn.jsdelivr.net/npm/chart.js"></script></head><body><header class="topbar"><b>نیل به هدف</b><nav>';foreach([['store_report','گزارش فروشگاهی','store.php'],['project_report','گزارش پروژه‌ای','project.php'],['store_settings','تنظیمات فروشگاهی','settings.php?report=store'],['project_settings','تنظیمات پروژه‌ای','settings.php?report=project'],['users','مدیریت کاربران','users.php']] as [$k,$l,$url])if(can($k))echo '<a href="'.e($url).'">'.e($l).'</a>';if($u)echo '<a href="logout.php">خروج ('.e($u['full_name']).')</a>';echo '</nav></header><main class="container"><h1>'.e($title).'</h1>'; }
function layout_footer(): void { echo '</main><footer>گزارش فروش و نیل به هدف</footer></body></html>'; }
function money_fa(float|int $n): string { return number_format((float)$n,0,'.',','); }

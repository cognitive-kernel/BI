<?php
declare(strict_types=1);
function login_user(string $username,string $password): bool { global $pdo;$q=$pdo->prepare('SELECT * FROM users WHERE username=? AND is_active=1');$q->execute([$username]);$u=$q->fetch();if(!$u||!password_verify($password,$u['password_hash']))return false;session_regenerate_id(true);$_SESSION['user']=['id'=>(int)$u['id'],'username'=>$u['username'],'full_name'=>$u['full_name'],'is_admin'=>($u['username']==='admin')];return true; }

<?php
namespace App\Core;
final class Security {
 public static function boot():void { if(isset($_SESSION['uid']) && time()-(int)($_SESSION['last']??0)>SESSION_TIMEOUT){ session_unset(); session_destroy(); session_start(); } if(isset($_SESSION['uid'])) $_SESSION['last']=time(); }
 public static function csrf():string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
 public static function check():void { if(!hash_equals(self::csrf(),(string)($_POST['_csrf']??''))) throw new \RuntimeException('Sesi formulir tidak valid. Muat ulang halaman.'); }
 public static function user():?array { return $_SESSION['user']??null; }
 public static function requireLogin():void { if(!self::user()){ header('Location: ?page=login'); exit; } }
 public static function requireAdmin():void { self::requireLogin(); if((self::user()['role']??'')!=='administrator') {http_response_code(403); throw new \RuntimeException('Akses hanya untuk administrator.');} }
 public static function e(mixed $s):string { return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8'); }
}


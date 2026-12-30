<?php
namespace App\Core;
use PDO;
final class DB { private static ?PDO $pdo=null; public static function configure(string $dsn,string $user,string $pass):void { self::$pdo=new PDO($dsn,$user,$pass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]); } public static function p():PDO { if(!self::$pdo) throw new \RuntimeException('Database not configured'); return self::$pdo; } }


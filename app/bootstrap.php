<?php
declare(strict_types=1);
session_start();
date_default_timezone_set('Asia/Jakarta');
spl_autoload_register(function(string $class): void { $prefix='App\\'; if(str_starts_with($class,$prefix)){ $file=__DIR__.'/'.str_replace('\\','/',substr($class,strlen($prefix))).'.php'; if(is_file($file)) require $file; }});
require __DIR__.'/config.php';
\App\Core\DB::configure(DB_DSN, DB_USER, DB_PASS);
\App\Core\Migrator::ensureReadingTariffSnapshots();
\App\Core\Security::boot();


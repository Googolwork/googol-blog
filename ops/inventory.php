<?php

// CLI only: compare source and clone without writing credentials or rows to the host.
if (PHP_SAPI !== 'cli') exit(1);
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$hash = hash_init('sha256');
foreach (['users','contents','settings','media_assets','guestbook_entries','legacy_imports'] as $table) {
    hash_update($hash, $table);
    $key = $table === 'settings' ? 'key' : 'id';
    foreach (DB::table($table)->orderBy($key)->cursor() as $row) {
        hash_update($hash, json_encode($row, JSON_THROW_ON_ERROR)."\n");
    }
}
$disk = Storage::disk('local');
$all = $disk->allFiles('media');
sort($all);
foreach ($all as $path) {
    hash_update($hash, $path.':'.hash_file('sha256', $disk->path($path))."\n");
}
hash_update($hash, file_get_contents(storage_path('app/app-key')));
echo hash_final($hash);

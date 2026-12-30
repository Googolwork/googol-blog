<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
Schedule::command('blog:tick')->everyTenSeconds()->withoutOverlapping();
Schedule::call(function () {
    $root = \Illuminate\Support\Facades\Storage::disk('local')->path('upload-sessions');
    $cutoff = now()->subDay()->timestamp;
    foreach (glob($root.'/*.part') ?: [] as $part) {
        $json = substr($part, 0, -5).'.json';
        if (max(filemtime($part), is_file($json) ? filemtime($json) : 0) >= $cutoff) continue;
        $handle = fopen($part, 'r+b');
        if (!$handle) continue;
        if (!flock($handle, LOCK_EX | LOCK_NB)) { fclose($handle); continue; }
        clearstatcache(true, $json);
        if (is_file($json) && filemtime($json) >= $cutoff) { fclose($handle); continue; }
        @unlink($json);
        ftruncate($handle, 0);
        fclose($handle);
        @unlink($part);
    }
})->name('blog-clean-stale-uploads')->hourly()->withoutOverlapping();
Schedule::call(function () {
    $last = \App\Models\Publication::latest()->value('created_at');
    if ($last && \App\Models\Content::publiclyVisible()->where('published_at','>',$last)->exists()) app(\App\Services\Publisher::class)->request();
})->everyMinute();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

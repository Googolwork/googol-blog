<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
Schedule::command('blog:tick')->everyTenSeconds()->withoutOverlapping();
Schedule::call(fn () => app(\App\Services\VersionStatus::class)->refresh())
    ->name('blog-stable-release')->daily()->withoutOverlapping();
Schedule::call(function () {
    $root = \Illuminate\Support\Facades\Storage::disk('local')->path('transfers');
    foreach (glob($root.'/*') ?: [] as $file) {
        if (is_link($file) || filemtime($file) >= now()->subHour()->timestamp) continue;
        if (preg_match('~^[a-f0-9-]{36}\.zip$~D', basename($file)) && is_file($file)) {
            \Illuminate\Support\Facades\File::delete($file);
        } elseif (preg_match('~^work-[a-f0-9-]{36}$~D', basename($file)) && is_dir($file)) {
            \Illuminate\Support\Facades\File::deleteDirectory($file);
        }
    }
})->name('blog-expire-transfer-files')->everyThirtyMinutes()->withoutOverlapping();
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
    $last = \App\Models\Publication::where('operation', 'publish')->latest()->value('created_at');
    if ($last && \App\Models\Content::publiclyVisible()->where('published_at','>',$last)->exists()) app(\App\Services\Publisher::class)->request();
})->everyMinute();

Schedule::call(function () {
    $policy = app(\App\Services\ReleasePolicy::class);
    $report = $policy->inventory();
    if (empty($report['current']) || $policy->blocked() ||
        !collect($report['entries'])->contains(fn ($v) => $v['candidate'] || $v['retired'])) {
        return;
    }
    try {
        app(\App\Services\Publisher::class)->manage('prune');
    } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
        if ($e->getStatusCode() !== 409) throw $e; // Retry on the next idle hour.
    }
})->name('blog-prune-releases')->hourly()->withoutOverlapping();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

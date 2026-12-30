<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
Schedule::command('blog:tick')->everyTenSeconds()->withoutOverlapping();
Schedule::call(function () {
    $last = \App\Models\Publication::latest()->value('created_at');
    if ($last && \App\Models\Content::publiclyVisible()->where('published_at','>',$last)->exists()) app(\App\Services\Publisher::class)->request();
})->everyMinute();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

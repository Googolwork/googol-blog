<?php

use App\Models\Content;
use App\Services\Publisher;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli' || getenv('APP_URL') !== 'http://localhost:18087' || getenv('GOOGOL_INSTALL_TEST') !== '1') exit(2);
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$n = (int) getenv('ROUND');
if ($n < 1 || $n > 20 || \App\Models\User::count() !== 1) exit(3);
DB::transaction(function () use ($n) {
    if ($n === 1) {
        Content::create(['kind'=>'video','slug'=>'disk-film','title'=>'Test film','visibility'=>'public',
            'status'=>'published','metadata'=>['video_file'=>'media/fixed.mp4']]);
        Content::create(['kind'=>'article','slug'=>'disk-probe','title'=>'Probe cycle 01 end','visibility'=>'public',
            'status'=>'published','body'=>'The title changes. The video stays immutable.']);
    } else {
        Content::whereSlug('disk-probe')->firstOrFail()->update(['title'=>sprintf('Probe cycle %02d end',$n)]);
    }
});
app(Publisher::class)->tick();

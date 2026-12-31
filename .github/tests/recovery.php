<?php

declare(strict_types=1);

use App\Models\{Content, GuestbookEntry, MediaAsset, Publication, Setting, User};
use App\Services\Publisher;
use GuzzleHttp\Client;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\{Auth, DB, Storage};

if (PHP_SAPI !== 'cli' || getenv('GOOGOL_INSTALL_TEST') !== '1' || getenv('APP_URL') !== 'http://localhost:18087') {
    exit(2);
}

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function ensure(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

$mode = getenv('RECOVERY_MODE');
$password = getenv('TEST_PASSWORD');
ensure(strlen($password) >= 32 && User::count() === 1 && User::first()->email === 'owner@example.test', 'Not an isolated fixture');
$disk = Storage::disk('local');

if ($mode === 'seed') {
    ensure(Content::count() === 0, 'Not a clean database');
    User::first()->update(['password' => $password]);
    $image = imagecreatetruecolor(300, 150);
    imagefill($image, 0, 0, imagecolorallocate($image, 41, 96, 185));
    imagepng($image, $disk->path('media/test.png'));
    imagefill($image, 0, 0, imagecolorallocate($image, 104, 31, 11));
    imagepng($image, $disk->path('media/exclusive.png'));
    $disk->put('media/private.png', random_bytes(1024));
    MediaAsset::create(['title' => 'Cover', 'path' => 'media/test.png']);
    GuestbookEntry::create(['name' => 'Reader', 'body' => 'CI moderation sample', 'status' => 'pending']);
    DB::transaction(function () {
        for ($i = 0; $i < 100; $i++) {
            $kind = ['article','diary','project','gallery','video'][$i % 5];
            Content::create([
                'kind' => $kind, 'slug' => 'fixture-'.$i, 'title' => 'Fixture '.$i, 'body' => '中文内容 '.$i,
                'visibility' => $i === 5 ? 'private' : 'public',
                'status' => $i >= 10 ? 'draft' : 'published',
                'published_at' => $i === 6 ? now()->addWeek() : now()->subDay(),
                'media' => $i === 0 ? ['media/test.png','media/exclusive.png'] : [$i === 5 ? 'media/private.png' : 'media/test.png'],
                'metadata' => $kind === 'video' ? ['bilibili_url'=>'https://www.bilibili.com/video/BV1vBUBzrERT/'] : [],
            ]);
        }
    });
    if (getenv('LARGE_FIXTURE') === '1') {
        // Unreferenced original: exercise real I/O without multiplying public traffic.
        $f = fopen($disk->path('media/archive-fixture.bin'), 'xb');
        for ($i = 0; $i < 1024; $i++) {
            ensure(fwrite($f, random_bytes(1048576)) === 1048576, 'Could not generate recovery sample');
        }
        fclose($f);
    }
    app(Publisher::class)->request();
    app(Publisher::class)->tick();
    echo "Prepared 100 synthetic entries.\n";
    exit;
}

$rows = [];
foreach (['users', 'settings', 'contents', 'guestbook_entries', 'media_assets'] as $table) {
    $rows[$table] = DB::table($table)->orderBy($table === 'settings' ? 'key' : 'id')->get();
}
$files = [];
foreach ($disk->allFiles('media') as $file) {
    $files[$file] = hash_file('sha256', $disk->path($file));
}
ksort($files);
$hash = hash('sha256', json_encode([$rows, $files, config('app.key')], JSON_THROW_ON_ERROR));
if ($mode === 'digest') {
    echo $hash;
    exit;
}
ensure($mode === 'verify' && hash_equals(getenv('EXPECTED_DIGEST'), $hash), 'Restored rows, key, or original media differ');
ensure(Auth::attempt(['email' => 'owner@example.test','password' => $password]), 'Restored authentication failed');
ensure(Content::count() === 100 && Content::publiclyVisible()->count() === 8, 'Wrong public/private counts');
$http = new Client(['base_uri'=>'http://gateway/', 'timeout'=>10, 'http_errors'=>false, 'allow_redirects'=>false]);
foreach (['/', '/admin/login', '/posts/fixture-0/', '/media/test.png', '/media/exclusive.png', '/rss.xml', '/pagefind/pagefind.js'] as $uri) {
    ensure($http->get($uri)->getStatusCode() === 200, 'Missing restored resource: '.$uri);
}
foreach (['/diary/fixture-1/', '/projects/fixture-2/', '/gallery/fixture-3/', '/videos/fixture-4/'] as $uri) {
    ensure($http->get($uri)->getStatusCode() === 200, 'Missing restored collection: '.$uri);
}
$videoPage = (string) $http->get('/videos/fixture-4/')->getBody();
ensure(str_contains($videoPage,'https://player.bilibili.com/player.html?bvid=BV1vBUBzrERT'), 'Missing official embed');
foreach (['/rss.xml','/sitemap-0.xml','/','/diary/'] as $uri) {
    $text = (string) $http->get($uri)->getBody();
    foreach (['fixture-5/', 'fixture-6/', 'fixture-10/', 'private.png'] as $unlisted) {
        ensure(!str_contains($text,$unlisted), 'Nonpublic entry in feed, sitemap or page');
    }
}
foreach (['/setup','/posts/fixture-5/', '/diary/fixture-6/', '/posts/fixture-10/', '/media/private.png', '/media/archive-fixture.bin', '/release.json'] as $uri) {
    ensure($http->get($uri)->getStatusCode() === 404, 'Unexpectedly public: '.$uri);
}
ensure(GuestbookEntry::where('status', 'pending')->count() === 1, 'Moderation state was lost');
Content::where('slug','fixture-0')->firstOrFail()->update(['title'=>'Recovery successfully republished']);
app(Publisher::class)->tick();
$deadline = time()+240;
do {
    $published = str_contains((string) $http->get('/posts/fixture-0/')->getBody(), 'Recovery successfully republished');
    if (!$published) sleep(3);
} while (!$published && time() < $deadline);
ensure($published, 'Failed to republish after recovery');
echo "Restored all rows and original bytes, authentication, privacy and republication OK.\n";

$policy = app(\App\Services\ReleasePolicy::class);
$target = $policy->inventory()['current'];
Content::where('slug','fixture-0')->firstOrFail()->update(['visibility'=>'private']);
ensure($policy->blocked(), 'Withdrawal was not guarded');
foreach (['/posts/fixture-0/', '/media/exclusive.png','/rss.xml','/pagefind/pagefind.js'] as $uri) {
    ensure($http->get($uri)->getStatusCode() === 503, 'Gateway not closed during withdrawal: '.$uri);
}
$script = \Livewire\Mechanisms\HandleRequests\EndpointResolver::scriptPath(minified: !config('app.debug'));
ensure($http->get('/admin/login')->getStatusCode() === 200, 'Admin login blocked during withdrawal');
ensure($http->get($script)->getStatusCode() === 200, 'Livewire assets blocked during withdrawal');
ensure($policy->blocked() && $http->get('/')->getStatusCode() === 503, 'Static origin opened while serving admin assets');
echo "Withdrawal in progress: static origin paused and Livewire editor reachable.\n";
app(Publisher::class)->tick();
$deadline = time() + 240;
while ($http->get('/')->getStatusCode() === 503 && time() < $deadline) {
    sleep(3);
    app(Publisher::class)->tick();
}
foreach (['/posts/fixture-0/', '/media/exclusive.png','/media/previews/exclusive.png.webp'] as $uri) {
    ensure($http->get($uri)->getStatusCode() === 404, 'Exclusive information survived withdrawal: '.$uri);
}
foreach (['/', '/media/test.png','/media/previews/test.png.webp','/rss.xml','/sitemap-0.xml','/pagefind/pagefind.js'] as $uri) {
    $response = $http->get($uri);
    ensure($response->getStatusCode() === 200 && !str_contains((string)$response->getBody(), 'fixture-0'), 'Bad shared file or index: '.$uri);
}
try {
    app(Publisher::class)->rollback($target);
    throw new RuntimeException('Invalid rollback was accepted');
} catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
    ensure($e->getStatusCode() === 422, 'Unexpected refusal');
}
ensure($disk->exists('media/exclusive.png'), 'Private original was removed');
ensure($policy->inventory()['shared_after_removal'] === 1, 'Missing shared media notice');
echo "Origin gate, exclusive files, shared images, indexes and rollback policy OK.\n";

<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Psr\Http\Message\ResponseInterface;

// Only the isolated CI stack opts in. Never initialize a developer's normal site.
if (PHP_SAPI !== 'cli' || getenv('GOOGOL_INSTALL_TEST') !== '1' || getenv('APP_URL') !== 'http://localhost:18087') {
    exit(2);
}

require 'vendor/autoload.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function html(ResponseInterface $response): DOMXPath
{
    $document = new DOMDocument();
    $document->loadHTML((string) $response->getBody(), LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);

    return new DOMXPath($document);
}

$driver = getenv('EXPECTED_DATABASE');
check(in_array($driver, ['sqlite', 'mariadb'], true) && getenv('DB_CONNECTION') === $driver, 'Unexpected database configuration.');

$client = new Client([
    'base_uri' => 'http://gateway/',
    'cookies' => new CookieJar(),
    'allow_redirects' => false,
    'http_errors' => false,
    'timeout' => 10,
]);

$setup = $client->get('setup');
check($setup->getStatusCode() === 200, 'The wizard must be accessible through the gateway.');
$csrf = html($setup)->evaluate('string(//input[@name="_token"]/@value)');
$tokenFile = 'storage/app/setup-token';
check($csrf !== '' && is_file($tokenFile), 'Missing installation prerequisites.');
$password = bin2hex(random_bytes(24));
$result = $client->post('setup', ['form_params' => [
    '_token' => $csrf,
    'token' => trim(file_get_contents($tokenFile)),
    'title' => 'CI Journal',
    'author' => 'Demo Author',
    'email' => 'owner@example.test',
    'timezone' => 'Asia/Shanghai',
    'url' => getenv('APP_URL'),
    'password' => $password,
    'password_confirmation' => $password,
]]);
check($result->getStatusCode() === 302 && parse_url($result->getHeaderLine('Location'), PHP_URL_PATH) === '/admin/login',
    'Installation did not redirect to the login form. HTTP '.$result->getStatusCode());
clearstatcache();
check(!is_file($tokenFile) && $client->get('setup')->getStatusCode() === 404, 'Setup did not close.');
check($client->get('admin/login')->getStatusCode() === 200, 'Admin login is unavailable.');
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
check(DB::connection()->getDriverName() === $driver, 'Wrong Laravel database driver.');
check(DB::table('users')->where('email', 'owner@example.test')->count() === 1, 'First administrator not persisted.');
echo "First administrator stored in $driver, wizard closed.\n";

$deadline = time() + 240;
do {
    $home = $client->get('/');
    if ($home->getStatusCode() === 200) {
        break;
    }
    foreach (glob('/exchange/results/*.json') ?: [] as $file) {
        $build = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        check($build['status'] !== 'failed', 'The first publication failed.');
    }
    sleep(3);
} while (time() < $deadline);

check($home->getStatusCode() === 200, 'The first release was not activated in time.');
$cache = $home->getHeaderLine('Cache-Control');
if (is_file('/etc/googol-version')) {
    check(str_contains($cache,'no-cache'), 'Static pages may be stale after withdrawal.');
}
$body = (string) $home->getBody();
check(str_contains($body, 'CI Journal') && str_contains($body, 'Demo Author'), 'The home page is not the configured site.');
check(!str_contains($body, 'owner@example.test') && !str_contains($body, 'hello@googol.work'), 'Unexpected public email.');
foreach (['posts/', 'projects/', 'diary/', 'gallery/', 'videos/', 'guestbook/', 'about/', 'search/',
    'tags/', 'archives/', 'rss.xml', 'sitemap-index.xml', 'pagefind/pagefind.js'] as $path) {
    $response = $client->get($path);
    check($response->getStatusCode() === 200 && $response->getBody()->getSize() > 0, 'Missing release file: '.$path);
}
echo "Empty installation published; public routes, feeds and search checked.\n";

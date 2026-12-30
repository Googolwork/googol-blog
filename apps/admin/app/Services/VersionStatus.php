<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\{Cache, Http};
use Throwable;

final class VersionStatus
{
    public function current(): string
    {
        $file = config('blog.version_file');
        return is_file($file) ? trim(file_get_contents($file)) : 'dev';
    }

    public function enabled(): bool
    {
        return (bool) (Setting::find('maintenance')?->value['updates'] ?? false);
    }

    public function refresh(): ?array
    {
        if (!$this->enabled()) return null;
        try {
            $response = Http::timeout(6)->connectTimeout(3)->withoutRedirecting()->acceptJson()
                ->withUserAgent('GOOGOL-Blog-Update-Check')
                ->get('https://api.github.com/repos/Googolwork/googol-blog/releases/latest');
            $tag = $response->json('tag_name');
            if ($response->status() === 404) {
                $latest = null;
            } elseif ($response->ok() && is_string($tag) && preg_match('~^v[0-9]+\.[0-9]+\.[0-9]+$~D', $tag)) {
                $latest = substr($tag, 1);
            } else {
                return null;
            }
            $data = ['version'=>$latest, 'at'=>now()->toIso8601String()];
            Cache::put('blog.latest-release', $data, now()->addDays(7));
            return $data;
        } catch (Throwable) {
            return null;
        }
    }

    public function report(): array
    {
        $file = config('blog.last_backup');
        $time = is_file($file) ? strtotime(trim(file_get_contents($file))) : false;
        $current = $this->current();
        $enabled = $this->enabled();
        $latest = $enabled ? Cache::get('blog.latest-release') : null;
        return [
            'version'=>$current, 'latest'=>$latest, 'enabled'=>$enabled,
            'update'=>isset($latest['version']) && version_compare($latest['version'], $current, '>'),
            'backup'=>$time, 'recent'=>$time && $time <= time() && time() - $time < 86400,
            'engine'=>config('database.default') === 'mariadb' ? 'MariaDB' : 'SQLite',
        ];
    }
}

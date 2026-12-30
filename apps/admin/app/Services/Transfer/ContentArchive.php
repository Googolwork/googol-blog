<?php

namespace App\Services\Transfer;

use App\Models\{Content, Setting};
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\{File, Storage};
use Illuminate\Support\Str;
use ZipArchive;

final class ContentArchive
{
    private const VERSION = 1;
    private const JSON_LIMIT = 4 * 1024 * 1024;
    private const TEXT_LIMIT = 32 * 1024 * 1024;
    private const TOTAL_LIMIT = 8 * 1024 * 1024 * 1024;
    private const MAX_FILES = 12000;
    private const MAX_ITEMS = 2000;

    public function export(string $target, bool $includeNonPublic = false, bool $includeDisplay = false): void
    {
        $query = Content::query();
        if (!$includeNonPublic) {
            $query->publiclyVisible();
        }
        $site = Setting::site();
        $this->write($target, $query->orderBy('id')->lazyById(50)->map(ContentFormat::item(...)),
            $includeDisplay ? Arr::only($site, ContentFormat::DISPLAY) : [],
            Storage::disk('local')->path(''), $site['timezone']);
    }

    public function write(string $target, iterable $items, array $display, string $from, string $timezone): void
    {
        $zip = new ZipArchive();
        PackageError::check($zip->open($target, ZipArchive::CREATE | ZipArchive::EXCL) === true, '请指定不存在的新文件。');
        $success = false;
        $total = $count = 0;
        $files = [];
        $add = function (string $path, string $value) use ($zip, &$files, &$total) {
            $size = strlen($value);
            $total += $size;
            PackageError::check($size <= self::JSON_LIMIT && $total <= self::TEXT_LIMIT, '正文过大，请拆分内容。');
            PackageError::check(!isset($files[$path]) && $zip->addFromString($path, $value), '内容文件写入失败。');
            $files[$path] = ['bytes'=>$size, 'sha256'=>hash('sha256', $value)];
        };
        try {
            $display = ContentFormat::display($display);
            $media = array_filter(Arr::only($display, ContentFormat::ARTWORK));
            if ($display) {
                $add('site.json', ContentFormat::encode($display));
            }
            foreach ($items as $item) {
                PackageError::check(++$count <= self::MAX_ITEMS, '单包最多 2000 条内容。');
                $path = 'content/'.$item['kind'].'/'.$item['slug'];
                $body = $item['body'];
                unset($item['body']);
                ContentFormat::parse($item, $body, $path.'.json');
                $add($path.'.md', $body);
                $add($path.'.json', ContentFormat::encode($item));
                foreach (ContentFormat::references($item) as $ref) {
                    $media[$ref] = $ref;
                }
            }
            foreach (array_unique($media) as $path) {
                $source = rtrim($from, '/\\').'/'.$path;
                PackageError::check(preg_match(ContentFormat::MEDIA, $path) && is_file($source) && !is_link($source)
                    && dirname(realpath($source)) === realpath($from.'/media'), '找不到引用的媒体，请先在媒体库中检查。');
                $size = filesize($source);
                $total += $size;
                PackageError::check($total <= self::TOTAL_LIMIT, '单包解压后不能超过 8 GiB。');
                $this->checkMedia($source, $path, $size);
                PackageError::check($zip->addFile($source, $path) && $zip->setCompressionName($path, ZipArchive::CM_STORE), '无法添加媒体文件。');
                $files[$path] = ['bytes'=>$size, 'sha256'=>hash_file('sha256', $source)];
            }
            $manifest = ContentFormat::encode([
                'format'=>'googol-blog-content', 'version'=>self::VERSION, 'exported_at'=>now()->utc()->toIso8601String(),
                'timezone'=>$timezone, 'files'=>$files,
            ]);
            PackageError::check(count($files) <= self::MAX_FILES && strlen($manifest) <= self::JSON_LIMIT, '单包文件过多。');
            PackageError::check($zip->addFromString('manifest.json', $manifest) && $zip->close(), '生成压缩包失败，请检查磁盘空间。');
            $success = true;
        } finally {
            if (!$success) {
                unset($add, $zip);
                File::delete($target);
            }
        }
    }

    // Never extract user-supplied paths. Decode small text in memory, stream
    // binary entries to a private directory and always discard that directory.
    public function inspect(string $path, Closure $callback): mixed
    {
        $zip = new ZipArchive();
        PackageError::check(is_file($path) && $zip->open($path, ZipArchive::RDONLY) === true, '无法打开 ZIP 文件。');
        $dir = Storage::disk('local')->path('transfers/work-'.Str::uuid());
        try {
            File::ensureDirectoryExists($dir, 0700);
            [$manifest, $entries, $bytes] = $this->index($zip);
            $texts = $media = [];
            foreach ($entries as $name => $stats) {
                $expected = $manifest['files'][$name];
                if (str_starts_with($name, 'media/')) {
                    $dest = $dir.'/'.Str::uuid();
                    $this->extractMedia($zip, $name, $dest, $stats['size']);
                    $digest = hash_file('sha256', $dest);
                    $media[$name] = $dest;
                } else {
                    $texts[$name] = $zip->getFromName($name, self::JSON_LIMIT + 1);
                    PackageError::check(is_string($texts[$name]) && strlen($texts[$name]) === $stats['size'], '正文文件损坏。');
                    $digest = hash('sha256', $texts[$name]);
                }
                PackageError::check($expected['sha256'] === $digest, '文件校验失败：'.$name);
            }
            $display = isset($texts['site.json']) ? ContentFormat::display($this->json($texts['site.json'])) : [];
            unset($texts['site.json']);
            $required = array_filter(Arr::only($display, ContentFormat::ARTWORK));
            $items = [];
            foreach (array_keys($texts) as $name) {
                if (!str_ends_with($name, '.json')) continue;
                $body = substr($name, 0, -5).'.md';
                PackageError::check(isset($texts[$body]) && count($items) < self::MAX_ITEMS, '缺少对应的 Markdown 正文或条目过多。');
                $item = ContentFormat::parse($this->json($texts[$name]), $texts[$body], $name);
                foreach (ContentFormat::references($item) as $file) {
                    $required[$file] = $file;
                }
                $items[] = $item;
                unset($texts[$name], $texts[$body]);
            }
            PackageError::check(!$texts && !array_diff($required, array_keys($media)) &&
                !array_diff(array_keys($media), $required), '有缺失的附件或未被引用的文件。');
            $checks = array_map(fn ($row) => $row['sha256'], $manifest['files']);
            ksort($checks);
            $fingerprint = hash('sha256', ContentFormat::encode($checks));
            $timezone = $manifest['timezone'];
            return $callback(compact('items','display','media','bytes','fingerprint','timezone'));
        } finally {
            $zip->close();
            File::deleteDirectory($dir);
        }
    }

    private function index(ZipArchive $zip): array
    {
        PackageError::check($zip->numFiles > 0 && $zip->numFiles <= self::MAX_FILES + 1, '压缩包文件数量不符合要求。');
        $files = [];
        $bytes = $text = 0;
        for ($i = 0; $i < $zip->numFiles; ++$i) {
            $stats = $zip->statIndex($i);
            PackageError::check(is_array($stats) && ($stats['encryption_method'] ?? 0) === 0, '压缩包含有加密或无效文件。');
            $name = $stats['name'];
            $media = preg_match(ContentFormat::MEDIA, $name);
            PackageError::check(!isset($files[$name]) && ($media || in_array($name, ['site.json', 'manifest.json'], true) ||
                preg_match('~^content/(article|project|diary|gallery|video)/[a-z0-9-]{1,180}\.(json|md)$~D', $name)), '发现重复、未知或不安全的文件路径。');
            if ($zip->getExternalAttributesIndex($i, $os, $attrs) && $os === ZipArchive::OPSYS_UNIX) {
                PackageError::check(in_array(($attrs >> 16) & 0170000, [0, 0100000], true), '只允许普通文件。');
            }
            $size = $stats['size'];
            $bytes += $size;
            if (!$media) $text += $size;
            PackageError::check($size >= 0 && $size <= ($media ? 524288000 : self::JSON_LIMIT) &&
                $bytes <= self::TOTAL_LIMIT && $text <= self::TEXT_LIMIT + self::JSON_LIMIT, '解压后的内容超出大小限制。');
            $files[$name] = $stats;
        }
        PackageError::check(isset($files['manifest.json']), '缺少 manifest.json。');
        $manifest = $this->json((string)$zip->getFromName('manifest.json', self::JSON_LIMIT + 1));
        unset($files['manifest.json']);
        PackageError::check(($manifest['format'] ?? null) === 'googol-blog-content' &&
            ($manifest['version'] ?? null) === self::VERSION && is_array($manifest['files'] ?? null) &&
            count($manifest['files']) === count($files) && is_string($manifest['timezone'] ?? null) &&
            in_array($manifest['timezone'], timezone_identifiers_list(\DateTimeZone::ALL_WITH_BC), true),
            '内容包版本、文件数量或时区不支持。');
        foreach ($files as $name => $stats) {
            $row = $manifest['files'][$name] ?? null;
            PackageError::check(is_array($row) && ($row['bytes'] ?? null) === $stats['size'] &&
                is_string($row['sha256'] ?? null) && preg_match('~^[0-9a-f]{64}$~D', $row['sha256']), '清单与文件不一致：'.$name);
        }
        return [$manifest, $files, $bytes];
    }

    private function extractMedia(ZipArchive $zip, string $name, string $dest, int $size): void
    {
        $input = $zip->getStream($name);
        $output = fopen($dest, 'xb');
        PackageError::check(is_resource($input) && is_resource($output), '无法暂存媒体文件。');
        try {
            PackageError::check(stream_copy_to_stream($input, $output, $size + 1) === $size, '附件长度异常。');
        } finally {
            fclose($input);
            fclose($output);
        }
        $this->checkMedia($dest, $name, $size);
    }

    private function checkMedia(string $path, string $name, int $size): void
    {
        $ext = pathinfo($name, PATHINFO_EXTENSION);
        $video = in_array($ext, ['mp4','webm'], true);
        $mimes = match ($ext) {
            'jpg','jpeg' => ['image/jpeg'], 'png' => ['image/png'], 'gif' => ['image/gif'], 'webp' => ['image/webp'],
            'mp4' => ['video/mp4','application/mp4'], 'webm' => ['video/webm'], default => [],
        };
        $type = (new \finfo(FILEINFO_MIME_TYPE))->buffer(file_get_contents($path, false, null, 0, 65536));
        PackageError::check($size > 0 && $size <= ($video ? 524288000 : 12582912) && in_array($type, $mimes, true),
            '媒体类型或大小不符合要求：'.$name);
        if (!$video) {
            $info = @getimagesize($path);
            PackageError::check($info && $info['mime'] === $type && $info[0] * $info[1] <= 64000000, '图片尺寸或格式无效：'.$name);
        }
    }

    private function json(string $raw): array
    {
        $data = json_decode($raw, true, 32);
        PackageError::check(is_array($data), 'JSON 格式无效。');
        return $data;
    }
}

<?php

namespace App\Services\Transfer;

use App\Models\{Content, ContentBatch, MediaAsset, Setting};
use App\Services\Publisher;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\{DB, File, Storage};
use Illuminate\Support\Str;
use Throwable;

final class ContentImport
{
    public function __construct(private readonly ContentArchive $archive) {}

    public function preview(string $file): array
    {
        return $this->archive->inspect($file, function (array $package) {
            $kinds = $conflicts = $states = [];
            $existing = Content::select('kind', 'slug')->get()->mapWithKeys(fn ($row) => [$row->kind.'/'.$row->slug => true])->all();
            foreach ($package['items'] as $row) {
                $kind = ContentFormat::KINDS[$row['kind']];
                $key = $row['kind'].'/'.$row['slug'];
                $state = (new Content($row))->editorialState();
                $kinds[$kind] = ($kinds[$kind] ?? 0) + 1;
                $states[$state] = ($states[$state] ?? 0) + 1;
                if (isset($existing[$key])) $conflicts[] = $key;
            }
            return [
                'fingerprint'=>$package['fingerprint'], 'timezone'=>$package['timezone'],
                'already'=>ContentBatch::where('fingerprint',$package['fingerprint'])->exists(),
                'bytes'=>$package['bytes'], 'kinds'=>$kinds, 'states'=>$states, 'media'=>count($package['media']),
                'conflicts'=>count($conflicts), 'examples'=>array_slice($conflicts, 0, 8),
                'display'=>array_keys($package['display']),
            ];
        });
    }

    public function apply(string $path, string $fingerprint, bool $rename = false, bool $display = false, bool $sample = false): array
    {
        return $this->archive->inspect($path, function (array $package) use ($fingerprint, $rename, $display, $sample) {
            PackageError::check(hash_equals($package['fingerprint'], $fingerprint), '文件已改变，请再次预览。');
            if (ContentBatch::where('fingerprint', $fingerprint)->exists()) {
                return ['imported'=>0, 'skipped'=>count($package['items']), 'already'=>true];
            }
            $created = [];
            $disk = Storage::disk('local');
            $disk->makeDirectory('media');
            try {
                return DB::transaction(function () use ($package, $fingerprint, $rename, $display, $sample, $disk, &$created) {
                    $journal = ['items'=>[], 'media'=>[], 'settings'=>[]];
                    $batch = ContentBatch::create(['fingerprint'=>$fingerprint, 'sample'=>$sample, 'journal'=>[]]);
                    $copy = function (string $file) use ($package, $disk, &$journal, &$created) {
                        if (isset($created[$file])) return $created[$file];
                        $name = 'media/import-'.Str::uuid().'.'.pathinfo($file, PATHINFO_EXTENSION);
                        PackageError::check(!$disk->exists($name) && rename($package['media'][$file], $disk->path($name)), '无法保存原始附件。');
                        $created[$file] = $name;
                        $asset = MediaAsset::create(['path'=>$name, 'title'=>mb_substr(pathinfo($file, PATHINFO_FILENAME), 0, 150)]);
                        $journal['media'][$asset->id] = [
                            'path'=>$name, 'title'=>$asset->title, 'sha256'=>hash_file('sha256', $disk->path($name)),
                        ];
                        return $name;
                    };
                    $skipped = 0;
                    foreach ($package['items'] as $item) {
                        $slug = $item['slug'];
                        $i = 1;
                        while (Content::where('kind', $item['kind'])->where('slug', $item['slug'])->exists()) {
                            if (!$rename) {
                                ++$skipped;
                                continue 2;
                            }
                            $item['slug'] = rtrim(substr($slug, 0, 165), '-').'-'.(++$i);
                        }
                        $paths = [];
                        foreach (ContentFormat::references($item) as $ref) $paths[$ref] = $copy($ref);
                        if (isset($item['media'])) $item['media'] = array_map($copy, $item['media']);
                        if (isset($item['metadata']['library_media'])) {
                            $item['metadata']['library_media'] = array_map($copy, $item['metadata']['library_media']);
                        }
                        if (!empty($item['metadata']['video_file'])) $item['metadata']['video_file'] = $copy($item['metadata']['video_file']);
                        if ($paths) $item['body'] = strtr($item['body'], $paths);
                        $row = Content::create($item)->refresh();
                        $journal['items'][$row->id] = $this->signature($row);
                    }
                    if ($display && $package['display']) {
                        $site = Setting::site();
                        foreach ($package['display'] as $key => $v) {
                            $value = in_array($key, ContentFormat::ARTWORK, true) && $v ? $copy($v) : $v;
                            if ($site[$key] === $value) continue;
                            $journal['settings'][$key] = ['before'=>$site[$key], 'value'=>$value];
                            $site[$key] = $value;
                        }
                        if ($journal['settings']) {
                            Setting::updateOrCreate(['key'=>'site'], ['value'=>$site]);
                            app(Publisher::class)->request(invalidate:true, withdraw:collect($journal['settings'])
                                ->except('postsPerIndex')->contains(fn ($setting) => !empty($setting['before'])));
                        }
                    }
                    if ($journal['items'] || $journal['settings']) {
                        $batch->update(['journal'=>$journal]);
                    } else {
                        $batch->delete();
                    }
                    return ['imported'=>count($journal['items']), 'skipped'=>$skipped, 'already'=>false];
                });
            } catch (Throwable $error) {
                // An after-commit error must never unlink files of committed content.
                $this->discardUnreferenced(array_values($created));
                throw $error;
            }
        });
    }

    private function signature(Content $row): string
    {
        return hash('sha256', ContentFormat::encode(ContentFormat::item($row)));
    }

    public function undoSample(int $id): array
    {
        return DB::transaction(function () use ($id) {
            $batch = ContentBatch::where('sample', true)->lockForUpdate()->find($id);
            PackageError::check($batch !== null, '该示例已撤销或不存在。');
            $journal = $batch->journal;
            $removed = $kept = 0;
            foreach ($journal['items'] as $key => $digest) {
                $content = Content::lockForUpdate()->find($key);
                if (!$content) continue;
                if (hash_equals($digest, $this->signature($content))) {
                    $content->delete();
                    ++$removed;
                } else {
                    ++$kept;
                }
            }
            $site = Setting::site();
            $changed = false;
            foreach ($journal['settings'] as $key => $setting) {
                if ($site[$key] !== $setting['value']) continue;
                if (in_array($key, ContentFormat::ARTWORK, true) && $setting['before'] &&
                    !Storage::disk('local')->exists($setting['before'])) continue;
                $site[$key] = $setting['before'];
                $changed = true;
            }
            if ($changed) {
                Setting::updateOrCreate(['key'=>'site'], ['value'=>$site]);
                app(Publisher::class)->request(withdraw:true);
            }
            $files = [];
            $used = $this->usedFiles();
            foreach ($journal['media'] as $assetId => $record) {
                $asset = MediaAsset::lockForUpdate()->find($assetId);
                $name = $record['path'];
                if (!$asset || $asset->title !== $record['title'] || $asset->path !== $name || isset($used[$name])) continue;
                $local = Storage::disk('local')->path($name);
                if (!is_file($local) || is_link($local) || !hash_equals($record['sha256'], hash_file('sha256', $local))) continue;
                $asset->delete();
                $files[] = $name;
            }
            $batch->delete();
            DB::afterCommit(fn () => $this->discardUnreferenced($files));
            return compact('removed','kept');
        });
    }

    private function usedFiles(): array
    {
        $paths = array_fill_keys(array_filter(Arr::only(Setting::site(), ContentFormat::ARTWORK)), true);
        foreach (Content::select(['id','media','metadata','body'])->lazyById(100) as $row) {
            foreach (ContentFormat::references($row->toArray()) as $ref) $paths[$ref] = true;
            preg_match_all('~media/[a-zA-Z0-9_-]+\.(?:jpe?g|png|gif|webp|mp4|webm)~', $row->body ?? '', $matches);
            foreach ($matches[0] as $ref) $paths[$ref] = true;
        }
        return $paths;
    }

    private function discardUnreferenced(array $files): void
    {
        if (!$files) return;
        $used = $this->usedFiles();
        foreach ($files as $name) {
            if (!preg_match('~^media/import-[a-f0-9-]{36}\.(?:jpe?g|png|gif|webp|mp4|webm)$~D', $name) ||
                isset($used[$name]) || MediaAsset::where('path',$name)->exists()) continue;
            Storage::disk('local')->delete($name);
        }
    }
}

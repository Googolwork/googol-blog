<?php

namespace App\Services\Transfer;

use App\Models\Content;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;

final class ContentFormat
{
    public const KINDS = ['article' => '文章', 'project' => '项目', 'diary' => '日记', 'gallery' => '相册', 'video' => '视频'];
    public const ARTWORK = ['hero_image', 'hero_image_dark', 'guestbook_image'];
    public const DISPLAY = ['postsPerIndex', ...self::ARTWORK];
    public const MEDIA = '~^media/[a-zA-Z0-9_-]{1,180}\.(?:jpe?g|png|gif|webp|mp4|webm)$~D';
    private const FIELDS = ['kind', 'slug', 'title', 'description', 'status', 'visibility', 'published_at', 'featured', 'sort_order', 'tags', 'media'];
    private const METADATA = ['source_url', 'demo_url', 'demo_tool', 'stack', 'project_status', 'mood', 'bilibili_url', 'video_file', 'library_media', 'image_captions'];

    public static function encode(array $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }

    public static function item(Content $content): array
    {
        $item = Arr::only($content->toArray(), self::FIELDS);
        $item['published_at'] = $content->published_at?->utc()->toIso8601String();
        $item['metadata'] = Arr::only($content->metadata ?? [], self::METADATA);
        $item['body'] = $content->body ?? '';
        return $item;
    }

    public static function references(array $item): array
    {
        return array_values(array_unique(array_filter([
            ...($item['media'] ?? []), ...($item['metadata']['library_media'] ?? []),
            $item['metadata']['video_file'] ?? null,
        ])));
    }

    public static function display(array $site): array
    {
        PackageError::check(!array_diff(array_keys($site), self::DISPLAY), '展示配置包含不支持的字段。');
        if (isset($site['postsPerIndex'])) {
            $count = $site['postsPerIndex'];
            PackageError::check(is_int($count) && $count >= 1 && $count <= 20, '首页文章数量应在 1 到 20 之间。');
        } else {
            unset($site['postsPerIndex']);
        }
        foreach (self::ARTWORK as $key) {
            if (isset($site[$key])) {
                PackageError::check(is_string($site[$key]) && preg_match(self::MEDIA, $site[$key]) &&
                    !preg_match('~\.(mp4|webm)$~', $site[$key]), '展示配置包含无效图片。');
            } else {
                unset($site[$key]);
            }
        }
        return $site;
    }

    public static function parse(array $item, string $body, string $path): array
    {
        PackageError::check(!array_diff(array_keys($item), [...self::FIELDS, 'metadata']), '内容含有不支持的字段：'.$path);
        $fields = Validator::make($item, [
            'kind' => 'required|in:'.implode(',', array_keys(self::KINDS)),
            'slug' => ['required', 'string', 'max:180', 'regex:~^[a-z0-9]+(?:-[a-z0-9]+)*$~D'],
            'title' => 'required|string|max:180',
            'description' => 'nullable|string|max:500',
            'tags' => 'nullable|array|list|max:100', 'tags.*' => 'string|min:1|max:120',
            'featured' => 'sometimes|boolean', 'sort_order' => 'sometimes|integer|between:-2147483648,2147483647',
            'published_at' => ['nullable', 'string', 'date', 'regex:~^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(?:\.\d{1,6})?(?:Z|[+-]\d\d:\d\d)$~D'],
            'metadata' => 'nullable|array:'.implode(',', self::METADATA),
            'metadata.mood' => 'nullable|string|max:180',
            'metadata.source_url' => 'nullable|string|url:http,https|max:2000',
            'metadata.demo_url' => 'nullable|string|url:http,https|max:2000',
            'metadata.demo_tool' => 'nullable|in:palette,dither,typeset',
            'metadata.project_status' => 'nullable|in:active,released,archived',
            'metadata.stack' => 'nullable|array|list|max:100', 'metadata.stack.*' => 'string|max:120',
            'metadata.bilibili_url' => ['nullable','string','max:2000','url:https','regex:~^https://(?:www\.)?bilibili\.com/video/BV[a-zA-Z0-9]+/?(?:\?.*)?$~D'],
            'metadata.image_captions' => 'nullable|string|max:5000',
            'metadata.video_file' => ['nullable','string','regex:~^media/[a-zA-Z0-9_-]{1,180}\.(mp4|webm)$~D'],
            'media' => 'nullable|array|list|max:250', 'media.*' => ['string','regex:'.self::MEDIA],
            'metadata.library_media' => 'nullable|array|list|max:250',
            'metadata.library_media.*' => ['string','regex:'.self::MEDIA],
        ]);
        PackageError::check(!$fields->fails() && mb_check_encoding($body, 'UTF-8') && !str_contains($body, "\0"), '字段或正文格式错误：'.$path);
        PackageError::check($path === 'content/'.$item['kind'].'/'.$item['slug'].'.json', '文件名与内容地址不匹配。');
        if (!in_array($item['visibility'] ?? null, ['private','public'], true) ||
            !in_array($item['status'] ?? null, ['published','draft'], true) ||
            ($item['status'] === 'published' && empty($item['published_at']))) {
            $item['status'] = 'draft';
            $item['visibility'] = 'private';
        }
        if (isset($item['published_at'])) {
            $item['published_at'] = \Carbon\CarbonImmutable::parse($item['published_at'])->utc()->toDateTimeString();
        }
        $item['body'] = $body;
        return $item;
    }
}

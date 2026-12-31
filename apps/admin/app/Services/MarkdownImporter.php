<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

class MarkdownImporter
{
    public function parse(string $markdown, string $timezone = 'UTC'): array
    {
        $meta = [];
        $body = preg_replace('/^\xEF\xBB\xBF/', '', $markdown);
        if (!mb_check_encoding($body, 'UTF-8') || str_contains($body, "\0")) {
            throw new InvalidArgumentException('请选择 UTF-8 编码的 Markdown 文档。');
        }
        if (preg_match('/\A---[ \t]*\R(.*?)^---[ \t]*(?:\R|\z)(.*)\z/ms', $body, $matches)) {
            try {
                $meta = Yaml::parse($matches[1], Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE | Yaml::PARSE_DATETIME) ?? [];
            } catch (ParseException) {
                throw new InvalidArgumentException('文档顶部的 YAML 格式有误，请检查缩进和字段值。');
            }
            if (!is_array($meta) || ($meta && array_is_list($meta))) {
                throw new InvalidArgumentException('文档顶部请使用“字段: 值”的格式。');
            }
            $body = $matches[2];
        } elseif (preg_match('/\A---[ \t]*\R[ \t]*[a-zA-Z_][\w-]*\s*:/', $body)) {
            throw new InvalidArgumentException('文档顶部的 YAML 未结束，请补齐单独一行的 ---。');
        }

        $body = trim($body);
        foreach (['title', 'excerpt', 'description'] as $key) {
            if (isset($meta[$key]) && !is_scalar($meta[$key])) {
                throw new InvalidArgumentException('标题和摘要应为文本。');
            }
        }
        $title = trim((string) ($meta['title'] ?? ''));
        if ($title === '' && preg_match('/^#[ \t]+(.+)$/m', $body, $match)) $title = trim($match[1]);
        $plain = trim(preg_replace('/^#{1,6}[ \t]+.*$|[*_>\x60\[\]()]|!/m', '', $body));
        $paragraph = preg_split('/\R\s*\R/', $plain)[0] ?? '';
        $excerpt = trim((string) ($meta['excerpt'] ?? $meta['description'] ?? $paragraph));

        $field = static fn (string $key, string $default) => !array_key_exists($key, $meta)
            ? $default : (is_string($meta[$key]) ? strtolower(trim($meta[$key])) : '');
        $status = $field('status', 'published');
        $visibility = $field('visibility', 'public');
        if (!in_array($status, ['published', 'draft'], true) || !in_array($visibility, ['public', 'private'], true) ||
            (array_key_exists('draft', $meta) && !is_bool($meta['draft'])) ||
            (array_key_exists('private', $meta) && !is_bool($meta['private']))) {
            $status = 'draft';
            $visibility = 'private';
        }
        if (!empty($meta['draft'])) $status = 'draft';
        if (!empty($meta['private'])) $visibility = 'private';

        $date = $meta['date'] ?? CarbonImmutable::now($timezone)->toDateString();
        if ($date instanceof DateTimeInterface) {
            // YAML treats an unquoted calendar date as midnight UTC.
            $date = $date->format('H:i:s') === '00:00:00' ? $date->format('Y-m-d') : $date->format(DATE_ATOM);
        }
        if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}(?:[T ].+)?$/D', $date) || strtotime($date) === false) {
            throw new InvalidArgumentException('日期应为 YYYY-MM-DD 或带时间的 ISO 日期。');
        }
        return [
            'title' => Str::limit($title !== '' ? $title : '未命名内容', 180, ''),
            'description' => Str::limit($excerpt, 500, ''),
            'body' => $body,
            'published_at' => CarbonImmutable::parse($date, $timezone)->utc()->toDateTimeString(),
            'status' => $status,
            'visibility' => $visibility,
        ];
    }
}

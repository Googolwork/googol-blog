<?php

namespace App\Services;

use Illuminate\Support\Str;

class MarkdownImporter
{
    public function parse(string $markdown): array
    {
        $frontmatter = [];
        $body = $markdown;
        if (preg_match('/\A---\s*\R(.*?)\R---\s*\R?(.*)\z/s', $markdown, $matches)) {
            $parsed = \Symfony\Component\Yaml\Yaml::parse($matches[1], \Symfony\Component\Yaml\Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE);
            if (!is_array($parsed)) throw new \InvalidArgumentException('Markdown front matter must be a YAML mapping.');
            $frontmatter = $parsed;
            $body = $matches[2];
        }
        $body = trim($body);
        $title = trim((string) ($frontmatter['title'] ?? ''));
        if ($title === '' && preg_match('/^#\s+(.+)$/m', $body, $match)) $title = trim($match[1]);
        $title = $title !== '' ? Str::limit($title, 180, '') : '未命名内容';
        $plain = trim(preg_replace('/^#{1,6}\s+|[*_>`\[\]()]|!/', '', $body) ?? '');
        $paragraph = preg_split('/\R\s*\R/', $plain)[0] ?? '';
        $excerpt = trim((string) ($frontmatter['excerpt'] ?? $frontmatter['description'] ?? $paragraph));
        $date = $frontmatter['date'] ?? now()->toDateString();
        return [
            'title' => $title,
            'description' => Str::limit($excerpt, 500, ''),
            'body' => $body,
            'published_at' => $date,
            'status' => strtolower((string) ($frontmatter['status'] ?? 'published')) === 'draft' ? 'draft' : 'published',
        ];
    }
}

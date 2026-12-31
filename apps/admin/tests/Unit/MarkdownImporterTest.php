<?php

namespace Tests\Unit;

use App\Services\MarkdownImporter;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class MarkdownImporterTest extends TestCase
{
    public function test_plain_documents_use_first_heading_and_separate_paragraph(): void
    {
        $item = (new MarkdownImporter)->parse("\xEF\xBB\xBF# 回声\r\n\r\n第一段。\r\n\r\n第二段。");
        $this->assertSame('回声', $item['title']);
        $this->assertSame('第一段。', $item['description']);
        $this->assertSame('published', $item['status']);
        $this->assertSame('public', $item['visibility']);
        $this->assertStringContainsString('第二段。', $item['body']);
    }

    public function test_unquoted_yaml_date_uses_site_calendar_and_private_is_preserved(): void
    {
        $item = (new MarkdownImporter)->parse("---\ntitle: 闭馆后\ndate: 2026-09-02\nvisibility: private\n---\n## 小记\n日记正文", 'Asia/Shanghai');
        $this->assertSame('2026-09-01 16:00:00', $item['published_at']);
        $this->assertSame('闭馆后', $item['title']);
        $this->assertSame("## 小记\n日记正文", $item['body']);
        $this->assertSame('private', $item['visibility']);
        $this->assertSame('published', $item['status']);
        $this->assertSame('日记正文', $item['description']);
    }

    public function test_unknown_restrictions_default_to_private_draft(): void
    {
        $importer = new MarkdownImporter;
        foreach (['visibility: friends', 'status: pending', 'status: null', 'visibility: [private]', 'private: maybe'] as $field) {
            $item = $importer->parse("---\n".$field."\n---\n一行内容。");
            $this->assertSame('private', $item['visibility'], $field);
            $this->assertSame('draft', $item['status'], $field);
        }
        $item = $importer->parse("---\nprivate: true\ndraft: true\n---\n保留");
        $this->assertSame('draft', $item['status']);
        $this->assertSame('private', $item['visibility']);
    }

    public function test_unclosed_front_matter_is_not_treated_as_public_prose(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new MarkdownImporter)->parse("---\nvisibility: private\n# 仅自己可见");
    }

    public function test_invalid_yaml_fields_require_correction(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new MarkdownImporter)->parse("---\nvisibility: [private\n---\n无效");
    }
}

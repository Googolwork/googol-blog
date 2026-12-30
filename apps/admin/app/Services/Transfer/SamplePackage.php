<?php

namespace App\Services\Transfer;

final class SamplePackage
{
    public function __construct(private readonly ContentArchive $archive) {}

    public function write(string $target): void
    {
        $items = require resource_path('sample/entries.php');
        $this->archive->write($target, $items, [
            'hero_image'=>'media/journal-studio.webp',
            'hero_image_dark'=>'media/journal-studio-night.webp',
        ], resource_path('sample'), 'Asia/Shanghai');
    }
}

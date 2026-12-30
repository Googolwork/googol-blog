<?php

namespace App\Console\Commands;

use App\Services\Transfer\{ContentArchive, ContentImport, PackageError};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{File, Storage};

final class Transfer extends Command
{
    protected $signature = 'blog:transfer {action : export|preview|import} {file : Filename in storage/app/private/packages}
        {--display} {--include-nonpublic} {--confirm-private} {--rename} {--confirm= : Fingerprint from preview}';
    protected $description = 'Transfer a content package without the browser upload limit';

    public function handle(ContentArchive $archive, ContentImport $import): int
    {
        $name = $this->argument('file');
        if (!preg_match('~^[A-Za-z0-9_-]{1,100}\.zip$~D', $name)) {
            $this->error('Supply a simple ZIP filename, without a directory.');
            return self::FAILURE;
        }
        $dir = Storage::disk('local')->path('packages');
        File::ensureDirectoryExists($dir, 0700);
        $file = $dir.'/'.$name;
        try {
            PackageError::check(!is_link($file), '不支持文件链接。');
            switch ($this->argument('action')) {
                case 'export':
                    PackageError::check(!$this->option('include-nonpublic') || $this->option('confirm-private'), '未确认导出未公开内容。');
                    $archive->export($file, $this->option('include-nonpublic'), $this->option('display'));
                    chmod($file, 0600);
                    $this->line(hash_file('sha256', $file).'  '.$name);
                    break;
                case 'preview':
                    $this->line(\App\Services\Transfer\ContentFormat::encode($import->preview($file)));
                    break;
                case 'import':
                    $result = $import->apply($file, (string)$this->option('confirm'), $this->option('rename'), $this->option('display'));
                    $this->line(json_encode($result, JSON_THROW_ON_ERROR));
                    break;
                default:
                    throw new PackageError('Specify export, preview or import.');
            }
        } catch (PackageError $error) {
            $this->error($error->getMessage());
            return self::FAILURE;
        }
        return self::SUCCESS;
    }
}

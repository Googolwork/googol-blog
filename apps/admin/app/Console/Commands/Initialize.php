<?php
namespace App\Console\Commands;
use App\Models\User; use Illuminate\Console\Command; use Illuminate\Support\Facades\File;
class Initialize extends Command {
    protected $signature='blog:initialize';
    protected $description='Initialize persistent secrets without creating a default administrator';
    public function handle():int {
        if (!User::exists()) {
            $file=config('blog.setup_token_file');
            File::ensureDirectoryExists(dirname($file));
            if (!is_file($file)) {
                File::put($file,bin2hex(random_bytes(24)));
                chmod($file,0600);
                $this->line('Use bash ops/blogctl.sh token in a private terminal to complete setup.');
            }
        } elseif (is_file(config('blog.setup_token_file'))) {
            File::delete(config('blog.setup_token_file'));
        }
        return self::SUCCESS;
    }
}

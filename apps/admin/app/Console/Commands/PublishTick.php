<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use App\Services\Publisher;
class PublishTick extends Command {
    protected $signature = 'blog:tick'; protected $description = 'Export pending publication snapshots and import build results';
    public function handle(Publisher $publisher): int { $publisher->tick(); return self::SUCCESS; }
}

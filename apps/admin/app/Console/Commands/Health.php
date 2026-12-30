<?php
namespace App\Console\Commands;
use Illuminate\Console\Command; use Illuminate\Support\Facades\DB;
class Health extends Command {protected $signature='blog:health';protected $description='Check application database';public function handle():int{DB::select('select 1');return self::SUCCESS;}}

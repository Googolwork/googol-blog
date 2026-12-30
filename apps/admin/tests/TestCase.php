<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected string $temporary;

    protected function setUp(): void
    {
        parent::setUp();
        $this->temporary = sys_get_temp_dir().'/googol-test-'.bin2hex(random_bytes(8));
        \Illuminate\Support\Facades\File::ensureDirectoryExists($this->temporary);
        config(['blog.exchange'=>$this->temporary.'/exchange', 'blog.setup_token_file'=>$this->temporary.'/setup-token']);
    }

    protected function tearDown(): void
    {
        \Illuminate\Support\Facades\File::deleteDirectory($this->temporary);
        parent::tearDown();
    }
}

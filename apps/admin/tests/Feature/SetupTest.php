<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SetupTest extends TestCase
{
    public function test_first_run_needs_a_valid_token_and_closes_after_install(): void
    {
        File::put(config('blog.setup_token_file'),'test-installation-token');
        $this->get('/setup')->assertOk()->assertSee('Europe/Paris')->assertSee('bash ops/blogctl.sh token');
        $data=['token'=>'wrong','title'=>'测试博客','author'=>'Tester','timezone'=>'Asia/Shanghai','url'=>'https://example.com','email'=>'test@example.com','password'=>'test-password-12345','password_confirmation'=>'test-password-12345'];
        $this->post('/setup',$data)->assertForbidden();
        $data['token']='test-installation-token';
        $this->post('/setup',$data)->assertRedirect('/admin/login');
        $this->assertTrue(Hash::check('test-password-12345',User::firstOrFail()->password));
        $this->assertFileDoesNotExist(config('blog.setup_token_file'));
        $this->get('/setup')->assertNotFound();
        $this->post('/setup',$data)->assertNotFound();
    }

    public function test_setup_rejects_urls_with_paths_or_credentials(): void
    {
        File::put(config('blog.setup_token_file'),'test-installation-token');
        $data=['token'=>'test-installation-token','title'=>'测试博客','author'=>'Tester','timezone'=>'Asia/Shanghai','url'=>'https://user:password@example.com/path','email'=>'test@example.com','password'=>'test-password-12345','password_confirmation'=>'test-password-12345'];
        $this->post('/setup',$data)->assertSessionHasErrors('url');
        $data['url']='https://person@example.com/';
        $this->post('/setup',$data)->assertSessionHasErrors('url');
        $this->assertDatabaseCount('users',0);
    }
}

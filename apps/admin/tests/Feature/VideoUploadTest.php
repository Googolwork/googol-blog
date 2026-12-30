<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VideoUploadTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        User::factory()->create();
    }

    private function createUpload(int $size = 24): string
    {
        return $this->postJson('/api/admin/video-uploads', ['name'=>'sample.mp4', 'size'=>$size])
            ->assertCreated()->json('id');
    }

    public function test_unauthenticated_upload_is_denied(): void
    {
        $this->postJson('/api/admin/video-uploads',['name'=>'sample.mp4','size'=>24])->assertUnauthorized();
    }

    public function test_size_and_extension_limits_are_enforced(): void
    {
        $this->actingAs(User::first());
        $this->postJson('/api/admin/video-uploads',['name'=>'sample.php','size'=>24])->assertUnprocessable();
        $this->postJson('/api/admin/video-uploads',['name'=>'sample.mp4','size'=>524288001])->assertUnprocessable();
    }

    public function test_order_size_retry_and_completion(): void
    {
        $this->actingAs(User::first());
        config(['blog.upload_chunk_bytes'=>16]);
        $video = pack('N',24).'ftypmp42'.pack('N',0).'mp42isom';
        $id = $this->createUpload(strlen($video));
        $base = '/api/admin/video-uploads/'.$id;
        $this->postJson($base.'/complete')->assertConflict();
        $this->call('PUT',$base.'/chunks/1',server:['CONTENT_TYPE'=>'application/octet-stream','HTTP_ACCEPT'=>'application/json'],content:substr($video,16))->assertConflict();
        $this->call('PUT',$base.'/chunks/0',server:['CONTENT_TYPE'=>'application/octet-stream','HTTP_ACCEPT'=>'application/json'],content:'wrong')->assertUnprocessable();
        $this->call('PUT',$base.'/chunks/0',server:['CONTENT_TYPE'=>'application/octet-stream','HTTP_ACCEPT'=>'application/json'],content:substr($video,0,16))->assertOk()->assertJsonPath('offset',16);
        $this->call('PUT',$base.'/chunks/0',server:['CONTENT_TYPE'=>'application/octet-stream','HTTP_ACCEPT'=>'application/json'],content:substr($video,0,16))->assertOk()->assertJsonPath('offset',16);
        $this->call('PUT',$base.'/chunks/1',server:['CONTENT_TYPE'=>'application/octet-stream','HTTP_ACCEPT'=>'application/json'],content:substr($video,16))->assertOk()->assertJsonPath('offset',24);
        $path=$this->postJson($base.'/complete')->assertOk()->json('path');
        $this->assertSame($video,Storage::disk('local')->get($path));
        $this->postJson($base.'/complete')->assertOk()->assertJsonPath('path',$path);
        $this->deleteJson($base)->assertNoContent();
        Storage::disk('local')->assertExists($path);
    }

    public function test_other_admin_cannot_access_the_upload(): void
    {
        $this->actingAs(User::first());
        $id=$this->createUpload();
        $this->actingAs(User::factory()->create());
        $this->getJson('/api/admin/video-uploads/'.$id)->assertForbidden();
        $this->deleteJson('/api/admin/video-uploads/'.$id)->assertForbidden();
    }

    public function test_invalid_media_is_not_published_as_video(): void
    {
        $this->actingAs(User::first());
        $id=$this->createUpload(4);
        $this->call('PUT','/api/admin/video-uploads/'.$id.'/chunks/0',server:['CONTENT_TYPE'=>'application/octet-stream','HTTP_ACCEPT'=>'application/json'],content:'fake')->assertOk();
        $this->postJson('/api/admin/video-uploads/'.$id.'/complete')->assertUnprocessable();
    }

    public function test_private_video_preview_supports_ranges_and_requires_authentication(): void
    {
        $video = pack('N',24).'ftypmp42'.pack('N',0).'mp42isom';
        Storage::disk('local')->put('media/sample.mp4', $video);
        $this->get('/private-media/media/sample.mp4')->assertForbidden();
        $this->actingAs(User::first());
        $this->get('/private-media/media/sample.mp4', ['Range'=>'bytes=0-7'])
            ->assertStatus(206)->assertHeader('Content-Range','bytes 0-7/24')
            ->assertHeader('Content-Length','8');
        $this->get('/private-media/media/sample.mp4', ['Range'=>'bytes=30-40'])->assertStatus(416);
    }
}

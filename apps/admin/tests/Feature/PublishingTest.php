<?php

namespace Tests\Feature;

use App\Models\{Content, Publication, User};
use App\Services\Publisher;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class PublishingTest extends TestCase
{
    public function test_snapshot_excludes_private_draft_and_future_content(): void
    {
        foreach ([['public','published',now()->subDay(),'public-entry'],['private','published',now()->subDay(),'private-entry'],['public','draft',null,'draft-entry'],['public','published',now()->addDay(),'future-entry']] as [$visibility,$status,$published,$slug]) {
            Content::create(['kind'=>'diary','title'=>$slug,'slug'=>$slug,'visibility'=>$visibility,'status'=>$status,'published_at'=>$published,'body'=>'# Hello']);
        }
        app(Publisher::class)->tick();
        $requests=glob(config('blog.exchange').'/requests/*.json');
        $snapshot=json_decode(File::get($requests[0]),true);
        $this->assertCount(1,$snapshot['contents']);
        $this->assertSame('public-entry',$snapshot['contents'][0]['slug']);
        $this->assertStringNotContainsString('private-entry',File::get($requests[0]));
    }

    public function test_content_html_drops_scripts_and_unsafe_links(): void
    {
        Content::create(['kind'=>'project','title'=>'安全测试','slug'=>'safe','visibility'=>'public','status'=>'published','body'=>"<script>alert(1)</script>\n\n[unsafe](javascript:alert(1))\n\n```php\n<?php echo 1;\n```"]);
        app(Publisher::class)->tick();
        $snapshot=json_decode(File::get(glob(config('blog.exchange').'/requests/*.json')[0]),true);
        $this->assertStringNotContainsString('<script>',$snapshot['contents'][0]['html']);
        $this->assertStringNotContainsString('href="javascript:',$snapshot['contents'][0]['html']);
        $this->assertStringContainsString('<pre><code',$snapshot['contents'][0]['html']);
    }

    public function test_build_result_updates_history(): void
    {
        app(Publisher::class)->request();
        app(Publisher::class)->tick();
        $record=Publication::firstOrFail();
        File::put(config('blog.exchange').'/results/'.$record->id.'.json',json_encode(['status'=>'published','message'=>'ok']));
        app(Publisher::class)->tick();
        $this->assertSame('published',$record->fresh()->status);
    }

    public function test_authenticated_admin_sections_render(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (['','articles','projects','diaries','galleries','videos','media','guestbook/guestbooks','site-settings','publishing'] as $path) {
            $this->get('/admin'.($path ? '/'.$path : ''))->assertOk();
        }
    }
}

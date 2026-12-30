<?php

namespace Tests\Feature;

use App\Filament\Pages\SiteSettings;
use App\Models\{Content, MediaAsset, Publication, Setting, User};
use App\Services\Publisher;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class PublishingTest extends TestCase
{
    public function test_homepage_artwork_and_public_contact_are_explicit_site_settings(): void
    {
        $this->actingAs($admin = User::factory()->create());
        Storage::fake('local');
        $path = 'media/illustration.webp';
        Storage::disk('local')->put($path, 'sample');
        MediaAsset::create(['path' => $path, 'title' => '插画']);
        $this->assertNull(Setting::site()['contact_email']);
        Livewire::test(SiteSettings::class)
            ->set('data.url', 'https://example.org/')
            ->set('data.contact_email', 'public@example.org')
            ->set('data.hero_image', $path)
            ->set('data.guestbook_image', $path)
            ->set('data.socials', [['label' => 'Docs', 'url' => 'https://example.org/docs']])
            ->call('save')
            ->assertHasNoErrors();
        app(Publisher::class)->tick();
        $file = File::get(glob(config('blog.exchange').'/requests/*.json')[0]);
        $site = json_decode($file, true)['site'];
        $this->assertSame($path, $site['hero_image']);
        $this->assertSame($path, $site['guestbook_image']);
        $this->assertSame('public@example.org', $site['contact_email']);
        $this->assertSame('Docs', $site['socials'][0]['label']);
        $this->assertStringNotContainsString($admin->email, $file);
    }

    public function test_invalid_public_contact_and_unlisted_media_are_rejected(): void
    {
        $this->actingAs(User::factory()->create());
        Livewire::test(SiteSettings::class)
            ->set('data.contact_email', 'wrong')
            ->set('data.hero_image_dark', 'media/not-listed.webp')
            ->call('save')
            ->assertHasErrors(['data.contact_email','data.hero_image_dark']);
        $this->assertNull(Setting::site()['hero_image_dark']);
    }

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
        $finished = $record->fresh()->updated_at;
        $this->travel(30)->minutes();
        app(Publisher::class)->tick();
        $this->assertTrue($finished->equalTo($record->fresh()->updated_at));
    }

    public function test_dashboard_links_and_media_previews_are_admin_only(): void
    {
        $this->get('/admin')->assertRedirect();
        $this->actingAs(User::factory()->create());
        Content::create(['kind'=>'project','title'=>'测试项目','visibility'=>'private','status'=>'published']);
        Content::create(['kind'=>'article','title'=>'测试文章','visibility'=>'public','status'=>'published']);
        MediaAsset::create(['path'=>'media/test.webp','title'=>'插画']);
        MediaAsset::create(['path'=>'media/movie.mp4','title'=>'短片']);
        Livewire::test(\App\Filament\Widgets\SiteOverview::class)
            ->assertSee('公开内容')->assertSee('1 篇文章 · 0 个项目')->assertSee('待审核留言');
        Livewire::test(\App\Filament\Widgets\RecentContent::class)
            ->assertSee('测试项目')->assertSee('私密')->assertSee('测试文章')->assertSee('写文章');
        Livewire::test(\App\Filament\Resources\Media\Pages\ManageMedia::class)
            ->assertSee('/private-media/media/test.webp', false)
            ->filterTable('type','video')->assertSee('短片')->assertDontSee('插画')
            ->filterTable('type','image')->assertSee('插画')->assertDontSee('短片');
    }

    public function test_avatar_is_local_and_does_not_send_the_administrator_name_to_an_external_service(): void
    {
        $admin = User::factory()->create(['name'=>'<Private name>']);
        $avatar = $admin->getFilamentAvatarUrl();
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $avatar);
        $this->assertStringContainsString('&lt;', base64_decode(explode(',', $avatar)[1]));
    }

    public function test_authenticated_admin_sections_render(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (['','articles','projects','diaries','galleries','videos','media','guestbook/guestbooks','site-settings','publishing'] as $path) {
            $this->get('/admin'.($path ? '/'.$path : ''))->assertOk();
        }
    }
}

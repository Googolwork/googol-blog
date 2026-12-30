<?php

namespace Tests\Feature;

use App\Models\{Content, ContentBatch, GuestbookEntry, MediaAsset, Publication, Setting, User};
use App\Services\Publisher;
use App\Services\Transfer\{ContentArchive, ContentImport, PackageError, SamplePackage};
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

final class ContentTransferTest extends TestCase
{
    private string $sample;
    private ContentImport $import;
    private ContentArchive $archive;

    public function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->archive = app(ContentArchive::class);
        $this->import = app(ContentImport::class);
        $this->sample = $this->temporary.'/sample.zip';
        app(SamplePackage::class)->write($this->sample);
    }

    public function test_sample_is_optional_idempotent_and_undo_preserves_edits_and_references(): void
    {
        $p = $this->import->preview($this->sample);
        $this->assertSame(7, array_sum($p['kinds']));
        $this->assertSame(['公开'=>7], $p['states']);
        $this->assertSame(12, $p['media']);
        $this->assertSame(0, Content::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame(7, $this->import->apply($this->sample, $p['fingerprint'], false, true, true)['imported']);
        $this->assertSame(12, MediaAsset::count());
        app(Publisher::class)->tick();
        $this->assertTrue($this->import->apply($this->sample, $p['fingerprint'], true, true, true)['already']);
        app(Publisher::class)->tick();
        $this->assertSame(1, Publication::count());
        $this->assertSame(1, ContentBatch::count());
        $this->assertNotNull(Setting::site()['hero_image']);
        $gallery = Content::whereKind('gallery')->firstOrFail();
        $gallery->update(['title'=>'我改过了']);
        $image = Content::whereKind('article')->first()->media[0];
        Content::create(['kind'=>'diary','title'=>'个人草稿','status'=>'draft','visibility'=>'private','media'=>[$image]]);
        $result = $this->import->undoSample(ContentBatch::first()->id);
        $this->assertSame(['removed'=>6,'kept'=>1],$result);
        $this->assertSame(2, Content::count());
        $this->assertSame('我改过了',$gallery->refresh()->title);
        $this->assertNull(Setting::site()['hero_image']);
        $this->assertCount(5, Storage::disk('local')->allFiles('media'));
        Storage::disk('local')->assertExists([...$gallery->media, $image]);
        $this->assertSame(0, ContentBatch::count());
    }

    public function test_portable_content_round_trip_excludes_identity_and_private_by_default(): void
    {
        $p = $this->import->preview($this->sample);
        $this->import->apply($this->sample, $p['fingerprint'], false, true, true);
        Setting::where('key','site')->update(['value'=>array_replace(Setting::site(), [
            'title'=>'Secret Title', 'author'=>'Secret User', 'contact_email'=>'hidden@example.org',
            'socials'=>[['label'=>'Hidden','url'=>'https://example.org/secret']],
        ])]);
        GuestbookEntry::create(['name'=>'Reader','body'=>'Do not export','status'=>'pending']);
        User::factory()->create();
        foreach (['private','draft','later'] as $key) {
            Content::create(['kind'=>'diary','title'=>$key,'slug'=>$key,'body'=>'Secret note',
                'status'=>$key==='draft'?'draft':'published','visibility'=>$key==='private'?'private':'public',
                'published_at'=>$key==='later'?now()->addDay():now()->subDay()]);
        }
        $public = $this->temporary.'/public.zip';
        $this->archive->export($public, false, true);
        $this->assertSame(['公开'=>7], $this->import->preview($public)['states']);
        $zip = new ZipArchive();
        $zip->open($public);
        $this->assertSame(['hero_image','hero_image_dark','postsPerIndex'],
            array_keys(json_decode($zip->getFromName('site.json'), true)));
        $this->assertStringContainsString('36em', $zip->getFromName('content/article/a-readable-measure.md'));
        for ($i=0;$i<$zip->numFiles;++$i) {
            if (str_starts_with($zip->getNameIndex($i),'media/')) continue;
            $this->assertDoesNotMatchRegularExpression('/Secret|hidden@|Do not export|example.org|app-key|password/i',$zip->getFromIndex($i));
        }
        $zip->close();
        $all = $this->temporary.'/all.zip';
        $this->archive->export($all, true);
        $preview = $this->import->preview($all);
        $this->assertSame(10, $preview['conflicts']);
        $this->assertSame(1, $preview['states']['私密']);
        $this->assertSame(1, $preview['states']['定时']);
        $this->assertSame(1, $preview['states']['草稿']);
        $skip = $this->import->apply($all, $preview['fingerprint']);
        $this->assertSame(10, $skip['skipped']);
        $this->assertSame(12, MediaAsset::count());
        $this->assertSame(10, $this->import->apply($all, $preview['fingerprint'], true)['imported']);
        $this->assertSame(20, Content::count());
        $this->assertSame(14, Content::publiclyVisible()->count());
        $this->assertSame('palette', Content::whereSlug('paper-swatches-2')->first()->metadata['demo_tool']);
        $gallery = Content::whereSlug('between-tides-2')->first();
        $this->assertCount(4,$gallery->media);
        $this->assertStringContainsString('帆船',$gallery->metadata['image_captions']);
        Storage::disk('local')->assertExists(Content::whereSlug('night-bus-2')->first()->metadata['video_file']);
    }

    public function test_unknown_visibility_becomes_private_and_invalid_input_never_commits(): void
    {
        $zip = new ZipArchive();
        $zip->open($this->sample);
        $name = 'content/diary/after-the-rain.json';
        $manifest = json_decode($zip->getFromName('manifest.json'), true);
        $json = json_decode($zip->getFromName($name), true);
        $json['visibility'] = 'unexpected';
        $raw = json_encode($json);
        $manifest['files'][$name] = ['sha256'=>hash('sha256',$raw),'bytes'=>strlen($raw)];
        $zip->addFromString('manifest.json',json_encode($manifest));
        $zip->addFromString($name,$raw);
        $zip->close();
        $p = $this->import->preview($this->sample);
        $this->assertSame(1, $p['states']['草稿']);
        $this->import->apply($this->sample, $p['fingerprint']);
        $this->assertSame('private', Content::whereKind('diary')->first()->visibility);
        foreach (['content/diary/after-the-rain.md','../example.txt'] as $index=>$entry) {
            $bad = $this->temporary.'/bad-'.$index.'.zip';
            copy($this->sample, $bad);
            $zip->open($bad);
            $zip->addFromString($entry, 'replaced');
            $zip->close();
            try {
                $this->import->preview($bad);
                $this->fail('Damaged archive accepted.');
            } catch (PackageError $error) {
                $this->assertNotEmpty($error->getMessage());
            }
        }
        $this->assertSame([],Storage::disk('local')->allFiles('transfers'));
        $this->assertSame(1, ContentBatch::count());
    }

    public function test_interrupted_import_rolls_back_database_media_and_publication(): void
    {
        $p = $this->import->preview($this->sample);
        $events = Content::getEventDispatcher();
        Content::setEventDispatcher(clone $events);
        try {
            Content::creating(function ($row) {
                if ($row->kind === 'video') throw new \RuntimeException('fixture failure');
            });
            $this->import->apply($this->sample, $p['fingerprint']);
            $this->fail('Import did not fail.');
        } catch (\RuntimeException $e) {
            $this->assertSame('fixture failure', $e->getMessage());
        } finally {
            Content::setEventDispatcher($events);
        }
        app(Publisher::class)->tick();
        $this->assertSame(0, ContentBatch::count());
        $this->assertSame(0, MediaAsset::count());
        $this->assertSame(0, Content::count());
        $this->assertSame(0, Publication::count());
        $this->assertSame([],Storage::disk('local')->allFiles());
    }

    public function test_preview_confirm_export_and_undo_are_admin_only_and_require_current_session(): void
    {
        $owner = User::factory()->create();
        $this->post(route('transfers.export'))->assertRedirect('/admin/login');
        $this->actingAs($owner)->get('/admin/transfers')->assertOk()->assertSee('预览示例');
        $this->post(route('transfers.preview'),['sample'=>1])->assertRedirect('/admin/transfers');
        $id = session('transfer.id');
        $this->assertNotNull($id);
        $this->get('/admin/transfers')->assertOk()->assertSee('确认导入')->assertSee('公开 7');
        $this->post(route('transfers.confirm'), ['id'=>'stale'])->assertSessionHas('transfer_error');
        $this->assertSame(0,Content::count());
        $this->post(route('transfers.confirm'), ['id'=>$id])->assertSessionHas('transfer_ok');
        $this->assertSame(7,Content::count());
        $this->assertNull(Setting::site()['hero_image']);
        $this->get('/admin/transfers')->assertSee('撤销示例');
        $this->post(route('transfers.export'),['nonpublic'=>1])->assertSessionHas('transfer_error');
        $this->post(route('transfers.export'),['nonpublic'=>1,'confirm_private'=>1])->assertDownload();
        $this->post(route('transfers.undo'),['batch'=>ContentBatch::first()->id,'confirm'=>1])->assertSessionHas('transfer_ok');
        $this->assertSame(0,Content::count());
        $upload = \Illuminate\Http\UploadedFile::fake()->createWithContent('import.zip',file_get_contents($this->sample));
        $this->post(route('transfers.preview'), ['archive'=>$upload])->assertSessionHas('transfer');
        $id = session('transfer.id');
        $this->travel(31)->minutes();
        $this->post(route('transfers.confirm'), ['id'=>$id])->assertSessionHas('transfer_error');
        $this->assertSame(0, Content::count());
    }
}

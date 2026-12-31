<?php

namespace Tests\Feature;

use App\Filament\Pages\Publishing;
use App\Models\{Content, Publication, User};
use App\Services\{Publisher, ReleasePolicy};
use Illuminate\Support\Facades\{DB, File};
use Illuminate\Support\Str;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ReleasePolicyTest extends TestCase
{
    private function inventory(array $state): string
    {
        $id = (string) Str::uuid();
        $now = now()->toIso8601String();
        File::replace(config('blog.exchange').'/catalog.json', json_encode([
            'generated_at' => $now, 'current' => (string) Str::uuid(), 'active_scope' => $state['scope'],
            'active_generation' => $state['generation'], 'scope' => $state['scope'], 'bytes' => 128,
            'logical' => 512, 'reclaimable' => 0, 'free' => 30000, 'legacy' => 1, 'copied' => 0,
            'entries' => [['id'=>$id,'current'=>false,'retired'=>false,'pinned'=>true,'eligible'=>true,'candidate'=>false,'created_at'=>$now]],
        ], JSON_THROW_ON_ERROR));

        return $id;
    }

    public function test_withdrawal_invalidates_history_and_only_the_correct_build_unblocks_the_origin(): void
    {
        $policy = app(ReleasePolicy::class);
        $publisher = app(Publisher::class);
        $article = Content::create(['kind'=>'article','title'=>'Visible','slug'=>'sample',
            'status'=>'published','visibility'=>'public','published_at'=>now()->subDay()]);
        $before = $policy->read();
        $target = $this->inventory($before);
        $this->assertArrayHasKey($target, $policy->allowedTargets('rollback'));
        $this->actingAs(User::factory()->create());
        Livewire::test(Publishing::class)->assertSee('共享节省')->assertSee('已锁定')->assertSee('可回滚');
        $article->update(['visibility'=>'private']);
        $after = $policy->read();
        $this->assertNotSame($before['scope'], $after['scope']);
        $this->assertTrue($policy->blocked());
        $publisher->tick();
        $publisher->tick();
        $this->assertTrue($policy->blocked());
        $this->assertEmpty($policy->allowedTargets('rollback'));
        Livewire::test(Publishing::class)->assertSee('撤回中')->assertDontSee('可回滚');
        $this->inventory($after);
        $publisher->tick();
        $this->assertFalse($policy->blocked());
        $this->expectException(HttpException::class);
        $publisher->rollback($target);
    }

    public function test_previously_public_deletion_blocks_serving_and_draft_edits_do_not(): void
    {
        $policy = app(ReleasePolicy::class);
        $post = Content::create(['kind'=>'article','title'=>'Draft','status'=>'draft','visibility'=>'public']);
        $post->update(['title'=>'Other']);
        $this->assertFalse($policy->blocked());
        $post->update(['status'=>'published','published_at'=>now()->subHour()]);
        $post->delete();
        $this->assertTrue($policy->blocked());
    }

    public function test_failed_edit_does_not_queue_a_phantom_publication(): void
    {
        $service = app(Publisher::class);
        DB::beginTransaction();
        $service->request(withdraw:true);
        $this->assertTrue(app(ReleasePolicy::class)->blocked());
        DB::rollBack();
        $service->tick();
        $this->assertFalse(app(ReleasePolicy::class)->blocked());
        $this->assertSame(0, Publication::count());
    }

    public function test_incomplete_export_is_recovered_and_actions_do_not_become_releases(): void
    {
        $service = app(Publisher::class);
        $service->request();
        $base = config('blog.exchange');
        rename($base.'/dirty', $base.'/dirty.processing');
        $service->tick();
        $this->assertCount(1,glob($base.'/requests/*.json'));
        $record = $service->manage('preview');
        File::put($base.'/results/'.$record->id.'.json', json_encode(['status'=>'completed','message'=>'ok']));
        $service->tick();
        $this->assertSame('completed', $record->fresh()->status);
        $this->assertNull($record->fresh()->release_id);
    }

    public function test_intents_survive_a_worker_crash_and_are_coalesced(): void
    {
        DB::table('publication_intents')->insert([
            ['invalidate'=>true, 'withdraw'=>false],
            ['invalidate'=>false, 'withdraw'=>true],
        ]);
        app(Publisher::class)->tick();
        $this->assertTrue(app(ReleasePolicy::class)->blocked());
        $this->assertSame(0, DB::table('publication_intents')->count());
        $this->assertCount(1, glob(config('blog.exchange').'/requests/*.json'));
    }

    public function test_writer_guard_survives_overlapping_writers_and_is_reconciled_after_a_crash(): void
    {
        $policy = app(ReleasePolicy::class);
        $one = $policy->guardWithdrawal();
        $two = $policy->guardWithdrawal();
        $one();
        $policy->reconcile();
        $this->assertTrue($policy->blocked());
        unset($two);
        DB::table('publication_intents')->insert(['invalidate'=>true, 'withdraw'=>true]);
        $policy->reconcile();
        $this->assertTrue($policy->blocked());
        app(Publisher::class)->tick();
        $this->assertTrue($policy->blocked());
        $this->inventory($policy->read());
        app(Publisher::class)->tick();
        $this->assertFalse($policy->blocked());
    }
}

<?php

namespace Tests\Feature;

use App\Filament\Pages\Maintenance;
use App\Models\User;
use App\Services\VersionStatus;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

final class MaintenanceTest extends TestCase
{
    public function test_no_telemetry_by_default_and_updates_can_be_disabled(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.github.com/*' => Http::sequence()->push(['tag_name'=>'v1.1.0'])->pushStatus(503)]);
        config(['blog.last_backup'=>$this->temporary.'/backup']);
        $status = app(VersionStatus::class);
        $this->actingAs(User::factory()->create());
        $page = Livewire::test(Maintenance::class)->assertSee('升级前需新备份');
        $this->assertNull($status->refresh());
        Http::assertNothingSent();
        file_put_contents(config('blog.last_backup'),gmdate('c'));
        $page->call('setUpdates',true)->call('refreshStatus')->assertSee('可升级到 1.1.0')->assertSee('24 小时内已校验');
        $this->assertNull($status->refresh());
        $this->assertTrue($status->report()['update']);
        $page->call('setUpdates',false)->assertDontSee('立即检查');
        $this->assertNull($status->refresh());
        Http::assertSentCount(2);
    }

    public function test_host_upgrade_hold_prevents_http_writes_but_allows_static_verification(): void
    {
        $this->actingAs(User::factory()->create());
        config(['blog.upgrade_hold'=>$this->temporary.'/hold']);
        touch(config('blog.upgrade_hold'));
        $this->get('/admin/maintenance')->assertOk();
        $this->post('/api/v1/guestbook', ['name'=>'Nobody','body'=>'Blocked'])->assertStatus(503);
        $this->post('/api/admin/transfers/preview',['sample'=>1])->assertStatus(503);
        $this->post('/livewire/update')->assertStatus(503);
        $this->assertDatabaseCount('guestbook_entries',0);
    }
}

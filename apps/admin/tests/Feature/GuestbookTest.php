<?php

namespace Tests\Feature;

use App\Models\GuestbookEntry;
use Tests\TestCase;

class GuestbookTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        \App\Models\User::factory()->create();
    }
    public function test_pending_messages_are_not_public(): void
    {
        GuestbookEntry::create(['name' => '访客', 'body' => '你好', 'status' => 'pending']);
        $this->getJson('/api/v1/guestbook')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_json_guestbook_submission_is_queued_for_review(): void
    {
        $this->get('/api/v1/csrf')->assertOk();
        $this->postJson('/api/v1/guestbook', ['name' => '访客', 'body' => '留下一句话'])->assertStatus(202);
        $this->assertDatabaseHas('guestbook_entries', ['name' => '访客', 'status' => 'pending']);
    }

    public function test_only_approved_messages_are_returned(): void
    {
        GuestbookEntry::create(['name'=>'公开访客','body'=>'已审核','status'=>'approved']);
        GuestbookEntry::create(['name'=>'隐藏访客','body'=>'不应输出','status'=>'rejected']);
        $this->getJson('/api/v1/guestbook')->assertOk()->assertJsonCount(1,'data')->assertDontSee('不应输出');
    }

    public function test_honeypot_rejects_automated_submissions(): void
    {
        $this->postJson('/api/v1/guestbook',['name'=>'bot','body'=>'spam','website'=>'https://spam.example'])->assertUnprocessable();
        $this->assertDatabaseCount('guestbook_entries',0);
    }
}

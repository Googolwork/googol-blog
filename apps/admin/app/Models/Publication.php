<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Publication extends Model {
    public $incrementing = false; protected $keyType = 'string'; protected $guarded = [];
    public function statusLabel(): string {
        return match ($this->status) {
            'pending' => '排队中', 'building' => '构建中', 'published' => '已发布',
            'completed' => '已完成', 'failed' => '失败', default => $this->status,
        };
    }
}

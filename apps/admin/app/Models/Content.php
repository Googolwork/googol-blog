<?php
namespace App\Models;
use App\Services\Publisher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
class Content extends Model {
    protected $guarded = [];
    protected $casts = ['tags'=>'array','media'=>'array','metadata'=>'array','published_at'=>'datetime','featured'=>'boolean'];
    protected static function booted(): void {
        static::saving(function (self $item) {
            validator($item->toArray(), [
                'kind'=>'required|in:article,project,diary,gallery,video',
                'title'=>'required|string|max:180',
                'status'=>'required|in:draft,published',
                'visibility'=>'required|in:public,private',
                'metadata.source_url'=>'nullable|url:http,https',
                'metadata.demo_url'=>'nullable|url:http,https',
                'metadata.bilibili_url'=>['nullable','url:https','regex:~^https://(?:www\\.)?bilibili\\.com/video/BV[a-zA-Z0-9]+/?(?:\\?.*)?$~D'],
                'media'=>'nullable|array',
                'media.*'=>['string','regex:~^media/[a-zA-Z0-9_-]+\\.(jpg|jpeg|png|gif|webp|mp4|webm)$~D'],
                'metadata.library_media'=>'nullable|array',
                'metadata.video_file'=>['nullable','string','regex:~^media/[a-zA-Z0-9_-]+\.(mp4|webm)$~D'],
                'metadata.library_media.*'=>['string','regex:~^media/[a-zA-Z0-9_-]+\\.(jpg|jpeg|png|gif|webp|mp4|webm)$~D'],
            ])->validate();
            $item->slug = $item->slug ?: (Str::slug($item->title) ?: 'entry-'.Str::lower(Str::random(10)));
            if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $item->slug)) throw \Illuminate\Validation\ValidationException::withMessages(['slug'=>'Use lowercase letters, numbers and hyphens.']);
            if ($item->status === 'published' && !$item->published_at) $item->published_at = now();
        });
        static::saved(fn () => app(Publisher::class)->request());
        static::deleted(fn () => app(Publisher::class)->request());
    }
    public function scopePubliclyVisible($query) {
        return $query->where('status','published')->where('visibility','public')->where('published_at','<=',now());
    }
}

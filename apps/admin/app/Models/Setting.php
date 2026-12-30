<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Setting extends Model {
    protected $primaryKey = 'key'; public $incrementing = false; protected $keyType = 'string';
    protected $guarded = []; protected $casts = ['value' => 'array'];
    public static function site(): array {
        return array_replace(['title'=>'My Blog','author'=>'Author','description'=>'A place for ideas and projects.',
            'url'=>config('app.url'),'timezone'=>'Asia/Shanghai','footer'=>'Built with GOOGOL Blog',
            'contact_email'=>null,'hero_image'=>null,'hero_image_dark'=>null,'guestbook_image'=>null,
            'postsPerIndex'=>5,'socials'=>[],'about'=>'Write your story here.'], static::find('site')?->value ?? []);
    }
}

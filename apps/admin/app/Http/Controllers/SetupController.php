<?php
namespace App\Http\Controllers;
use App\Models\{Setting,User};
use App\Services\Publisher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cache,DB,File};
use Illuminate\Validation\Rules\Password;
class SetupController extends Controller {
    public function show() { abort_if(User::exists(),404); return view('setup'); }
    public function store(Request $request) {
        abort_if(User::exists(),404);
        $data = $request->validate(['token'=>'required|string','title'=>'required|string|max:80',
            'author'=>'required|string|max:80','timezone'=>'required|timezone','email'=>'required|email|max:190',
            'password'=>['required','confirmed',Password::min(12)],'url'=>['required','url:http,https','max:200','regex:~^https?://[^/?#@]+/?$~iD']]);
        $expected = is_file(config('blog.setup_token_file')) ? trim(File::get(config('blog.setup_token_file'))) : '';
        abort_unless($expected !== '' && hash_equals($expected,$data['token']),403,'Invalid installation token.');
        Cache::lock('blog-initialize',15)->block(5,function () use ($data) {
            DB::transaction(function () use ($data) {
                abort_if(User::exists(),409);
                User::create(['name'=>$data['author'],'email'=>$data['email'],'password'=>$data['password']]);
                Setting::updateOrCreate(['key'=>'site'],['value'=>array_replace(Setting::site(), [
                    'description'=>'写下技术笔记，分享项目，也记录生活里的片刻。',
                    'about'=>'这里收录了我的文章、项目和日常记录。',
                ], array_intersect_key($data,array_flip(['title','author','timezone','url'])))]);
                app(Publisher::class)->request();
            });
        });
        @unlink(config('blog.setup_token_file'));
        return redirect('/admin/login');
    }
}

<!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>安装 GOOGOL Blog</title>
<style>*,*::before,*::after{box-sizing:border-box}body{font:15px/1.7 system-ui,sans-serif;background:#f6f7f9;color:#1b2530;margin:0}main{max-width:580px;margin:24px auto;padding:24px}code{overflow-wrap:anywhere;color:#124881}h1{font-size:26px}label{display:grid;grid-template-columns:minmax(0,1fr);gap:5px;margin:14px 0}input,select,button{min-width:0;font:inherit;padding:10px;border:1px solid #cdd5df;border-radius:4px;box-sizing:border-box;width:100%}button{background:#155fc0;color:white;cursor:pointer}small{color:#566370}.error{color:#ad2424}</style></head><body><main><h1>安装 GOOGOL Blog</h1><p>创建你的个人博客。</p>
@if($errors->any())<div class="error" role="alert">{{ $errors->first() }}</div>@endif
<form method="post">@csrf
<label>安装令牌<input name="token" type="password" required autocomplete="off"></label><small>在主机私有终端运行 <code>bash ops/blogctl.sh token</code> 获取令牌。</small>
<label>站点名称<input name="title" value="{{ old('title','我的博客') }}" required maxlength="80"></label>
<label>作者名称<input name="author" value="{{ old('author') }}" required maxlength="80"></label>
<label>站点地址<input name="url" type="url" value="{{ old('url',config('app.url')) }}" required></label>
<label>时区
    <select name="timezone">
        @foreach(array_unique(['Asia/Shanghai','UTC','Asia/Tokyo','America/New_York','Europe/London', ...timezone_identifiers_list()]) as $zone)
            <option value="{{ $zone }}" @selected(old('timezone','Asia/Shanghai') === $zone)>{{ $zone }}</option>
        @endforeach
    </select>
</label>
<label>管理员邮箱<input name="email" type="email" value="{{ old('email') }}" autocomplete="username" required></label>
<label>密码<input name="password" type="password" minlength="12" autocomplete="new-password" required></label>
<label>确认密码<input name="password_confirmation" type="password" minlength="12" autocomplete="new-password" required></label>
<button type="submit">创建博客</button></form></main></body></html>

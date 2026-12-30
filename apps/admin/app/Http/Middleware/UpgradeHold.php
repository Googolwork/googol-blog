<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

final class UpgradeHold
{
    public function handle(Request $request, Closure $next)
    {
        if (!$request->isMethodSafe() && is_file(config('blog.upgrade_hold'))) {
            return response('站点正在升级验证，暂时只读。', 503, ['Retry-After'=>'60','Cache-Control'=>'no-store']);
        }
        return $next($request);
    }
}

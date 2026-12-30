<?php
namespace App\Http\Middleware;
use Closure;
use App\Models\User;
use Illuminate\Http\Request;
class EnsureInstalled {
    public function handle(Request $request, Closure $next) {
        if (!$request->is('setup','up','livewire/*') && !User::exists()) return redirect('/setup');
        $response = $next($request);
        if ($request->is('admin*','setup','api*','private-media*')) {
            $response->headers->set('X-Robots-Tag','noindex, nofollow');
            $response->headers->set('Cache-Control','no-store');
            $response->headers->set('X-Content-Type-Options','nosniff');
        }
        return $response;
    }
}

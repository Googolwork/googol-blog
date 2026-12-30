<?php
namespace App\Http\Controllers;
use Illuminate\Support\Facades\Storage;
class MediaController extends Controller {
    public function show(string $path) {
        abort_unless(auth()->check(),403);
        abort_unless(preg_match('~^media/[a-zA-Z0-9_-]+\.(jpg|jpeg|png|gif|webp|mp4|webm)$~D',$path),404);
        abort_unless(Storage::disk('local')->exists($path),404);
        return response()->file(Storage::disk('local')->path($path), ['X-Content-Type-Options'=>'nosniff','Cache-Control'=>'private, no-store']);
    }
}

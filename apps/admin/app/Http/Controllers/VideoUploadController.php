<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\{File, Storage};
use Illuminate\Support\Str;

class VideoUploadController extends Controller
{
    public function start(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', 'regex:/\.(mp4|webm)$/i'],
            'size' => ['required', 'integer', 'min:1', 'max:524288000'],
        ]);
        $root = Storage::disk('local')->path('upload-sessions');
        File::ensureDirectoryExists($root);
        $id = (string) Str::uuid();
        $meta = ['user' => $request->user()->id, 'size' => (int) $data['size'], 'offset' => 0,
            'extension' => strtolower(pathinfo($data['name'], PATHINFO_EXTENSION)), 'path' => null];
        File::put($root.'/'.$id.'.json', json_encode($meta, JSON_THROW_ON_ERROR));
        File::put($root.'/'.$id.'.part', '');
        return response()->json(['id' => $id, 'offset' => 0, 'chunk_bytes' => $this->chunkBytes()], 201);
    }

    public function status(Request $request, string $id)
    {
        return $this->locked($request, $id, fn ($meta) => response()->json([
            'id' => $id, 'offset' => $meta['offset'], 'size' => $meta['size'],
            'path' => $meta['path'], 'chunk_bytes' => $this->chunkBytes(),
        ]));
    }

    public function chunk(Request $request, string $id, string $index)
    {
        return $this->locked($request, $id, function ($meta, $file, $base) use ($request, $index) {
            abort_if($meta['path'], 409, 'Upload already completed.');
            $offset = (int) $index * $this->chunkBytes();
            // Retrying an acknowledged chunk never appends its bytes twice.
            if ($offset < $meta['offset']) return response()->json(['offset' => $meta['offset']]);
            abort_unless($offset === $meta['offset'] && $offset < $meta['size'], 409, 'Unexpected chunk order.');
            $expected = min($this->chunkBytes(), $meta['size'] - $offset);
            $input = $request->getContent(true);
            fseek($file, $offset);
            $written = stream_copy_to_stream($input, $file, $expected + 1);
            if ($written !== $expected) {
                ftruncate($file, $offset);
                abort(422, 'Chunk length does not match the declared file size.');
            }
            fflush($file);
            $meta['offset'] += $written;
            File::put($base.'.json', json_encode($meta, JSON_THROW_ON_ERROR));
            return response()->json(['offset' => $meta['offset']]);
        });
    }

    public function finish(Request $request, string $id)
    {
        return $this->locked($request, $id, function ($meta, $file, $base) use ($id) {
            if ($meta['path']) return response()->json(['path' => $meta['path']]);
            abort_unless($meta['offset'] === $meta['size'] && fstat($file)['size'] === $meta['size'], 409, 'Upload is incomplete.');
            rewind($file);
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer(fread($file, 65536));
            $allowed = $meta['extension'] === 'mp4' ? ['video/mp4', 'application/mp4'] : ['video/webm'];
            abort_unless(in_array($mime, $allowed, true), 422, 'The file is not a valid MP4 or WebM video.');
            $meta['path'] = 'media/'.$id.'.'.$meta['extension'];
            rewind($file);
            abort_unless(Storage::disk('local')->put($meta['path'], $file), 500, 'Unable to store the uploaded video.');
            File::put($base.'.json', json_encode($meta, JSON_THROW_ON_ERROR));
            ftruncate($file, 0);
            return response()->json(['path' => $meta['path']]);
        });
    }

    public function cancel(Request $request, string $id)
    {
        return $this->locked($request, $id, function ($meta, $file, $base) {
            // A completed asset may already belong to content; never delete it here.
            ftruncate($file, 0);
            File::delete($base.'.json');
            return response()->noContent();
        });
    }

    private function chunkBytes(): int { return (int) config('blog.upload_chunk_bytes', 8 * 1024 * 1024); }

    private function locked(Request $request, string $id, \Closure $callback)
    {
        abort_unless(Str::isUuid($id), 404);
        $base = Storage::disk('local')->path('upload-sessions/'.$id);
        abort_unless(is_file($base.'.json') && is_file($base.'.part'), 404);
        $file = fopen($base.'.part', 'r+b');
        abort_unless($file && flock($file, LOCK_EX), 503);
        try {
            abort_unless(is_file($base.'.json'), 404);
            $meta = json_decode(File::get($base.'.json'), true, flags: JSON_THROW_ON_ERROR);
            abort_unless($meta['user'] === $request->user()->id, 403);
            touch($base.'.json');
            return $callback($meta, $file, $base);
        } finally {
            flock($file, LOCK_UN);
            fclose($file);
        }
    }
}

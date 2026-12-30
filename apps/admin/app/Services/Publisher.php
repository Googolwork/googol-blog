<?php
namespace App\Services;
use App\Models\{Content, Publication, Setting};
use Illuminate\Support\Facades\{Cache, DB, File};
use Illuminate\Support\Str;

class Publisher {
    public function request(): void {
        $directory = config('blog.exchange'); File::ensureDirectoryExists($directory);
        file_put_contents($directory.'/dirty', (string) microtime(true), LOCK_EX);
    }
    public function tick(): void {
        $root = config('blog.exchange'); File::ensureDirectoryExists($root.'/requests');
        File::ensureDirectoryExists($root.'/results');
        // Only in-flight publications can change. Completed results stay on disk for diagnostics.
        foreach (Publication::whereIn('status', ['pending', 'building'])->get() as $record) {
            $path = $root.'/results/'.$record->getKey().'.json';
            if (!is_file($path)) continue;
            $data = json_decode(File::get($path), true);
            if (is_array($data) && in_array($data['status'] ?? '', ['building','published','failed'], true)) {
                $record->fill(['status'=>$data['status'],'release_id'=>$data['release_id']??null,'message'=>mb_substr((string)($data['message']??''),0,4000)]);
                if ($record->isDirty()) $record->save();
            }
        }
        if (!is_file($root.'/dirty')) return;
        $lock = fopen($root.'/snapshot.lock','c');
        if (!$lock || !flock($lock,LOCK_EX|LOCK_NB)) return;
        try {
            // Rename first: writes during snapshot creation request another publication.
            @rename($root.'/dirty', $root.'/dirty.processing');
            $id = (string) Str::uuid();
            $snapshot = DB::transaction(function () use ($id) {
                $site = Setting::site();
                $site['about_html'] = Str::markdown($site['about'] ?? '', ['html_input'=>'strip','allow_unsafe_links'=>false]);
                $items = Content::publiclyVisible()->orderBy('sort_order')->orderByDesc('published_at')->get()->map(function ($item) {
                    $data = $item->toArray();
                    $data['html'] = Str::markdown($item->body ?? '', ['html_input'=>'strip','allow_unsafe_links'=>false]);
                    return $data;
                })->all();
                return ['schema_version'=>1,'id'=>$id,'created_at'=>now()->toIso8601String(),'site'=>$site,'contents'=>$items];
            });
            Publication::create(['id'=>$id,'status'=>'pending','message'=>'Waiting for the static builder.']);
            $temp = $root.'/requests/'.$id.'.tmp';
            File::put($temp,json_encode($snapshot,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
            rename($temp,$root.'/requests/'.$id.'.json'); @unlink($root.'/dirty.processing');
        } catch (\Throwable $error) { $this->request(); throw $error; }
        finally { flock($lock,LOCK_UN); fclose($lock); }
    }
    public function rollback(string $target): Publication {
        abort_unless(preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D', $target), 422);
        $id = (string) Str::uuid();
        $root = config('blog.exchange');
        File::ensureDirectoryExists($root.'/requests');
        $publication = Publication::create(['id'=>$id,'status'=>'pending','message'=>'Waiting to restore a previous release.']);
        $temp = $root.'/requests/'.$id.'.tmp';
        File::put($temp, json_encode(['schema_version'=>1,'id'=>$id,'operation'=>'rollback','target'=>$target], JSON_THROW_ON_ERROR));
        rename($temp, $root.'/requests/'.$id.'.json');
        return $publication;
    }
}

<?php

namespace App\Services;

use App\Models\{Content, Publication, Setting};
use Illuminate\Support\Facades\{DB, File};
use Illuminate\Support\Str;

class Publisher
{
    public function __construct(private readonly ReleasePolicy $policy) {}

    public function request(bool $invalidate = false, bool $withdraw = false): void
    {
        // The outbox commits with the edit. A worker that dies before updating the
        // shared files leaves a durable intent for the next tick.
        $release = $withdraw ? $this->policy->guardWithdrawal() : null;
        try {
            DB::table('publication_intents')->insert(compact('invalidate', 'withdraw'));
        } catch (\Throwable $error) {
            if ($release) $release();
            throw $error;
        }
        if ($release && DB::transactionLevel()) DB::afterRollBack($release);
        DB::afterCommit(function () use ($release) {
            try {
                $this->policy->flush();
            } finally {
                if ($release) $release();
            }
        });
    }

    public function tick(): void
    {
        $root = config('blog.exchange');
        File::ensureDirectoryExists($root.'/requests');
        File::ensureDirectoryExists($root.'/results');
        $this->policy->flush();
        if (!$this->policy->read() && (is_file($root.'/dirty') || is_file($root.'/dirty.processing'))) {
            $this->request(invalidate: true);
        }
        foreach (Publication::whereIn('status', ['pending', 'building'])->get() as $record) {
            $path = $root.'/results/'.$record->getKey().'.json';
            if (!is_file($path)) {
                continue;
            }
            $data = json_decode(File::get($path), true);
            if (is_array($data) && in_array($data['status'] ?? '', ['building','published','failed','completed'], true)) {
                $record->fill(['status' => $data['status'], 'release_id' => $data['release_id'] ?? null,
                    'message' => mb_substr((string) ($data['message'] ?? ''), 0, 4000)]);
                if ($record->isDirty()) {
                    $record->save();
                }
            }
        }
        $this->policy->reconcile();
        if (!is_file($root.'/dirty') && !is_file($root.'/dirty.processing')) {
            return;
        }

        // If a worker dies mid-export, the next tick re-exports from the database.
        $this->policy->exclusive(function ($root) {
            if (is_file($root.'/dirty')) {
                rename($root.'/dirty', $root.'/dirty.processing');
            }
            if (!is_file($root.'/dirty.processing')) {
                return;
            }
            $snapshot = DB::transaction(function () {
                $site = Setting::site();
                $site['about_html'] = $this->markdown($site['about'] ?? '');
                $items = Content::publiclyVisible()->orderBy('sort_order')->orderByDesc('published_at')
                    ->get()->map(function ($item) {
                        return [...$item->toArray(), 'html' => $this->markdown($item->body ?? '')];
                    })->all();
                return ['site' => $site, 'contents' => $items];
            });
            $this->enqueue($snapshot);
            File::delete($root.'/dirty.processing');
        });
    }

    private function markdown(string $value): string
    {
        return Str::markdown($value, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
    }

    private function enqueue(array $data): Publication
    {
        $root = config('blog.exchange');
        File::ensureDirectoryExists($root.'/requests');
        $id = (string) Str::uuid();
        $payload = ['schema_version' => 2, 'id' => $id, 'created_at' => now()->toIso8601String(),
            ...$this->policy->read(), ...$data];
        $json = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $publication = Publication::create(['id' => $id, 'operation' => $data['operation'] ?? 'publish',
            'status' => 'pending', 'message' => $data['operation'] ?? 'Waiting for the static builder.']);
        try {
            $path = $root.'/requests/'.$id.'.json';
            File::replace($path, $json);
            if (!is_file($path) && !is_file($root.'/requests/'.$id.'.processing') && !is_file($root.'/results/'.$id.'.json')) {
                throw new \RuntimeException('Publication queue unavailable.');
            }
        } catch (\Throwable $e) {
            $publication->update(['status' => 'failed', 'message' => '无法写入发布队列']);
            throw $e;
        }
        return $publication;
    }

    public function rollback(string $target): Publication
    {
        return $this->manage('rollback', $target);
    }

    public function manage(string $operation, ?string $target = null): Publication
    {
        return $this->policy->exclusive(function ($root) use ($operation, $target) {
            if (!in_array($operation, ['preview', 'prune'], true)) {
                abort_unless($target && Str::isUuid($target) && isset($this->policy->allowedTargets($operation)[$target]), 422);
            }
            if (in_array($operation, ['rollback', 'prune'], true)) {
                abort_if(DB::table('publication_intents')->exists() || is_file($root.'/dirty') || is_file($root.'/dirty.processing') ||
                    $this->policy->blocked() || Publication::whereIn('status', ['pending', 'building'])->exists(), 409);
            }
            return $this->enqueue(['operation' => $operation, 'target' => $target]);
        });
    }
}

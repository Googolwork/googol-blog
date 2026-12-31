<?php

namespace App\Services;

use Closure;
use Illuminate\Support\Facades\{DB, File};
use Illuminate\Support\Str;
use RuntimeException;

final class ReleasePolicy
{
    // Same lock as the single Linux builder. No Docker socket or release volume
    // is mounted in the management application.
    public function exclusive(Closure $callback): mixed
    {
        $root = config('blog.exchange');
        File::ensureDirectoryExists($root);
        $lock = fopen($root.'/activation.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX)) {
            throw new RuntimeException('Cannot acquire the publication lock.');
        }

        try {
            return $callback($root);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public function read(): array
    {
        $path = config('blog.exchange').'/policy.json';
        if (!is_file($path)) {
            return [];
        }
        $policy = json_decode(File::get($path), true, flags: JSON_THROW_ON_ERROR);
        if (!Str::isUuid($policy['scope'] ?? '') || !Str::isUuid($policy['generation'] ?? '')) {
            throw new RuntimeException('Invalid publishing policy.');
        }

        return $policy;
    }

    public function inventory(): array
    {
        $path = config('blog.exchange').'/catalog.json';
        if (!is_file($path)) {
            return [];
        }

        return json_decode(File::get($path), true, flags: JSON_THROW_ON_ERROR);
    }

    private function gate(): string
    {
        return (config('blog.gate') ?: config('blog.exchange').'/.gate').'/withdraw';
    }

    public function blocked(): bool
    {
        return is_file($this->gate()) || is_file($this->gate().'.saving');
    }

    // Stop serving before commit, even if the PHP worker disappears immediately
    // after the database commits. The shared lock covers concurrent writers.
    public function guardWithdrawal(): Closure
    {
        $gate = $this->gate();
        File::ensureDirectoryExists(dirname($gate));
        $writer = fopen($gate.'.lock', 'c');
        if (!$writer || !flock($writer, LOCK_SH) || !touch($gate.'.saving')) {
            throw new RuntimeException('Cannot close the static origin for withdrawal.');
        }
        return function () use ($writer) {
            if (is_resource($writer)) {
                fclose($writer);
                $this->clearWriterGuard();
            }
        };
    }

    private function clearWriterGuard(): void
    {
        $gate = $this->gate();
        if (!is_file($gate.'.saving')) return;
        $lock = fopen($gate.'.lock', 'c');
        if (!$lock) return;
        try {
            // An orphan marker may be cleared only after replaying all durable
            // withdrawals. Overlapping transactions still hold a shared lock.
            if (flock($lock, LOCK_EX | LOCK_NB) && !DB::table('publication_intents')->where('withdraw', true)->exists()) {
                File::delete($gate.'.saving');
            }
        } finally {
            fclose($lock);
        }
    }

    public function flush(): void
    {
        if (!DB::table('publication_intents')->exists()) {
            return;
        }
        $this->exclusive(function (string $root) {
            $pending = DB::table('publication_intents')->get();
            if ($pending->isEmpty()) {
                return;
            }
            $invalidate = $pending->contains('invalidate', 1);
            $withdraw = $pending->contains('withdraw', 1);
            $old = $this->read();
            $policy = [
                'scope' => ($invalidate || $withdraw || !$old) ? (string) Str::uuid() : $old['scope'],
                'generation' => (string) Str::uuid(),
            ];
            if ($withdraw || is_file($this->gate())) {
                File::ensureDirectoryExists(dirname($this->gate()));
                $this->write($this->gate(), $policy['scope']);
            }
            $this->write($root.'/policy.json', json_encode($policy, JSON_THROW_ON_ERROR));
            $this->write($root.'/dirty', $policy['generation']);
            DB::table('publication_intents')->whereIntegerInRaw('id', $pending->pluck('id'))->delete();
        });
    }

    private function write(string $file, string $value): void
    {
        File::replace($file, $value);
        if (File::get($file) !== $value) {
            throw new RuntimeException('Cannot record publication state.');
        }
    }

    public function reconcile(): void
    {
        $this->clearWriterGuard();
        if (!is_file($this->gate())) {
            return;
        }
        $this->exclusive(function (string $root) {
            if (!is_file($this->gate()) || DB::table('publication_intents')->exists() ||
                is_file($root.'/dirty') || is_file($root.'/dirty.processing')) {
                return;
            }
            $inventory = $this->inventory();
            $policy = $this->read();
            if ($policy && ($inventory['current'] ?? null) &&
                ($inventory['active_scope'] ?? null) === $policy['scope'] &&
                ($inventory['active_generation'] ?? null) === $policy['generation'] &&
                File::get($this->gate()) === $policy['scope']) {
                File::delete($this->gate());
            }
        });
    }

    public function allowedTargets(string $action): array
    {
        $inventory = $this->inventory();
        $scope = $this->read()['scope'] ?? null;
        $targets = [];
        foreach ($inventory['entries'] ?? [] as $entry) {
            $allowed = match ($action) {
                'pin' => !$entry['retired'] && !$entry['pinned'],
                'unpin' => !$entry['retired'] && $entry['pinned'],
                'rollback' => !$this->blocked() && $entry['eligible'] && $scope && $scope === $inventory['scope'],
                default => false,
            };
            if ($allowed) {
                $targets[$entry['id']] = $entry['created_at'].' / '.substr($entry['id'], 0, 8);
            }
        }

        return $targets;
    }
}

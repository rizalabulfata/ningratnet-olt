<?php

namespace App\Services;

use App\Models\CommandProfile;
use App\Models\ProfileAction;
use App\Models\ProfileVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ProfileVersioningService
{
    public function snapshot(CommandProfile $profile, ?User $author = null): ProfileVersion
    {
        $profile->load('actions');

        $nextVersion = ((int) $profile->versions()->max('version')) + 1;

        $snapshot = [
            'name' => $profile->name,
            'vendor' => $profile->vendor,
            'description' => $profile->description,
            'extends_id' => $profile->extends_id,
            'login' => $profile->login ?? [],
            'timeouts' => $profile->timeouts ?? [],
            'actions' => $profile->actions->map(static fn (ProfileAction $action): array => [
                'action_key' => $action->action_key,
                'commands' => $action->commands,
                'parser' => $action->parser ?? [],
                'is_write' => $action->is_write,
                'cache_ttl' => $action->cache_ttl,
            ])->values()->all(),
        ];

        return $profile->versions()->create([
            'version' => $nextVersion,
            'snapshot' => $snapshot,
            'created_by' => $author?->id,
            'created_at' => now(),
        ]);
    }

    public function rollback(CommandProfile $profile, ProfileVersion $version, ?User $author = null): ProfileVersion
    {
        return DB::transaction(function () use ($profile, $version, $author): ProfileVersion {
            $snapshot = $version->snapshot;

            $profile->update([
                'vendor' => $snapshot['vendor'] ?? null,
                'description' => $snapshot['description'] ?? null,
                'extends_id' => $snapshot['extends_id'] ?? null,
                'login' => is_array($snapshot['login'] ?? null) ? $snapshot['login'] : [],
                'timeouts' => is_array($snapshot['timeouts'] ?? null) ? $snapshot['timeouts'] : [],
            ]);

            $profile->actions()->delete();

            $actions = is_array($snapshot['actions'] ?? null) ? $snapshot['actions'] : [];

            foreach ($actions as $actionData) {
                if (! is_array($actionData) || ! isset($actionData['action_key'])) {
                    continue;
                }

                $profile->actions()->create([
                    'action_key' => (string) $actionData['action_key'],
                    'commands' => is_array($actionData['commands'] ?? null) ? $actionData['commands'] : [],
                    'parser' => is_array($actionData['parser'] ?? null) ? $actionData['parser'] : [],
                    'is_write' => (bool) ($actionData['is_write'] ?? false),
                    'cache_ttl' => (int) ($actionData['cache_ttl'] ?? 60),
                ]);
            }

            return $this->snapshot($profile->fresh(), $author);
        });
    }
}

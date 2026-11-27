<?php

namespace App\Domain\Olt\Profiles;

use App\Domain\Olt\ActionKey;
use App\Models\CommandProfile;
use App\Models\ProfileAction;

final readonly class ResolvedProfile
{
    /**
     * @param  array<string, mixed>  $login
     * @param  array<string, mixed>  $timeouts
     * @param  array<string, ProfileAction>  $actions
     */
    public function __construct(
        public CommandProfile $profile,
        public array $login,
        public array $timeouts,
        public array $actions,
    ) {}

    public function action(ActionKey|string $key): ?ProfileAction
    {
        $actionKey = $key instanceof ActionKey ? $key->value : $key;

        return $this->actions[$actionKey] ?? null;
    }
}

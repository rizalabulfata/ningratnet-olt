<?php

namespace App\Http\Controllers;

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\Parsers\DtoMapper;
use App\Domain\Olt\Parsers\ParserFactory;
use App\Domain\Olt\Profiles\ProfileResolver;
use App\Http\Requests\CommandProfileRequest;
use App\Models\CommandProfile;
use App\Models\ProfileAction;
use App\Models\ProfileVersion;
use App\Services\ProfileVersioningService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class CommandProfileController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));

        $profiles = CommandProfile::query()
            ->with('parent:id,name')
            ->withCount(['actions', 'devices'])
            ->when($search !== '', static function ($query) use ($search): void {
                $like = '%'.strtolower($search).'%';
                $query->where(static function ($inner) use ($like): void {
                    $inner->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(vendor) LIKE ?', [$like]);
                });
            })
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString()
            ->through(static fn (CommandProfile $p): array => [
                'id' => $p->id,
                'name' => $p->name,
                'vendor' => $p->vendor,
                'description' => $p->description,
                'is_system' => $p->is_system,
                'parent' => $p->parent ? ['id' => $p->parent->id, 'name' => $p->parent->name] : null,
                'actions_count' => $p->actions_count,
                'devices_count' => $p->devices_count,
            ]);

        return Inertia::render('profiles/Index', [
            'profiles' => $profiles,
            'filters' => ['search' => $search],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('profiles/Create', [
            'parents' => CommandProfile::query()->orderBy('name')->get(['id', 'name', 'vendor']),
        ]);
    }

    public function store(CommandProfileRequest $request, ProfileVersioningService $versioning): RedirectResponse
    {
        $profile = CommandProfile::query()->create($request->validated());
        $versioning->snapshot($profile, $request->user());

        return redirect()
            ->route('command-profiles.edit', $profile)
            ->with('success', "Profile '{$profile->name}' created.");
    }

    public function edit(CommandProfile $commandProfile, ProfileResolver $resolver, ParserFactory $parserFactory): Response
    {
        $parents = CommandProfile::query()
            ->where('id', '!=', $commandProfile->id)
            ->orderBy('name')
            ->get(['id', 'name', 'vendor']);

        $ownActions = $commandProfile->actions()->get()->keyBy('action_key');
        $parentResolved = $commandProfile->parent ? $resolver->resolve($commandProfile->parent) : null;

        $actions = [];

        foreach (ActionKey::cases() as $actionKey) {
            if ($actionKey === ActionKey::Raw) {
                continue;
            }

            /** @var ProfileAction|null $own */
            $own = $ownActions->get($actionKey->value);
            $inherited = $parentResolved?->action($actionKey);
            $effective = $own ?? $inherited;

            $actions[] = [
                'action_key' => $actionKey->value,
                'label' => $actionKey->label(),
                'is_overridden' => $own !== null,
                'has_inherited' => $inherited !== null,
                'commands' => $effective !== null ? $effective->commands : [],
                'parser' => $effective !== null ? $effective->parser : ['type' => 'regex'],
                'is_write' => $effective !== null ? $effective->is_write : $actionKey->isWrite(),
                'cache_ttl' => $effective !== null ? $effective->cache_ttl : 60,
            ];
        }

        $versions = $commandProfile->versions()
            ->with('author:id,name')
            ->orderByDesc('version')
            ->limit(20)
            ->get()
            ->map(static fn (ProfileVersion $v): array => [
                'id' => $v->id,
                'version' => $v->version,
                'snapshot' => $v->snapshot,
                'author' => $v->author?->name,
                'created_at' => $v->created_at?->toIso8601String(),
            ]);

        return Inertia::render('profiles/Edit', [
            'profile' => [
                'id' => $commandProfile->id,
                'name' => $commandProfile->name,
                'vendor' => $commandProfile->vendor,
                'description' => $commandProfile->description,
                'extends_id' => $commandProfile->extends_id,
                'is_system' => $commandProfile->is_system,
                'login' => $commandProfile->login ?? [],
                'timeouts' => $commandProfile->timeouts ?? [],
            ],
            'parents' => $parents,
            'actions' => $actions,
            'parserTypes' => $parserFactory->supportedTypes(),
            'versions' => $versions,
        ]);
    }

    public function update(CommandProfileRequest $request, CommandProfile $commandProfile, ProfileVersioningService $versioning): RedirectResponse
    {
        if ($commandProfile->is_system) {
            abort(403, 'System profiles are locked and cannot be modified.');
        }

        $commandProfile->update($request->validated());
        $versioning->snapshot($commandProfile, $request->user());

        return back()->with('success', "Profile '{$commandProfile->name}' updated.");
    }

    public function rollback(
        Request $request,
        CommandProfile $commandProfile,
        ProfileVersion $version,
        ProfileVersioningService $versioning,
    ): RedirectResponse {
        if ($commandProfile->is_system) {
            abort(403, 'System profiles are locked and cannot be modified.');
        }

        if ($version->command_profile_id !== $commandProfile->id) {
            abort(404);
        }

        $versioning->rollback($commandProfile, $version, $request->user());

        return back()->with('success', "Rolled back to version {$version->version}.");
    }

    public function clone(CommandProfile $commandProfile): RedirectResponse
    {
        $copy = DB::transaction(static function () use ($commandProfile): CommandProfile {
            $baseName = $commandProfile->name.' (Copy)';
            $name = $baseName;
            $suffix = 2;

            while (CommandProfile::query()->where('name', $name)->exists()) {
                $name = "{$baseName} {$suffix}";
                $suffix++;
            }

            $clone = CommandProfile::query()->create([
                'extends_id' => $commandProfile->extends_id,
                'name' => $name,
                'vendor' => $commandProfile->vendor,
                'description' => $commandProfile->description,
                'is_system' => false,
                'login' => $commandProfile->login,
                'timeouts' => $commandProfile->timeouts,
            ]);

            foreach ($commandProfile->actions as $action) {
                $clone->actions()->create([
                    'action_key' => $action->action_key,
                    'commands' => $action->commands,
                    'parser' => $action->parser,
                    'is_write' => $action->is_write,
                    'cache_ttl' => $action->cache_ttl,
                ]);
            }

            return $clone;
        });

        return redirect()
            ->route('command-profiles.edit', $copy)
            ->with('success', "Cloned profile as '{$copy->name}'.");
    }

    public function testFixtures(
        CommandProfile $commandProfile,
        ProfileResolver $resolver,
        ParserFactory $parserFactory,
        DtoMapper $dtoMapper,
    ): JsonResponse {
        $resolved = $resolver->resolve($commandProfile);
        $results = [];
        $passed = 0;
        $failed = 0;

        foreach ($resolved->actions as $action) {
            $sample = $action->sample_output;

            if (! is_string($sample) || trim($sample) === '') {
                continue;
            }

            $actionKey = ActionKey::tryFrom($action->action_key);

            if ($actionKey === null) {
                continue;
            }

            try {
                $parsed = is_array($action->parser) && $action->parser !== []
                    ? $parserFactory->parse($sample, $action->parser)
                    : [];

                $mapped = $dtoMapper->map($actionKey, $parsed, $sample);
                $ok = $mapped->success && ! $mapped->partial;

                if ($ok) {
                    $passed++;
                } else {
                    $failed++;
                }

                $results[] = [
                    'action_key' => $action->action_key,
                    'passed' => $ok,
                    'partial' => $mapped->partial,
                    'count' => is_array($mapped->data) ? count($mapped->data) : null,
                    'error' => $mapped->error,
                ];
            } catch (Throwable $e) {
                $failed++;
                $results[] = [
                    'action_key' => $action->action_key,
                    'passed' => false,
                    'partial' => false,
                    'count' => null,
                    'error' => $e->getMessage(),
                ];
            }
        }

        return response()->json([
            'passed' => $passed,
            'failed' => $failed,
            'results' => $results,
        ]);
    }

    public function destroy(CommandProfile $commandProfile): RedirectResponse
    {
        Gate::authorize('delete', $commandProfile);

        $name = $commandProfile->name;
        $commandProfile->delete();

        return redirect()
            ->route('command-profiles.index')
            ->with('success', "Profile '{$name}' deleted.");
    }
}

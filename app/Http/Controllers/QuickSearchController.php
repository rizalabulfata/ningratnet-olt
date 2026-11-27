<?php

namespace App\Http\Controllers;

use App\Models\Device;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class QuickSearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $query = trim((string) $request->query('q', ''));

        $devices = Device::query()
            ->when($query !== '', static function ($builder) use ($query): void {
                $like = '%'.strtolower($query).'%';
                $builder->where(static function ($inner) use ($like): void {
                    $inner->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(host) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(vendor) LIKE ?', [$like]);
                });
            })
            ->orderBy('name')
            ->limit(8)
            ->get(['id', 'name', 'host', 'vendor', 'status']);

        return response()->json([
            'devices' => $devices,
        ]);
    }
}

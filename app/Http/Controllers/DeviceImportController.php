<?php

namespace App\Http\Controllers;

use App\Services\DeviceCsvImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DeviceImportController extends Controller
{
    public function preview(Request $request, DeviceCsvImportService $service): JsonResponse
    {
        $csv = $this->extractCsv($request);
        $result = $service->preview($csv);

        // Strip raw passwords before returning preview JSON to client
        $safeRows = array_map(static function (array $row): array {
            unset($row['password'], $row['enable_password']);

            return $row;
        }, $result['rows']);

        return response()->json([
            'rows' => $safeRows,
            'errors' => $result['errors'],
            'valid_count' => $result['valid_count'],
        ]);
    }

    public function commit(Request $request, DeviceCsvImportService $service): RedirectResponse
    {
        $csv = $this->extractCsv($request);
        $count = $service->commit($csv);

        return back()->with('success', "Imported {$count} device(s).");
    }

    private function extractCsv(Request $request): string
    {
        if ($request->hasFile('file')) {
            $request->validate(['file' => ['required', 'file', 'max:2048']]);

            return (string) $request->file('file')->get();
        }

        $validated = $request->validate([
            'csv' => ['required', 'string', 'max:1048576'],
        ]);

        return (string) $validated['csv'];
    }
}

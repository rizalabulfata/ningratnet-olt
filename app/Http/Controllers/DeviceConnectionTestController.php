<?php

namespace App\Http\Controllers;

use App\Domain\Olt\Actions\TestDeviceConnection;
use App\Models\Device;
use Illuminate\Http\JsonResponse;

class DeviceConnectionTestController extends Controller
{
    public function __invoke(Device $device, TestDeviceConnection $action): JsonResponse
    {
        return response()->json($action->execute($device));
    }
}

<?php

namespace App\Domain\Olt\Drivers;

use App\Models\Device;
use InvalidArgumentException;

class DriverResolver
{
    public function resolve(Device $device): OltDriver
    {
        $driverClass = $device->driver;

        if ($driverClass === null || $driverClass === '') {
            return $device->usesWebTransport()
                ? app(HisfocusWebDriver::class)
                : app(ProfileDriver::class);
        }

        if (! class_exists($driverClass) || ! is_subclass_of($driverClass, OltDriver::class)) {
            throw new InvalidArgumentException("Invalid OLT driver class '{$driverClass}' on device '{$device->name}'.");
        }

        /** @var OltDriver $driver */
        $driver = app($driverClass);

        return $driver;
    }
}

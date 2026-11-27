<?php

namespace App\Domain\Olt\Drivers;

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\DTO\ActionResult;
use App\Models\Device;

interface OltDriver
{
    public function supports(Device $device, ActionKey $action): bool;

    /**
     * @param  array<string, scalar|null>  $params
     */
    public function execute(Device $device, ActionKey $action, array $params = []): ActionResult;
}

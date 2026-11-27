<?php

namespace App\Domain\Olt\Parsers;

interface Parser
{
    /**
     * @param  array<string, mixed>  $config
     * @return array<int|string, mixed>
     */
    public function parse(string $output, array $config): array;
}

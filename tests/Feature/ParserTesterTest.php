<?php

use App\Domain\Olt\ActionKey;
use App\Models\Device;
use App\Models\User;

test('parser tester parses raw output into DTO and reports unmatched fields', function () {
    $operator = User::factory()->operator()->create();

    $response = $this->actingAs($operator)
        ->postJson(route('command-profiles.test-parser'), [
            'action_key' => ActionKey::OnuOptical->value,
            'raw_output' => "ONU Rx: -19.50 dBm\n<script>alert(1)</script>",
            'parser' => [
                'type' => 'regex',
                'fields' => [
                    'rx_power' => ['pattern' => '/ONU Rx:\s*(?<rx_power>-?\d+\.\d+)/', 'type' => 'float'],
                ],
            ],
        ]);

    $response->assertOk()
        ->assertJsonPath('dto.rx_power', -19.5)
        ->assertJsonPath('partial', false);

    expect($response->json('unmatched_fields'))->toContain('tx_power', 'temperature');
});

test('parser tester enforces raw_output size limit and blocks write actions for live runs', function () {
    $operator = User::factory()->operator()->create();

    $this->actingAs($operator)
        ->postJson(route('command-profiles.test-parser'), [
            'action_key' => ActionKey::OnuOptical->value,
            'raw_output' => str_repeat('A', 140_000),
            'parser' => ['type' => 'regex', 'pattern' => '/A/'],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('raw_output');

    $device = Device::factory()->create();

    $this->actingAs($operator)
        ->postJson(route('command-profiles.test-parser'), [
            'action_key' => ActionKey::OnuReboot->value,
            'device_id' => $device->id,
            'parser' => ['type' => 'regex', 'pattern' => '/ok/'],
        ])
        ->assertUnprocessable();
});

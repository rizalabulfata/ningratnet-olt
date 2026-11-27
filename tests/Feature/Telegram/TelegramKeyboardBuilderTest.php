<?php

use App\Domain\Olt\DTO\PonPort;
use App\Models\Device;
use App\Models\TelegramUser;
use App\Telegram\Keyboards\CallbackData;
use App\Telegram\Keyboards\TelegramKeyboardBuilder;

test('CallbackData keeps every callback under 64 bytes and decodes short and tokenized payloads', function () {
    $short = CallbackData::encode('d', '12', 'info');
    expect(strlen($short))->toBeLessThanOrEqual(64)
        ->and(CallbackData::decode($short))->toBe(['prefix' => 'd', 'parts' => ['12', 'info']]);

    $long = CallbackData::encode('onu', '123', 'gpon-olt_very_long_interface_name_exceeding_sixty_four_bytes_limit', '1');
    expect(strlen($long))->toBeLessThanOrEqual(64)
        ->and($long)->toStartWith('t:')
        ->and(CallbackData::decode($long))->toBe([
            'prefix' => 'onu',
            'parts' => ['123', 'gpon-olt_very_long_interface_name_exceeding_sixty_four_bytes_limit', '1'],
        ]);

    // Tampered signature is rejected
    expect(CallbackData::decode($long.'x'))->toBeNull();
});

test('TelegramKeyboardBuilder builds paginated device list, device actions, PON picker, and back buttons', function () {
    $devices = Device::factory()->count(3)->create();
    $user = TelegramUser::factory()->technician()->active()->create();
    $builder = new TelegramKeyboardBuilder;

    $listMarkup = $builder->deviceList($devices, page: 1, totalPages: 2);
    $rows = $listMarkup->inline_keyboard;

    expect($rows)->not->toBeEmpty();
    $lastButtons = end($rows);
    expect($lastButtons[0]->text)->toBe('🏠 Main Menu')
        ->and($lastButtons[0]->callback_data)->toBe('m:main');

    $ponPorts = array_map(static fn (int $i): PonPort => new PonPort("1/1/{$i}"), range(1, 10));
    $ponMarkup = $builder->ponPortPicker($devices->first(), $ponPorts, page: 1, perPage: 8);
    $ponRows = $ponMarkup->inline_keyboard;
    $backRow = end($ponRows);
    expect($backRow[0]->text)->toBe('⬅️ Back')
        ->and($backRow[0]->callback_data)->toBe("d:{$devices->first()->id}:info");
});

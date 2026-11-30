<?php

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\DTO\Onu;
use App\Domain\Olt\DTO\OpticalInfo;
use App\Domain\Olt\Parsers\DtoMapper;
use App\Domain\Olt\Parsers\ParserFactory;
use App\Domain\Olt\Profiles\ProfileResolver;
use App\Models\CommandProfile;
use Database\Seeders\StarterVendorProfilesSeeder;

test('starter vendor profiles extend Generic, carry starter label, and parse fixtures', function () {
    $this->seed(StarterVendorProfilesSeeder::class);

    $resolver = new ProfileResolver;
    $parserFactory = new ParserFactory;
    $dtoMapper = new DtoMapper;

    $allNonSystem = CommandProfile::query()->where('is_system', false)->get();
    expect($allNonSystem)->toHaveCount(7);

    $profiles = $allNonSystem->filter(fn (CommandProfile $p): bool => str_contains($p->name, '(Starter)'));
    expect($profiles)->toHaveCount(4);

    foreach ($profiles as $profile) {
        expect($profile->description)->toContain('Starter template, verify against your firmware');
    }

    // ZTE optical fixture
    $zte = CommandProfile::query()->where('name', 'ZTE C320 (Starter)')->firstOrFail();
    $zteResolved = $resolver->resolve($zte);
    $zteOpticalAction = $zteResolved->action(ActionKey::OnuOptical);
    $zteOpticalRaw = (string) file_get_contents(base_path('tests/Fixtures/Olt/zte_optical.txt'));
    $zteOptical = $dtoMapper->map(ActionKey::OnuOptical, $parserFactory->parse($zteOpticalRaw, $zteOpticalAction->parser), $zteOpticalRaw);

    expect($zteOptical->partial)->toBeFalse()
        ->and($zteOptical->data)->toBeInstanceOf(OpticalInfo::class)
        ->and($zteOptical->data->rxPower)->toBe(-19.8)
        ->and($zteOptical->data->txPower)->toBe(2.15)
        ->and($zteOptical->data->oltRxPower)->toBe(-21.35);

    // ZTE ONU list fixture
    $zteOnuAction = $zteResolved->action(ActionKey::OnuList);
    $zteOnuRaw = (string) file_get_contents(base_path('tests/Fixtures/Olt/zte_onu_list.txt'));
    $zteOnus = $dtoMapper->map(ActionKey::OnuList, $parserFactory->parse($zteOnuRaw, $zteOnuAction->parser), $zteOnuRaw);

    expect($zteOnus->partial)->toBeFalse()
        ->and($zteOnus->data)->toHaveCount(3)
        ->and($zteOnus->data[0])->toBeInstanceOf(Onu::class);

    // Huawei optical fixture
    $huawei = CommandProfile::query()->where('name', 'Huawei MA5600T (Starter)')->firstOrFail();
    $huaweiAction = $resolver->resolve($huawei)->action(ActionKey::OnuOptical);
    $huaweiRaw = (string) file_get_contents(base_path('tests/Fixtures/Olt/huawei_optical.txt'));
    $huaweiOptical = $dtoMapper->map(ActionKey::OnuOptical, $parserFactory->parse($huaweiRaw, $huaweiAction->parser), $huaweiRaw);

    expect($huaweiOptical->partial)->toBeFalse()
        ->and($huaweiOptical->data->rxPower)->toBe(-18.42)
        ->and($huaweiOptical->data->temperature)->toBe(43.0);

    // FiberHome ONU list fixture
    $fh = CommandProfile::query()->where('name', 'FiberHome AN5516 (Starter)')->firstOrFail();
    $fhAction = $resolver->resolve($fh)->action(ActionKey::OnuList);
    $fhRaw = (string) file_get_contents(base_path('tests/Fixtures/Olt/fiberhome_onu_list.txt'));
    $fhOnus = $dtoMapper->map(ActionKey::OnuList, $parserFactory->parse($fhRaw, $fhAction->parser), $fhRaw);

    expect($fhOnus->partial)->toBeFalse()
        ->and($fhOnus->data)->toHaveCount(2);

    // BDCOM optical fixture
    $bdcom = CommandProfile::query()->where('name', 'BDCOM GP3600 (Starter)')->firstOrFail();
    $bdcomAction = $resolver->resolve($bdcom)->action(ActionKey::OnuOptical);
    $bdcomRaw = (string) file_get_contents(base_path('tests/Fixtures/Olt/bdcom_optical.txt'));
    $bdcomOptical = $dtoMapper->map(ActionKey::OnuOptical, $parserFactory->parse($bdcomRaw, $bdcomAction->parser), $bdcomRaw);

    expect($bdcomOptical->partial)->toBeFalse()
        ->and($bdcomOptical->data->rxPower)->toBe(-20.12)
        ->and($bdcomOptical->data->txPower)->toBe(2.05);
});

<?php

use App\Domain\Olt\Templates\CommandTemplateRenderer;

test('CommandTemplateRenderer renders valid placeholders', function () {
    $renderer = new CommandTemplateRenderer;

    $rendered = $renderer->render('show pon power attenuation gpon-onu_{port}:{onu}', [
        'port' => '1/1/1',
        'onu' => '12',
    ]);

    expect($rendered)->toBe('show pon power attenuation gpon-onu_1/1/1:12');

    expect($renderer->renderMany(['show version', 'show onu {onu}'], ['onu' => '1/2/3:4']))
        ->toBe(['show version', 'show onu 1/2/3:4']);
});

test('CommandTemplateRenderer rejects unknown or missing placeholders', function () {
    $renderer = new CommandTemplateRenderer;

    expect(fn () => $renderer->render('show onu {unknown}', ['port' => '1/1/1']))
        ->toThrow(InvalidArgumentException::class);
});

test('CommandTemplateRenderer rejects command injection attempts', function (string $malicious) {
    $renderer = new CommandTemplateRenderer;

    expect(fn () => $renderer->render('show onu {onu}', ['onu' => $malicious]))
        ->toThrow(InvalidArgumentException::class);
})->with([
    '1/1/1; reload',
    "1/1/1\nreload",
    "1/1/1\r\nreload",
    '1/1/1 | grep foo',
    '1/1/1 `whoami`',
    '1/1/1 $(id)',
    '1/1/1 && reboot',
    '1/1/1 space',
]);

<?php

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\ActionService;
use App\Domain\Olt\Drivers\OltDriver;
use App\Domain\Olt\DTO\ActionResult;
use App\Domain\Olt\Telnet\Exceptions\TelnetConnectionException;
use App\Models\Device;
use App\Models\Setting;
use App\Models\TelegramUser;
use App\Models\User;
use App\Services\Telegram\TelegramAccessDeniedException;
use App\Services\Telegram\TelegramErrorNotifier;
use App\Services\Telegram\TelegramRateLimitException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

function enableTelegramAlerts(string $chatId = '-1001234567890', int $cooldown = 300): void
{
    Setting::set('bot.token', '123456789:ABCDEFGHIJKLMNOPQRSTUVWXYZ1234567890', true);
    Setting::set(TelegramErrorNotifier::SETTING_ENABLED, true);
    Setting::set(TelegramErrorNotifier::SETTING_CHAT_ID, $chatId);
    Setting::set(TelegramErrorNotifier::SETTING_NOTIFY_EXCEPTIONS, true);
    Setting::set(TelegramErrorNotifier::SETTING_NOTIFY_FAILED_ACTIONS, true);
    Setting::set(TelegramErrorNotifier::SETTING_COOLDOWN_SECONDS, $cooldown);
}

beforeEach(function (): void {
    Cache::flush();
    Http::preventStrayRequests();
});

test('redacts secrets, passwords, bot tokens, and URL credentials from alert messages', function (): void {
    enableTelegramAlerts();

    $notifier = app(TelegramErrorNotifier::class);

    $dirty = implode(' ', [
        'bot_token=123456789:ABCDEFGHIJKLMNOPQRSTUVWXYZ1234567890',
        'password=super_secret_pass',
        'telnet_password="olt-secret-99"',
        'Authorization: Bearer eyJhbGciOiJIUzI1NiJ9.secret',
        'mysql://root:dbpass123@127.0.0.1:3306/olt',
        'api_key: my-private-key-42',
    ]);

    $clean = $notifier->redact($dirty);

    expect($clean)
        ->not->toContain('123456789:ABCDEFGHIJKLMNOPQRSTUVWXYZ1234567890')
        ->not->toContain('super_secret_pass')
        ->not->toContain('olt-secret-99')
        ->not->toContain('eyJhbGciOiJIUzI1NiJ9.secret')
        ->not->toContain('dbpass123')
        ->not->toContain('my-private-key-42')
        ->toContain('[REDACTED');
});

test('truncates long exception messages and stack traces safely under 4096 chars with valid HTML', function (): void {
    enableTelegramAlerts();

    $notifier = app(TelegramErrorNotifier::class);
    $longMessage = str_repeat('<script>&"danger"</script> ', 300);
    $exception = new RuntimeException($longMessage);

    $html = $notifier->formatExceptionHtml($exception);

    expect(mb_strlen($html))->toBeLessThanOrEqual(4096)
        ->and($html)->toContain('<b>Application Exception</b>')
        ->and($html)->not->toContain('<script>');

    if (str_contains($html, '<pre>')) {
        expect($html)->toEndWith('</pre>');
    }
});

test('deduplicates identical exceptions within cooldown window and allows distinct errors', function (): void {
    enableTelegramAlerts(cooldown: 300);

    Http::fake([
        'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
    ]);

    $notifier = app(TelegramErrorNotifier::class);

    $makeSameError = static fn () => new RuntimeException('Database connection lost');

    expect($notifier->notifyException($makeSameError()))->toBeTrue()
        ->and($notifier->notifyException($makeSameError()))->toBeFalse()
        ->and($notifier->notifyException(new RuntimeException('Different error message')))->toBeTrue();

    Http::assertSentCount(2);
});

test('never throws or recurses when Telegram API fails', function (): void {
    enableTelegramAlerts();

    Http::fake([
        'https://api.telegram.org/*' => fn () => throw new RuntimeException('Telegram API unreachable'),
    ]);

    $notifier = app(TelegramErrorNotifier::class);

    expect($notifier->notifyException(new RuntimeException('Triggering alert')))->toBeFalse();
});

test('reports uncaught exceptions through Laravel exception handler hook and skips normal exceptions', function (): void {
    enableTelegramAlerts();

    Http::fake([
        'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 10]]),
    ]);

    // Normal exceptions must be skipped
    report(ValidationException::withMessages(['email' => ['Invalid email']]));
    report(new AuthenticationException('Unauthenticated'));
    report(new AuthorizationException('Forbidden'));
    report(new NotFoundHttpException('Not found'));
    report(new ModelNotFoundException('Model not found'));
    report(new TelegramAccessDeniedException('Denied'));
    report(new TelegramRateLimitException('Rate limited'));

    Http::assertNothingSent();

    // Server/application exception must be reported
    report(new RuntimeException('Unexpected crash with password=secret_pw'));

    Http::assertSentCount(1);
    Http::assertSent(function (HttpClientRequest $request): bool {
        $text = (string) ($request->data()['text'] ?? '');

        return str_contains($request->url(), '/sendMessage')
            && ($request->data()['chat_id'] ?? null) === '-1001234567890'
            && ($request->data()['parse_mode'] ?? null) === 'HTML'
            && str_contains($text, 'Application Exception')
            && str_contains($text, 'RuntimeException')
            && ! str_contains($text, 'secret_pw')
            && str_contains($text, '[REDACTED]');
    });
});

test('skips exception notifications when alerts or exception toggle is disabled', function (): void {
    enableTelegramAlerts();
    Setting::set(TelegramErrorNotifier::SETTING_NOTIFY_EXCEPTIONS, false);

    Http::fake([
        'https://api.telegram.org/*' => Http::response(['ok' => true]),
    ]);

    report(new RuntimeException('Should not send'));

    Http::assertNothingSent();
});

test('ActionService sends Telegram alert on OLT action failure and prevents duplicate exception alert', function (): void {
    enableTelegramAlerts();

    Http::fake([
        'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 22]]),
    ]);

    $driver = new class implements OltDriver
    {
        public function supports(Device $device, ActionKey $action): bool
        {
            return true;
        }

        public function execute(Device $device, ActionKey $action, array $params = []): ActionResult
        {
            throw new TelnetConnectionException('Connection refused to OLT with telnet_password=myoltpass');
        }
    };

    app()->instance($driver::class, $driver);

    $device = Device::factory()->create([
        'name' => 'OLT-MAIN-01',
        'host' => '10.10.10.2',
        'driver' => $driver::class,
    ]);
    $actor = TelegramUser::factory()->technician()->active()->create([
        'name' => 'Field Tech',
        'username' => 'fieldtech',
    ]);

    $caught = null;
    try {
        app(ActionService::class)->run($device, ActionKey::DeviceInfo, [], $actor);
    } catch (TelnetConnectionException $e) {
        $caught = $e;
    }

    expect($caught)->toBeInstanceOf(TelnetConnectionException::class);

    // Simulating the same exception bubbling up to Laravel's exception reporter should not double-alert
    report($caught);

    Http::assertSentCount(1);
    Http::assertSent(function (HttpClientRequest $request): bool {
        $text = (string) ($request->data()['text'] ?? '');

        return str_contains($text, 'OLT Action Failed')
            && str_contains($text, 'OLT-MAIN-01')
            && str_contains($text, ActionKey::DeviceInfo->value)
            && str_contains($text, 'TelnetConnectionException')
            && str_contains($text, 'Field Tech')
            && ! str_contains($text, 'myoltpass')
            && str_contains($text, '[REDACTED]');
    });
});

test('super admin can view, update, and test Telegram alert settings', function (): void {
    $admin = User::factory()->superAdmin()->create();
    Setting::set('bot.token', '123456789:ABCDEFGHIJKLMNOPQRSTUVWXYZ1234567890', true);

    $this->actingAs($admin)
        ->get(route('alerts.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/Alerts')
            ->where('hasBotToken', true)
            ->where('settings.enabled', false)
            ->where('settings.cooldown_seconds', 300)
        );

    $this->actingAs($admin)
        ->put(route('alerts.update'), [
            'enabled' => true,
            'telegram_chat_id' => '-1009876543210',
            'notify_exceptions' => true,
            'notify_failed_actions' => false,
            'cooldown_seconds' => 120,
        ])
        ->assertRedirect();

    expect(Setting::get(TelegramErrorNotifier::SETTING_ENABLED))->toBeTrue()
        ->and((string) Setting::get(TelegramErrorNotifier::SETTING_CHAT_ID))->toBe('-1009876543210')
        ->and(Setting::get(TelegramErrorNotifier::SETTING_NOTIFY_EXCEPTIONS))->toBeTrue()
        ->and(Setting::get(TelegramErrorNotifier::SETTING_NOTIFY_FAILED_ACTIONS))->toBeFalse()
        ->and(Setting::get(TelegramErrorNotifier::SETTING_COOLDOWN_SECONDS))->toBe(120);

    Http::fake([
        'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 99]]),
    ]);

    $this->actingAs($admin)
        ->postJson(route('alerts.test'), [
            'telegram_chat_id' => '@ops_alerts_channel',
        ])
        ->assertOk()
        ->assertJson([
            'ok' => true,
        ]);

    Http::assertSent(fn (HttpClientRequest $request): bool => ($request->data()['chat_id'] ?? null) === '@ops_alerts_channel'
        && str_contains((string) ($request->data()['text'] ?? ''), 'Telegram Alerts Test'));
});

test('alert settings validation requires valid chat id when enabled', function (): void {
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin)
        ->put(route('alerts.update'), [
            'enabled' => true,
            'telegram_chat_id' => '',
            'notify_exceptions' => true,
            'notify_failed_actions' => true,
            'cooldown_seconds' => 300,
        ])
        ->assertSessionHasErrors('telegram_chat_id');

    $this->actingAs($admin)
        ->put(route('alerts.update'), [
            'enabled' => true,
            'telegram_chat_id' => 'invalid chat id!',
            'notify_exceptions' => true,
            'notify_failed_actions' => true,
            'cooldown_seconds' => 300,
        ])
        ->assertSessionHasErrors('telegram_chat_id');
});

test('non-admin user cannot view, update, or test alert settings', function (): void {
    $viewer = User::factory()->viewer()->create();

    $this->actingAs($viewer)
        ->get(route('alerts.edit'))
        ->assertForbidden();

    $this->actingAs($viewer)
        ->put(route('alerts.update'), [
            'enabled' => true,
            'telegram_chat_id' => '-1001234567890',
            'notify_exceptions' => true,
            'notify_failed_actions' => true,
            'cooldown_seconds' => 300,
        ])
        ->assertForbidden();

    $this->actingAs($viewer)
        ->postJson(route('alerts.test'))
        ->assertForbidden();
});

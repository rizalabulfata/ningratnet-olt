<?php

namespace App\Listeners;

use App\Models\Setting;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Laravel\Horizon\Events\LongWaitDetected;
use SergiX44\Nutgram\Nutgram;
use Throwable;

class SendHorizonTelegramAlert
{
    public function handleLongWait(LongWaitDetected $event): void
    {
        $chatId = $this->adminAlertChatId();

        if ($chatId === '') {
            return;
        }

        $throttleKey = "tg:horizon_alert:long_wait:{$event->connection}:{$event->queue}";

        if (! Cache::add($throttleKey, true, 300)) {
            return;
        }

        $text = "⚠️ <b>Horizon Long Wait</b>\n"
            ."Connection: <code>{$this->e($event->connection)}</code>\n"
            ."Queue: <code>{$this->e($event->queue)}</code>\n"
            ."Wait: <b>{$event->seconds}s</b>";

        $this->send($chatId, $text);
    }

    public function handleJobFailed(JobFailed $event): void
    {
        $queue = (string) $event->job->getQueue();

        if (! str_starts_with($queue, 'telnet') && ! str_starts_with($queue, 'telegram')) {
            return;
        }

        $chatId = $this->adminAlertChatId();

        if ($chatId === '') {
            return;
        }

        $jobName = $event->job->resolveName();
        $throttleKey = 'tg:horizon_alert:job_failed:'.md5($jobName);

        if (! Cache::add($throttleKey, true, 300)) {
            return;
        }

        $error = mb_substr($event->exception->getMessage(), 0, 300);
        $text = "🚨 <b>Horizon Job Failed</b>\n"
            ."Job: <code>{$this->e(class_basename($jobName))}</code>\n"
            ."Queue: <code>{$this->e($queue)}</code>\n"
            ."Error: <code>{$this->e($error)}</code>";

        $this->send($chatId, $text);
    }

    private function adminAlertChatId(): string
    {
        $groupId = trim((string) Setting::get('bot.admin_alert_group_id', ''));

        if ($groupId !== '') {
            return $groupId;
        }

        return trim((string) Setting::get('bot.restart_notify_group_id', ''));
    }

    private function send(string $chatId, string $html): void
    {
        try {
            app(Nutgram::class)->sendMessage(
                text: $html,
                chat_id: $chatId,
                parse_mode: 'HTML',
            );
        } catch (Throwable $e) {
            Log::warning('Failed to send Horizon Telegram alert', [
                'chat_id' => $chatId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

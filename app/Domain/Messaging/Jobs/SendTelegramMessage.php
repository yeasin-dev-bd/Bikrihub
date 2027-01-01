<?php

namespace App\Domain\Messaging\Jobs;

use App\Domain\Messaging\Telegram\TelegramBot;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Generic staff Telegram message (daily report, review/question, website alerts). */
class SendTelegramMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public string $event, public string $html) {}

    public function handle(TelegramBot $bot): void
    {
        if ($bot->enabled($this->event)) {
            $bot->send($this->html, event: $this->event);
        }
    }

    /** Yeasin's template: bold title, then "Label : value" lines, blank line between. */
    public static function template(string $title, array $fields): string
    {
        $e = fn (?string $t) => htmlspecialchars((string) $t, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $lines = ['<b>'.$e($title).'</b>', ''];
        foreach ($fields as $label => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $lines[] = '<b>'.$e((string) $label).'</b> : <code>'.$e((string) $value).'</code>';
            $lines[] = '';
        }

        return rtrim(implode("\n", $lines));
    }
}

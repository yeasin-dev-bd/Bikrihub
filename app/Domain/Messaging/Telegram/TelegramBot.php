<?php

namespace App\Domain\Messaging\Telegram;

use App\Domain\Settings\SettingsRepository;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Staff alerts in a Telegram group (Settings → Telegram alerts). The shop owner makes
 * their own bot with @BotFather and adds it to their team's group; nothing is shared
 * with HelloSquare. The token is stored encrypted and only used on the server.
 */
class TelegramBot
{
    public const EVENTS = [
        'order_placed' => 'New order',
        'payment_received' => 'Online payment received',
        'order_cancelled' => 'Order cancelled',
        'order_returned' => 'Order returned / delivery failed',
        'delivery_update' => 'Delivery update',
        'daily_report' => 'Daily report',
        'website_down' => 'Website down',
        'review_question' => 'Review / question',
        'new_user' => 'New user',
    ];

    public function __construct(private SettingsRepository $settings) {}

    public function enabled(string $event): bool
    {
        return (bool) $this->settings->get('telegram.enabled', false)
            && filled($this->settings->get('telegram.bot_token'))
            && filled($this->settings->get('telegram.chat_id'))
            && in_array($event, (array) $this->settings->get('telegram.events', array_keys(self::EVENTS)), true);
    }

    /** Alert destinations: the saved group plus the owner's personal chat, when set. */
    private function chatIds(?string $only = null): array
    {
        if ($only !== null && $only !== '') {
            return [$only];
        }

        return array_values(array_unique(array_filter([
            (string) $this->settings->get('telegram.chat_id'),
            (string) $this->settings->get('telegram.personal_chat_id'),
        ])));
    }

    /** Post to every destination; one failing chat must not block the other. */
    private function post(string $token, string $endpoint, array $payload, ?string $onlyChatId = null, ?string $event = null): void
    {
        $chatIds = $this->chatIds($onlyChatId);
        if (! self::validToken($token) || $chatIds === []) {
            throw new RuntimeException('Telegram bot token or group is not set.');
        }
        $error = null;
        foreach ($chatIds as $chatId) {
            // Group alerts go to their forum topic; the personal chat has none.
            $thread = $event && $chatId === (string) $this->settings->get('telegram.chat_id')
                ? $this->settings->get('telegram.topics.'.$event)
                : null;
            try {
                $response = $this->call($token, fn () => Http::timeout(15)->connectTimeout(5)->asForm()->post(
                    'https://api.telegram.org/bot'.$token.'/'.$endpoint,
                    ['chat_id' => $chatId] + ($thread ? ['message_thread_id' => (int) $thread] : []) + $payload,
                ));
                if (! $response->successful() || ! $response->json('ok')) {
                    throw new RuntimeException('Telegram said: '.($response->json('description') ?: 'HTTP '.$response->status()));
                }
            } catch (Throwable $e) {
                $error ??= $e;
            }
        }
        if ($error) {
            throw $error;
        }
    }

    /** Send to the saved group + personal chat (or the given token/chat while testing). */
    public function send(string $html, ?string $token = null, ?string $chatId = null, ?string $event = null): void
    {
        $token ??= (string) $this->settings->get('telegram.bot_token');
        $this->post($token, 'sendMessage', [
            'text' => $html,
            'parse_mode' => 'HTML',
            'disable_web_page_preview' => 'true',
        ], $chatId, $event);
    }

    /** Send a photo with the alert as its caption (same destinations as send()). */
    public function sendPhoto(string $photoUrl, string $captionHtml, ?string $event = null): void
    {
        $token = (string) $this->settings->get('telegram.bot_token');
        $this->post($token, 'sendPhoto', [
            'photo' => $photoUrl,
            'caption' => $captionHtml,
            'parse_mode' => 'HTML',
        ], null, $event);
    }

    /**
     * Groups and chats the bot has seen recently, so owners can pick one instead of hunting for an id.
     *
     * @return array<string, string> chat id => title
     */
    public function recentChats(string $token): array
    {
        if (! self::validToken($token)) {
            throw new RuntimeException('That does not look like a bot token (it looks like 123456789:ABC…).');
        }
        $response = $this->call($token, fn () => Http::timeout(15)->get('https://api.telegram.org/bot'.$token.'/getUpdates', ['allowed_updates' => '["message","my_chat_member"]']));
        if (! $response->successful() || ! $response->json('ok')) {
            throw new RuntimeException('Telegram said: '.($response->json('description') ?: 'HTTP '.$response->status()));
        }
        $chats = [];
        foreach ((array) $response->json('result') as $update) {
            $chat = $update['message']['chat'] ?? $update['my_chat_member']['chat'] ?? null;
            if (is_array($chat) && isset($chat['id'])) {
                $chats[(string) $chat['id']] = (string) ($chat['title'] ?? trim(($chat['first_name'] ?? '').' '.($chat['last_name'] ?? '')) ?: $chat['id']);
            }
        }

        return $chats;
    }

    /**
     * Telegram puts the bot token in the web address, and network errors quote that
     * address. Errors are rewritten here so the token never reaches a log, the
     * failed-jobs table or the screen.
     *
     * @param  callable(): Response  $request
     */
    private function call(string $token, callable $request): Response
    {
        try {
            return $request();
        } catch (ConnectionException) {
            throw new RuntimeException('Could not reach Telegram. Check the internet connection and try again.');
        } catch (Throwable $e) {
            throw new RuntimeException(str_replace($token, '***', $e->getMessage()));
        }
    }

    public static function validToken(string $token): bool
    {
        return (bool) preg_match('/^\d{5,15}:[A-Za-z0-9_-]{30,64}$/', $token);
    }
}

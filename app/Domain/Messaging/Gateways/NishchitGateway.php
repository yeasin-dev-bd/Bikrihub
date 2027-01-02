<?php

namespace App\Domain\Messaging\Gateways;

use App\Domain\Messaging\Contracts\SmsGateway;
use App\Domain\Messaging\SmsResult;
use App\Domain\Support\Phone;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Nishchit (api.nishchit.tech): POST /v1/messages with a Bearer API key,
 * {to: "+880...", body: "..."} and an Idempotency-Key header so a retried
 * request never sends (or charges) twice. Balance: GET /v1/balance.
 *
 * Trial guard: while the account is on trial / before top-up, Nishchit may
 * only deliver to the verified own number. When $trialOwnNumberOnly is on,
 * sends to any other number are blocked here and logged, so order/OTP flows
 * fail safe instead of silently burning the trial.
 */
class NishchitGateway implements SmsGateway
{
    private const BASE = 'https://api.nishchit.tech/v1';

    public function __construct(
        private readonly ?string $apiKey,
        private readonly ?string $prefix = null,
        private readonly bool $trialOwnNumberOnly = false,
        private readonly ?string $ownNumber = null,
    ) {}

    public function key(): string
    {
        return 'nishchit';
    }

    public function isConfigured(): bool
    {
        return filled($this->apiKey);
    }

    public function send(string $phone, string $message): SmsResult
    {
        if (! $this->isConfigured()) {
            return SmsResult::fail('Nishchit is not configured (API key).');
        }

        if ($this->trialOwnNumberOnly) {
            $own = Phone::normalize($this->ownNumber);
            if ($own === null || $own !== Phone::normalize($phone)) {
                Log::warning('Nishchit trial guard blocked SMS to non-own number.', [
                    'to' => Phone::mask($phone),
                    'own_number_set' => $own !== null,
                ]);

                return SmsResult::fail('Blocked by trial guard: only the verified own number can receive SMS until top-up. Turn off "Trial: own number only" in SMS settings after topping up.');
            }
        }

        $body = filled($this->prefix) ? trim($this->prefix).' '.$message : $message;

        $response = Http::withToken($this->apiKey)
            ->acceptJson()
            ->timeout(15)
            ->connectTimeout(5)
            ->withHeaders(['Idempotency-Key' => (string) Str::uuid()])
            ->post(self::BASE.'/messages', [
                'to' => '+'.Phone::toE164Digits($phone),
                'body' => $body,
            ]);

        $json = (array) $response->json();
        // Never store anything that could echo the key back.
        $safe = array_intersect_key($json, array_flip(['id', 'message_id', 'status', 'to', 'segments', 'cost', 'balance', 'error', 'message']));

        if ($response->successful()) {
            return SmsResult::ok($safe);
        }

        $error = $json['error'] ?? $json['message'] ?? ('Provider HTTP '.$response->status());
        if (is_array($error)) {
            $error = $error['message'] ?? json_encode($error);
        }

        return SmsResult::fail('Nishchit: '.mb_substr((string) $error, 0, 200),
            retryable: $response->serverError() || $response->status() === 429,
            response: $safe);
    }

    /** Remaining balance in taka, or null if unavailable. */
    public function balance(): ?float
    {
        if (! $this->isConfigured()) {
            return null;
        }

        $response = Http::withToken($this->apiKey)->acceptJson()->timeout(10)->get(self::BASE.'/balance');
        if (! $response->successful()) {
            return null;
        }

        $json = (array) $response->json();
        foreach (['balance', 'credits', 'amount', 'remaining'] as $key) {
            if (isset($json[$key]) && is_numeric($json[$key])) {
                return (float) $json[$key];
            }
        }
        // Nested shape, e.g. {data: {balance: ...}}.
        $data = (array) ($json['data'] ?? []);
        foreach (['balance', 'credits', 'amount', 'remaining'] as $key) {
            if (isset($data[$key]) && is_numeric($data[$key])) {
                return (float) $data[$key];
            }
        }

        return null;
    }
}

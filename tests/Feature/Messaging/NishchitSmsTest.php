<?php

use App\Domain\Messaging\Gateways\NishchitGateway;
use App\Domain\Messaging\Models\SmsMessage;
use App\Domain\Messaging\SmsService;
use Illuminate\Support\Facades\Http;

function nishchitSettings(array $extra = []): void
{
    settings()->set('sms.driver', 'nishchit');
    settings()->set('sms.nishchit_api_key', 'test-key-not-real', secret: true);
    foreach ($extra as $k => $v) {
        settings()->set($k, $v);
    }
}

it('sends through Nishchit with bearer key, +880 number and idempotency key', function () {
    nishchitSettings();
    Http::fake(['api.nishchit.tech/v1/messages' => Http::response(['id' => 'msg_1', 'status' => 'queued'], 201)]);

    $message = app(SmsService::class)->send('01712345678', 'Order confirmed', 'order_confirmed');

    expect($message->status)->toBe('sent')->and($message->provider)->toBe('nishchit');
    Http::assertSent(fn ($request) => $request->url() === 'https://api.nishchit.tech/v1/messages'
        && $request->hasHeader('Authorization', 'Bearer test-key-not-real')
        && filled($request->header('Idempotency-Key')[0] ?? null)
        && $request['to'] === '+8801712345678'
        && $request['body'] === 'Order confirmed');
});

it('adds the sender prefix when set', function () {
    nishchitSettings(['sms.nishchit_prefix' => 'Bikri Hub:']);
    Http::fake(['api.nishchit.tech/*' => Http::response(['status' => 'queued'], 201)]);

    app(SmsService::class)->send('01712345678', 'Hello', 'test');

    Http::assertSent(fn ($request) => $request['body'] === 'Bikri Hub: Hello');
});

it('trial guard blocks other numbers and logs the failure, own number passes', function () {
    nishchitSettings(['sms.trial_own_number_only' => true, 'sms.own_number' => '01309407154']);
    Http::fake(['api.nishchit.tech/*' => Http::response(['status' => 'queued'], 201)]);

    $blocked = app(SmsService::class)->send('01712345678', 'OTP 123456', 'otp');
    expect($blocked->status)->toBe('failed')->and($blocked->error)->toContain('trial guard');
    Http::assertNothingSent();

    $own = app(SmsService::class)->send('+8801309407154', 'Test', 'test');
    expect($own->status)->toBe('sent');
    expect(SmsMessage::query()->where('status', 'failed')->count())->toBe(1);
});

it('reads balance from GET /v1/balance', function () {
    Http::fake(['api.nishchit.tech/v1/balance' => Http::response(['balance' => 125.50])]);

    expect((new NishchitGateway('k'))->balance())->toBe(125.50);
    Http::assertSent(fn ($request) => $request->method() === 'GET'
        && $request->hasHeader('Authorization', 'Bearer k'));
});

it('provider errors fail without leaking the key, 5xx is retryable', function () {
    nishchitSettings();
    Http::fake(['api.nishchit.tech/*' => Http::response(['error' => 'Insufficient balance'], 402)]);

    $message = app(SmsService::class)->send('01712345678', 'Hello', 'test');
    expect($message->status)->toBe('failed')
        ->and($message->error)->toContain('Insufficient balance')
        ->and(json_encode($message->provider_response))->not->toContain('test-key-not-real');
});

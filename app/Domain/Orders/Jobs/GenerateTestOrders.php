<?php

namespace App\Domain\Orders\Jobs;

use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStatusService;
use App\Domain\Payments\PaymentService;
use App\Domain\Shipping\Models\District;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Owner's test-order generator: real orders through the real checkout path
 * (PlaceOrder), so Telegram alerts, stock, history and payments all behave
 * exactly like a customer's order. Every order carries the note
 * "TEST ORDER 100-run" so the admin page can delete them all again.
 * One order every $intervalSeconds, unique random name + mobile each,
 * then a random status from the usual mix via the proper sequence.
 */
class GenerateTestOrders implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout;

    public const NOTE = 'TEST ORDER 100-run';

    private const FIRST = ['Ariful', 'Tanvir', 'Rakibul', 'Farhana', 'Nusrat', 'Sumaiya', 'Mahmudul', 'Imran', 'Shirin', 'Kamal', 'Rumana', 'Sabbir', 'Tania', 'Arif', 'Lima', 'Jahid', 'Mitu', 'Rakib', 'Sadia', 'Habib', 'Naim', 'Fahim', 'Rifat', 'Sharmin', 'Nasrin', 'Polash', 'Biplob', 'Shakil', 'Mamun', 'Rubel', 'Sumon', 'Rasel', 'Mehedi', 'Sakib', 'Tamim', 'Hasan', 'Rony', 'Jony', 'Sojib', 'Nayeem'];

    private const LAST = ['Rahman', 'Hasan', 'Jahan', 'Islam', 'Akter', 'Hossain', 'Ahmed', 'Chowdhury', 'Khatun', 'Uddin', 'Begum', 'Sarkar', 'Miah', 'Khan', 'Ali', 'Das', 'Barua', 'Chakma', 'Sarker', 'Talukder'];

    /** Status mix, percent of the run. */
    private const MIX = [
        'pending' => 20, 'confirmed' => 15, 'ready' => 10, 'shipped' => 10,
        'delivered_paid' => 20, 'delivered' => 10, 'cancelled' => 10, 'returned' => 5,
    ];

    public function __construct(
        public int $count,
        public int $intervalSeconds,
        public int $userId,
    ) {
        $this->count = max(1, min(200, $count));
        $this->intervalSeconds = max(0, min(60, $intervalSeconds));
        $this->timeout = $this->count * ($this->intervalSeconds + 15) + 300;
    }

    public static function progressKey(int $userId): string
    {
        return 'test-orders.progress.'.$userId;
    }

    /** @return array{total:int,created:int,failed:int,done:bool,started_at:?string,finished_at:?string}|null */
    public static function progress(int $userId): ?array
    {
        return Cache::get(self::progressKey($userId));
    }

    public function handle(PlaceOrder $placeOrder, OrderStatusService $status, PaymentService $payments): void
    {
        $by = User::query()->find($this->userId);
        $districts = District::query()->with(['thanas' => fn ($q) => $q->orderBy('id')])->orderBy('id')->get();
        $products = Product::query()->visible()->with(['variants' => fn ($q) => $q->where('is_active', true)])->get()
            ->filter(fn (Product $p) => $p->variants->isNotEmpty() || ! $p->options()->exists())
            ->values();

        $progress = ['total' => $this->count, 'created' => 0, 'failed' => 0, 'done' => false,
            'started_at' => now()->toDateTimeString(), 'finished_at' => null];
        $this->saveProgress($progress);

        if ($districts->isEmpty() || $products->isEmpty()) {
            $progress['failed'] = $this->count;
            $progress['done'] = true;
            $progress['finished_at'] = now()->toDateTimeString();
            $this->saveProgress($progress);
            Log::warning('Test orders: no districts or visible products, nothing created');

            return;
        }

        $plan = $this->plan();
        $usedNames = [];
        $usedPhones = [];
        $attempts = 0;

        while ($progress['created'] < $this->count && $attempts < $this->count * 3) {
            $attempts++;
            try {
                $order = $this->placeOne($placeOrder, $products, $districts, $usedNames, $usedPhones);
                $this->applyStatus($order, $plan[$progress['created']] ?? 'pending', $status, $payments, $by);
                $progress['created']++;
            } catch (Throwable $e) {
                $progress['failed']++;
                Log::warning('Test order failed', ['error' => $e->getMessage()]);
            }
            $this->saveProgress($progress);

            if ($progress['created'] < $this->count && $this->intervalSeconds > 0) {
                sleep($this->intervalSeconds);
            }
        }

        $progress['done'] = true;
        $progress['finished_at'] = now()->toDateTimeString();
        $this->saveProgress($progress);
    }

    /** @param array<string,bool> $usedNames @param array<string,bool> $usedPhones */
    private function placeOne(PlaceOrder $placeOrder, $products, $districts, array &$usedNames, array &$usedPhones): Order
    {
        do {
            $name = self::FIRST[array_rand(self::FIRST)].' '.self::LAST[array_rand(self::LAST)];
            if (isset($usedNames[$name])) {
                $name .= ' '.self::LAST[array_rand(self::LAST)];
            }
        } while (isset($usedNames[$name]));
        $usedNames[$name] = true;

        do {
            $phone = '01'.random_int(3, 9).str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        } while (isset($usedPhones[$phone]) || Order::query()->where('shipping_phone', $phone)->exists());
        $usedPhones[$phone] = true;

        /** @var Product $product */
        $product = $products->random();
        $variantId = $product->variants->isNotEmpty() ? $product->variants->random()->id : null;
        $district = $districts->random();
        $thanaId = $district->thanas->isNotEmpty() ? $district->thanas->random()->id : null;

        return $placeOrder->handle(new OrderRequest(
            checkoutToken: (string) Str::uuid(),
            items: [['product_id' => $product->id, 'variant_id' => $variantId, 'quantity' => 1]],
            name: $name,
            phone: $phone,
            address: 'House '.random_int(1, 99).', Road '.random_int(1, 30).', '.$district->name,
            districtId: $district->id,
            thanaId: $thanaId,
            note: self::NOTE,
            paymentMethod: 'cod',
            source: 'web',
        ));
    }

    private function applyStatus(Order $order, string $target, OrderStatusService $status, PaymentService $payments, ?User $by): void
    {
        $flow = match ($target) {
            'confirmed' => [OrderStatus::Confirmed],
            'ready' => [OrderStatus::Confirmed, OrderStatus::ReadyToShip],
            'shipped' => [OrderStatus::Confirmed, OrderStatus::ReadyToShip, OrderStatus::Shipped],
            'delivered', 'delivered_paid' => [OrderStatus::Confirmed, OrderStatus::ReadyToShip, OrderStatus::Shipped, OrderStatus::Delivered],
            'cancelled' => [OrderStatus::Cancelled],
            'returned' => [OrderStatus::Confirmed, OrderStatus::ReadyToShip, OrderStatus::Shipped, OrderStatus::Returned],
            default => [],
        };
        foreach ($flow as $next) {
            $order = $status->transition($order, $next, $by, 'Test order',
                returnReason: $next === OrderStatus::Returned ? array_rand(OrderStatusService::RETURN_REASONS) : null);
        }
        if ($target === 'delivered_paid' && $by) {
            $order->refresh();
            if ($order->amountDue() > 0) {
                $payments->recordManual($order, $order->amountDue(), 'cod', null, 'Test order', $by);
            }
        }
    }

    /** @return list<string> shuffled status targets, sized to the run */
    private function plan(): array
    {
        $plan = [];
        foreach (self::MIX as $target => $percent) {
            $plan = array_merge($plan, array_fill(0, (int) round($this->count * $percent / 100), $target));
        }
        while (count($plan) < $this->count) {
            $plan[] = 'pending';
        }
        $plan = array_slice($plan, 0, $this->count);
        shuffle($plan);

        return $plan;
    }

    private function saveProgress(array $progress): void
    {
        Cache::put(self::progressKey($this->userId), $progress, now()->addHours(6));
    }
}

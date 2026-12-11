<?php

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\EscrowService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

class ProcessOrderDeadlines extends Command
{
    protected $signature = 'orders:process-deadlines';

    protected $description = 'Close abandoned checkouts, refund orders the seller never shipped, pay sellers whose buyers stayed silent and retry failed payouts';

    public function handle(EscrowService $escrow): int
    {
        $expired = $this->each(
            Order::query()->where('status', OrderStatus::Pending)->where('checkout_expires_at', '<=', now()->subMinutes(5)),
            fn (Order $order) => $escrow->expireAbandonedCheckout($order),
        );

        $cancelled = $this->each(
            Order::query()->where('status', OrderStatus::Paid)->where('paid_at', '<=', now()->subDays((int) config('marketplace.ship_deadline_days'))),
            fn (Order $order) => $escrow->autoCancel($order),
        );

        $released = $this->each(
            Order::query()->where('status', OrderStatus::Shipped)->where('auto_release_at', '<=', now()),
            fn (Order $order) => $escrow->autoRelease($order),
        );

        $retried = $this->each(
            Order::query()->where('status', OrderStatus::Releasing),
            fn (Order $order) => $escrow->retryPayout($order),
        );

        $this->info("Checkouts closed: {$expired}, cancelled: {$cancelled}, released: {$released}, payouts retried: {$retried}.");

        return self::SUCCESS;
    }

    /**
     * @param  Builder<Order>  $query
     * @param  callable(Order): Order  $action
     */
    private function each($query, callable $action): int
    {
        $count = 0;

        $query->each(function (Order $order) use ($action, &$count): void {
            try {
                $action($order);
                $count++;
            } catch (Throwable $e) {
                report($e);
            }
        });

        return $count;
    }
}

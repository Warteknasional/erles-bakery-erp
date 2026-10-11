<?php

namespace App\Observers;

use App\Models\Order;
use App\Services\OrderNotifier;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Support\Facades\Log;

class OrderObserver implements ShouldHandleEventsAfterCommit
{
    /**
     * Handle the Order "created" event.
     */
    public function created(Order $order): void
    {
        $this->notify($order, shouldPush: false);
    }

    /**
     * Handle the Order "updated" event.
     */
    public function updated(Order $order): void
    {
        $statusChanged = $order->wasChanged('status');
        $paymentChanged = $order->wasChanged(['payment_status', 'paid_amount']);

        if (!$statusChanged && !$paymentChanged) {
            return;
        }

        $this->notify($order, shouldPush: $statusChanged);
    }

    /**
     * Dispatch notification after response and DB commit to avoid blocking API latency.
     */
    protected function notify(Order $order, bool $shouldPush): void
    {
        dispatch(function () use ($order, $shouldPush) {
            try {
                $notifier = app(OrderNotifier::class);
                $notifier->syncStatus($order);

                if ($shouldPush) {
                    $notifier->pushStatus($order);
                }
            } catch (\Throwable $e) {
                Log::warning("OrderObserver dispatch error for {$order->kode_pesanan}: " . $e->getMessage());
            }
        })->afterResponse();
    }
}

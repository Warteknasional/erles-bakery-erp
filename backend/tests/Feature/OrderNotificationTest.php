<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use App\Services\OrderNotifier;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class FakeOrderNotifier extends OrderNotifier
{
    public int $syncCount = 0;
    public int $pushCount = 0;
    public ?Order $lastSyncOrder = null;
    public ?Order $lastPushOrder = null;

    public function syncStatus(Order $order): bool
    {
        $this->syncCount++;
        $this->lastSyncOrder = $order;
        return true;
    }

    public function pushStatus(Order $order): bool
    {
        $this->pushCount++;
        $this->lastPushOrder = $order;
        return true;
    }
}

class OrderNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Order $order;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->admin = User::where('email', 'admin@erlesbakery.com')->first();
        $this->order = Order::where('status', 'pending')->first();
    }

    /**
     * (a) Ubah status memanggil push + sync tepat sekali.
     */
    public function test_updating_order_status_calls_sync_and_push_exactly_once(): void
    {
        $fakeNotifier = new FakeOrderNotifier();
        $this->app->instance(OrderNotifier::class, $fakeNotifier);

        $response = $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/orders/{$this->order->id}/status", [
                'status' => 'confirmed',
                'catatan' => 'Dikonfirmasi untuk produksi',
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
            ]);

        $this->assertEquals(1, $fakeNotifier->syncCount, 'syncStatus must be called exactly once');
        $this->assertEquals(1, $fakeNotifier->pushCount, 'pushStatus must be called exactly once');
        $this->assertEquals('confirmed', $this->order->fresh()->status);
        $this->assertEquals('confirmed', $fakeNotifier->lastSyncOrder->status);
        $this->assertEquals('confirmed', $fakeNotifier->lastPushOrder->status);
    }

    /**
     * (b) Update field lain tidak memanggil sync maupun push.
     */
    public function test_updating_other_fields_does_not_call_sync_or_push(): void
    {
        $fakeNotifier = new FakeOrderNotifier();
        $this->app->instance(OrderNotifier::class, $fakeNotifier);

        $this->order->update([
            'alamat' => 'Alamat baru pengiriman no. 123',
            'catatan' => 'Catatan tambahan tanpa ganti status',
        ]);

        $this->assertEquals(0, $fakeNotifier->syncCount, 'syncStatus must not be called when status is unchanged');
        $this->assertEquals(0, $fakeNotifier->pushCount, 'pushStatus must not be called when status is unchanged');
        $this->assertEquals('Alamat baru pengiriman no. 123', $this->order->fresh()->alamat);
    }

    /**
     * (c) Exception dari notifier tidak mengubah respons API (tetap 200).
     */
    public function test_notifier_exception_does_not_alter_api_response_status(): void
    {
        $failingNotifier = new class extends OrderNotifier {
            public function syncStatus(Order $order): bool
            {
                throw new \RuntimeException('Firestore connection timeout simulate failure');
            }

            public function pushStatus(Order $order): bool
            {
                throw new \RuntimeException('FCM service unavailable simulate failure');
            }
        };

        $this->app->instance(OrderNotifier::class, $failingNotifier);

        $response = $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/orders/{$this->order->id}/status", [
                'status' => 'confirmed',
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
            ]);

        $this->assertEquals('confirmed', $this->order->fresh()->status);
    }

    /**
     * Uji saat order baru dibuat (created): hanya syncStatus tanpa push.
     */
    public function test_order_creation_only_calls_sync_without_push(): void
    {
        $fakeNotifier = new FakeOrderNotifier();
        $this->app->instance(OrderNotifier::class, $fakeNotifier);

        $productId = \App\Models\Product::first()->id;

        $response = $this->postJson('/api/orders', [
            'customer_name' => 'Budi Testing',
            'customer_phone' => '089988776655',
            'alamat' => 'Jl. Testing No. 8',
            'items' => [
                ['product_id' => $productId, 'qty' => 1],
            ],
        ]);

        $response->assertStatus(201);

        // Created triggers created event (sync) and total price update triggers updated event with price/total change
        $this->assertGreaterThanOrEqual(1, $fakeNotifier->syncCount, 'syncStatus must be called for created order');
        $this->assertEquals(0, $fakeNotifier->pushCount, 'pushStatus must NOT be called for created order');
    }

    /**
     * Uji OrderNotifier isEnabled() dan logging saat dinonaktifkan.
     */
    public function test_notifier_skips_cleanly_when_disabled(): void
    {
        config(['firebase.enabled' => false]);

        $notifier = new OrderNotifier();
        $this->assertFalse($notifier->isEnabled());

        $this->assertFalse($notifier->syncStatus($this->order));
        $this->assertFalse($notifier->pushStatus($this->order));
    }
}

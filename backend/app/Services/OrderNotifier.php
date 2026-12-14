<?php

namespace App\Services;

use App\Models\Order;
use Google\Auth\Credentials\ServiceAccountCredentials;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Messaging\CloudMessage;
use Kreait\Firebase\Messaging\Notification;

class OrderNotifier
{
    /**
     * Determine if Firebase notifications are enabled and configured.
     */
    public function isEnabled(): bool
    {
        if (!config('firebase.enabled', false)) {
            return false;
        }

        return $this->getCredentialsPath() !== null;
    }

    /**
     * Resolve the service account credentials file path.
     */
    public function getCredentialsPath(): ?string
    {
        $path = config('firebase.projects.app.credentials') ?: env('FIREBASE_CREDENTIALS');
        if (!$path) {
            return null;
        }

        $path = trim($path, " \t\n\r\0\x0B\"'");
        if (file_exists($path) && is_file($path) && filesize($path) > 0) {
            return $path;
        }

        return null;
    }

    /**
     * Mirror order status to Firestore order_status/{kode_pesanan}.
     */
    public function syncStatus(Order $order): bool
    {
        if (!$this->isEnabled()) {
            Log::info("Firebase syncStatus skipped for order {$order->kode_pesanan}: FIREBASE_ENABLED is false or credentials not configured.");
            return false;
        }

        try {
            $credPath = $this->getCredentialsPath();
            $serviceAccount = json_decode(file_get_contents($credPath), true);
            $projectId = $serviceAccount['project_id'] ?? null;

            if (!$projectId) {
                Log::warning("Firebase syncStatus failed: project_id not found in service account file.");
                return false;
            }

            $httpClient = new \GuzzleHttp\Client([
                'timeout' => 3.0,
                'connect_timeout' => 2.0,
            ]);
            $httpHandler = \Google\Auth\HttpHandler\HttpHandlerFactory::build($httpClient);

            $credentials = new ServiceAccountCredentials(
                ['https://www.googleapis.com/auth/datastore'],
                $credPath
            );
            $token = $credentials->fetchAuthToken($httpHandler);
            $accessToken = $token['access_token'] ?? null;

            if (!$accessToken) {
                Log::warning("Firebase syncStatus failed: could not obtain OAuth access token.");
                return false;
            }

            $url = "https://firestore.googleapis.com/v1/projects/{$projectId}/databases/(default)/documents/order_status/{$order->kode_pesanan}" .
                "?updateMask.fieldPaths=kode_pesanan" .
                "&updateMask.fieldPaths=status" .
                "&updateMask.fieldPaths=payment_status" .
                "&updateMask.fieldPaths=total_price" .
                "&updateMask.fieldPaths=updated_at";

            $fields = [
                'kode_pesanan' => ['stringValue' => (string) $order->kode_pesanan],
                'status' => ['stringValue' => (string) $order->status],
                'payment_status' => ['stringValue' => (string) ($order->payment_status ?? 'unpaid')],
                'total_price' => ['doubleValue' => (float) $order->total_price],
                'updated_at' => ['timestampValue' => ($order->updated_at ?? now())->toIso8601ZuluString()],
            ];

            $response = Http::timeout(5)->withToken($accessToken)->patch($url, [
                'fields' => $fields,
            ]);

            if ($response->successful()) {
                Log::info("Firestore status synced for order {$order->kode_pesanan}");
                return true;
            }

            Log::warning("Firestore sync HTTP error ({$response->status()}) for order {$order->kode_pesanan}: {$response->body()}");
            return false;
        } catch (\Throwable $e) {
            Log::warning("Firebase syncStatus exception for order {$order->kode_pesanan}: {$e->getMessage()}");
            return false;
        }
    }

    /**
     * Send FCM push notification to topic order_<kode_pesanan>.
     */
    public function pushStatus(Order $order): bool
    {
        if (!$this->isEnabled()) {
            Log::info("Firebase pushStatus skipped for order {$order->kode_pesanan}: FIREBASE_ENABLED is false or credentials not configured.");
            return false;
        }

        try {
            $statusDescriptions = [
                'pending' => 'Pesanan Anda telah diterima dan menunggu konfirmasi.',
                'confirmed' => 'Pesanan Anda telah dikonfirmasi dan dijadwalkan.',
                'processing' => 'Pesanan Anda sedang diproses dan dipanggang di dapur.',
                'ready' => 'Pesanan Anda telah siap untuk diambil atau diantar!',
                'completed' => 'Pesanan Anda telah selesai. Terima kasih telah berbelanja di Erles Bakery!',
                'cancelled' => 'Pesanan Anda telah dibatalkan.',
            ];

            $normalizedStatus = Order::normalizeStatus((string) $order->status);
            $body = $statusDescriptions[$normalizedStatus] ?? "Status pesanan Anda kini: {$order->status}";
            $title = "Pesanan {$order->kode_pesanan}";
            $topic = "order_{$order->kode_pesanan}";

            $message = CloudMessage::new()
                ->withTopic($topic)
                ->withNotification(Notification::create($title, $body))
                ->withData([
                    'kode_pesanan' => (string) $order->kode_pesanan,
                    'status' => (string) $order->status,
                    'payment_status' => (string) ($order->payment_status ?? ''),
                    'click_action' => 'FLUTTER_NOTIFICATION_CLICK',
                ]);

            $messaging = app('firebase.messaging');
            $messaging->send($message);

            Log::info("FCM status notification sent for order {$order->kode_pesanan} to topic {$topic}");
            return true;
        } catch (\Throwable $e) {
            Log::warning("Firebase pushStatus exception for order {$order->kode_pesanan}: {$e->getMessage()}");
            return false;
        }
    }
}

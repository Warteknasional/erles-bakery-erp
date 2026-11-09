<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProductController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes — Erles Bakery ERP
|--------------------------------------------------------------------------
*/

// Health Check
Route::get('/health', HealthController::class);

// ─────────────────────────────────────────────────────────────
// Public Routes
// ─────────────────────────────────────────────────────────────

// Auth
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

// Public Product & Category Catalog
Route::middleware('throttle:public-api')->group(function () {
    Route::get('/categories', [CategoryController::class, 'index']);
    Route::get('/categories/{idOrSlug}', [CategoryController::class, 'show']);
    Route::get('/products', [ProductController::class, 'index']);
    Route::get('/products/{idOrSlug}', [ProductController::class, 'show']);
    Route::get('/orders/track/{idOrCode}', [OrderController::class, 'show']);
});

// Public Order Placement & Payment Confirmation
Route::post('/orders', [OrderController::class, 'store'])->middleware('throttle:public-order');
Route::post('/orders/pay', [PaymentController::class, 'publicPay'])->middleware('throttle:public-order');
Route::post('/orders/{idOrCode}/pay', [PaymentController::class, 'publicPay'])->middleware('throttle:public-order');

// Verifikasi & Dekripsi Pesanan dengan Kunci AES 16-Karakter (Hanya butuh input Kunci AES)
Route::post('/orders/verify-key', function (\Illuminate\Http\Request $request) {
    $key = $request->input('aes_key');
    $kode = $request->input('kode_pesanan');
    if (empty($key)) {
        return response()->json(['success' => false, 'message' => 'Kunci AES 16-karakter wajib diisi'], 422);
    }
    if (strlen(trim($key)) !== 16) {
        return response()->json(['success' => false, 'message' => 'Panjang Kunci AES wajib tepat 16 karakter (128-bit)!'], 422);
    }

    $query = \App\Models\Order::query();
    if (!empty($kode)) {
        $query->where('kode_pesanan', $kode);
    }
    $order = $query->where('aes_key', trim($key))->first();

    if (!$order) {
        return response()->json([
            'success' => false,
            'is_valid' => false,
            'message' => '❌ Kunci AES 16-karakter SALAH atau pesanan tidak ditemukan!'
        ], 404);
    }

    return response()->json([
        'success' => true,
        'is_valid' => true,
        'message' => '✓ Kunci AES 16-karakter VALID! Data pesanan berhasil ditemukan dan didekripsi.',
        'data' => [
            'id' => $order->id,
            'kode_pesanan' => $order->kode_pesanan,
            'aes_key' => $order->aes_key,
            'customer_name' => $order->customer_name,
            'customer_phone' => $order->customer_phone,
            'alamat' => $order->alamat,
            'catatan' => $order->catatan,
            'tanggal_ambil' => $order->tanggal_ambil?->format('Y-m-d'),
            'total_price' => (float) $order->total_price,
            'status' => $order->status,
            'payment_status' => $order->payment_status,
            'encryption_info' => $order->encryption_info,
        ]
    ]);
});

// Lacak Pesanan Langsung Hanya Menggunakan Kunci AES 16-Karakter
Route::get('/orders/by-key/{key}', function (string $key) {
    if (strlen(trim($key)) !== 16) {
        return response()->json(['success' => false, 'message' => 'Panjang Kunci AES wajib tepat 16 karakter (128-bit)!'], 422);
    }
    $order = \App\Models\Order::where('aes_key', trim($key))->first();
    if (!$order) {
        return response()->json(['success' => false, 'message' => 'Pesanan dengan Kunci AES ini tidak ditemukan.'], 404);
    }
    return response()->json([
        'success' => true,
        'message' => 'Pesanan berhasil ditemukan via Kunci AES.',
        'data' => new \App\Http\Resources\OrderResource($order)
    ]);
});

// Kriptografi Audit & Live Decrypt Test (Read-Only)
Route::post('/crypto/encrypt', function (\Illuminate\Http\Request $request) {
    $plaintext = $request->input('plaintext');
    if (empty($plaintext)) {
        return response()->json(['success' => false, 'message' => 'Plaintext wajib diisi'], 422);
    }
    try {
        $ciphertext = \Illuminate\Support\Facades\Crypt::encryptString($plaintext);
        return response()->json([
            'success' => true,
            'cipher' => 'AES-256-CBC',
            'ciphertext' => $ciphertext,
            'message' => 'Teks berhasil dienkripsi menggunakan AES-256.',
        ]);
    } catch (\Throwable $e) {
        return response()->json(['success' => false, 'message' => 'Gagal mengenkripsi.'], 400);
    }
});

Route::post('/crypto/decrypt', function (\Illuminate\Http\Request $request) {
    $ciphertext = $request->input('ciphertext');
    if (empty($ciphertext)) {
        return response()->json(['success' => false, 'message' => 'Ciphertext wajib diisi'], 422);
    }
    try {
        $decrypted = \Illuminate\Support\Facades\Crypt::decryptString($ciphertext);
        return response()->json([
            'success' => true,
            'cipher' => 'AES-256-CBC',
            'plaintext' => $decrypted,
            'message' => 'Ciphertext berhasil didekripsi menggunakan kunci AES-256 server.',
        ]);
    } catch (\Throwable $e) {
        return response()->json([
            'success' => false,
            'message' => 'Gagal mendekripsi: Payload rusak atau bukan ciphertext AES-256 valid.',
        ], 400);
    }
});

// ─────────────────────────────────────────────────────────────
// Protected Admin & Staff Routes (Sanctum)
// ─────────────────────────────────────────────────────────────
Route::middleware('auth:sanctum')->group(function () {
    // Auth profile & logout
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // Category Management (Admin / Staff)
    Route::post('/categories', [CategoryController::class, 'store'])->middleware('role:admin,staff');
    Route::put('/categories/{category}', [CategoryController::class, 'update'])->middleware('role:admin,staff');
    Route::patch('/categories/{category}', [CategoryController::class, 'update'])->middleware('role:admin,staff');
    Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])->middleware('role:admin');

    // Admin / Staff Product Management (CUD)
    Route::post('/products', [ProductController::class, 'store'])->middleware('role:admin,staff');
    Route::post('/products/{product}/adjust-stock', [ProductController::class, 'adjustStock'])->middleware('role:admin,staff');
    Route::put('/products/{product}', [ProductController::class, 'update'])->middleware('role:admin,staff');
    Route::patch('/products/{product}', [ProductController::class, 'update'])->middleware('role:admin,staff');
    Route::delete('/products/{product}', [ProductController::class, 'destroy'])->middleware('role:admin');

    // Customer Management (Admin / Staff)
    Route::apiResource('/customers', \App\Http\Controllers\CustomerController::class)->middleware('role:admin,staff');

    // Order Management (Admin & Staff)
    Route::get('/orders', [OrderController::class, 'index'])->middleware('role:admin,staff');
    Route::get('/orders/{order}', [OrderController::class, 'show'])->middleware('role:admin,staff');
    Route::put('/orders/{order}/status', [OrderController::class, 'updateStatus'])->middleware('role:admin,staff');
    Route::patch('/orders/{order}/status', [OrderController::class, 'updateStatus'])->middleware('role:admin,staff');
    Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel'])->middleware('role:admin,staff');
    Route::delete('/orders/{order}', [OrderController::class, 'destroy'])->middleware('role:admin');

    // Payment Management (Admin & Staff)
    Route::get('/orders/{order}/payments', [PaymentController::class, 'forOrder'])->middleware('role:admin,staff');
    Route::post('/orders/{order}/payments', [PaymentController::class, 'store'])->middleware('role:admin,staff');
    Route::get('/payments', [PaymentController::class, 'index'])->middleware('role:admin,staff');
    Route::post('/payments', [PaymentController::class, 'store'])->middleware('role:admin,staff');
    Route::get('/payments/{payment}', [PaymentController::class, 'show'])->middleware('role:admin,staff');
    Route::delete('/payments/{payment}', [PaymentController::class, 'destroy'])->middleware('role:admin');

    // Dashboard (Admin & Staff)
    Route::get('/dashboard', [DashboardController::class, 'index'])->middleware('role:admin,staff');

    // Finance Management (Admin & Staff)
    Route::get('/finance/summary', [FinanceController::class, 'summary'])->middleware('role:admin,staff');
    Route::get('/finance', [FinanceController::class, 'index'])->middleware('role:admin,staff');
    Route::get('/finance/{finance}', [FinanceController::class, 'show'])->middleware('role:admin,staff');
    Route::post('/finance', [FinanceController::class, 'store'])->middleware('role:admin,staff');
    Route::put('/finance/{finance}', [FinanceController::class, 'update'])->middleware('role:admin,staff');
    Route::patch('/finance/{finance}', [FinanceController::class, 'update'])->middleware('role:admin,staff');
    Route::delete('/finance/{finance}', [FinanceController::class, 'destroy'])->middleware('role:admin');
});

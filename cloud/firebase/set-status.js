/**
 * Erles Bakery ERP — Set Status CLI & Realtime Sync Tool
 * 
 * Usage:
 *   node set-status.js <kode_pesanan> <status> [payment_status] [--skip-api]
 *   npm run set-status -- <kode_pesanan> <status> [payment_status] [--skip-api]
 * 
 * Examples:
 *   npm run set-status -- ORD-20261009-0001 confirmed
 *   npm run set-status -- ORD-20261009-0001 processing --skip-api
 *   npm run set-status -- ORD-20261009-0001 ready paid
 */

const fs = require('fs');
const path = require('path');

const VALID_STATUSES = ['pending', 'confirmed', 'processing', 'ready', 'completed', 'cancelled'];
const STATUS_DESCRIPTIONS = {
  pending: 'Pesanan Anda telah diterima dan menunggu konfirmasi.',
  confirmed: 'Pesanan Anda telah dikonfirmasi dan dijadwalkan.',
  processing: 'Pesanan Anda sedang diproses dan dipanggang di dapur.',
  ready: 'Pesanan Anda telah siap untuk diambil atau diantar!',
  completed: 'Pesanan Anda telah selesai. Terima kasih telah berbelanja di Erles Bakery!',
  cancelled: 'Pesanan Anda telah dibatalkan.',
};

// Helper: HTTP fetch dengan retry otomatis untuk menangani jeda bangun Docker Desktop (Resource Saver)
async function fetchWithRetry(url, options = {}, maxRetries = 5) {
  let lastError;
  for (let attempt = 0; attempt <= maxRetries; attempt++) {
    try {
      const res = await fetch(url, options);
      return res;
    } catch (err) {
      lastError = err;
      if (attempt < maxRetries) {
        await new Promise((r) => setTimeout(r, 1200));
      }
    }
  }
  throw lastError;
}

// Parse command line arguments
const rawArgs = process.argv.slice(2);
const skipApi = rawArgs.includes('--skip-api');
const positionalArgs = rawArgs.filter((arg) => !arg.startsWith('--'));

const kodePesanan = positionalArgs[0];
const targetStatus = positionalArgs[1]?.toLowerCase();
const targetPaymentStatus = positionalArgs[2]?.toLowerCase();

if (!kodePesanan || !targetStatus) {
  console.log('══════════════════════════════════════════════════════════════════════');
  console.log('  ⚠️  PENGGUNAAN:');
  console.log('  npm run set-status -- <kode_pesanan> <status> [payment_status] [--skip-api]');
  console.log('  node set-status.js <kode_pesanan> <status> [payment_status] [--skip-api]');
  console.log('');
  console.log('  Status yang valid:');
  console.log(`  ${VALID_STATUSES.join(', ')}`);
  console.log('══════════════════════════════════════════════════════════════════════');
  process.exit(1);
}

if (!VALID_STATUSES.includes(targetStatus)) {
  console.error(`✗ ERROR: Status "${targetStatus}" tidak valid.`);
  console.error(`  Pilih salah satu dari status berikut: ${VALID_STATUSES.join(', ')}`);
  process.exit(1);
}

async function main() {
  const baseUrl = (process.env.BASE_URL || process.env.API_BASE_URL || 'http://127.0.0.1:8000/api').replace(/\/$/, '');
  const adminEmail = process.env.ADMIN_EMAIL || 'admin@erlesbakery.com';
  const adminPassword = process.env.ADMIN_PASSWORD || 'password';

  console.log('══════════════════════════════════════════════════════════════════════');
  console.log('  🚀 ERLES BAKERY — SINKRONISASI STATUS PESANAN (API & CLOUD)');
  console.log('══════════════════════════════════════════════════════════════════════');
  console.log(`  Kode Pesanan   : ${kodePesanan}`);
  console.log(`  Target Status  : ${targetStatus}`);
  if (targetPaymentStatus) console.log(`  Payment Status : ${targetPaymentStatus}`);
  console.log(`  Mode Eksekusi  : ${skipApi ? 'Hanya Firestore + FCM (--skip-api)' : 'Lengkap (API Backend + Firestore + FCM)'}`);
  console.log('──────────────────────────────────────────────────────────────────────');

  let orderApiData = null;

  // ────────────────────────────────────────────────────────────────
  // LANGKAH 1: UPDATE STATUS VIA BACKEND REST API
  // ────────────────────────────────────────────────────────────────
  if (skipApi) {
    console.log('[1/3] ⏩ API Backend : Dilewati (--skip-api aktif).');
  } else {
    console.log(`[1/3] 🔄 API Backend : Menghubungkan ke ${baseUrl}...`);

    // 1.1 Login Admin
    let token = null;
    try {
      const loginRes = await fetchWithRetry(`${baseUrl}/login`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify({ email: adminEmail, password: adminPassword }),
      });
      const loginJson = await loginRes.json();
      if (!loginRes.ok || !loginJson.data?.token) {
        throw new Error(loginJson.message || `Login gagal dengan status ${loginRes.status}`);
      }
      token = loginJson.data.token;
      console.log(`  ✓ Login Admin berhasil sebagai: ${adminEmail}`);
    } catch (err) {
      console.error(`  ✗ Gagal login ke API: ${err.message}${err.cause ? ` (${err.cause.code || err.cause.message || err.cause})` : ''}`);
      console.error('    (Gunakan flag --skip-api jika ingin memperbarui Firestore & FCM saja tanpa API)');
      process.exit(1);
    }

    // 1.2 Ambil Data Pesanan
    try {
      const trackRes = await fetchWithRetry(`${baseUrl}/orders/track/${encodeURIComponent(kodePesanan)}`, {
        headers: { Accept: 'application/json' },
      });
      const trackJson = await trackRes.json();
      if (!trackRes.ok || !trackJson.data) {
        throw new Error(trackJson.message || `Pesanan ${kodePesanan} tidak ditemukan.`);
      }
      orderApiData = trackJson.data;
      console.log(`  ✓ Pesanan ditemukan (ID: ${orderApiData.id}, Status Saat Ini: ${orderApiData.status})`);
    } catch (err) {
      console.error(`  ✗ Gagal mengambil detail pesanan dari API: ${err.message}`);
      process.exit(1);
    }

    // 1.3 Update Status Pesanan via API
    try {
      const updateRes = await fetchWithRetry(`${baseUrl}/orders/${orderApiData.id}/status`, {
        method: 'PUT',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          Authorization: `Bearer ${token}`,
        },
        body: JSON.stringify({
          status: targetStatus,
          catatan: 'Status diperbarui via set-status CLI tool',
        }),
      });
      const updateJson = await updateRes.json().catch(() => ({}));
      if (!updateRes.ok) {
        throw new Error(updateJson.message || `HTTP ${updateRes.status}`);
      }
      console.log(`  ✓ Status di MySQL berhasil diubah: ${orderApiData.status} ➔ ${targetStatus}`);
      orderApiData = updateJson.data || orderApiData;
    } catch (err) {
      console.error(`  ✗ Gagal memperbarui status di API: ${err.message}`);
      console.error('    Aturan transisi status MySQL menolak perubahan ini.');
      process.exit(1);
    }
  }

  // ────────────────────────────────────────────────────────────────
  // LANGKAH 2: CERMINKAN KE FIRESTORE (order_status/{kode_pesanan})
  // ────────────────────────────────────────────────────────────────
  console.log('[2/3] 🔥 Firestore   : Menginisialisasi Firebase Admin SDK...');
  let credPath = (process.env.GOOGLE_APPLICATION_CREDENTIALS || '').trim().replace(/^"(.*)"$/, '$1');
  const fallbackKey = path.join(require('os').homedir(), 'keys', 'utspml-35739-firebase-adminsdk-fbsvc-afb03c6e72.json');
  if ((!credPath || !fs.existsSync(credPath)) && fs.existsSync(fallbackKey)) {
    credPath = fallbackKey;
  }
  if (!credPath || !fs.existsSync(credPath)) {
    console.error(`  ✗ ERROR: File kredensial GOOGLE_APPLICATION_CREDENTIALS tidak ditemukan: "${credPath}"`);
    console.error('    Pastikan variabel GOOGLE_APPLICATION_CREDENTIALS telah diset ke service account key JSON.');
    process.exit(1);
  }

  const admin = require('firebase-admin');
  if (!admin.apps.length) {
    admin.initializeApp({
      credential: admin.credential.cert(require(path.resolve(credPath))),
    });
  }

  const firestore = admin.firestore();
  const docRef = firestore.collection('order_status').doc(kodePesanan);

  const firestoreData = {
    kode_pesanan: kodePesanan,
    status: targetStatus,
    updated_at: admin.firestore.FieldValue.serverTimestamp(),
  };

  if (targetPaymentStatus) {
    firestoreData.payment_status = targetPaymentStatus;
  } else if (orderApiData?.payment_status) {
    firestoreData.payment_status = orderApiData.payment_status;
  }

  if (orderApiData?.total_price !== undefined) {
    firestoreData.total_price = Number(orderApiData.total_price);
  }

  try {
    await docRef.set(firestoreData, { merge: true });
    console.log(`  ✓ Dokumen order_status/${kodePesanan} berhasil diperbarui di Firestore (merge mode).`);
  } catch (err) {
    console.error(`  ✗ Gagal menulis ke Firestore: ${err.message}`);
    process.exit(1);
  }

  // ────────────────────────────────────────────────────────────────
  // LANGKAH 3: KIRIM NOTIFIKASI FCM KE TOPIC (order_<kode_pesanan>)
  // ────────────────────────────────────────────────────────────────
  const topicName = `order_${kodePesanan}`;
  const notificationTitle = `Pesanan ${kodePesanan}`;
  const notificationBody = STATUS_DESCRIPTIONS[targetStatus] || `Status pesanan Anda kini: ${targetStatus}`;

  console.log(`[3/3] 📲 Firebase FCM: Mengirim notifikasi ke topic "${topicName}"...`);

  const fcmMessage = {
    topic: topicName,
    notification: {
      title: notificationTitle,
      body: notificationBody,
    },
    data: {
      kode_pesanan: kodePesanan,
      status: targetStatus,
      payment_status: firestoreData.payment_status || '',
      click_action: 'FLUTTER_NOTIFICATION_CLICK',
    },
  };

  try {
    const fcmMessageId = await admin.messaging().send(fcmMessage);
    console.log(`  ✓ Notifikasi FCM terkirim (Message ID: ${fcmMessageId})`);
    console.log(`    - Judul : "${notificationTitle}"`);
    console.log(`    - Pesan : "${notificationBody}"`);
  } catch (err) {
    console.warn(`  ⚠️ Peringatan FCM: Gagal mengirim pesan ke topic (${err.message}).`);
  }

  // ────────────────────────────────────────────────────────────────
  // RINGKASAN HASIL
  // ────────────────────────────────────────────────────────────────
  console.log('══════════════════════════════════════════════════════════════════════');
  console.log('  🎉 SINKRONISASI STATUS SELESAI DENGAN SUKSES!');
  console.log('══════════════════════════════════════════════════════════════════════');
  console.log(`  • Pesanan      : ${kodePesanan}`);
  console.log(`  • Status Baru  : ${targetStatus}`);
  console.log(`  • MySQL API    : ${skipApi ? 'Dilewati (--skip-api)' : 'Terupdate via PUT /api/orders/{id}/status'}`);
  console.log(`  • Firestore    : order_status/${kodePesanan} (updated_at = ServerTimestamp)`);
  console.log(`  • FCM Topic    : ${topicName} ("${notificationTitle}" - "${notificationBody}")`);
  console.log('══════════════════════════════════════════════════════════════════════');
}

main().catch((err) => {
  console.error('Fatal error:', err);
  process.exit(1);
});

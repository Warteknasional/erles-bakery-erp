/**
 * Seed Firestore order_status collection from local MySQL database.
 * Usage:
 *   node seed-firestore.js --dry   (Dry run: prints documents without writing)
 *   node seed-firestore.js         (Live run: writes to Firestore via Admin SDK)
 */

const mysql = require('mysql2/promise');
const path = require('path');
const fs = require('fs');

const isDryRun = process.argv.includes('--dry');

async function main() {
  const dbHost = process.env.DB_HOST || '127.0.0.1';
  const dbPort = parseInt(process.env.DB_PORT || '3306', 10);
  const dbUser = process.env.DB_USERNAME || 'erles';
  const dbPassword = process.env.DB_PASSWORD || 'erles123';
  const dbDatabase = process.env.DB_DATABASE || 'erles_bakery';

  console.log('══════════════════════════════════════════════════════════════════════');
  console.log(`  🔥 FIRESTORE ORDER STATUS SEEDER — Mode: ${isDryRun ? 'DRY-RUN' : 'LIVE'}`);
  console.log('══════════════════════════════════════════════════════════════════════');
  console.log(`[1/3] Menghubungkan ke MySQL ${dbHost}:${dbPort} (Database: ${dbDatabase})...`);

  let connection;
  try {
    connection = await mysql.createConnection({
      host: dbHost,
      port: dbPort,
      user: dbUser,
      password: dbPassword,
      database: dbDatabase,
    });
    console.log('  ✓ Berhasil terhubung ke MySQL.');
  } catch (err) {
    console.error(`  ✗ Gagal terhubung ke MySQL: ${err.message}`);
    process.exit(1);
  }

  console.log('[2/3] Mengambil data seluruh pesanan dari tabel `orders`...');
  const [rows] = await connection.query(
    'SELECT kode_pesanan, status, payment_status, total_price, updated_at, created_at FROM orders ORDER BY id ASC'
  );
  await connection.end();
  console.log(`  ✓ Ditemukan ${rows.length} pesanan.`);

  const documents = rows.map((order) => ({
    collection: 'order_status',
    docId: order.kode_pesanan,
    data: {
      kode_pesanan: order.kode_pesanan,
      status: order.status,
      payment_status: order.payment_status || 'unpaid',
      total_price: Number(order.total_price),
      updated_at: order.updated_at ? new Date(order.updated_at).toISOString() : new Date().toISOString(),
    },
  }));

  if (isDryRun) {
    console.log('[3/3] Pratinjau Dokumen Firestore yang akan dibuat/diperbarui:');
    documents.forEach((doc, idx) => {
      console.log(`\n  📄 [${idx + 1}/${documents.length}] Dokumen: ${doc.collection}/${doc.docId}`);
      console.log('  ' + JSON.stringify(doc.data, null, 2).replace(/\n/g, '\n  '));
    });
    console.log('\n══════════════════════════════════════════════════════════════════════');
    console.log(`  ✓ DRY-RUN SELESAI: ${documents.length} dokumen diverifikasi (tanpa perubahan ke Firestore).`);
    console.log('══════════════════════════════════════════════════════════════════════');
    return;
  }

  // Live Seed Execution
  console.log('[3/3] Menginisialisasi Firebase Admin SDK...');
  let credPath = (process.env.GOOGLE_APPLICATION_CREDENTIALS || '').trim().replace(/^"(.*)"$/, '$1');
  const fallbackKey = path.join(require('os').homedir(), 'keys', 'utspml-35739-firebase-adminsdk-fbsvc-afb03c6e72.json');
  if ((!credPath || !fs.existsSync(credPath)) && fs.existsSync(fallbackKey)) {
    credPath = fallbackKey;
  }
  if (!credPath || !fs.existsSync(credPath)) {
    console.error(`  ✗ ERROR: File kredensial GOOGLE_APPLICATION_CREDENTIALS tidak ditemukan: "${credPath}"`);
    console.error('    Pastikan variabel GOOGLE_APPLICATION_CREDENTIALS diarahkan ke service account key JSON yang valid.');
    process.exit(1);
  }

  const admin = require('firebase-admin');
  admin.initializeApp({
    credential: admin.credential.cert(require(path.resolve(credPath))),
  });

  const firestore = admin.firestore();
  console.log(`  Menulis ${documents.length} dokumen ke Firestore...`);

  const batch = firestore.batch();
  for (const doc of documents) {
    const docRef = firestore.collection(doc.collection).doc(doc.docId);
    batch.set(docRef, doc.data, { merge: true });
  }

  await batch.commit();
  console.log('══════════════════════════════════════════════════════════════════════');
  console.log(`  ✓ SUKSES: ${documents.length} dokumen berhasil ditulis ke koleksi order_status di Firestore!`);
  console.log('══════════════════════════════════════════════════════════════════════');
}

main().catch((err) => {
  console.error('[seed-firestore] Terjadi kesalahan:', err);
  process.exit(1);
});

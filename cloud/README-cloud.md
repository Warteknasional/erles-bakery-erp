# ☁️ Panduan Integrasi Cloud — Erles Bakery ERP

Dokumen ini berisi panduan konfigurasi layanan cloud (**Firebase** dan **Supabase**) yang digunakan untuk mendukung aplikasi mobile Android **Erles Bakery**.

---

## 1. 📋 Checklist Langkah Manual

Berikut adalah langkah-langkah yang harus disiapkan secara mandiri di Firebase Console dan Supabase Dashboard:

### A. Firebase Console (Auth & Firestore)
- [ ] **1. Buat Project Firebase**: Kunjungi [Firebase Console](https://console.firebase.google.com/) dan buat project baru (misal: `erles-bakery-mobile`).
- [ ] **2. Aktifkan Authentication**:
  - Masuk ke menu **Build > Authentication > Sign-in method**.
  - Aktifkan provider **Email/Password**.
  - Aktifkan provider **Google** (masukkan email support pengembang).
- [ ] **3. Buat Database Cloud Firestore**:
  - Masuk ke menu **Build > Firestore Database**.
  - Klik **Create database**, pilih lokasi server terdekat (cth: `asia-southeast2` Jakarta).
  - Mulai dalam mode produksi (*Production Mode*).
- [ ] **4. Daftarkan Aplikasi Android**:
  - Masuk ke **Project Settings > General > Your apps > Add app > Android**.
  - Masukkan Package Name persis: `id.erles.bakery.publik`.
  - Masukkan SHA-1 fingerprint (dari debug keystore Android Studio).
- [ ] **5. Unduh & Simpan `google-services.json`**:
  - Unduh file `google-services.json` dari Firebase Console.
  - Pindahkan ke direktori `app/` pada project Android Studio Anda (`app/google-services.json`).
  - ⚠️ **PENTING**: File ini bersifat rahasia dan **dilarang di-commit** ke repositori publik (sudah masuk dalam `.gitignore`).
- [ ] **6. Deploy Aturan Keamanan Firestore**:
  - Masuk ke tab **Firestore Database > Rules**.
  - Salin isi dari file `cloud/firebase/firestore.rules` dan klik **Publish**.

---

### B. Supabase (Object Storage)
- [ ] **7. Buat Project Supabase**: Kunjungi [Supabase Dashboard](https://supabase.com/dashboard) dan buat project baru (pilih region terdekat, cth: Singapore).
- [ ] **8. Jalankan Script Setup SQL**:
  - Masuk ke menu **SQL Editor**.
  - Buat kueri baru, salin seluruh isi file `cloud/supabase/setup.sql`, lalu klik **Run**.
  - Memastikan bucket `order-references` dan `product-images` terbentuk dengan konfigurasi RLS yang sesuai.
- [ ] **9. Salin Kredensial ke `local.properties` Android**:
  - Masuk ke **Project Settings > API**.
  - Salin **Project URL** dan **anon / public key**.
  - Tambahkan ke file `local.properties` di project Android Studio Anda:
    ```properties
    SUPABASE_URL=https://your-project-ref.supabase.co
    SUPABASE_ANON_KEY=eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9...
    SUPABASE_BUCKET=order-references
    ```

---

## 2. 🗄️ Matriks "Data Apa Disimpan di Mana"

Tabel berikut siap disalin dan ditempel ke bagian **Rancangan Basis Data** pada laporan akhir:

| Layanan / Penyimpanan | Kategori Data yang Disimpan | Contoh Data & Entitas | Alasan & Rasional Desain |
| :--- | :--- | :--- | :--- |
| **MySQL 8** *(Relational Database / On-Premise Core)* | Data Transaksional Inti & Master Data Bisnis | • Tabel `products`, `categories`<br>• Tabel `orders`, `order_items`<br>• Tabel `customers`<br>• Tabel `payments`, `finance_transactions`<br>• Tabel `users` (admin/karyawan) | • Memerlukan integritas referensial kuat (FK), ACID transactions atomik, dan kalkulasi total/subtotal aman di server.<br>• Menjadi Single Source of Truth (SSOT) untuk operasional toko, web ERP, dan modul kasir. |
| **Firebase Authentication** *(Identity as a Service)* | Kredensial & Sesi Pengguna Mobile | • Akun login pelanggan mobile (Email & Google Account)<br>• Token identitas OAuth / JWT | • Memberikan alur login Google & Email yang aman tanpa perlu menyimpan plaintext/hash password pengguna publik di database toko.<br>• Standar ekosistem Android modern. |
| **Cloud Firestore** *(NoSQL Realtime Document DB)* | Status Pesanan Realtime (Read-Only Mirror) | • Koleksi `order_status/{kode_pesanan}` (`status`, `payment_status`, `total_price`, `updated_at`)<br>• Koleksi `users/{uid}` (cache profil lokal pelanggan) | • Mengoptimalkan pengalaman pengguna mobile melalui listener realtime (`addSnapshotListener`) saat status pesanan diproses atau diantar.<br>• Mengurangi beban polling berulang ke server utama MySQL. |
| **Supabase Storage** *(S3-Compatible Object Storage)* | File Media & Dokumen Grafis | • Bucket `order-references/` (Bukti transfer, foto referensi kue custom dari pelanggan)<br>• Bucket `product-images/` (Foto katalog produk) | • Penyimpanan file statis berukuran besar (hingga 5 MB per gambar) secara efisien dan CDN publik.<br>• Dilindungi Row Level Security (RLS) sehingga pelanggan publik hanya bisa mengunggah ke bucket referensi tanpa akses modifikasi data. |

---

## 3. ⚠️ Catatan Arsitektur: Autentikasi & Firebase UID

- **Backend Tidak Memverifikasi Token Firebase**:
  Backend Laravel (maupun backend Kotlin pengganti) bertindak sebagai API independen yang mengandalkan sanitasi transaksi di server. Backend **tidak melakukan verifikasi JWT Firebase** secara langsung pada setiap request mobile publik.
- **Relasi Firebase UID ke Entitas Pelanggan**:
  Firebase Auth murni digunakan sebagai identitas pelanggan di aplikasi Android. Nilai `uid` dari Firebase pengguna disimpan pada kolom `customers.firebase_uid` di database MySQL untuk menghubungkan riwayat pesanan dengan profil akun mobile pelanggan.

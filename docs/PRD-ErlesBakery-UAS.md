# PRD — Erles Bakery Mobile App (UAS Pemrograman Mobile Lanjut 2026/2027)

## 1. Ringkasan Produk & Tujuan
**Erles Bakery Publik** adalah aplikasi mobile Android (Kotlin, XML + ViewBinding, minSdk 26 / targetSdk 36) yang terintegrasi dengan sistem **Erles Bakery Micro ERP** (Laravel 13 + MySQL 8 + React Admin/Public + Firebase + Supabase Storage).

Pada fase **UAS Pemrograman Mobile Lanjut**, aplikasi diperluas dari versi UTS dengan menambahkan fitur-fitur strategis yang relevan terhadap proses bisnis pemesanan bakery dan menyempurnakan fitur inti agar mencapai target **Paket Aman UAS (70% Teknis + 30% Laporan = 100%)**:
- **Baru:** Jetpack **CameraX** (foto bukti bayar dengan bingkai panduan & real-time QR Scanner), **WebView** (portal web resmi & info toko terintegrasi), dan **LLM / Gemini AI** (asisten konsultasi roti/kue & pembuat teks kartu ucapan otomatis).
- **Penyempurnaan:** **OpenStreetMaps** (Polygon zona pengantaran Kota Kediri + Routing jalan raya OSRM), **AES Encryption/Decryption** pada data master & transaksi (MySQL + SQLite lokal), serta **Kotlin Coroutines (`Dispatchers.IO` / `Dispatchers.Main`)** pada seluruh operasi `insert`, `update`, `delete`, dan `select` database lokal.

---

## 2. Pengguna Target & Masalah yang Diselesaikan
- **Pelanggan Erles Bakery (Mobile App):**
  - Kesulitan memilih roti/kue yang sesuai acara atau budget dari katalog yang banyak → diselesaikan oleh **Erles AI Assistant (Gemini AI)** dan **WebView Katalog/Info Promo**.
  - Foto bukti transfer sering miring/terpotong dan harus berpindah ke aplikasi kamera bawaan HP; pelacakan nota masih perlu mengetik kode/kunci AES panjang → diselesaikan oleh **CameraX** (capture berbingkai + real-time QR scanner).
  - Tidak tahu apakah alamat berada dalam jangkauan kurir toko dan rute jalan raya sebenarnya → diselesaikan oleh **OSM Polygon Zona Pengantaran + OSRM Road Routing**.
  - Keamanan data pribadi pelanggan di database lokal maupun server dan kelancaran UI tanpa freeze → diselesaikan oleh **AES Encryption (Master & Transaksi)** dan **Coroutines pada seluruh CRUD DB**.

---

## 3. Alur Inti Pengguna (Core Journeys)

### 3.1 Konsultasi Produk & Info Web (Gemini AI + WebView)
1. Di **MenuFragment** atau **OptionsMenu**, pelanggan membuka **✨ Tanya Erles AI** (`GeminiAssistantActivity`).
2. Aplikasi memuat daftar produk & harga terbaru (dari API / `DummyData`) sebagai konteks prompt ke Gemini API melalui Coroutine (`Dispatchers.IO`), lalu menampilkan rekomendasi menu yang sesuai kebutuhan pelanggan.
3. Pelanggan juga dapat membuka **🌐 Website Resmi Erles Bakery** (`WebViewActivity`) dari **OptionsMenu** atau tombol di katalog untuk melihat halaman web publik/promo langsung di dalam aplikasi.

### 3.2 Checkout dengan Ucapan AI, Zona Pengantaran OSM, & Coroutine SQLite
1. Pelanggan menambah/mengubah keranjang (`MenuFragment`, `ProductDetailActivity`, `CartFragment`) — seluruh operasi `insert/update/delete/select` SQLite berjalan asinkron via `Dispatchers.IO`.
2. Di `CheckoutActivity`, saat memilih pengantaran kurir dan membuka peta OSM, pelanggan melihat **Polygon Zona Pengantaran Kediri** (radius ~5 km dari Outlet Jl. Mayor Bismo No. 27) beserta status apakah lokasi berada di dalam zona layanan.
3. Jika mencentang **Kartu Ucapan**, pelanggan dapat menekan **✨ Buat Ucapan AI** untuk mengisi kalimat ucapan otomatis via Gemini AI ke kolom catatan pesanan.
4. Saat konfirmasi pesanan, data order dikirim ke Laravel API (dienkripsi AES-256-CBC di MySQL termasuk data master `Customer`) dan disimpan ke SQLite lokal dengan enkripsi AES pada kolom sensitif melalui `Dispatchers.IO`.

### 3.3 Pelacakan, Real-Time QR Scan & Bukti Bayar CameraX, serta Rute Jalan OSM
1. Di `TrackingFragment`, pelanggan dapat menekan **📷 Scan QR** untuk membuka **CameraX (`QR_SCAN` mode)** dan mengarahkan kamera ke QR Code tiket kasir/nota agar langsung terisi dan terlacak secara real-time tanpa menekan tombol foto.
2. Untuk mengunggah bukti transfer via kamera, pelanggan memilih **Kamera Langsung (CameraX)** → terbuka **`CameraXActivity` (`PROOF_CAPTURE` mode)** dengan live preview, bingkai panduan struk, tombol Flash, switch kamera, dan preview hasil sebelum diunggah ke **Supabase Storage**.
3. Saat melihat peta rute kurir (`showDeliveryRouteMapDialog`), OSM menampilkan **Polygon zona toko**, **Marker asal & tujuan**, serta **Polyline rute jalan raya nyata** dari OSRM API (fallback ke polyline standar jika offline) beserta jarak tempuh.

---

## 4. Ruang Lingkup (Scope)

### 4.1 In-Scope (Dikerjakan pada Fase Ini)
| ID | Fitur UAS (Bobot) | Implementasi Teknis |
|---|---|---|
| **F-01** | **#12 CameraX (7%)** | `CameraXActivity` menggunakan `androidx.camera` (`camera-core`, `camera-camera2`, `camera-lifecycle`, `camera-view`) dengan 2 mode: (1) Foto bukti bayar berbingkai panduan + flash + flip + preview, (2) Real-time QR Scanner menggunakan `ImageAnalysis` + ZXing `MultiFormatReader`. |
| **F-02** | **#9 WebView (5%)** | `WebViewActivity` dengan `WebViewClient`, `WebChromeClient` + `ProgressBar`, navigasi Back/Forward/Refresh, memuat portal web resmi (`https://webprofile-erles-bakery.netlify.app`) + fallback halaman HTML lokal di `assets/erles_web_info.html`. |
| **F-03** | **#14 LLM / Gemini AI (6%)** | `GeminiService` (REST API `generativelanguage.googleapis.com` via Coroutine `Dispatchers.IO`), `GeminiAssistantActivity` (chat rekomendasi roti/kue berbasis katalog nyata), dan tombol generator ucapan di `CheckoutActivity`. API Key dikonfigurasi aman via `local.properties` (`GEMINI_API_KEY`) → `BuildConfig` + opsi input runtime di pengaturan. |
| **F-04** | **#8 OpenStreetMaps (7%)** | Penambahan `Polygon` area layanan pengantaran Kota Kediri dan `Polyline` rute jalan raya via OSRM API (asinkron via Coroutine) di `CheckoutActivity` dan `TrackingFragment`. |
| **F-05** | **#10 AES Master & Transaksi (10%)** | Enkripsi `SafeEncrypted` pada kolom `address` & `notes` model master `Customer.php` di Laravel/MySQL (melengkapi `Order.php`), serta enkripsi AES (`AesPertemuan11`) pada field sensitif `orders_history` di SQLite lokal (`CartDatabaseHelper.kt`). |
| **F-06** | **#11 Threads – Coroutine CRUD DB (10%)** | Fungsi `suspend` berbasis `withContext(Dispatchers.IO)` untuk seluruh `insert`, `update`, `delete`, dan `select` di `CartDatabaseHelper.kt` dan pemanggilannya via `lifecycleScope` di seluruh Activity/Fragment. |

### 4.2 Out-of-Scope (Sementara Tidak Dikerjakan)
- **#2 Aplikasi IoT (5%):** Tidak disertakan karena tidak ada perangkat keras IoT fisik yang terhubung.
- **#13 TensorFlow Lite (5%):** Ditunda dari paket fase ini (dapat ditambahkan kemudian jika dibutuhkan nilai ekstra di atas 100%).
- **#15 Laporan Final & PPT (30%):** Dokumen `LAPORAN_UTS.md` perlu diperbarui menjadi Laporan UAS setelah seluruh fitur di atas selesai dan teruji.

---

## 5. Batasan, Risiko, & Penanganan Kegagalan (Constraints & Failure States)

| Kondisi Kegagalan / Risiko | Penanganan yang Wajib Ada |
|---|---|
| **Gemini API Key belum diisi / kuota habis / offline** | Aplikasi tidak crash; menampilkan pesan ramah dan opsi untuk mengisi API Key sementara melalui menu pengaturan atau memakai saran ucapan lokal. |
| **Web publik (`localhost:5173`) sedang tidak aktif saat demo** | `WebViewActivity` menyediakan tombol/fallback otomatis ke halaman info & katalog HTML lokal (`file:///android_asset/erles_web_info.html`) sehingga WebView tetap berfungsi 100%. |
| **Izin kamera ditolak oleh pengguna** | Menampilkan penjelasan izin kamera dan fallback ke galeri atau pembatalan yang aman tanpa force close. |
| **OSRM routing server timeout / perangkat offline** | Fallback mulus ke polyline rute standar 3 titik dan menampilkan estimasi jarak garis lurus (*Haversine*). |
| **Record SQLite / MySQL lama berisi plaintext (sebelum AES aktif)** | `AesPertemuan11` dan `SafeEncrypted` melakukan fallback aman mengembalikan nilai asli apabila dekripsi mendeteksi record lama belum terenkripsi. |
| **Aturan Dependensi (`ROADMAP.md`)** | Penambahan dependensi CameraX di `app/build.gradle.kts` disertai komentar fungsi & nomor poin UAS, serta telah dikonfirmasi oleh pengguna. |

---

## 6. Kriteria Penerimaan Terukur (Observable Acceptance Criteria)
1. **Build Hijau:** Proyek Android berhasil dikompilasi tanpa error menggunakan `./gradlew assembleDebug`.
2. **CameraX (7%):**
   - Dari `TrackingFragment`, memilih *Kamera Langsung* membuka `CameraXActivity` (bukan aplikasi kamera bawaan OS) dengan preview aktif, bingkai panduan, flash toggle, dan hasil foto dapat diunggah ke Supabase.
   - Dari `TrackingFragment`, menekan *Scan QR* membuka `CameraXActivity` mode scan dan mendeteksi QR Code kode/kunci pesanan secara real-time lalu mengisi field pencarian otomatis.
3. **WebView (5%):**
   - Membuka menu Website Resmi memuat `WebViewActivity` dengan indikator loading progresif, navigasi internal berjalan tanpa melempar ke browser eksternal, dan halaman lokal fallback tampil sempurna bila server web publik tidak aktif.
4. **Gemini AI (6%):**
   - Di `GeminiAssistantActivity`, user dapat mengirim pertanyaan dan menerima respons dari Gemini API sesuai konteks produk Erles Bakery (atau pesan konfigurasi yang jelas jika API key belum diset).
   - Di `CheckoutActivity`, tombol *Buat Ucapan AI* menghasilkan teks ucapan ke `etOrderNotes`.
5. **OSM Polygon & Routing (7%):**
   - Peta OSM di `CheckoutActivity` dan `TrackingFragment` menampilkan `Polygon` zona antar Kediri, `Marker` toko/pelanggan, dan `Polyline` rute jalan raya OSRM (atau fallback bila offline).
6. **AES Master & Transaksi (10%):**
   - `Customer.php` mengenkripsi `address` dan `notes` di database MySQL tanpa memutus pencarian `findOrCreateByPhone()`.
   - `CartDatabaseHelper.kt` menyimpan `customer_name`, `customer_phone`, `alamat`, dan `catatan` di SQLite dalam bentuk terenkripsi AES dan mendekripsinya saat dibaca.
7. **Threads – Coroutine CRUD DB (10%):**
   - Seluruh operasi `insert`, `update`, `delete`, dan `select` ke `CartDatabaseHelper` di `MainActivity`, `MenuFragment`, `ProductDetailActivity`, `CartFragment`, `CheckoutActivity`, dan `TrackingFragment` dijalankan melalui Coroutine `Dispatchers.IO` dan memperbarui UI di `Dispatchers.Main`.

---

## 7. Handoff Context
- **App:** Erles Bakery Publik (Android Mobile) + Erles Bakery ERP (Laravel 13 Backend)
- **User Level:** Mahasiswa D3 Manajemen Informatika (Persiapan Demo UAS Proyektor)
- **Platform:** Android (Kotlin, XML + ViewBinding, minSdk 26, targetSdk 36, Gradle 9.4.1) & Laravel 13 PHP 8.4
- **Budget / Stack:** Gratis / Free-tier (Jetpack CameraX, Android WebView, Gemini API Free Tier, OSRM Public Routing, OSMDroid, Firebase Spark, Supabase Free)
- **Mode:** Implementasi langsung setelah persetujuan PRD & dependensi Gradle
- **Constraints:** Wajib lolos `assembleDebug`; API key Gemini tidak boleh di-commit hardcoded; pertahankan kompatibilitas penuh dengan fitur UTS & backend Laravel yang sudah berjalan.
- **Decisions:** Menggunakan Paket Aman UAS (CameraX + WebView + Gemini AI + poles OSM, AES, Coroutine) untuk mencapai 70% teknis (+30% laporan = 100%).
- **Source Files:** `mobile/app/build.gradle.kts`, `mobile/app/src/main/java/farhan/zalfanudin/uts/*`, `backend/app/Models/Customer.php`, `backend/app/Models/Order.php`.
- **Open Questions:** Pengisian `GEMINI_API_KEY` oleh user di `mobile/local.properties` (atau input lewat dialog pengaturan dalam aplikasi saat demo).

-- ============================================================================
-- Supabase Storage Setup — Erles Bakery ERP
-- Eksekusi file ini di Supabase SQL Editor (Dashboard > SQL Editor)
-- Idempoten: aman dijalankan berulang kali
-- ============================================================================

-- 1. Buat / Update Bucket 'order-references' (Upload Bukti Referensi / Transfer Publik)
INSERT INTO storage.buckets (id, name, public, file_size_limit, allowed_mime_types)
VALUES (
    'order-references',
    'order-references',
    true,
    5242880, -- 5 MB
    ARRAY['image/jpeg', 'image/png', 'image/webp']
)
ON CONFLICT (id) DO UPDATE SET
    public = EXCLUDED.public,
    file_size_limit = EXCLUDED.file_size_limit,
    allowed_mime_types = EXCLUDED.allowed_mime_types;

-- 2. Buat / Update Bucket 'product-images' (Foto Produk Toko)
INSERT INTO storage.buckets (id, name, public, file_size_limit, allowed_mime_types)
VALUES (
    'product-images',
    'product-images',
    true,
    5242880, -- 5 MB
    ARRAY['image/jpeg', 'image/png', 'image/webp']
)
ON CONFLICT (id) DO UPDATE SET
    public = EXCLUDED.public,
    file_size_limit = EXCLUDED.file_size_limit,
    allowed_mime_types = EXCLUDED.allowed_mime_types;

-- ============================================================================
-- Row Level Security (RLS) Policies on storage.objects
-- ============================================================================

-- A. SELECT Publik untuk kedua bucket (Siapa saja boleh melihat / unduh gambar)
DROP POLICY IF EXISTS "Public can view order-references" ON storage.objects;
CREATE POLICY "Public can view order-references"
ON storage.objects FOR SELECT
TO public
USING (bucket_id = 'order-references');

DROP POLICY IF EXISTS "Public can view product-images" ON storage.objects;
CREATE POLICY "Public can view product-images"
ON storage.objects FOR SELECT
TO public
USING (bucket_id = 'product-images');

-- B. INSERT ke 'order-references' diizinkan untuk role anon (Pelanggan mobile tanpa login)
DROP POLICY IF EXISTS "Anon can upload order-references" ON storage.objects;
CREATE POLICY "Anon can upload order-references"
ON storage.objects FOR INSERT
TO anon
WITH CHECK (bucket_id = 'order-references');

-- C. INSERT ke 'product-images' HANYA untuk role authenticated (Admin / Karyawan)
DROP POLICY IF EXISTS "Authenticated can upload product-images" ON storage.objects;
CREATE POLICY "Authenticated can upload product-images"
ON storage.objects FOR INSERT
TO authenticated
WITH CHECK (bucket_id = 'product-images');

-- D. Proteksi Ketat: Tidak ada izin UPDATE atau DELETE untuk role anon pada kedua bucket
-- (RLS Supabase secara default menolak aksi UPDATE dan DELETE jika tidak didefinisikan policy)
DROP POLICY IF EXISTS "Anon can update storage objects" ON storage.objects;
DROP POLICY IF EXISTS "Anon can delete storage objects" ON storage.objects;

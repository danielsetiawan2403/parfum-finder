# Daftar Periksa Rilis Parfum Finder (Release Checklist)

Dokumen ini disusun sesuai **Laporan Modification Request (Bagian 7 poin 5 & Bagian 8)** sebagai panduan baku setiap kali melakukan rilis perubahan ke server produksi (hosting tanpa terminal, unggah via File Manager & phpMyAdmin).

## 1. Sebelum Perubahan (Persiapan & Cadangan)
- [ ] Identifikasi modul terdampak, jenis maintenance (perfektif/adaptif/preventif/korektif), dan dampak ke tabel database.
- [ ] Pastikan repository lokal sinkron dengan GitHub (`git pull origin main`).
- [ ] Cadangkan database produksi terlebih dahulu melalui menu **Export** di phpMyAdmin (simpan berkas `.sql` berlabel tanggal).
- [ ] Untuk lingkungan lokal/server berterminal, jalankan:
  ```bash
  php artisan app:backup-database
  ```

## 2. Pengujian di Lingkungan Lokal (Laragon)
- [ ] Jalankan seluruh migrasi database: `php artisan migrate`.
- [ ] Jalankan seluruh pengujian otomatis: `php artisan test` (pastikan semua lolos tanpa error).
- [ ] Uji manual alur utama dan fitur terdampak:
  - [ ] Registrasi, verifikasi email, lupa password (token sekali pakai & kedaluwarsa), ubah profil/password.
  - [ ] Langganan Premium: checkout -> unggah bukti -> status `waiting_verification` (belum aktif) -> verifikasi admin -> aktif & masuk laporan.
  - [ ] Perpanjangan Premium saat masih aktif & kedaluwarsa tagihan pending.
  - [ ] Keranjang & Pembelian Parfum: tambah ke keranjang (tidak melebihi stok & persisten setelah login ulang), beli sekarang, checkout (stok berkurang tepat sekali, harga disalin saat transaksi, keranjang dikosongkan), pembayaran & verifikasi admin, status pesanan & laporan penjualan.
  - [ ] Ulasan: 1 ulasan per member per parfum, ubah & hapus ulasan sendiri.
  - [ ] Chat konsultasi: jeda polling dinamis (5s -> 30s), pesan tetap muncul tanpa refresh manual, notifikasi email balasan saat offline.
  - [ ] Admin: nonaktifkan/aktifkan/pulihkan akun customer, log email & kirim ulang email gagal.

## 3. Pemasangan ke Server Produksi (Tanpa Terminal)
- [ ] Unggah **hanya berkas yang berubah** lewat File Manager hosting.
- [ ] **JANGAN** menimpa atau menyentuh berkas `.env` di server produksi.
- [ ] Pastikan direktori berikut tersedia dan dapat ditulis (`writable`):
  - `public/images/parfum/uploads/`
  - `public/images/bukti-pembayaran/`
  - `storage/app/backups/`
  - `storage/logs/`
- [ ] Jalankan perubahan struktur tabel database melalui menu **SQL / Import** di phpMyAdmin sesuai file migrasi di `database/migrations/`.
  - *Khusus MR-03 (Ulasan)*: pastikan ulasan ganda lama sudah dirapikan sebelum memasang constraint `UNIQUE(perfume_id, user_id)`.
- [ ] Hapus cache view dan route secara manual di `bootstrap/cache/` dan `storage/framework/views/` (kecuali `.gitignore`).

## 4. Verifikasi Pasca-Rilis
- [ ] Lakukan *hard refresh* (`Ctrl+F5`) di browser pada halaman produksi (terutama untuk memuat ulang `public/js/live-chat.js?v=2`).
- [ ] Uji kembali skenario inti di server produksi (login, katalog, detail parfum, keranjang, checkout, verifikasi admin, laporan).
- [ ] Cek `storage/logs/laravel.log` untuk memastikan tidak ada error 500.
- [ ] Catat tanggal rilis, daftar MR yang dipasang, dan hasil pengujian sebelum perubahan dinyatakan selesai.

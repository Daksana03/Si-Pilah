# Si-Pilah — Sistem Informasi Bank Sampah Induk

Aplikasi web bank sampah: warga menyetor sampah terpilah, sampah ditimbang dan dikonversi jadi saldo tabungan, saldo ditukar dengan sembako/pupuk lewat voucher, dan admin menjual limbah terkumpul ke pabrik daur ulang.

## Peran & fitur

**Warga (nasabah)**
- Ajukan jadwal penjemputan atau antar sendiri sampah ke kantor.
- Batalkan pengajuan selama statusnya masih *menunggu*.
- Buku besar (ledger) transparan: setiap kredit setoran dan debit penukaran.
- Tukar saldo menjadi voucher komoditas (beras, minyak, gula, pupuk).
- Kelola profil (nomor WhatsApp & alamat default penjemputan).
- Masuk dengan email/kata sandi atau Google OAuth.

**Petugas lapangan**
- Antrean penjemputan, mulai jemput, timbang per kategori (harga dikunci saat transaksi).
- Koreksi atau batalkan penimbangan selama belum diselesaikan.
- Riwayat penimbangan pribadi.

**Admin pengelola**
- Master kategori sampah (harga beli warga & harga jual pabrik) dan stok terkumpul.
- Katalog komoditas dan validasi voucher warga.
- **Timbangan manual**: input setoran warga yang datang langsung ke kantor.
- Catat penjualan limbah ke pabrik, rekapitulasi bulanan, ekspor CSV.
- Rekap sampah masuk per kategori beserta saldo yang dibayarkan.

## Teknologi

- PHP 8.3+ / Laravel 13
- MySQL (default) atau SQLite
- Blade + CSS kustom (`public/css`), JavaScript ringan (`public/js`)
- Laravel Socialite (login Google), Pest (test)

## Instalasi

```sh
composer install
copy .env.example .env      # macOS/Linux: cp .env.example .env
php artisan key:generate
```

Sesuaikan koneksi database di `.env` (bawaan: MySQL, database `si_pilah`, user `root`). Untuk SQLite cukup set `DB_CONNECTION=sqlite` dan buat `database/database.sqlite`.

```sh
php artisan migrate --seed
php artisan serve
```

Seeder mengisi kategori sampah, komoditas, dan tiga akun demo.

## Akun demo

| Peran   | Email                | Kata sandi  |
| ------- | -------------------- | ----------- |
| Admin   | admin@sipilah.test   | password123 |
| Petugas | petugas@sipilah.test | password123 |
| Warga   | warga@sipilah.test   | password123 |

Akun ini hanya untuk pengembangan. Jangan jalankan seeder di server produksi.

## Login Google (opsional)

Isi `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, dan `GOOGLE_REDIRECT_URI` (default `${APP_URL}/auth/google/callback`) di `.env`. Login Google hanya untuk akun warga dan email harus sudah terverifikasi di Google.

Jika sertifikat CA lokal bermasalah saat pengembangan, set `GOOGLE_INSECURE_HTTP=true`. Jangan pernah mengaktifkannya di server.

## Test

```sh
php artisan test
```

Test memakai SQLite in-memory (lihat `phpunit.xml`), jadi tidak mengganggu data pengembangan.

## Struktur singkat

```
app/Http/Controllers/{Admin,Petugas,Warga}/DashboardController.php  # logika per peran
app/Models/                                                         # User, PickupRequest, PickupItem, ...
resources/views/{admin,petugas,warga}/dashboard.blade.php           # tampilan per peran
public/js/warga-dashboard.js                                        # tab & modal konfirmasi penukaran
routes/web.php                                                      # seluruh rute
tests/Feature/                                                      # test alur per peran
```

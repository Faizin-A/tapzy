# Panduan Pengujian TAPZY Lokal dari Awal

Panduan ini untuk pengujian lokal TAPZY dengan laptop/WSL, browser HP atau PC, merchant Tapzy Demo, dan chip NFC NTAG215. Alamat ngrok yang digunakan:

`https://everybody-stratus-agent.ngrok-free.dev`

> Jangan menaruh password, token NFC, access token antrean, atau secret di chat, screenshot publik, atau file repository.

## Kondisi saat panduan dibuat

- Toko: **Tapzy Demo**, store ID `1`.
- Akun merchant testing tersedia: `tapzy-demo-merchant@nfc.local`. Password tidak ditulis di dokumen; file lokalnya `/tmp/tapzy-demo-merchant.credentials` (mode `0600`).
- Produk dummy tersedia: `TEST-NFC Kopi Susu`, `TEST-NFC Roti Bakar`, `TEST-NFC Teh Lemon`.
- Queue session ID `1` saat pemeriksaan terakhir berstatus **closed**.
- Kartu NFC lama ID `1` masih merupakan satu-satunya kartu non-deleted toko. Proses penggantian disetujui, tetapi masih menunggu UID NTAG215 baru dimasukkan secara lokal. Jangan gunakan chip sebelum token kartu baru dibuat dan URL-nya tersimpan privat.
- Akun Super Admin aktif ada, tetapi password tidak diketahui dari pemeriksaan ini dan aplikasi tidak mempunyai halaman Super Admin atau mekanisme reset password.
- Pengujian WebSocket terakhir belum lulus; polling fallback tersedia. Pastikan status realtime secara manual sebelum mengandalkannya.

## 1. Menyalakan aplikasi

Jika server lokal saat ini masih aktif, lanjut ke bagian berikutnya. Untuk memulai ulang Laravel di terminal WSL, dibutuhkan konfigurasi sementara lokal yang berisi Reverb; jangan mencetak atau membagikan isi file tersebut.

```bash
cd /home/dito/tapzy/backend
source /tmp/tapzy-lan.env
export TRUSTED_PROXIES=127.0.0.1
export SANCTUM_STATEFUL_DOMAINS=everybody-stratus-agent.ngrok-free.dev,127.0.0.1,127.0.0.1:8000,localhost,localhost:8000
php artisan serve --host=0.0.0.0 --port=8000
```

Vite dan Reverb harus berjalan untuk development asset dan realtime. Jika sesi server sebelumnya masih aktif, jangan menyalakan proses kedua pada port yang sama. Health check:

`https://everybody-stratus-agent.ngrok-free.dev/api/v1/health`

Ngrok harus meneruskan HTTPS ke port Laravel `8000`. Jangan membuka port database atau service lain ke internet.

Jika service belum berjalan, gunakan tiga terminal WSL terpisah:

**Terminal 1 — Laravel** (perintah di atas).

**Terminal 2 — Vite:**

```bash
cd /home/dito/tapzy/backend
source /tmp/tapzy-lan.env
npm run dev -- --host 0.0.0.0 --port 5173 --strictPort
```

**Terminal 3 — Reverb:**

```bash
cd /home/dito/tapzy/backend
source /tmp/tapzy-lan.env
php artisan reverb:start --host=0.0.0.0 --port=8080
```

Tunnel ngrok yang sudah memakai hostname di atas harus tetap aktif dan meneruskan hanya ke Laravel port `8000`. Jika perlu menyalakan ulang tunnel, gunakan konfigurasi ngrok lokal yang sudah mengikat hostname tersebut; jangan menyalin authtoken atau konfigurasi rahasia ke chat.

## 2. Login Merchant

1. Buka [halaman login merchant](https://everybody-stratus-agent.ngrok-free.dev/merchant/login).
2. Masukkan email merchant testing di atas.
3. Ambil password secara lokal di WSL dengan `cat /tmp/tapzy-demo-merchant.credentials`. Jangan kirim password lewat chat atau screenshot.
4. Setelah login, pastikan dashboard Tapzy Demo terbuka.
5. Refresh halaman. Jika dashboard tetap terbuka, session browser tersimpan.
6. Pastikan produk testing muncul di menu **Produk**.

Jika halaman menampilkan sesi antrean tertutup, gunakan tombol **Buka sesi**. Tunggu konfirmasi berhasil, lalu refresh dan pastikan status session aktif. Jangan gunakan tombol **Reset sesi** saat pengujian karena reset membatalkan antrean yang belum selesai.

## 3. Akses Super Admin

Saat ini belum tersedia halaman web Super Admin. `/merchant/login` hanya untuk merchant dan menolak role Super Admin. Backend memakai endpoint login bersama `POST /api/v1/auth/login`, tetapi operasi Super Admin dilakukan melalui API berotorisasi, bukan dashboard web.

Akun aktif yang teridentifikasi: `test@example.com`. Password/reset tidak tersedia di aplikasi; gunakan hanya password dari provisioning/password manager yang berwenang. Jangan mencoba mengganti password langsung di database.

Untuk pengujian API dengan Postman atau klien serupa:

1. Kirim `GET https://everybody-stratus-agent.ngrok-free.dev/sanctum/csrf-cookie`.
2. Pastikan cookie jar menyimpan cookie dari ngrok.
3. Kirim `POST https://everybody-stratus-agent.ngrok-free.dev/api/v1/auth/login` dengan `Accept: application/json`, cookie session/CSRF, header `X-XSRF-TOKEN`, dan JSON body berisi email/password yang diperoleh secara aman.
4. Periksa `GET /api/v1/auth/me`; role harus `super_admin`.
5. Endpoint pengelolaan admin berada di bawah `/api/v1/admin/...` dan tetap memeriksa session, role, serta otorisasi.

Tidak ada fitur **Lupa password**/reset password resmi yang ditemukan. Jika password akun ini hilang, hentikan pengujian admin dan minta pemilik sistem menetapkan prosedur pemulihan yang diaudit.

## 4. Terbitkan dan tulis kartu NTAG215

Proses penggantian kartu menunggu UID chip baru. Masukkan UID di terminal WSL secara tersembunyi:

```bash
python3 /tmp/tapzy-enter-nt215-uid.py
```

Setelah selesai, cukup konfirmasi bahwa UID sudah disimpan; jangan kirim nilainya ke chat. Kartu lama hanya akan di-soft-delete saat prosedur penggantian dilanjutkan. Soft-delete membuat kartu lama berhenti bekerja, mempertahankan record/histori, dan membebaskan slot satu-kartu-per-toko.

Setelah kartu baru dibuat dan diaktifkan, token plaintext hanya tersedia sekali. Simpan URL yang disediakan ke file privat mode `0600`; jangan menaruhnya di repository atau chat. URL pelanggan berbentuk:

`https://everybody-stratus-agent.ngrok-free.dev/t/{TOKEN_KARTU_BARU}`

Di NFC Tools:

1. Pilih **Write** → **Add a record** → **URL/URI**.
2. Masukkan URL privat kartu baru secara lokal.
3. Tempelkan chip NTAG215 saat diminta.
4. Tunggu konfirmasi penulisan sukses.
5. Baca ulang tag dengan NFC Tools untuk memastikan record URL tersimpan.
6. Jangan kirim screenshot yang menampilkan URL/token.

URL hasil create endpoint `/api/v1/public/nfc/{token}` juga merupakan URL valid: ketika dibuka sebagai halaman browser, endpoint itu mengarahkan ke `/t/{token}`. Gunakan URL `/t/{token}` langsung untuk pengujian browser.

## 5. Uji pelanggan

Setelah kartu baru aktif dan queue session berstatus active:

1. Aktifkan NFC di HP Android dan buka kunci layar.
2. Tempelkan HP ke NTAG215. Buka tautan TAPZY yang muncul.
3. Pastikan halaman toko menampilkan **Tapzy Demo**.
4. Buka menu produk dan pastikan **TEST-NFC Roti Bakar** dan **TEST-NFC Teh Lemon** terlihat.
5. Pilih produk dan lanjutkan alur pelanggan. Harga dihitung oleh backend.
6. Buat satu antrean/pesanan uji dengan data yang jelas bertanda `TEST-NFC`.
7. Catat nomor antrean yang tampil. Jangan membagikan access token tracking.
8. Di laptop, buka dashboard merchant dan pastikan antrean terlihat.
9. Gunakan aksi **Panggil**, **Mulai pelayanan**, lalu **Selesaikan** sesuai status yang diizinkan.
10. Kembali ke HP dan periksa perubahan status antrean.

Jika realtime tidak tersambung, pelanggan tetap dapat melihat polling fallback. Jangan menyatakan WebSocket berhasil hanya karena status antrean akhirnya berubah; periksa indikator realtime dan network/WebSocket di browser.

## 6. Memeriksa hasil dan keamanan data

- Jangan reset session selama masih ada antrean aktif.
- Jangan hapus order/queue uji dengan operasi database. Data historis dipertahankan.
- Saat pengujian selesai, logout merchant dari menu **Keluar**.
- Jika ingin menutup session, pastikan tidak ada pelanggan yang sedang menunggu/dilayani; session dapat dibuka kembali melalui dashboard merchant.
- Jangan menulis ulang chip lama atau menghapus kartunya secara fisik.

## Hasil yang diharapkan

- Login merchant dan refresh mempertahankan session.
- Halaman pelanggan menampilkan Tapzy Demo dan katalog produk testing.
- Session aktif menerima antrean.
- Antrean muncul di dashboard merchant.
- Perubahan status terlihat pada tracking pelanggan melalui realtime atau fallback polling.
- Token NFC tetap rahasia dan hanya disimpan di chip serta file lokal privat.

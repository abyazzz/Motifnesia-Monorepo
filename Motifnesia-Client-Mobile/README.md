# Motifnesia Client Mobile

Aplikasi Flutter Motifnesia untuk pengunjung dan pelanggan. Navigasi utama berisi Beranda, Favorit, Keranjang, Pesanan, dan Akun. Tim toko memakai Client Web. API v1 Motifnesia Server menjadi acuan transaksi, akses data, dan status pembayaran.

## Persiapan dan tes web

Jika Flutter belum tersedia di Linux x86_64, jalankan installer dari folder proyek. SDK dan cache proyek disimpan di direktori `.tooling` di dalam `/mnt`.

```bash
./tool/install-flutter.sh
export PATH="$PWD/.tooling/flutter/bin:$PATH"
export PUB_CACHE="$PWD/.tooling/pub-cache"
```

Jalankan Motifnesia Server secara terpisah, lalu mulai client Flutter.

```bash
flutter pub get
flutter run -d web-server --web-hostname=127.0.0.1 --web-port=8002 \
  --dart-define=MOTIFNESIA_API_URL=http://127.0.0.1:8000/api/v1
```

Buka `http://127.0.0.1:8002` di browser. Gunakan **Device Toolbar** untuk mengecek ukuran ponsel. Flutter menjalankan renderer web, sehingga alur login, formulir, unggah berkas, dan interaksi navigasi bisa diujikan langsung di browser.

Atur `MOTIFNESIA_API_URL` dan, bila origin gambar terpisah, `MOTIFNESIA_MEDIA_URL` lewat `--dart-define`.

## Android dan iOS

`./tool/setup-platforms.sh` menyiapkan wrapper Android dan iOS. Gunakan Android SDK untuk build Android dan Xcode untuk build iOS. Perangkat fisik memakai URL HTTPS Server yang dapat dijangkau. Untuk emulator Android dengan Server lokal pada port 8000, jalankan:

```bash
flutter run -d <id-emulator> \
  --dart-define=MOTIFNESIA_API_URL=http://10.0.2.2:8000/api/v1
```

Android dan iOS menyimpan token di penyimpanan aman platform. Flutter Web menyimpan sesi dalam memori selama tab terbuka.

## Alur pelanggan

| Akses | Halaman |
| --- | --- |
| Beranda | Katalog, pencarian, saran, filter, detail, galeri, stok per varian, panduan ukuran dan ulasan |
| Favorit | Produk tersimpan, pemilihan varian, dan penghapusan |
| Keranjang | Pilihan barang, ubah lengan dan ukuran, jumlah, harga setelah diskon, checkout |
| Pesanan | Pembelian, pembayaran, status pengiriman, bukti, konfirmasi tiba, ulasan, Retur Saya |
| Akun | Masuk, daftar, pemulihan sandi, profil, alamat, membership, chat, tema, dan keluar |
| Tombol lonceng | Notifikasi dan tautan ke transaksi, retur, atau fitur pelanggan terkait |

Pembayaran Sandbox membuka halaman Snap Midtrans untuk metode yang dipilih saat checkout, yaitu Mandiri Bill Payment atau QRIS. Sesudah kembali ke Flutter, status dibaca dari API. Tombol **Cek status** juga bisa dipakai ketika browser masih terbuka. Pesanan dan paket membership mengikuti hasil verifikasi Server dan tenggatnya masing-masing.

Lihat [kontrak API](../Motifnesia-Server/API-V1.md) dan [peta navigasi pelanggan](../project-docs/03-CLIENT-MOBILE/design/CUSTOMER-NAVIGATION.md).

## Struktur `lib/`

Setiap route di `app/routes/` menunjuk langsung ke satu file `*_page.dart` di `views/<peran>/pages/`. Komponen khusus peran ada di `views/<peran>/components/`. Layout, formulir, dan widget lintas peran ada di `shared/`, sementara API, sesi, dan tema ada di `core/`.

Untuk mengecek setelah memasang Flutter:

```bash
flutter analyze --no-fatal-infos
flutter test
flutter build web
```

`dart test/contract_check.dart` memeriksa decoder respons, pagination, dan bentuk multipart. Tes widget juga mencakup pembatasan akun dan perpindahan checkout ke pembayaran.

[Dokumentasi setup resmi Flutter](https://docs.flutter.dev/install) · [Dokumentasi web Flutter](https://docs.flutter.dev/platform-integration/web/setup)

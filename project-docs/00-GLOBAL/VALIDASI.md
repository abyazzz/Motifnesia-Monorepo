# Validasi audit dan rancangan

Tabel ini mencatat validasi sebelumnya. Perubahan class Mermaid setelahnya memiliki cakupan dan keterbatasan verifikasi tersendiri dalam [audit class terbaru](../01-SERVER/design/CLASS-DIAGRAM/AUDIT-USE-CASE.md); angka dan hasil render di bawah tidak otomatis mencakup revisi itu.

| Pemeriksaan | Hasil |
| --- | --- |
| Struktur dan tautan | Empat scope dokumentasi, berkas instruksi, tautan internal dan anchor diperiksa. Indeks menautkan desain setiap aplikasi dan bukti pada source. |
| Referensi | Sebelas salinan sama byte demi byte dengan sumber. Hash setiap sumber diperiksa ulang. Metadata lock editor diaudit sebagai artefak sementara. |
| Cakupan kebutuhan | 7 proses, 19 alur, 18 KF, 64 UC dan 64 skenario. Delapan relasi UC/KF berbeda arah dan tercatat di matriks. |
| Registrasi route | Laravel `route:list --json` berhasil untuk Server dan Web. Audit juga memeriksa 43 route Flutter dan padanan 43 route layar Web. |
| ERD | 42 tabel aktual dan 53 FK fisik disusun dari migration serta dibedakan dari 14 entitas usulan. Relasi Eloquent dicatat terpisah dalam kamus data. |
| Class | 101 class aktual dan 374 metode yang dideklarasikan di `app/`, termasuk seluruh 41 controller. Ada 18 class usulan. |
| Mermaid | 79 file berhasil diparsing dan menghasilkan SVG dengan Mermaid lokal. Pengukuran teks menggunakan DOM simulasi, sehingga tampilan akhir tiap diagram perlu tinjauan visual. |
| Draw.io | Empat file `mxfile` dengan 32 tab lulus parsing XML dan pemeriksaan struktur `mxGraphModel`, ID, geometry dan hubungan edge. Tinjauan visual di editor Draw.io masih terbuka. |
| Integritas aplikasi | Hash file aplikasi dan tes yang dilacak Git sama dengan snapshot sebelum penulisan dokumentasi. |

Audit endpoint, tipe data, constraints, relasi model, validasi dan kontrak berdasarkan route terdaftar dan pembacaan statis. Skema fisik database, data historis, hasil migrasi, dan pengujian aplikasi merupakan verifikasi terpisah. Pengujian fitur yang tercantum di matriks adalah cakupan dari source tes yang tersedia. Pekerjaan ini berfokus pada dokumentasi dan tidak menjalankan migration, seeder, atau tes yang mengubah database.

Dokumen Word dan PDF diperiksa melalui lapisan teks dan tabel. Ilustrasi tertanam tersedia pada salinan asli untuk tinjauan visual lanjutan. Workbook sumber survei yang disebut Bank Informasi 2.0 belum ditemukan dalam folder referensi.

## Akses halaman admin, 27 November 2026

- Server: 14 tes lulus pada SQLite sementara, termasuk login tiga akun setelah seeding, daftar akses per peran dan penolakan akses ke akun internal dari menu pelanggan atau membership.
- Web: 6 tes lulus, termasuk halaman masuk Finance, pembatasan halaman lintas peran, antrean pengemasan dan kedua ringkasan Gudang dengan respons API terkontrol. Suite Chrome berhenti di navigasi `/cart` sebelum mencapai alur admin.
- Mobile: pemeriksaan kontrak dan analisis Dart lulus tanpa error atau warning. Tes widget menemukan luapan teks pada drawer. Perbaikan belum diverifikasi ulang melalui tes widget karena proses memerlukan izin membuka socket lokal.

[Indeks dokumentasi](../README.md) · [Integritas referensi](../SHA256SUMS) · [Gap](GAP-ANALYSIS.md)

## Galeri foto produk, 30 November 2026

- Server. 17 tes lulus pada SQLite, termasuk tambah lima foto, penggantian dan penghapusan per foto, penolakan akses lintas peran dan lintas produk, serta arsip produk. Migrasi, pemindahan foto utama dan data stok, serta rollback juga lulus pada MariaDB sementara. Proses MariaDB mencapai batas waktu saat penghentian setelah pemeriksaan selesai.
- Web. 8 tes lulus, termasuk penerusan multipart dengan nama field yang tepat dan render galeri pada detail produk. Template Blade berhasil dikompilasi.
- Mobile. Analisis Dart lulus tanpa error atau warning, dan cek kontrak API lulus. Interaksi pemilih file belum diuji pada perangkat.

## Pengadaan dan stok per ukuran, 1 Desember 2026

- Server. 20 tes lulus pada SQLite. Cakupan mencakup izin Gudang/Owner, pembuatan dan unduhan PO, status, penerapan stok satu kali, stock opname, backfill per ukuran, serta reservasi, pengiriman, dan kedaluwarsa pesanan.
- Web. 8 tes lulus, termasuk tampilan stok per ukuran pada detail produk. Build Vite berhasil. Suite Chrome lulus untuk checkout dan alur pengadaan sampai opname lewat dua server lokal dan SQLite sementara. PDF hasil unduhan memuat header MotifNesia, qty per ukuran, total, dan catatan. [Suite browser](../../tests/browser/README.md)
- Database. Migrasi penuh, backfill dari stok total lama dengan pembatasan saldo jual terhadap saldo fisik, dan rollback lulus pada MariaDB sementara. Database aktif belum dimigrasikan.
- Cakupan D-09 adalah Server dan Web. Perubahan Mobile ditunda. Penerimaan saat ini menerapkan seluruh qty PO.

## Review PO dan opname massal, 1 Desember 2026

- Server. 21 tes lulus. Review dan unduh PO mengembalikan PDF dengan disposisi yang sesuai. Tes opname massal mencakup akses, reservasi, pengabaian produk arsip, serta pengulangan tanpa mutasi baru.
- Web. 8 tes lulus, aset Vite dibangun, dan Chrome membuka preview PDF di tab baru, mengunduh PDF dari daftar, serta menyelesaikan dua koreksi lewat Sesuaikan Semua. Modal edit produk tetap dapat dibuka dan ditutup. Daftar pengadaan dirender tanpa pustaka efek admin. [Suite browser](../../tests/browser/README.md)
- MariaDB sementara. Penyesuaian massal menyimpan saldo serta catatan per varian dan mempertahankan qty pesanan yang ditahan. Pengulangan tidak mencatat mutasi baru.

## Varian lengan dan ukuran, 1 Desember 2026

- Server. 23 tes lulus. Stok awal, penerimaan pengadaan, koreksi, reservasi, dan pengiriman menghitung lengan pendek dan panjang secara terpisah pada ukuran yang sama.
- Web. 8 tes lulus dan build Vite berhasil. Chrome memeriksa delapan input tambah produk, pembelian varian lengan panjang, serta penerimaan dan penyesuaian dua lengan ukuran M. PO PDF menampilkan dua baris lengan dengan qty yang berbeda. [Suite browser](../../tests/browser/README.md)
- Database. Migrasi dan backfill lengan lama lulus pada MariaDB sementara. Di MySQL lokal, sesudah snapshot privat, 20 produk, 1 pesanan, dan 1 pengadaan terkait dihapus sesuai konfirmasi. Seeder menghasilkan 19 produk dengan 152 baris di tiap tabel stok dan 5 pcs per varian.

## Keranjang dan checkout, 3 Desember 2026

- Server. 24 tes lulus pada SQLite sementara. Cakupan meliputi gabung varian jika stok cukup, penolakan varian habis dan alamat akun lain, reservasi sejumlah item di checkout, pengulangan konfirmasi, serta pengembalian stok satu kali. Stok pesanan terverifikasi tetap ditahan setelah tenggat dan stok fisik berkurang saat dikirim.
- Web. 8 tes, kompilasi Blade, dan build Vite lulus. Chrome berhasil mengubah jenis lengan dan ukuran, memilih alamat baru yang tersimpan, menampilkan tenggat dan rincian pesanan, serta memeriksa kompatibilitas API bukti manual. [Suite browser](../../tests/browser/README.md)
- Scheduler diperiksa melalui tes perintah pelepasan stok serta konfigurasi per menit. Vendor gateway masih terbuka.

## Koreksi tenggat checkout

- Pemilik menetapkan tenggat 23 jam 59 menit sejak checkout. Server menguji tenggat lintas hari, stok sebelum dan tepat saat tenggat, pelepasan satu kali, serta migrasi pesanan aktif yang memakai aturan lama.
- 26 tes Server lulus pada SQLite sementara. Suite Chrome lulus untuk checkout dan memeriksa durasi tenggat pada halaman pembayaran.
- Migrasi koreksi diterapkan di database lokal. Pesanan yang sudah kedaluwarsa dan pesanan dengan tenggat lain tetap mengikuti status dan data yang tersimpan.

## Midtrans Sandbox, 4 Desember 2026

- Server. 30 tes lulus. Respons simulasi mencakup inisiasi Snap per metode, penggunaan ulang token, penolakan akses lintas akun dan tanda tangan salah, pemeriksaan nominal, settlement, notifikasi duplikat, serta pelepasan stok dan peninjauan pembayaran terlambat. [MidtransPaymentTest](../../Motifnesia-Server/tests/Feature/MidtransPaymentTest.php)
- Web. 8 tes, kompilasi Blade, build Vite, dan suite Chrome lulus. Browser memeriksa dua pilihan checkout, rincian pesanan, dan kunci perubahan status sebelum pembayaran. [Suite browser](../../tests/browser/README.md)
- Migrasi kanal pembayaran diterapkan pada database lokal. [Konfigurasi Sandbox](../../Motifnesia-Server/README.md#midtrans-sandbox)
- Checkout Web dengan akun merchant Sandbox lulus untuk Mandiri Bill Payment dan QRIS. Kedua pesanan uji melalui Snap dan simulator resmi. Server menerima webhook `pending` dan `settlement` dengan HTTP 200 melalui HTTPS sementara khusus pesanan uji.
- Webhook `settlement` membuat pesanan Diproses dengan stok yang sudah direservasi saat checkout. Jumlah notifikasi pelanggan tetap satu per pesanan setelah webhook dikirim ulang. Finance berperan sebagai pembaca hasil pembayaran. Kasir dapat mengubah status menjadi Dikemas sesudah pembayaran terkonfirmasi.
- Durasi 23 jam 59 menit diperiksa dari waktu checkout hingga tenggat. Pengujian memakai SQLite sementara. Kedaluwarsa dan pembayaran terlambat diuji dengan respons simulasi pada tes Server. Uji khusus Midtrans dijalankan ulang dengan 4 tes dan 136 asersi lulus.

## Tunnel webhook Sandbox, 5 Desember 2026

- Server memakai URL tunnel HTTPS dari konfigurasi lokal saat membuat sesi Snap. Cloudflare Quick Tunnel mengarahkan request ke proxy yang membuka `POST /api/v1/payments/midtrans/notification`. Pengaturan tersebut mendukung checkout lokal untuk UC-20 sampai UC-22. [Konfigurasi Sandbox](../../Motifnesia-Server/README.md#midtrans-sandbox)
- Uji Mandiri memakai checkout aplikasi, simulator resmi, dan database SQLite sementara. Webhook `pending` dan `settlement` masing-masing menghasilkan HTTP 200. Pesanan berubah menjadi Diproses dan satu notifikasi pelanggan dibuat melalui webhook.
- Empat tes Server lulus dengan 137 asersi, termasuk penggunaan URL tunnel saat tersedia dan penggunaan pengaturan dashboard saat variabel dikosongkan.

## Tahap 6 pemenuhan dan pengiriman, 5 Desember 2026

- Tes Server memeriksa pemenuhan setelah pembayaran, akses tulis Gudang, akses baca admin, kepemilikan foto, validasi unggah, pengeluaran stok satu kali, dan konfirmasi pelanggan dari Dalam Perjalanan maupun Sampai. [WebApiTest](../../Motifnesia-Server/tests/Feature/WebApiTest.php) · [MidtransPaymentTest](../../Motifnesia-Server/tests/Feature/MidtransPaymentTest.php)
- Suite Chrome memeriksa paket dikemas, foto diunggah, resi ditambahkan, stok fisik berkurang saat penyerahan, bukti dibaca Kasir, dan penerimaan dikonfirmasi pelanggan di Detail Pesanan. Browser memakai database SQLite sementara dengan pesanan uji yang berstatus lunas. [Suite browser](../../tests/browser/README.md)
- Migrasi `order_shipments` dan snapshot penerima diterapkan pada MariaDB lokal. Alur tahap ini diverifikasi pada Server dan Client Web.

## Tahap 7 retur, penukaran, dan refund, 5 Desember 2026

- Server lulus 33 tes dengan 693 assertion. Tes retur mencakup foto 1–3, akses lintas akun dan peran, jendela pengajuan, penukaran dengan stok asli atau varian setara, pelepasan stok setelah penolakan pemeriksaan, pengiriman satu kali, serta bukti transfer dan koreksi poin. [ReturnWorkflowTest](../../Motifnesia-Server/tests/Feature/ReturnWorkflowTest.php)
- Client Web lulus 8 tes dengan 55 assertion. Suite Chrome memakai SQLite sementara dan mencakup galeri dua foto dengan navigasi dan zoom, persetujuan Kasir, bukti paket oleh pelanggan, pemeriksaan serta pengiriman oleh Gudang, dan bukti refund dari Finance hingga dibuka pelanggan. Build Vite berhasil. [Suite Chrome](../../tests/browser/README.md)
- Migrasi retur diterapkan di MariaDB lokal. Satu retur lama berstatus Disetujui dipertahankan dengan tahap tinjauan ulang. Persetujuan lama dibuat sebelum reservasi pengganti dan pencatatan pemeriksaan tersedia.
- Verifikasi mencakup pencatatan bukti transfer simulasi. Refund pembatalan pesanan berbayar dan Client Mobile berada di luar pekerjaan ini. [Kontrak API](../../Motifnesia-Server/API-V1.md#retur-penukaran-dan-refund)

## Persetujuan retur saat stok kurang, 7 Desember 2026

- Persetujuan Kasir memeriksa kembali stok varian asli dan langsung membuka pilihan pelanggan saat stok tidak mencukupi. Chrome memverifikasi tombol penukaran seharga dan refund, pemilihan produk pengganti, serta alur refund ketika alternatif kosong.
- Server lulus 33 tes dan Web lulus 8 tes. Build Vite dan suite Chrome berhasil. [Kontrak API retur](../../Motifnesia-Server/API-V1.md#retur-penukaran-dan-refund)

## Tahap 8 membership, poin, dan reward, 7 Desember 2026

- Server lulus 35 tes. Simulasi Midtrans memverifikasi aktivasi satu kali, syarat paket pembelian, perubahan program oleh Kasir, serta diskon member dan voucher dalam checkout yang sama. Riwayat menguji pengurangan poin satu kali saat penukaran, perolehan poin saat pembayaran, pengembalian voucher setelah kedaluwarsa, dan refund penuh. [MidtransPaymentTest](../../Motifnesia-Server/tests/Feature/MidtransPaymentTest.php) · [ReturnWorkflowTest](../../Motifnesia-Server/tests/Feature/ReturnWorkflowTest.php)
- Web lulus 8 tes, kompilasi Blade dan build Vite. Chrome menguji pendaftaran gratis, pengubahan harga paket oleh Kasir, serta pembuatan transaksi paket dengan harga yang diperbarui. [Suite browser](../../tests/browser/README.md)
- Migrasi schema membership diterapkan ke MariaDB lokal. Settlement paket diverifikasi melalui respons Midtrans simulasi dari tes Server.

## Guest dan Customer di Mobile, 7 Desember 2026

- Flutter lulus lima tes widget untuk viewport ponsel, navigasi Guest, login dengan pemulihan varian, penolakan akun admin, serta checkout dan pembaruan status pembayaran. Tes decoder API dan multipart lulus. Analyzer melaporkan informasi deprecation SDK dan selesai tanpa error atau warning.
- Build Flutter Web berhasil. Chrome 390 × 844 membaca katalog dari API lokal dan memverifikasi lima tab, proteksi Pesanan Guest, serta pilihan akun Guest.
- Suite Server lulus 35 tes dengan 778 asersi. Cakupan meliputi otorisasi detail pesanan/retur, penyimpanan dan pemakaian ulang URL Snap, serta status pembayaran dan webhook dengan respons gateway terkontrol.
- API dengan database SQLite terpisah membuat sesi Mandiri Bill Payment dan QRIS pada Midtrans Sandbox asli. Kedua URL Snap Hosted merespons 200 dan panggilan ulang memakai sesi yang sama. Pengujian berhenti sebelum simulasi settlement eksternal. Suite regresi browser Web lulus pada checkout, hak akses, pengiriman, retur, membership, dan pengadaan.
- Migrasi kolom URL Snap telah terpasang di database pengembangan. Generator wrapper Android/iOS diuji di direktori sementara. Build dan pembayaran dari perangkat Android/iOS menunggu SDK serta perangkat yang sesuai.

[Peta navigasi](../03-CLIENT-MOBILE/design/CUSTOMER-NAVIGATION.md) · [API v1](../../Motifnesia-Server/API-V1.md)

## Tahap 9 dan 10 serta UI Flutter, 8 Desember 2026

- Server lulus 40 tes dengan 879 asersi. Tes chat memeriksa bahwa draft tidak membuat pesan, pengiriman dengan atau tanpa teks, retry, izin percakapan, riwayat, serta broadcast tanpa kiriman email. Tes laporan memeriksa batas tanggal WIB, fallback verifikasi lama, refund dari pesanan periode lain, CSV, PO dengan modal opsional, dan notifikasi per akun. Tes retur memeriksa notifikasi Kasir setelah Gudang mencatat hasil inspeksi. [Tes Live Chat](../../Motifnesia-Server/tests/Feature/LiveChatTest.php) · [Tes laporan](../../Motifnesia-Server/tests/Feature/CommerceReportsTest.php) · [Tes retur](../../Motifnesia-Server/tests/Feature/ReturnWorkflowTest.php)
- Web lulus 8 tes, kompilasi Blade, build Vite dan suite Chrome pada SQLite sementara. Skenario tahap ini mencakup draft produk, pesan dan balasan, pratinjau promo, pengiriman ke Live Chat, daftar notifikasi Finance, laporan gudang beserta biaya PO, dan CSV dengan refund. [Suite browser](../../tests/browser/README.md)
- Flutter lulus 7 tes widget dan cek kontrak API. Build Flutter Web berhasil dan preview Chrome 390 × 844 menampilkan navbar mengambang, form login dan daftar, draft produk, serta dialog ulasan dengan rating yang dapat dipilih. Analyzer selesai dengan informasi deprecation SDK. Android dan iOS belum diuji di perangkat fisik. [Tes Flutter](../../Motifnesia-Client-Mobile/test/widget_test.dart) · [Desain Mobile](../03-CLIENT-MOBILE/design/CUSTOMER-NAVIGATION.md)
- Kedua migrasi tahap ini berhasil diterapkan, di-rollback, dan diterapkan kembali pada instance MariaDB terisolasi. Migrasi maju juga terpasang di MariaDB pengembangan lokal setelah backup privat. Jumlah baris tabel yang ada sebelumnya diperiksa sebelum dan sesudah migrasi.

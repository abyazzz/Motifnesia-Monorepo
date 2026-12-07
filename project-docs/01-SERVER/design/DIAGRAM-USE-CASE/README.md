# Diagram Use Case MotifNesia

Diagram ini menggambarkan **TARGET**, bukan bukti seluruh fungsi sudah terimplementasi. Nama, ID dan aktor UC-01–UC-64 mengikuti [indeks skenario](../../../00-GLOBAL/USE-CASE-SCENARIOS.md), yang merangkum TA §3.2.2. Gunakan [matriks keterlacakan](../../../00-GLOBAL/TRACEABILITY-MATRIX.md) dan [gap analysis](../../../00-GLOBAL/GAP-ANALYSIS.md) untuk melihat implementasi dan kebutuhan yang belum terpenuhi.

## File diagram

Salin isi satu file `.mmd` ke [Mermaid Live Editor](https://mermaid.live/). Sintaks [`usecase-beta`](https://mermaid.js.org/syntax/usecase.html) membutuhkan renderer yang mendukung diagram use case; sintaksnya masih beta. Jika editor atau preview lokal belum mendukungnya, gunakan renderer yang kompatibel. Tata letak digambar otomatis dan diagram keseluruhan mungkin terlalu padat untuk dibaca; gunakan potongan berikut untuk detail.

| File | Cakupan |
| --- | --- |
| [target-all.mmd](target-all.mmd) | Seluruh 64 UC dan relasi usulan |
| [target-01-akun.mmd](target-01-akun.mmd) | UC-01–08 · akun dan profil |
| [target-02-katalog.mmd](target-02-katalog.mmd) | UC-09–15 · katalog, produk, keranjang dan alamat |
| [target-03-pesanan-pembayaran.mmd](target-03-pesanan-pembayaran.mmd) | UC-16–23 · pesanan dan pembayaran |
| [target-04-pengiriman.mmd](target-04-pengiriman.mmd) | UC-24–27 · pengiriman |
| [target-05-pengadaan-persediaan.mmd](target-05-pengadaan-persediaan.mmd) | UC-28–38 · supplier, pengadaan dan persediaan |
| [target-06-retur-refund.mmd](target-06-retur-refund.mmd) | UC-39–46 · retur dan refund |
| [target-07-interaksi-ulasan.mmd](target-07-interaksi-ulasan.mmd) | UC-47–51 · chat, favorit dan ulasan |
| [target-08-membership-laporan.mmd](target-08-membership-laporan.mmd) | UC-52–64 · membership, notifikasi, promosi dan laporan |

Asosiasi aktor menggunakan garis tanpa panah dan mengikuti aktor yang dicantumkan pada indeks skenario. UC-21 ditempatkan di batas **Sistem Payment Gateway** karena prosesnya terjadi di luar MotifNesia; UC-22 adalah penerimaan notifikasi oleh MotifNesia. Masing-masing potongan berdiri sendiri, sehingga UC pendukung dapat muncul lagi di potongan lain.

## Relasi usulan untuk ditinjau

**PROPOSED:** `include`, `extend` dan oval bertanda `[pendukung]` di bawah adalah pemodelan dari langkah atau alternatif skenario, bukan relasi yang dinyatakan secara eksplisit pada daftar 64 UC. Oval pendukung bukan tambahan ID kebutuhan atau bukti adanya modul tersendiri. Panah `include` menunjuk perilaku yang disertakan; panah `extend` menunjuk UC dasar dan berlaku bila kondisi terpenuhi.

| Relasi | Dasar skenario dan kondisi |
| --- | --- |
| UC-10 `extend` UC-09 | Pencarian dan filter dimodelkan sebagai pilihan ketika menjelajahi katalog. Penempatan interaksi ini merupakan usulan untuk review. |
| UC-16 `include` Validasi data checkout | Checkout memeriksa produk, jumlah, alamat dan harga. |
| UC-16 `include` Reservasi stok | Checkout yang berhasil mencatat reservasi stok. |
| UC-22 `include` Validasi notifikasi gateway | Sistem memeriksa sumber, transaksi, nominal dan keterkaitan pesanan. |
| UC-39 `include` Periksa kelayakan pengajuan retur | Sistem memeriksa kepemilikan, tenggat dan bukti pengajuan. |
| Kembalikan produk layak jual ke stok `extend` UC-42 | Berlaku bila hasil pemeriksaan menyatakan produk layak jual; produk rusak tidak menambah stok tersedia. |
| Balik poin transaksi `extend` UC-19 | Berlaku saat pembatalan mengharuskan pembalikan poin yang pernah diberikan dan belum dibalik. |
| Balik poin transaksi `extend` UC-45 | Berlaku saat refund mengharuskan pembalikan poin yang pernah diberikan dan belum dibalik. |
| UC-49 `include` Periksa riwayat pembelian | Pengirim ulasan harus pernah membeli produk. |
| UC-54 `include` Periksa kelayakan dan saldo poin | Penukaran memeriksa status member, reward, biaya dan saldo. |

Prasyarat, urutan kerja, dan hubungan data tidak otomatis berarti `include` atau `extend`. Contohnya, checkout menyediakan identitas pesanan untuk memulai pembayaran, tetapi UC-20 tidak dimodelkan sebagai langkah wajib di dalam UC-16. Demikian juga UC-21 adalah proses eksternal dan tidak otomatis berarti UC-20 menyertakannya sebagai UC internal. Login yang menjadi prasyarat juga tidak digambar sebagai `include` untuk semua UC.

## Keputusan yang masih terbuka

- Nama UC-42–44 pada instruksi Phase 3 berbeda dari TA tersimpan. Diagram memakai nama TA seperti indeks skenario; perubahan nama resmi menunggu konfirmasi pemilik. Klasifikasi UC-24/43/44 juga masih terbuka: [O-09 dan rekonsiliasi](../../../00-GLOBAL/UC-KF-RECONCILIATION.md).
- Akses Supplier sebagai aktor sistem masih perlu konfirmasi. UC-32 saat ini mencatat konfirmasi melalui Admin Gudang atau Owner, bukan akses Supplier langsung: [O-04](../../../00-GLOBAL/DECISION-LOG.md).
- Relasi usulan dan keterbacaan layout perlu direview bersama pemilik kebutuhan. Diagram tidak menetapkan detail API, aturan izin tambahan, atau urutan transaksi baru.

## Verifikasi

Pemeriksaan teks lokal membandingkan 64 ID, judul dan asosiasi aktor pada diagram dengan indeks skenario; memastikan setiap UC muncul sekali di kelompoknya, endpoint relasi terdefinisi, UC-21 berada di batas gateway, serta tautan file lokal tersedia. Semuanya lulus. Render visual belum diverifikasi karena renderer Mermaid yang mendukung `usecase-beta` tidak tersedia di lingkungan lokal; periksa hasilnya di editor yang kompatibel.

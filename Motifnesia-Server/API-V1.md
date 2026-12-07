# API Motifnesia versi 1

Gunakan `/api/v1` sebagai prefiks. Endpoint dan aksi controller yang dipakai client web terdaftar di [routes/motifnesia.php](routes/motifnesia.php). API versi 1 menerima JSON untuk form biasa, query string untuk filter dan halaman, dan multipart untuk unggahan.

## Autentikasi dan akses

| Metode dan path | Hasil |
| --- | --- |
| `POST /api/v1/login` | Terima `username` dan `password`. Kembalikan bearer token Sanctum berdurasi 12 jam beserta identitas, halaman awal, dan kemampuan pengguna. |
| `GET /api/v1/viewer` | Identitas pengguna, atau `null` untuk tamu. |
| `POST /api/v1/logout` | Cabut token aktif dan hapus draft checkout terkait. |
| `POST /api/v1/register` | Registrasi customer dengan field yang sama seperti form web. |
| `POST /api/v1/forgot` | Reset sandi setelah memeriksa pertanyaan keamanan. Cabut token akun setelah sandi diubah. |

Kirim `Authorization: Bearer <token>` untuk aksi terautentikasi. Server merespons 401 untuk token yang tidak berlaku, 403 untuk hak akses yang tidak mencukupi, dan 422 untuk validasi atau kegagalan aturan bisnis. Endpoint lama yang meminta autentikasi tetap menerima token wildcard lama. Autentikasi, registrasi, dan reset versi 1 memiliki rate limiter.

## Respons

- Halaman data mengembalikan `page`, `data`, dan `viewer`. `page` adalah nama template untuk client web. `data` memuat data terotorisasi, termasuk koleksi dengan `_type: collection` dan `items`, record dengan `_type: record` dan `fields`, waktu ISO, serta pagination berisi item, jumlah total, ukuran halaman, halaman aktif, dan nama parameter halaman.
- Aksi AJAX menjaga struktur JSON controller lama. Checkout mengembalikan `redirect_url` relatif. Aksi yang sebelumnya mengirim redirect mengembalikan `redirect`, `flash`, `message`, dan `errors`. Client menentukan navigasi dan menampilkan pesan.
- Laporan CSV dan bukti unggahan mengembalikan konten berkas. Permintaan bukti melewati pemeriksaan akses server.
- Pagination dibangun ulang sesuai URL dan query client. Link notifikasi lama dipetakan ke path client. Atur `MOTIFNESIA_CLIENT_URL` di server untuk link baru di notifikasi dan email.

## Checkout

1. Pilih baris milik akun dengan `POST /api/v1/cart/checkout` dan array `selected_items`.
2. Web mengambil `GET /api/v1/checkout/midtrans` untuk dua metode yang tersedia. Kirim `address_id`, `metode_pengiriman_id`, `metode_pembayaran_id`, dan opsional `voucher_code` ke `POST /api/v1/checkout/midtrans`. Server membuat pesanan, mereservasi stok, dan mengembalikan `order_id`.
3. Ambil `GET /api/v1/payment?order={id}` untuk ringkasan pesanan, tenggat, dan pengaturan Snap yang boleh diteruskan ke browser.
4. Kirim `order_id` sebagai customer pemilik pesanan ke `POST /api/v1/payment/midtrans/start` saat customer memilih **Bayar Sekarang**. Respons berisi `snap_token` dan permintaan ulang memakai sesi yang sudah tersimpan. `POST /api/v1/payment/midtrans/status` memakai input yang sama dan mengembalikan `payment_status` setelah mengecek Midtrans. Server mengembalikan 503 bila akses Sandbox belum siap dan 422 bila pesanan sudah tidak dapat dibayar.
5. Midtrans mengirim `POST /api/v1/payments/midtrans/notification`. Webhook memakai tanda tangan dari Midtrans sebagai autentikasi, lalu Server memeriksa transaksi lewat Get Status. Pembayaran berhasil memperbarui status pesanan menjadi Diproses dan memicu satu notifikasi customer. Respons 200 berarti notifikasi ditangani, 403 berarti tanda tangan ditolak, dan 503 memungkinkan Midtrans mencoba ulang ketika hasil belum dapat diverifikasi.

Client lama memakai `GET /api/v1/checkout` dan `POST /api/v1/checkout/store` dengan `alamat`, `metode_pengiriman_id`, `metode_pembayaran_id`, dan opsional `voucher_code`. `POST /api/v1/payment/store` menerima `payment_number` dan `payment_proof` untuk pesanan manual. Status pembayaran pesanan Midtrans mengikuti hasil yang dikonfirmasi Server.

Draft disimpan di cache server dengan lock atomik. Gunakan satu cache bersama yang mendukung lock atomik untuk beberapa instance server dan atur `MOTIFNESIA_WORKFLOW_STORE` sesuai nama store Laravel. Default `file` cocok untuk satu instance. Tetapkan `ASSET_URL` ke origin publik media jika URL internal API berbeda dari origin yang dapat diakses browser.

## Pemenuhan dan pengiriman

- `GET /api/v1/admin/order-status` menampilkan pesanan beserta `shipment` jika tersedia dan `customer_confirmed_at`. `canManageFulfillment` menunjukkan izin Gudang. `fulfillment` memuat data awal penerima, `next_status`, dan `can_save_shipment` per pesanan.
- `POST /api/v1/admin/order-status/{id}/update` menerima `delivery_status_id` untuk Dikemas (`3`), Dalam Perjalanan (`4`), atau Sampai (`5`). Admin Gudang mengubah status pesanan lunas sesuai urutan. Untuk menandai paket dikirim, Server memeriksa bukti dan mengurangi stok fisik pada transaksi yang sama. Permintaan ulang untuk status yang sama berhasil dengan efek satu kali.
- `POST /api/v1/admin/order-status/{order}/shipment` menerima `recipient_name`, `recipient_phone`, `address`, `carrier`, `service`, serta opsional `tracking_number` dan `notes`. Unggahan pertama saat Dikemas wajib menyertakan `photo` melalui multipart berupa JPG, PNG, atau WebP maksimal 2 MB. Edit tanpa `photo` memakai foto yang tersimpan. Simpan dan ubah data tersedia untuk Admin Gudang.
- `GET /api/v1/admin/order-status/{order}/shipment/photo` melayani foto privat untuk admin. `GET /api/v1/orders/{order}/shipment/photo` melayani foto hanya untuk pelanggan pemilik pesanan.
- `GET /api/v1/transaction/success/{orderId}` menampilkan riwayat status, informasi pengiriman, dan apakah pelanggan bisa mengonfirmasi. `POST /api/v1/orders/{order}/confirm-arrived` mencatat waktu konfirmasi pelanggan dari Dalam Perjalanan atau Sampai. Bila Gudang telah menandai Sampai, konfirmasi mengisi waktu konfirmasi pada pesanan yang sama.

## Retur, penukaran, dan refund

Semua endpoint memakai bearer v1. Daftar mengembalikan envelope halaman dan pagination. Aksi yang berhasil mengembalikan `redirect` dan `flash`. Server menolak perubahan tahap yang sudah diproses dengan 422. Nomor, hak akses, dan tahap retur diverifikasi sebelum stok atau foto diubah.

| Endpoint | Akses | Input dan hasil |
| --- | --- | --- |
| `GET /returns/create/{orderItemId}`, `POST /returns` | Pelanggan pemilik item | Pesanan sudah dikonfirmasi sampai dalam tiga hari terakhir. Kirim multipart `order_item_id`, `reason`, `description` opsional, serta `photos[]` sejumlah 1–3 foto. Input lama `photo_proof` diterima sebagai satu foto. Penyelesaian dipilih setelah ditinjau. |
| `GET /returns`, `PATCH /returns/{id}/cancel` | Pelanggan pemilik retur | Daftar menampilkan `return_stage`, `stage_label`, `photo_ids`, dan pilihan varian jika tersedia. Pembatalan tersedia saat menunggu tinjauan pertama. |
| `GET /admin/returns`, `POST /admin/returns/{id}/update-status` | Kasir dan Owner | Daftar menerima query `status` dan menyertakan `systemStocks` serta `canReplaceOriginal`. `decision=approve` memeriksa stok varian asli saat disimpan dan mencadangkan pengganti atau membuka pilihan pelanggan. `decision=reject` menolak pengajuan. Aksi lama `decision=offer` tetap diterima ketika stok tidak mencukupi. `admin_note` bersifat opsional. `status=Disetujui` dan `Ditolak` mengikuti aturan yang sama. DELETE mengembalikan 405 untuk menjaga riwayat. |
| `POST /returns/{id}/resolution` | Pelanggan pemilik retur | Terima `decision=exchange` dengan `variant_id`, atau `decision=refund`. Server memvalidasi ulang harga per item dan stok seluruh kuantitas. Jika pilihan penukaran habis, pengajuan beralih ke refund. |
| `POST /returns/{id}/courier-proof` | Pelanggan pemilik retur | Setelah persetujuan penyelesaian, kirim multipart `courier_photo` dan `courier_note` opsional. |
| `GET /admin/return-inspections`, `POST /admin/return-inspections/{id}/inspect` | Gudang dan Owner | Catat `received_qty`, `inspection_note`, dan `result` berupa `accept`, `restock` untuk varian yang sesuai dan layak jual, atau `reject`. |
| `POST /admin/return-inspections/{id}/dispatch` | Gudang dan Owner | Setelah pemeriksaan disetujui, kirim `replacement_carrier` dan `replacement_tracking_number` opsional. Server mencatat stok keluar satu kali. |
| `GET /admin/refunds`, `POST /admin/refunds/{id}` | Finance dan Owner | Setelah pemeriksaan disetujui, catat transfer eksternal dengan multipart `refunded_at` berformat `YYYY-MM-DD`, `refund_reference`, dan `refund_proof`. Nominal berasal dari bagian harga barang yang dibayar pada pesanan. |
| `GET /returns/{return}/proof/{kind}/{photo?}`, `GET /admin/returns/{return}/proof/{kind}/{photo?}` | Pelanggan pemilik retur atau admin sesuai tindakan | `kind` berisi `return`, `courier`, atau `refund`. `photo` adalah ID foto pengajuan opsional untuk `return`. Kasir bisa membaca foto pengajuan dan paket, Gudang setelah foto paket diajukan, serta Finance untuk bukti refund. Respons berkas memakai `Cache-Control: no-store, private`. |

Semua unggahan retur menggunakan JPG atau PNG maksimal 2 MB per foto. Pengganti dicadangkan ketika disetujui atau dipilih dan stok fisik berkurang ketika Gudang mencatat pengiriman. Penolakan hasil pemeriksaan melepaskan cadangan. Pencatatan refund membalik poin pembelian secara proporsional hingga saldo yang masih tersedia dan mencatat jumlah yang dapat dibalik. Tahap lama yang telah disetujui tanpa pencatatan stok memerlukan tinjauan Kasir dan mempertahankan bukti yang sudah tersimpan.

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
2. Web mengambil `GET /api/v1/checkout/midtrans` untuk dua metode yang tersedia. Setiap produk memuat `harga_asli` sebelum diskon, `harga_diskon` sebagai harga katalog per unit setelah promo produk, dan `diskon_member_item` sebagai potongan membership untuk jumlah item. Kirim `address_id`, `metode_pengiriman_id`, `metode_pembayaran_id`, dan opsional `voucher_code` ke `POST /api/v1/checkout/midtrans`. Server membuat pesanan, mereservasi stok, dan mengembalikan `order_id`.
3. Ambil `GET /api/v1/payment?order={id}` untuk ringkasan pesanan, tenggat, dan pengaturan Snap yang boleh diteruskan ke browser.
4. Kirim `order_id` sebagai customer pemilik pesanan ke `POST /api/v1/payment/midtrans/start` saat customer memilih **Bayar Sekarang**. Respons berisi `snap_token` untuk Snap.js dan `snap_url` untuk membuka halaman Snap Sandbox di browser. Permintaan ulang memakai sesi yang sudah tersimpan. Tautan yang dikembalikan Midtrans disimpan terenkripsi. Sesi Sandbox yang dibuat sebelum perubahan ini memakai tautan Snap v2 dari token tersimpan. `POST /api/v1/payment/midtrans/status` memakai input yang sama dan mengembalikan `payment_status` setelah mengecek Midtrans. Server mengembalikan 503 bila akses Sandbox belum siap dan 422 bila pesanan sudah tidak dapat dibayar.
5. Midtrans mengirim `POST /api/v1/payments/midtrans/notification`. Webhook memakai tanda tangan dari Midtrans sebagai autentikasi, lalu Server memeriksa transaksi lewat Get Status. Pembayaran berhasil memperbarui status pesanan menjadi Diproses dan memicu satu notifikasi untuk Customer dan satu per akun admin yang berwenang. Respons 200 berarti notifikasi ditangani, 403 berarti tanda tangan ditolak, dan 503 memungkinkan Midtrans mencoba ulang ketika hasil belum dapat diverifikasi.

Client lama memakai `GET /api/v1/checkout` dan `POST /api/v1/checkout/store` dengan `alamat`, `metode_pengiriman_id`, `metode_pembayaran_id`, dan opsional `voucher_code`. `POST /api/v1/payment/store` menerima `payment_number` dan `payment_proof` untuk pesanan manual. Status pembayaran pesanan Midtrans mengikuti hasil yang dikonfirmasi Server.

Draft disimpan di cache server dengan lock atomik. Gunakan satu cache bersama yang mendukung lock atomik untuk beberapa instance server dan atur `MOTIFNESIA_WORKFLOW_STORE` sesuai nama store Laravel. Default `file` cocok untuk satu instance. Tetapkan `ASSET_URL` ke origin publik media jika URL internal API berbeda dari origin yang dapat diakses browser.

## Pemenuhan dan pengiriman

- `GET /api/v1/admin/order-status` menampilkan pesanan beserta `shipment` jika tersedia dan `customer_confirmed_at`. `canManageFulfillment` menunjukkan izin Gudang. `fulfillment` memuat data awal penerima, `next_status`, dan `can_save_shipment` per pesanan.
- `POST /api/v1/admin/order-status/{id}/update` menerima `delivery_status_id` untuk Dikemas (`3`), Dalam Perjalanan (`4`), atau Sampai (`5`). Admin Gudang mengubah status pesanan lunas sesuai urutan. Untuk menandai paket dikirim, Server memeriksa bukti dan mengurangi stok fisik pada transaksi yang sama. Permintaan ulang untuk status yang sama berhasil dengan efek satu kali.
- `POST /api/v1/admin/order-status/{order}/shipment` menerima `recipient_name`, `recipient_phone`, `address`, `carrier`, `service`, serta opsional `tracking_number` dan `notes`. Unggahan pertama saat Dikemas wajib menyertakan `photo` melalui multipart berupa JPG, PNG, atau WebP maksimal 2 MB. Edit tanpa `photo` memakai foto yang tersimpan. Simpan dan ubah data tersedia untuk Admin Gudang.
- `GET /api/v1/admin/order-status/{order}/shipment/photo` melayani foto privat untuk admin. `GET /api/v1/orders/{order}/shipment/photo` melayani foto hanya untuk pelanggan pemilik pesanan.
- `GET /api/v1/orders/{orderId}` memberi pelanggan pemilik akses ke detail pesanan untuk semua status pembayaran. Envelope memuat `order`, `canConfirmReceipt`, dan `itemActions` dengan kelayakan ulasan serta retur per item. ID milik pelanggan lain mengembalikan 404.
- `GET /api/v1/transaction/success/{orderId}` menampilkan riwayat status, informasi pengiriman, dan apakah pelanggan bisa mengonfirmasi. `POST /api/v1/orders/{order}/confirm-arrived` mencatat waktu konfirmasi pelanggan dari Dalam Perjalanan atau Sampai. Bila Gudang telah menandai Sampai, konfirmasi mengisi waktu konfirmasi pada pesanan yang sama.

Envelope `viewer` menyertakan `unread_notifications` berupa jumlah notifikasi yang belum dibaca pada akun tersebut.

## Retur, penukaran, dan refund

Semua endpoint memakai bearer v1. Daftar mengembalikan envelope halaman dan pagination. Aksi yang berhasil mengembalikan `redirect` dan `flash`. Server menolak perubahan tahap yang sudah diproses dengan 422. Nomor, hak akses, dan tahap retur diverifikasi sebelum stok atau foto diubah.

| Endpoint | Akses | Input dan hasil |
| --- | --- | --- |
| `GET /returns/create/{orderItemId}`, `POST /returns` | Pelanggan pemilik item | Pesanan sudah dikonfirmasi sampai dalam tiga hari terakhir. Kirim multipart `order_item_id`, `reason`, `description` opsional, serta `photos[]` sejumlah 1–3 foto. Input lama `photo_proof` diterima sebagai satu foto. Penyelesaian dipilih setelah ditinjau. |
| `GET /returns`, `PATCH /returns/{id}/cancel` | Pelanggan pemilik retur | Daftar menampilkan `return_stage`, `stage_label`, `photo_ids`, dan pilihan varian jika tersedia. Pembatalan tersedia saat menunggu tinjauan pertama. |
| `GET /returns/{id}` | Pelanggan pemilik retur | Envelope berisi `return` dan `alternatives` berupa daftar varian. ID milik pelanggan lain mengembalikan 404. |
| `GET /admin/returns`, `POST /admin/returns/{id}/update-status` | Kasir dan Owner | Daftar menerima query `status` dan menyertakan `systemStocks` serta `canReplaceOriginal`. `decision=approve` memeriksa stok varian asli saat disimpan dan mencadangkan pengganti atau membuka pilihan pelanggan. `decision=reject` menolak pengajuan. Aksi lama `decision=offer` tetap diterima ketika stok tidak mencukupi. `admin_note` bersifat opsional. `status=Disetujui` dan `Ditolak` mengikuti aturan yang sama. DELETE mengembalikan 405 untuk menjaga riwayat. |
| `POST /returns/{id}/resolution` | Pelanggan pemilik retur | Terima `decision=exchange` dengan `variant_id`, atau `decision=refund`. Server memvalidasi ulang harga per item dan stok seluruh kuantitas. Jika pilihan penukaran habis, pengajuan beralih ke refund. |
| `POST /returns/{id}/courier-proof` | Pelanggan pemilik retur | Setelah persetujuan penyelesaian, kirim multipart `courier_photo` dan `courier_note` opsional. |
| `GET /admin/return-inspections`, `POST /admin/return-inspections/{id}/inspect` | Gudang dan Owner | Catat `received_qty`, `inspection_note`, dan `result` berupa `accept`, `restock` untuk varian yang sesuai dan layak jual, atau `reject`. |
| `POST /admin/return-inspections/{id}/dispatch` | Gudang dan Owner | Setelah pemeriksaan disetujui, kirim `replacement_carrier` dan `replacement_tracking_number` opsional. Server mencatat stok keluar satu kali. |
| `GET /admin/refunds`, `POST /admin/refunds/{id}` | Finance dan Owner | Setelah pemeriksaan disetujui, catat transfer eksternal dengan multipart `refunded_at` berformat `YYYY-MM-DD`, `refund_reference`, dan `refund_proof`. Nominal berasal dari bagian harga barang yang dibayar pada pesanan. |
| `GET /returns/{return}/proof/{kind}/{photo?}`, `GET /admin/returns/{return}/proof/{kind}/{photo?}` | Pelanggan pemilik retur atau admin sesuai tindakan | `kind` berisi `return`, `courier`, atau `refund`. `photo` adalah ID foto pengajuan opsional untuk `return`. Kasir bisa membaca foto pengajuan dan paket, Gudang setelah foto paket diajukan, serta Finance untuk bukti refund. Respons berkas memakai `Cache-Control: no-store, private`. |

Semua unggahan retur menggunakan JPG atau PNG maksimal 2 MB per foto. Pengganti dicadangkan ketika disetujui atau dipilih dan stok fisik berkurang ketika Gudang mencatat pengiriman. Penolakan hasil pemeriksaan melepaskan cadangan. Pencatatan refund membalik poin pembelian secara proporsional hingga saldo yang masih tersedia dan mencatat jumlah yang dapat dibalik. Tahap lama yang telah disetujui tanpa pencatatan stok memerlukan tinjauan Kasir dan mempertahankan bukti yang sudah tersimpan.

## Program membership, paket, dan voucher

- `GET /membership` memuat level gratis, paket yang dapat dibeli, pembayaran paket, saldo, reward, riwayat poin singkat, dan voucher milik pelanggan. `POST /membership/register` mengaktifkan membership gratis dengan `name`, `email`, dan `phone`. Pelanggan yang dinonaktifkan oleh admin dapat meminta aktivasi kembali kepada Kasir.
- `POST /membership/plans/{plan}/buy` menerima `payment_channel=other_qris` atau `echannel` dan mengembalikan tautan pembayaran milik pelanggan. Harga, durasi, dan manfaat dicatat pada transaksi. `GET /membership/payments/{purchase}` membaca status. `POST .../start` mengembalikan `snap_token` dan `snap_url` untuk sesi Snap Sandbox dan `POST .../refresh` memeriksa status. Webhook Midtrans yang sudah ada memverifikasi pembayaran paket beridentitas `MEM-` melalui Get Status. Satu settlement mengaktifkan satu periode berbayar. Perpanjangan paket yang sama dimulai setelah periode yang ada habis.
- `POST /membership/redeem/{reward}` menerima `request_key` UUID opsional. Permintaan ulang dengan kunci yang sama mengembalikan voucher yang sama. Voucher menyimpan ketentuan saat diterbitkan. Voucher baru memiliki tenggat sesuai pengaturan reward.
- `GET /admin/membership-program`, `PUT /admin/membership-program/tiers`, `POST /admin/membership-program/plans`, dan `PUT /admin/membership-program/plans/{plan}` tersedia untuk Kasir dan Owner. Data level memuat nama, ambang belanja, diskon, nominal rupiah per poin dasar dan pengali. Data paket memuat nama, harga, durasi, tambahan diskon dan status penjualan. `GET /admin/memberships/{id}/history` menampilkan riwayat poin member dengan pagination.
- Diskon membership diterapkan sebelum satu voucher. Poin pesanan dihitung dari belanja bersih produk di luar ongkir dan dikreditkan saat pembayaran terkonfirmasi. Pembayaran produk yang kedaluwarsa atau dibatalkan Midtrans mengembalikan voucher. Refund seluruh item pada pesanan mengembalikan voucher yang sama. Jika tenggatnya sudah lewat, voucher berlaku selama 7 hari sejak dikembalikan. Refund mengurangi poin secara proporsional sampai batas saldo yang tersedia. Pesanan lama mempertahankan basis poin lamanya.

[Dokumentasi Snap Midtrans](https://docs.midtrans.com/reference/expire-a-snap-session) · [Midtrans Get Transaction Status](https://docs.midtrans.com/reference/get-transaction-status)

## Live chat dan broadcast

Customer mengakses percakapannya sendiri. Admin Kasir dan Super Admin Owner memakai endpoint admin. ID percakapan Customer lain ditolak dengan 403. Pesan dan lampiran produk disimpan sebagai satu entri pada percakapan.

| Metode dan path | Input dan hasil |
| --- | --- |
| `GET /chat` | Opsional `product_id` mengembalikan `data.draftProduct` untuk produk aktif, tanpa membuat percakapan atau pesan. `chat_id` opsional memilih percakapan milik Customer. Data halaman memuat `chat`, `messages`, `pastChats`, dan flag `archive`. |
| `POST /chat/send` | Terima `message` hingga 1.000 karakter dan/atau `product_id`. `chat_id` opsional membuka atau memakai percakapan aktif bila kosong. `client_id` berupa UUID opsional membuat pengulangan permintaan yang sama mengembalikan pesan sebelumnya. Hasil memuat `chat_id` dan `message`. |
| `GET /chat/{chatId}/messages`, `GET /chat/messages` | `last_message_id` opsional untuk maksimal 100 pesan berikutnya, berurutan menurut ID. Endpoint percakapan terbaru menerima `known_chat_id` agar cursor direset saat percakapan berganti. Hasil memuat `chat_id`, `status`, dan `messages`. |
| `POST /chat/{chatId}/close` | Menutup percakapan sambil mempertahankan riwayat. Mengirim ke ID percakapan tertutup ditolak dengan 422. |
| `GET /admin/live-chat`, `GET /admin/live-chat/list` | `status=active\|closed` memilih daftar. Halaman menerima `chat_id` opsional untuk memilih percakapan. |
| `GET /admin/live-chat/{chatId}/messages`, `POST /admin/live-chat/send` | Polling memakai `last_message_id`. Balasan memakai `chat_id`, `message` wajib, dan `client_id` opsional. |
| `GET\|POST /admin/membership-broadcast` | GET memuat jumlah Customer, riwayat batch dan UUID `requestId`. POST menerima `title` (maks. 255), `message` (maks. 2.000), `caption` opsional (maks. 1.000) dan UUID `request_id` opsional. Ulangi dengan UUID yang sama untuk mencegah kirim ganda. Batch dan pesan tiap Customer disimpan dalam transaksi yang sama. Hasil menyatakan jumlah pesan tersimpan. |

Payload pesan memuat `id`, `sender_id`, `sender_name`, `is_admin`, `message`, `created_at` dalam format HH:mm, serta `product` dan `promo_title` opsional. Lampiran `product` adalah snapshot server berisi `id`, `name`, `sku`, `price` (harga katalog setelah promo produk), `image_url`, serta `path`. `POST /chat/product/{productId}/ask` tetap tersedia untuk client lama sebagai aksi kirim eksplisit. Web dan Flutter mengambil pesan baru setiap tiga detik saat percakapan aktif.

## Notifikasi admin

`GET /admin/notifications` mengembalikan daftar 20 per halaman, jumlah total, hari ini, dan belum dibaca dari kotak masuk akun tersebut. Filter tersedia untuk pesanan, retur, stok, ulasan, chat, dan kategori historis. Lonceng admin membaca `viewer.unread_notifications`. Aksi `POST /admin/notifications/{id}/toggle-read`, `DELETE /admin/notifications/{id}`, `POST /admin/notifications/mark-all-read`, dan `POST /admin/notifications/clear-read` hanya berlaku pada kotak masuk akun itu. ID milik akun lain mengembalikan 404.

| Peristiwa | Penerima |
| --- | --- |
| Pembayaran pesanan berhasil | Kasir, Finance, Gudang dan Owner |
| Pembayaran perlu ditinjau | Finance dan Owner |
| Pesanan dikirim atau sampai, retur baru, paket retur diperiksa, penukaran atau refund selesai | Kasir dan Owner. Bila pemeriksaan berlanjut ke refund, Owner mendapat notifikasi tindak lanjut Finance. |
| Bukti paket retur tersedia | Gudang dan Owner |
| Refund perlu ditransfer | Finance dan Owner |
| Stok jual menembus ambang rendah atau habis | Gudang dan Owner |
| Ulasan baru atau chat pelanggan menunggu balasan | Kasir dan Owner |

Baris notifikasi admin lama yang belum memiliki penerima disimpan sebagai histori database. Status baca bersama pada baris lama tidak diwariskan ke kotak masuk pribadi.

## Laporan admin

Periode memakai WIB. Gunakan `period=today\|7\|30\|month\|custom` (default `30`). Untuk `custom`, sertakan `from` dan `to` berupa tanggal `YYYY-MM-DD` dengan panjang periode maksimal 366 hari. Parameter tidak valid mengembalikan 422.

| Metode dan path | Akses dan hasil |
| --- | --- |
| `GET /admin/sales-report` | Finance dan Owner. Pembayaran pesanan berhasil menurut `paid_at` dengan fallback `payment_verified_at` untuk verifikasi lama. Pengembalian dana yang tercatat ditampilkan menurut tanggal transfer `refunded_at`. Total penerimaan mencakup ongkir dan arus bersih mengurangi refund periode tersebut. Data lama tanpa tanggal muncul sebagai jumlah terpisah. Detail pembayaran dan refund memakai pagination masing-masing. |
| `GET /admin/sales-report/export` | Finance dan Owner. CSV UTF-8 dengan filter periode yang sama dan baris pembayaran serta refund terpisah. |
| `GET /admin/warehouse-reports?tab=inventory` | Gudang dan Owner. Saldo terkini per produk, jenis lengan, dan ukuran. Ambang stok rendah di bawah 10 unit jual. `product_id` opsional menyaring data produk dan `low_only=1` menyaring tabel saldo. Periode menyaring riwayat mutasi, opname dan penerimaan retur. |
| `GET /admin/warehouse-reports?tab=procurements` | Gudang dan Owner. Saring tanggal pembuatan dan status PO opsional. Jumlah diterima mengikuti mutasi `procurement_applied`. Biaya tersedia bila `unit_cost` diisi pada baris PO. |

`POST /admin/stock-procurements` menerima `unit_cost` opsional per baris produk dan jenis lengan, termasuk format baris lama. Nilainya nonnegatif dengan maksimal dua desimal. Biaya lama yang belum tercatat tetap kosong. Pemeriksaan retur memakai `restock` untuk mengembalikan unit layak jual ke saldo fisik dan jual. `accept` melanjutkan penyelesaian tanpa menambah saldo, sedangkan `reject` menolak retur dan melepaskan reservasi pengganti bila ada.

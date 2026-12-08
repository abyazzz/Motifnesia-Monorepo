Usulan pengelompokan dan urutan tahap
Tahap	Kelompok use case	UC terkait	Alasan urutannya
1	Manajemen Produk dan Katalog	UC-09–13	Produk dan varian menjadi dasar persediaan, pengadaan, dan pembelian. Mulai dari sini juga sesuai rencana lo.
2	Supplier, Pengadaan, dan Persediaan	UC-28–38	Setelah produk ada, sistem perlu cara mencatat sumber dan jumlah stok yang benar. Checkout nantinya bergantung pada stok tersedia yang dapat dipercaya.
3	Akun, Hak Akses, dan Pelanggan	UC-01–08, UC-15	Login dan role saat ini sudah menjadi dasar awal. Di tahap ini kita lengkapi kebutuhan akun, data pelanggan, hak akses, dan alamat sebelum membangun alur pembelian penuh.
4	Keranjang dan Pesanan	UC-14, UC-16–19	Keranjang dan checkout membutuhkan produk, stok, akun, dan alamat. Tahap ini membentuk pesanan, reservasi stok, riwayat, detail, serta pembatalan pesanan.
5	Pembayaran melalui Payment Gateway	UC-20–23	Gateway membutuhkan pesanan dan nilai transaksi yang sudah jelas. Hasil pembayaran menjadi dasar pemenuhan pesanan dan laporan penjualan.
6	Pemenuhan dan Pengiriman	UC-24–27	Gudang menyiapkan pesanan yang sudah memenuhi syarat pembayaran, lalu kasir mencatat pengiriman dan customer memantau serta mengonfirmasi penerimaan.
7	Retur, Penukaran, dan Refund	UC-39–46	Retur membutuhkan pesanan, pembayaran, pengiriman, dan persediaan. Refund juga harus bisa berasal dari pembatalan pesanan berbayar.
8	Membership, Poin, dan Reward	UC-52–57	Membership terkait pelanggan dan transaksi. Pada tahap ini aturan program, perolehan dan penyesuaian poin, serta penukaran reward dilengkapi bersama hubungan ke pembatalan dan refund.
9	Interaksi Pelanggan dan Promosi	UC-47–51, UC-58–61	Live chat, favorit, ulasan, notifikasi, konten, dan broadcast memanfaatkan produk, akun, serta aktivitas transaksi yang sudah ada.
10	Laporan	UC-62–64	Laporan dibuat setelah sumber datanya terbentuk: pembayaran berhasil, refund, pergerakan stok, dan pengadaan. Dengan begitu angka yang disajikan bisa ditelusuri ke transaksi asal.


Pemetaan ini mencakup UC-01 sampai UC-64. Di dalam satu tahap, kelompoknya masih bisa dipecah menjadi beberapa pekerjaan kecil. Contohnya, tahap 2 cukup besar sehingga Supplier, Pengadaan, dan Persediaan sebaiknya dikerjakan sebagai tiga bagian yang saling berurutan.
Isi kelompok per tahap
Tahap 1 — Manajemen Produk dan Katalog
- Pengelolaan produk — UC-12, UC-13.
- Katalog dan pencarian produk — UC-09, UC-10, UC-11.
Admin Gudang mengelola produk, sedangkan Guest dan Customer melihat katalog serta detailnya. Fokus awal bisa dimulai dari tambah dan ubah produk, lalu memastikan hasilnya tampil dengan benar di kedua client.

Tahap 2 — Supplier, Pengadaan, dan Persediaan
- Supplier — UC-28.
- Pengadaan dan penerimaan barang — UC-29–33.
- Persediaan dan pergerakan stok — UC-34–38.
Urutannya dimulai dengan menyepakati hubungan produk, varian, dan stok, lalu pengadaan serta penerimaan, dan dilanjutkan stock opname, penyesuaian, dan riwayat pergerakan. Bagian fondasi stok perlu disiapkan sejak awal tahap ini karena penerimaan barang mengubah persediaan.

Tahap 3 — Akun, Hak Akses, dan Pelanggan
- Autentikasi dan pemulihan akun — UC-01–04.
- Profil dan alamat customer — UC-05, UC-06, UC-15.
- Pengguna internal, hak akses, dan data pelanggan — UC-07, UC-08.
Pembagian halaman admin yang kemarin kita kerjakan menjadi modal awal. Pada tahap ini kita cocokkan lagi perilaku yang sudah ada dengan skenario target, termasuk pengelolaan akun internal dan pemulihan kata sandi.

Tahap 4 — Keranjang dan Pesanan
- Keranjang — UC-14.
- Checkout dan pengelolaan pesanan — UC-16–19.
Di sinilah kita perlu memastikan stok direservasi saat checkout, status pesanan terpisah dari status pembayaran, dan pembatalan menangani pelepasan stok. Detail kontrak gateway dirancang bersama tahap ini supaya pesanan yang terbentuk siap dipakai pada tahap 5.

Tahap 5 — Pembayaran melalui Payment Gateway
- Inisiasi dan pemrosesan pembayaran — UC-20, UC-21.
- Penerimaan hasil dan informasi pembayaran — UC-22, UC-23.
UC-21 merupakan proses oleh sistem payment gateway. UC-22 adalah penerimaan notifikasi gateway oleh Server. Keduanya bagian alur pembayaran, sehingga tidak harus punya halaman admin sendiri.

Tahap 6 — Pemenuhan dan Pengiriman
- Penyiapan dan pengiriman pesanan — UC-24, UC-25.
- Pelacakan dan konfirmasi penerimaan — UC-26, UC-27.
Pembagian tugas mengikuti keputusan kita sebelumnya: Gudang menangani penyiapan dan pengemasan, Kasir mencatat informasi pengiriman, dan Customer memantau serta mengonfirmasi penerimaan.

Tahap 7 — Retur, Penukaran, dan Refund
- Pengajuan dan pemantauan retur — UC-39, UC-40.
- Penanganan retur dan penukaran — UC-41–44.
- Pengembalian dana dan pemantauan statusnya — UC-45, UC-46.
Mengikuti keputusan lo, UC-42 ditangani Gudang, sedangkan UC-41, UC-43, dan UC-44 ditangani Kasir. Finance mencatat refund setelah transfer manual dilakukan. Alur ini juga harus menangani barang retur yang layak atau tidak layak kembali masuk stok.

Tahap 8 — Membership, Poin, dan Reward
- Membership customer dan penukaran reward — UC-52–54.
- Pengelolaan program, reward, dan poin — UC-55–57.
Tahap ini melengkapi aturan membership di atas transaksi yang sudah tersedia. Karena fitur poin sudah ada dalam aplikasi sekarang, hubungan poin dengan pembayaran, pembatalan, dan refund harus dibahas sejak tahap 4–7, walaupun penyempurnaan keseluruhan membership ditempatkan di tahap 8. Pengerjaan bertahapnya harus menjaga konsistensi poin yang sudah digunakan.

Tahap 9 — Interaksi Pelanggan dan Promosi
- Live Chat — UC-47.
- Favorit dan ulasan produk — UC-48–51.
- Notifikasi — UC-58, UC-59.
- Konten dan broadcast promosi — UC-60, UC-61.
Notifikasi yang dibutuhkan oleh alur transaksi tidak perlu menunggu seluruh tahap 9. Saat mengerjakan pembayaran, pengiriman, atau retur, kita tetap menyiapkan notifikasi yang menjadi bagian dari skenario tersebut. Tahap 9 menyempurnakan pengelolaan notifikasi dan fitur interaksi secara keseluruhan.

Tahap 10 — Laporan
- Laporan penjualan — UC-62.
- Laporan persediaan — UC-63.
- Laporan pengadaan — UC-64.
Ringkasan sederhana boleh dibuat ketika modul sumbernya dikerjakan. Penyelesaian laporan secara penuh ditempatkan terakhir agar data transaksi, stok, dan refund yang dipakai sudah jelas.
Posisi payment gateway dalam rencana
Menurut gue, gateway jangan ditunda sampai semua modul selesai. Integrasinya dikerjakan di tahap 5, tapi keputusan dan persiapannya dimulai lebih awal.
- Tahap 1–2 — sepakati bagaimana produk, varian, harga, dan stok direpresentasikan.
- Tahap 4 — bentuk pesanan, nominal, reservasi stok, status, tenggat pembayaran, dan pembatalan yang akan dipakai gateway.
- Tahap 5 — hubungkan Server ke gateway dan kedua client ke alur pembayaran yang sama. Uji hasil berhasil, gagal, tertunda, notifikasi berulang, dan pembayaran yang datang terlambat.
- Tahap 7–8 — hubungkan hasil transaksi dengan refund dan poin.
- Tahap 10 — gunakan waktu pembayaran berhasil sebagai dasar laporan dan tampilkan nilai refund secara terpisah.

# Rencana Implementasi Use Case MotifNesia

Dokumen ini menjadi acuan urutan implementasi use case MotifNesia yang ditetapkan pemilik proyek pada 3 Desember 2026. Urutan sepuluh tahap di bawah sudah **fix**. Rincian pekerjaan dan status diperbarui mengikuti keputusan serta hasil pengujian terbaru.

Rencana mencakup UC-01 sampai UC-64. Istilah 46 use case pernah disebut sebagai cakupan implementasi, tetapi daftar 46 UC tersebut belum ditetapkan dalam dokumen ini. Pemetaan 64 UC tetap dipertahankan sebagai acuan agar tidak ada kebutuhan yang terlewat.

## Cara membaca progres

- **Sudah dikerjakan** berarti ada implementasi dan bukti pengujian untuk bagian yang disebutkan.
- **Sebagian** berarti fondasi atau beberapa alur tersedia, sementara bagian lain masih perlu dicocokkan dengan skenario dan keputusan pemilik.
- **Belum dikerjakan pada tahap ini** berarti tahap tersebut masih menjadi pekerjaan lanjutan. Fitur lama atau fondasi yang sudah tersedia tetap dicatat.
- Status tahap dan status setiap use case perlu diperbarui setelah implementasi dan pengujian. Suatu halaman yang sudah tersedia belum otomatis memenuhi seluruh skenario use case.

**Posisi saat ini** adalah alur membership tahap 8 tersedia di Server dan Web. Tahap 1 dan 2 memiliki alur utama yang sudah diuji. Tahap 3 memiliki autentikasi, pembagian akses awal, dan fungsi pelanggan yang sudah ada. Kelengkapan seluruh skenario tahap 3 masih perlu diperiksa, khususnya pengelolaan akun internal dan pemulihan kata sandi.

Tahapan awal diterapkan pada **Server dan Web**. Pada 7 Desember 2026 pemilik menyetujui penyelarasan fitur Guest dan Customer ke Mobile. Seluruh Admin memakai Web. Akses Guest dan Customer di Web tetap tersedia selama persetujuan pembimbing atas pembagian akhir masih TBD. [Peta Mobile](project-docs/03-CLIENT-MOBILE/design/CUSTOMER-NAVIGATION.md)

## Urutan tahap yang ditetapkan

| Tahap | Kelompok use case | UC terkait | Progres | Alasan urutan |
| --- | --- | --- | --- | --- |
| 1 | Manajemen Produk dan Katalog | UC-09–13 | Sudah dikerjakan, ada bagian yang perlu dicocokkan dengan skenario lengkap | Produk dan varian menjadi dasar persediaan, pengadaan, dan pembelian. |
| 2 | Supplier, Pengadaan, dan Persediaan | UC-28–38 | Alur utama Server dan Web sudah dikerjakan | Stok yang dapat dipercaya dibutuhkan sebelum checkout dan pemenuhan pesanan. UC-28 dinonaktifkan sesuai keputusan terbaru. |
| 3 | Akun, Hak Akses, dan Pelanggan | UC-01–08, UC-15 | Sudah memiliki fondasi dan pembagian akses, sebagian skenario masih perlu dilengkapi | Identitas, peran, data pelanggan, dan alamat dibutuhkan dalam alur pembelian. |
| 4 | Keranjang dan Pesanan | UC-14, UC-16–19 | Edit varian, pilihan alamat, reservasi, dan ringkasan pembayaran sudah dikerjakan | Pesanan membutuhkan produk, stok, akun, dan alamat yang sudah tersedia. |
| 5 | Pembayaran melalui Payment Gateway | UC-20–23 | Mandiri Bill Payment dan QRIS lulus uji checkout, pembayaran, dan webhook pada akun Sandbox. | Gateway membutuhkan pesanan, nominal, dan status transaksi yang jelas. |
| 6 | Pemenuhan dan Pengiriman | UC-24–27 | Pengemasan, bukti pengiriman, dan konfirmasi penerimaan tersedia di Server dan Web. | Pengemasan dan pengiriman bergantung pada pesanan yang memenuhi syarat pembayaran. |
| 7 | Retur, Penukaran, dan Refund | UC-39–46 | Pengajuan, pemeriksaan, penukaran, dan refund dari retur tersedia di Server dan Web. Refund pembatalan pesanan berbayar masih lanjutan. | Retur bergantung pada pesanan, pembayaran, pengiriman, dan persediaan. |
| 8 | Membership, Poin, dan Reward | UC-52–57 | Membership gratis dan berbayar, pengaturan program, poin, dan reward tersedia di Server dan Web. | Aturan poin dan reward mengikuti hasil transaksi, pembatalan, dan refund. |
| 9 | Interaksi Pelanggan dan Promosi | UC-47–51, UC-58–61 | Draft chat, ulasan Flutter, notifikasi admin, dan broadcast Live Chat tersedia | Interaksi dan promosi memanfaatkan produk, akun, dan aktivitas transaksi. |
| 10 | Laporan | UC-62–64 | Laporan penjualan/CSV, persediaan, dan pengadaan tersedia di Web | Laporan penuh membutuhkan sumber transaksi, pengadaan, stok, dan refund yang jelas. |

## Tahap 1 — Manajemen Produk dan Katalog

**Kelompok use case**

- Pengelolaan produk — UC-12 dan UC-13.
- Katalog, pencarian, dan detail produk — UC-09, UC-10, dan UC-11.

**Sudah dikerjakan pada Server dan Web**

- Admin Gudang dan Owner dapat menambah, mengubah, dan mengarsipkan produk.
- Produk memiliki 1–5 foto. Admin dapat mengganti atau menghapus foto secara individual, dan pelanggan melihat galeri pada detail produk.
- Stok dibedakan menurut jenis lengan pendek atau panjang dan ukuran S, M, L, atau XL. Form produk menyediakan input stok awal untuk tiap kombinasi.
- Katalog dan detail memakai stok sistem. Detail produk menampilkan pilihan varian dan jumlah stoknya.
- Seeder mengisi 5 pcs per kombinasi lengan dan ukuran. Pengujian sebelumnya mencakup pembuatan produk, foto, varian, dan render Web.

**Lanjutan**

- Cocokkan pencarian, filter, detail, validasi, dan keadaan kosong dengan skenario lengkap UC-09–13.
- Mobile menampilkan galeri foto dan stok per kombinasi lengan serta ukuran.

**Hasil yang dituju** adalah produk dapat dikelola oleh peran yang berwenang dan ditemukan pelanggan dengan informasi serta stok varian yang sesuai.

## Tahap 2 — Supplier, Pengadaan, dan Persediaan

**Kelompok use case**

- Supplier — UC-28.
- Pengadaan dan penerimaan barang — UC-29–33.
- Persediaan, penyesuaian, dan pergerakan stok — UC-34–38.

**Keputusan terbaru** adalah komunikasi dengan supplier berlangsung melalui kanal eksternal. Pengelolaan data supplier UC-28 dinonaktifkan pada Server dan Web. Pengadaan baru dibuat tanpa memilih supplier. Data dan akses baca pengadaan supplier lama dipertahankan sesuai keputusan sebelumnya.

**Sudah dikerjakan pada Server dan Web**

- Admin Gudang dan Owner membuat pengadaan berdasarkan produk, lengan, ukuran, dan jumlah.
- Daftar pengadaan menyediakan status Pending, Dikonfirmasi, Diantar, dan Diterima. Admin memperbarui status berdasarkan informasi yang diterima dari supplier.
- Purchase Order tersedia untuk ditinjau di browser dan diunduh sebagai PDF dengan rincian varian dan jumlah.
- Setelah diterima, pengadaan dapat diterapkan sekali ke stok gudang. Stok sistem tersedia untuk dijual setelah disesuaikan melalui Stock Opname.
- Halaman Gudang menampilkan saldo fisik, saldo sistem, selisih, dan jumlah yang dipesan. Stock Opname mendukung penyesuaian per varian dan penyesuaian semua.
- Riwayat mutasi dan opname tersimpan. Reservasi pesanan dipertahankan saat penyesuaian stok.
- Implementasi varian, pengadaan, dan opname telah diuji pada Server dan Web. Migrasi varian juga diuji pada MariaDB sementara.

**Lanjutan**

- Cocokkan kebutuhan riwayat dan laporan dengan skenario UC-38, UC-63, dan UC-64.
- Penerapan saat ini memakai seluruh jumlah PO. Kebutuhan penerimaan parsial, jumlah aktual yang berbeda, pembatalan, dan versi PO masih perlu diputuskan jika akan dimasukkan.
- Admin Gudang memakai Web. Mobile membaca stok jual per varian dari Server.

**Hasil yang dituju** adalah jumlah stok per varian dapat ditelusuri dari pengadaan sampai tersedia untuk dijual, termasuk perbedaan stok fisik dan stok sistem.

## Tahap 3 — Akun, Hak Akses, dan Pelanggan

**Kelompok use case**

- Autentikasi dan pemulihan akun — UC-01–04.
- Profil dan alamat customer — UC-05, UC-06, dan UC-15.
- Pengguna internal, hak akses, dan data pelanggan — UC-07 dan UC-08.

**Sudah tersedia atau dikerjakan**

- Login dan logout menjadi fondasi akses. Akun admin Owner, Kasir, Gudang, dan Finance serta pembagian akses halaman sudah disiapkan.
- Gate Server membatasi akses modul sesuai peran. Login dan penolakan akses lintas peran telah diuji pada pekerjaan sebelumnya.
- Alur profil, alamat pelanggan, serta halaman pelanggan sudah tersedia dan menjadi dasar checkout.
- Alur pemulihan kata sandi saat ini memakai pertanyaan keamanan.

**Masih perlu dicocokkan dan dilengkapi**

- UC-07 pengelolaan akun internal dan hak akses staf belum memiliki aksi khusus yang mencakup fungsi utamanya menurut audit.
- Pemulihan kata sandi perlu dicocokkan dengan target verifikasi email, termasuk masa berlaku token dan sesi.
- Periksa kelengkapan UC-01–08 dan UC-15, termasuk data pelanggan, profil, alamat, validasi, dan hak akses sesuai skenario terbaru.
- Mobile menyediakan autentikasi pelanggan dan menolak masuk untuk akun internal.

**Hasil yang dituju** adalah setiap aktor dapat memakai akun dan data yang menjadi kewenangannya, dengan pengelolaan akun internal oleh Owner.

## Tahap 4 — Keranjang dan Pesanan

**Kelompok use case**

- Keranjang — UC-14.
- Checkout dan pengelolaan pesanan — UC-16–19.

**Kondisi awal** adalah keranjang, checkout, riwayat, dan sebagian alur pesanan sudah tersedia. Pemilihan varian lengan dan ukuran, reservasi stok pada alur saat ini, pengiriman, dan pelepasan stok saat kedaluwarsa sudah mendapat penyesuaian awal.

**Progres Server dan Web** mencakup edit lengan dan ukuran di keranjang, tambah dan pilih alamat tersimpan di checkout (UC-15), serta pencatatan pesanan dan reservasi stok jual saat Konfirmasi & Bayar. Halaman pembayaran menampilkan rincian pesanan tersimpan dan batas 23 jam 59 menit setelah checkout. Scheduler Server mengembalikan reservasi yang kedaluwarsa. Rincian pembatalan dan percobaan ulang di luar alur ini masih perlu diperiksa.

**Pekerjaan tahap ini**

- Cocokkan penambahan, perubahan jumlah, penghapusan, dan validasi stok per varian.
- Bentuk pesanan dengan item, harga, alamat, pengiriman, total, dan identitas yang dapat dipakai gateway.
- Tetapkan waktu reservasi saat checkout, tenggat, status pesanan dan pembayaran, serta pelepasan stok untuk pembatalan atau kedaluwarsa.
- Periksa riwayat, detail, pembatalan, percobaan ulang, dan transaksi yang sudah ada.
- Bahas dampak perubahan pesanan terhadap poin dan voucher yang sudah digunakan.

**Hasil yang dituju** adalah pesanan dan reservasi siap dipakai oleh payment gateway pada tahap 5.

## Tahap 5 — Pembayaran melalui Payment Gateway

**Kelompok use case**

- Inisiasi dan pemrosesan pembayaran — UC-20 dan UC-21.
- Penerimaan hasil dan informasi pembayaran — UC-22 dan UC-23.

**Keputusan** adalah memakai Midtrans Snap Sandbox dengan Mandiri Bill Payment dan QRIS di checkout Web. Pelanggan mulai membayar dari halaman ringkasan pesanan.

**Progres Server dan Web**

- Snap memakai kanal yang dipilih dan total pesanan yang tersimpan. Halaman pembayaran dapat membuka ulang sesi Snap yang sama.
- Server memeriksa tanda tangan dan status Midtrans sebelum mengubah pembayaran menjadi lunas. Pesanan otomatis menjadi Diproses dan menghasilkan satu notifikasi pelanggan.
- Finance membaca hasil pembayaran. Gudang melanjutkan pemenuhan setelah pesanan lunas. Data pembayaran manual tersedia untuk transaksi lama dan client yang masih memakainya.
- Tenggat tetap 23 jam 59 menit sejak checkout. Scheduler memeriksa transaksi Midtrans sebelum melepas stok. Pembayaran yang terkonfirmasi setelah tenggat atau setelah pelepasan stok ditandai untuk peninjauan.

**Hasil pengujian Sandbox pada 4 Desember 2026.** Checkout Web dan simulator resmi Midtrans berhasil untuk kedua metode. Webhook settlement mengubah pesanan menjadi Diproses dan menghasilkan satu notifikasi pelanggan per pesanan, termasuk saat webhook dikirim ulang. Hak akses Finance dan Kasir serta reservasi stok ikut terverifikasi. [Catatan validasi](project-docs/00-GLOBAL/VALIDASI.md#midtrans-sandbox-4-desember-2026)

**Webhook lokal pada 5 Desember 2026.** Server mengirim URL tunnel HTTPS ke Midtrans saat membuat sesi Snap baru. Pembayaran Mandiri di Sandbox berhasil mengubah pesanan menjadi Diproses melalui webhook pada database uji terpisah. Penggunaan harian membutuhkan Server, proxy webhook, dan tunnel aktif. [Konfigurasi Sandbox](Motifnesia-Server/README.md#midtrans-sandbox)

Skenario kedaluwarsa dan pembayaran terlambat telah diuji dengan respons simulasi pada tes Server. Pembayaran dengan uang asli ditunda sampai pemilik proyek mengambil keputusan setelah bimbingan.

UC-21 berlangsung pada sistem gateway. UC-22 merupakan komunikasi dari gateway ke Server. Keduanya dapat dipenuhi melalui integrasi tanpa halaman admin khusus.

**Hasil yang dituju** adalah hasil pembayaran yang dapat dipercaya menjadi dasar pemenuhan pesanan dan laporan.

## Tahap 6 — Pemenuhan dan Pengiriman

**Kelompok use case**

- Penyiapan dan pengiriman pesanan — UC-24 dan UC-25.
- Pelacakan dan konfirmasi penerimaan — UC-26 dan UC-27.

**Progres Server dan Web**

- Admin Gudang mengemas pesanan lunas, menyimpan atau mengedit bukti pengiriman, serta mencatat penyerahan paket dan kabar tiba dari ekspedisi. Foto wajib saat unggah pertama dan resi dapat dilengkapi kemudian.
- Pengurangan stok fisik dan penyelesaian reservasi terjadi saat Gudang menandai paket dikirim. Riwayat status dan notifikasi pelanggan dibuat satu kali untuk setiap perubahan status.
- Pelanggan melihat progres dan bukti pengiriman di Detail Pesanan. Pelanggan bisa menandai paket tiba atau mengonfirmasi penerimaan setelah Gudang mencatat Sampai. Kolom Konfirmasi Pelanggan mengikuti waktu konfirmasi dari pelanggan.

**Hasil yang dituju** adalah pesanan dapat ditelusuri dari siap diproses sampai diterima pelanggan.

## Tahap 7 — Retur, Penukaran, dan Refund

**Kelompok use case**

- Pengajuan dan pemantauan retur — UC-39 dan UC-40.
- Penanganan retur dan penukaran — UC-41–44.
- Pengembalian dana dan pemantauan statusnya — UC-45 dan UC-46.

**Progres Server dan Web**

- Pelanggan mengajukan retur dari Riwayat Pembelian dalam tiga hari setelah konfirmasi penerimaan, menambahkan 1–3 foto, dan memantau proses di Retur Saya.
- Saat Kasir menyetujui retur, Server mengecek stok pada produk, jenis lengan, dan ukuran yang sama. Stok yang mencukupi langsung dicadangkan. Jika stok kurang, persetujuan langsung membuka pilihan produk lain dengan harga per item yang sama atau refund di Retur Saya. Jika alternatif seharga kosong, pelanggan bisa memilih refund.
- Gudang mencatat jumlah dan kondisi barang setelah pelanggan mengunggah foto paket retur. Barang dengan varian sesuai dan kondisi layak jual dapat dikembalikan ke stok. Gudang mencatat pengiriman pengganti dan stok fisik berkurang satu kali.
- Finance mencatat transfer setelah pemeriksaan Gudang. Pelanggan melihat status, nominal, referensi, dan foto bukti di Retur Saya. Poin pembelian yang pernah diberikan dikoreksi secara proporsional hingga batas saldo yang tersedia.
- Refund dari pembatalan pesanan berbayar, kebijakan voucher dan ongkos retur masih terbuka. Mobile memakai alur retur yang tersedia pada Server.

[Kontrak API retur](Motifnesia-Server/API-V1.md#retur-penukaran-dan-refund) · [Bukti pengujian](project-docs/00-GLOBAL/VALIDASI.md#tahap-7-retur-penukaran-dan-refund-5-desember-2026)

## Tahap 8 — Membership, Poin, dan Reward

**Kelompok use case**

- Membership customer dan penukaran reward — UC-52–54.
- Pengelolaan program, reward, dan poin — UC-55–57.

**Progres Server dan Web**

- Customer bisa mendaftar gratis untuk masuk ke level Bronze, Silver, atau Gold sesuai total belanja. Paket Premium tersedia dengan harga awal Rp29.000 untuk 30 hari dan tambahan diskon 2%. Paket diaktifkan setelah pembayaran diverifikasi Midtrans Sandbox. Customer dapat memperpanjang secara manual.
- Kasir dan Owner dapat mengatur level gratis, menambah atau memperbarui paket, mengelola reward, dan mencatat penyesuaian poin beserta riwayatnya.
- Poin dasar awal adalah 1 per Rp10.000 belanja bersih produk setelah diskon, dikali pengali level dan dibulatkan ke bawah. Poin tidak kedaluwarsa. Voucher baru berlaku 30 hari secara default dan dapat dipakai bersama diskon membership.
- Voucher yang dipakai untuk pesanan berstatus kedaluwarsa, dibatalkan oleh Midtrans, atau direfund penuh dikembalikan. Refund parsial mengoreksi poin tanpa mengaktifkan kembali voucher yang sudah dipakai untuk item lain dalam pesanan.
- Refund dari pembatalan pesanan berbayar tetap tercatat di tahap 7. Antarmuka paket dan pengaturan baru dapat digunakan di Web.

[Kontrak API membership](Motifnesia-Server/API-V1.md#program-membership-paket-dan-voucher)

## Tahap 9 — Interaksi Pelanggan dan Promosi

**Kelompok use case**

- Live Chat — UC-47.
- Favorit dan ulasan produk — UC-48–51.
- Notifikasi — UC-58 dan UC-59.
- Konten dan broadcast promosi — UC-60 dan UC-61.

**AS-IMPLEMENTED, 8 Desember 2026**

- Tombol Tanya Admin di Web dan Flutter langsung membuka Live Chat dengan draft foto, nama, SKU, dan harga katalog. Server menyimpan lampiran dan pesan opsional setelah pelanggan memilih Kirim. Chat tetap tersedia di riwayat setelah ditutup dan mengambil pesan baru tiap tiga detik.
- Form ulasan Flutter menampilkan lima ikon bintang dalam dialog tengah. Tema Flutter memakai navbar mengambang, form dan dialog yang konsisten, serta animasi singkat untuk interaksi.
- Admin memiliki kotak masuk per akun. Pembayaran berhasil diberitakan ke seluruh peran admin. Kasir menerima hasil pemeriksaan paket retur, Gudang menerima bukti kirim, dan Finance menerima tugas refund.
- Kasir dan Owner melihat pratinjau promo sebelum mengirim ke percakapan seluruh Customer. Riwayat mencatat jumlah pesan yang tersimpan.

[Kontrak chat dan broadcast](Motifnesia-Server/API-V1.md#live-chat-dan-broadcast) · [Notifikasi admin](Motifnesia-Server/API-V1.md#notifikasi-admin) · [Gap skenario](project-docs/00-GLOBAL/GAP-ANALYSIS.md)

## Tahap 10 — Laporan

**Kelompok use case**

- Laporan penjualan — UC-62.
- Laporan persediaan — UC-63.
- Laporan pengadaan — UC-64.

**AS-IMPLEMENTED, 8 Desember 2026**

- Finance dan Owner memilih periode WIB untuk penjualan serta CSV. Pembayaran masuk pada waktu berhasil dan refund tercatat pada tanggal transfer, termasuk refund untuk pesanan yang dibayar pada periode lain.
- Gudang dan Owner melihat saldo aktif, stok rendah, stok masuk/keluar, opname dan hasil pemeriksaan retur. Hanya unit retur yang dicatat layak jual menambah stok fisik dan stok jual.
- Laporan pengadaan menampilkan PO, supplier bila tercatat, status, jumlah dipesan, masuk gudang dan sisa. Biaya per unit opsional pada baris PO. Jumlah penerimaan mengikuti mutasi yang tersimpan dan penerapan stok saat ini masih satu kali per PO.

[Kontrak laporan](Motifnesia-Server/API-V1.md#laporan-admin)

## Hubungan antar tahap dan payment gateway

1. Tahap 1–2 menetapkan produk, harga, varian, dan saldo stok.
2. Tahap 3 menyediakan identitas, peran, data pelanggan, dan alamat.
3. Tahap 4 membentuk pesanan, nominal, reservasi, status, tenggat, dan pembatalan yang akan dipakai gateway.
4. Tahap 5 mengintegrasikan gateway serta menangani hasil pembayaran.
5. Tahap 6–8 menghubungkan hasil transaksi dengan pengiriman, retur, refund, dan poin.
6. Tahap 10 memakai hasil transaksi dan mutasi yang sudah terbentuk sebagai sumber laporan.

Midtrans Snap dipakai pada tahap 5. Aktivasi production dan tindak lanjut transaksi yang memerlukan peninjauan dibahas sesuai kebutuhan operasional. Implementasi memakai tenggat 23 jam 59 menit setelah checkout dan memisahkan status pembayaran dari status pesanan.

## Rujukan dan pembaruan

- [Skenario 64 use case](project-docs/00-GLOBAL/USE-CASE-SCENARIOS.md)
- [Matriks keterlacakan](project-docs/00-GLOBAL/TRACEABILITY-MATRIX.md)
- [Gap implementasi](project-docs/00-GLOBAL/GAP-ANALYSIS.md)
- [Keputusan pemilik dan pertanyaan terbuka](project-docs/00-GLOBAL/DECISION-LOG.md)
- [Bukti pengujian sebelumnya](project-docs/00-GLOBAL/VALIDASI.md)
- [Proses bisnis target](<project-docs/00-GLOBAL/references/PERANCANGAN FINAL PROSES BISNIS TO-BE MOTIFNESIA.md>)

Catatan validasi di atas merujuk hasil pengujian sebelumnya. Saat memulai pekerjaan tahap berikutnya, periksa kembali kondisi kode, keputusan terbaru, dan hasil pengujian yang relevan, lalu perbarui progres pada dokumen ini.

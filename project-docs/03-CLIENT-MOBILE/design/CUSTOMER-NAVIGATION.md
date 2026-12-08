# Navigasi Guest dan Customer Mobile

**TARGET dan AS-IMPLEMENTED, 7 Desember 2026.** Mobile menyediakan fitur Guest dan Customer dengan navigasi untuk layar ponsel. Web menjadi acuan pada masa transisi sampai pembimbing menyetujui pembagian akhir cakupan. Aksi Admin berjalan melalui Web.

| Titik masuk | Tujuan | Akses |
| --- | --- | --- |
| Beranda | Katalog, pencarian dengan saran, filter, detail, galeri, panduan ukuran, dan ulasan | Guest dan Customer |
| Detail produk | Tambah ke keranjang, favorit, dan Tanya Admin | Customer. Guest dapat masuk dan kembali ke produk beserta pilihan variannya |
| Favorit | Buka produk, pilih varian untuk belanja, hapus dari daftar | Customer |
| Keranjang | Pilih produk, ubah jumlah serta varian lengan dan ukuran, lanjut ke checkout | Customer |
| Checkout | Pilih atau tambah alamat, lihat item dan diskon, pilih pengiriman, voucher, Mandiri Bill Payment atau QRIS, lalu Konfirmasi & Bayar | Customer |
| Pembayaran | Tenggat, rincian item, Snap Sandbox, cek status, dan detail pesanan | Customer pemilik |
| Pesanan → Pembelian | Daftar per nomor pesanan, lanjut bayar, rincian shipment, konfirmasi penerimaan, ulasan, dan pengajuan retur | Customer pemilik |
| Pesanan → Retur Saya | Daftar dan detail, bukti 1–3 foto, pilihan penukaran atau refund, bukti kurir, resi pengganti, dan bukti transfer sesuai tahap | Customer pemilik |
| Akun Guest | Masuk, daftar akun, reset sandi, dan ganti tema | Guest |
| Akun Customer | Ubah profil, kelola alamat, membership, chat, tema, dan keluar | Customer |
| Akun → Membership | Pendaftaran gratis, tier, saldo poin, riwayat, penukaran reward, voucher, beli atau perpanjang paket, dan pembayaran paket | Customer |
| Lonceng di tab utama | Daftar notifikasi, tanda dibaca, dan tautan ke fitur terkait | Customer |

Lima tab tampil pada halaman utama. Detail dan formulir memakai tombol kembali. Server memverifikasi kepemilikan pesanan, retur, dan bukti. Snap menampilkan kanal yang dipilih dan Server mengonfirmasi status. Halaman Mobile memperbarui status saat kembali dari browser atau ketika pelanggan memilih **Cek status**.

Cakupan menyentuh katalog dan varian, autentikasi, belanja, pembayaran, pengiriman, retur, live chat, ulasan, membership, dan notifikasi pada [matriks UC/KF](../../00-GLOBAL/TRACEABILITY-MATRIX.md). Kontrak tambahan tercatat pada [API v1](../../../Motifnesia-Server/API-V1.md).

## Polesan UI, 8 Desember 2026

- Lima tab utama berada di navbar dengan jarak dari tepi dan area gestur. Form login, daftar, dan reset memakai komponen input yang sama dan bisa digulir saat keyboard terbuka.
- Tanya Admin membuka `/chat?product_id={id}` dengan draft foto, nama, SKU dan harga katalog. Pelanggan bisa menambah komentar beberapa baris atau mengirim lampiran saja. Setelah dikirim, pesan tampil di percakapan. Promo dari Kasir atau Owner juga muncul di chat.
- Ulasan pada Detail Pesanan memakai dialog tengah berisi lima ikon bintang, komentar opsional, dan tombol Kirim ulasan. Form alamat, filter, dan panduan ukuran juga memakai dialog tengah.

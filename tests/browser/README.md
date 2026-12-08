# Tes browser Motifnesia

Jalankan dari folder `Motifnesia` dengan PHP, Node.js 18 atau lebih baru, Google Chrome, dan aset client yang sudah dibangun.

```bash
node tests/browser/run.mjs
```

Gunakan `MOTIFNESIA_CHROME` bila executable Chrome berada di lokasi lain. Suite memakai dua port loopback yang tersedia, profil Chrome baru, SQLite sementara, dan mailer `array`. Tes mencakup login per peran, perubahan varian keranjang, penambahan alamat checkout, pilihan Mandiri Bill Payment dan QRIS, reservasi stok, kunci perubahan status sebelum pembayaran, dan render katalog Web pada viewport ponsel. Suite browser berjalan dengan konfigurasi Midtrans kosong. Tes Server memakai respons Midtrans simulasi untuk menguji transaksi dan notifikasi.

Alur pengiriman memakai pesanan uji yang ditandai lunas. Browser memeriksa pengemasan oleh Gudang, unggah foto, edit resi, perubahan stok saat pengiriman, akses baca Kasir, serta konfirmasi pelanggan setelah Gudang mencatat Sampai.

Tambahkan `--procurement-only` untuk menguji alur Gudang. Tes membuat pengadaan tanpa Supplier, membuka review PDF di tab baru, mengunduh PO dari daftar, memperbarui status, menerapkan stok gudang, lalu menyesuaikan semua varian yang berselisih. Dua jenis lengan untuk ukuran yang sama memiliki qty terpisah di PO dan di gudang. PDF dan screenshot tersimpan dalam folder sementara yang dicetak setelah tes.

Tahap 7 menguji pengajuan retur dengan dua foto, navigasi dan zoom galeri, reservasi pengganti, bukti paket retur, pemeriksaan Gudang, dan nomor resi pengganti. Jalur refund memakai produk tanpa stok untuk menguji pencatatan bukti oleh Finance dan pembacaan bukti pada akun pelanggan.

Tahap 9–10 menguji draft lampiran produk sampai muncul di chat admin, balasan, pratinjau dan pengiriman promo ke Live Chat, notifikasi berdasarkan peran, laporan gudang, dan CSV penjualan dengan refund pada periode transfer.

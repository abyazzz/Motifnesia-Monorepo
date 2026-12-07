# Class Diagram Server

## CURRENT / AS-IMPLEMENTED

Inventaris mencakup 101 class dalam `app/`, termasuk 41 Controller, 37 model, 7 service, 4 Form Request, 2 middleware, 4 observer, 4 class Support, 1 provider dan 1 command. Diagram dikelompokkan agar method terbaca. Untuk signature lengkap, cakupan route, dependensi lintas diagram dan sumber bukti, gunakan inventaris. [Draw.io](current.drawio) · [Controller](CONTROLLERS-CURRENT.md) · [Model dan pendukung](PENDUKUNG-CURRENT.md)

[current-all.mmd](current-all.mmd) menggabungkan seluruh `current-01`–`current-20` menjadi satu skrip yang dapat disalin ke Mermaid Live. Diagram memuat 106 node unik (101 class aplikasi dan 5 class framework), 374 method dan 268 relasi unik yang sudah tercatat pada diagram sumber. Class dengan nama pendek sama dibedakan memakai namespace. Seperti diagram sumber, ini bukan daftar seluruh atribut, trait, return type, dan dependensi; ukuran diagram juga dapat menyulitkan pembacaan. Gunakan file terpisah di bawah untuk melihat detail per kelompok.

| Mermaid | Bagian | Class utama | Method |
| --- | --- | --- | --- |
| [current-01.mmd](current-01.mmd) | Pendukung · Console | 1 | 1 |
| [current-02.mmd](current-02.mmd) | Controller Admin Commerce | 11 | 56 |
| [current-03.mmd](current-03.mmd) | Controller Admin Warehouse | 4 | 18 |
| [current-04.mmd](current-04.mmd) | Controller Api | 6 | 37 |
| [current-05.mmd](current-05.mmd) | Controller Auth | 1 | 2 |
| [current-06.mmd](current-06.mmd) | Controller Controllers | 2 | 5 |
| [current-07.mmd](current-07.mmd) | Controller Customer Experience | 9 | 38 |
| [current-08.mmd](current-08.mmd) | Controller Customer Orders | 7 | 28 |
| [current-09.mmd](current-09.mmd) | Controller Supplier | 1 | 4 |
| [current-10.mmd](current-10.mmd) | Pendukung · Middleware | 2 | 5 |
| [current-11.mmd](current-11.mmd) | Pendukung · Requests | 4 | 16 |
| [current-12.mmd](current-12.mmd) | Model · Akun dan katalog | 11 | 33 |
| [current-13.mmd](current-13.mmd) | Model · Membership dan komunikasi | 6 | 18 |
| [current-14.mmd](current-14.mmd) | Model · Pesanan, pembayaran dan retur | 11 | 36 |
| [current-15.mmd](current-15.mmd) | Model · Model tanpa tabel dari migration | 3 | 6 |
| [current-16.mmd](current-16.mmd) | Model · Persediaan dan pengadaan | 6 | 19 |
| [current-17.mmd](current-17.mmd) | Pendukung · Observers | 4 | 7 |
| [current-18.mmd](current-18.mmd) | Pendukung · Providers | 1 | 2 |
| [current-19.mmd](current-19.mmd) | Pendukung · Services | 7 | 33 |
| [current-20.mmd](current-20.mmd) | Pendukung · Support | 4 | 10 |

## TARGET / PROPOSED

[current-all-manusiawi.mmd](current-all-manusiawi.mmd) adalah diagram **TARGET / PROPOSED** yang diringkas untuk Mermaid Live, meskipun nama filenya diawali `current` sesuai permintaan pemilik. Diagram ini memuat 25 class dan 78 method konseptual. Nama, atribut, method, dan kardinalitas adalah representasi ringkas yang perlu review, bukan bukti bahwa semuanya sudah ada di Server atau harus diimplementasikan pada class yang tergambar. Nama class yang juga ada di CURRENT dipakai sebagai titik acuan, bukan jaminan atribut atau method target sudah tersedia.

| UC target | Bagian yang ditunjukkan dalam diagram ringkas |
| --- | --- |
| UC-01–08 | `User`: autentikasi, profil, pengguna, dan Customer. Reset mengikuti alur email target. |
| UC-09–15 | `Produk`, `ProductSizeStock`, `ShoppingCard`, `UserAddress`. |
| UC-16–19 | `Order`, `OrderItem`, `StockReservation`, `PointTransaction`, `Refund`. |
| UC-20–23 | `PaymentAttempt`: integrasi dan hasil gateway; proses pembayaran UC-21 berlangsung di sistem eksternal. |
| UC-24–27 | `Shipment`: pengemasan, resi manual, informasi dan penerimaan. |
| UC-28–33 | `Supplier`, `StockProcurement`, `StockProcurementItem`, `ProcurementReceipt`: PO dan penerimaan aktual. |
| UC-34–38 | `ProductSizeStock`, `StockMovement`: persediaan, mutasi, opname dan penyesuaian. |
| UC-39–46 | `ProductReturn`, `Refund`, `StockMovement`, `PointTransaction`: retur, penukaran dan refund manual. |
| UC-47–51 | `Chat`, hubungan favorit `User`–`Produk`, `OrderReview`. |
| UC-52–57 | `User`, `MembershipReward`, `PointTransaction`, `UserRewardRedemption`. |
| UC-58–61 | `Notification`, `Promotion`: notifikasi, konten dan broadcast. |
| UC-62–64 | `ReportService`, dengan sumber order, refund, stok dan pengadaan. |

Tabel tersebut adalah keterlacakan tingkat ringkasan, **bukan** bukti bahwa setiap alternatif skenario sudah tergambar atau terimplementasi. Pengelolaan akun dan program, penghitungan fisik, rincian item penerimaan, isi chat, penerima broadcast, audit, serta orkestrasi service disederhanakan; rancangan detail tetap diperlukan. Relasi refund ke order dan retur opsional pada diagram adalah opsi konseptual untuk mendukung kedua jalur, **bukan penyelesaian skema O-10**. Jumlah paket pengiriman, pembatasan ulasan dan retur per item, dan kardinalitas lain menunggu review; jangan gunakan multiplicity usulan sebagai constraint database final. Detail aturan, alternatif, dan konflik tetap mengikuti [skenario UC](../../../00-GLOBAL/USE-CASE-SCENARIOS.md), [audit](AUDIT-USE-CASE.md), dan [log keputusan](../../../00-GLOBAL/DECISION-LOG.md).

Ada 22 class usulan dari gap Use Case. Ini adalah **delta usulan**, bukan diagram lengkap seluruh class target; baca bersama diagram CURRENT dan [audit 64 UC](AUDIT-USE-CASE.md). Pilihan menambah class atau memperluas modul yang ada harus diputuskan bersama tim. [Tanggung jawab dan metode usulan](TARGET-DESIGN.md)

| Mermaid | Bagian | Class utama PROPOSED |
| --- | --- | --- |
| [target-01.mmd](target-01.mmd) | Akun, ulasan dan komunikasi | 6 |
| [target-02.mmd](target-02.mmd) | Pesanan, pembayaran dan pengiriman | 6 |
| [target-03.mmd](target-03.mmd) | Pengadaan, purnajual dan laporan | 6 |
| [target-04.mmd](target-04.mmd) | Pelanggan, pembatalan, persediaan dan chat | 4 |

`target-03` dan `target-04` mengulang beberapa class dari diagram lain sebagai konteks; jumlah di atas menghitung class utama unik. [Draw.io target](target.drawio) adalah snapshot sebelum audit ini dan **belum memuat perubahan Mermaid**, termasuk target-04; gunakan Mermaid sebagai acuan revisi. Diagram CURRENT menampilkan relasi waris, dependensi yang dapat dilacak, dan relasi model yang terlihat dalam scope diagram. Inventaris adalah daftar lengkap metode.

[Baseline teknis Phase 3](../../analysis/PHASE-3-TECHNICAL-BASELINE.md) menjelaskan status, keputusan TBD dan cakupan pemeriksaan.

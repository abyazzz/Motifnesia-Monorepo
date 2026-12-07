import 'package:flutter/material.dart';
import 'package:motifnesia_mobile/core/api/api_contract.dart';
import 'package:motifnesia_mobile/shared/layouts/api_page.dart';
import 'package:motifnesia_mobile/shared/widgets/layout_blocks.dart';
import 'package:motifnesia_mobile/shared/widgets/metrics.dart';

class PackingPage extends ApiPage {
  const PackingPage(super.arguments, {super.key});

  @override
  ApiPageState<PackingPage> createState() => _PackingPageState();
}

class _PackingPageState extends ApiPageState<PackingPage> {
  @override
  String get apiPath => '/admin/order-status';

  @override
  Widget buildContent() {
    final packingOrders = records(data['orders']).where((order) {
      final status = asMap(order['deliveryStatus'])['nama_status'];
      return order['payment_status'] == 'verified' &&
          (status == 'Diproses' || status == 'Dikemas');
    }).toList();

    return StackGroup([
      const Text(
        'Daftar barang untuk disiapkan. Pencatatan pengemasan dari akun Gudang belum tersedia.',
      ),
      if (packingOrders.isEmpty)
        emptyMessage('Belum ada pesanan dalam antrean pengemasan.'),
      for (final order in packingOrders)
        Block(
          child: StackGroup([
            PageHeading(
              text(order['order_number'], 'Pesanan #${idOf(order)}'),
              subtitle: text(asMap(order['deliveryStatus'])['nama_status']),
            ),
            for (final item in records(order['orderItems']))
              detailLine(
                [
                  text(item['nama_produk'], 'Produk'),
                  if (text(item['ukuran']).isNotEmpty) text(item['ukuran']),
                ].join(' · '),
                '${whole(item['qty'])} pcs',
              ),
          ]),
        ),
    ]);
  }
}

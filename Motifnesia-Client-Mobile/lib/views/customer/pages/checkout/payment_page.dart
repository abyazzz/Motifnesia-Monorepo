import 'package:flutter/material.dart';
import 'package:motifnesia_mobile/app/routes/navigation.dart';
import 'package:motifnesia_mobile/core/api/api_contract.dart';
import 'package:motifnesia_mobile/shared/layouts/api_page.dart';
import 'package:motifnesia_mobile/shared/widgets/layout_blocks.dart';
import 'package:motifnesia_mobile/shared/widgets/metrics.dart';
import 'package:motifnesia_mobile/views/customer/components/payment_deadline.dart';
import 'package:motifnesia_mobile/views/customer/components/snap_payment.dart';
import 'package:motifnesia_mobile/views/customer/components/variant.dart';

class PaymentPage extends ApiPage {
  const PaymentPage(super.arguments, {super.key});

  @override
  ApiPageState<PaymentPage> createState() => _PaymentPageState();
}

class _PaymentPageState extends ApiPageState<PaymentPage>
    with SnapPayment<PaymentPage> {
  @override
  Future<void> checkStatus() async {
    final order = asMap(data['paymentOrder']);
    if (busy || order['status'] != 'pending') return;
    if (truth(asMap(data['midtrans'])['started']) || snapUrl != null) {
      await action(
        '/payment/midtrans/status',
        fields: {'order_id': order['id']},
      );
    } else {
      await reload();
    }
  }

  @override
  Widget buildContent() {
    final order = asMap(data['paymentOrder']);
    final checkout = asMap(data['checkoutData']);
    final method = asMap(checkout['metode_pembayaran']);
    final midtrans = asMap(data['midtrans']);
    final pending = order['status'] == 'pending';
    return StackGroup([
      Block(
        child: StackGroup([
          PageHeading(
            text(order['number'], 'Pesanan'),
            subtitle: paymentLabel(order['status']),
          ),
          detailLine('Metode', method['nama']),
          if (pending)
            PaymentDeadline(
              text(data['paymentDeadline']),
              onElapsed: checkStatus,
            ),
          for (final item in records(order['items']))
            detailLine(
              '${productName(item)}\n${variantLabel(item)} · ×${item['qty']}',
              money(item['subtotal']),
            ),
          const Divider(),
          detailLine('Subtotal produk', money(checkout['subtotal_produk'])),
          detailLine('Ongkos kirim', money(checkout['total_ongkir'])),
          if (number(checkout['membership_tier_discount']) > 0)
            detailLine(
              'Diskon member',
              money(-number(checkout['membership_tier_discount'])),
            ),
          if (number(checkout['voucher_discount']) > 0)
            detailLine('Voucher', money(-number(checkout['voucher_discount']))),
          detailLine('Total pembayaran', money(checkout['total_bayar'])),
        ]),
      ),
      if (pending &&
          truth(midtrans['canStart']) &&
          text(midtrans['clientKey']).isNotEmpty)
        snapButton(
          '/payment/midtrans/start',
          fields: {'order_id': order['id']},
        ),
      if (snapUrl != null && pending)
        const Text(
          'Selesaikan pembayaran di Midtrans, lalu kembali ke Motifnesia.',
        ),
      if (pending &&
          midtrans.isNotEmpty &&
          truth(midtrans['canStart']) &&
          text(midtrans['clientKey']).isEmpty)
        const Text('Midtrans Sandbox belum tersedia. Coba lagi nanti.'),
      if (pending && midtrans.isEmpty)
        const Text(
          'Pembayaran ini dibuat dengan metode lama. Hubungi admin melalui Chat.',
        ),
      if (pending)
        OutlinedButton(
          onPressed: busy ? null : checkStatus,
          child: const Text('Cek status'),
        ),
      FilledButton.tonal(
        onPressed: () => openPage(context, '/orders/${idOf(order)}'),
        child: const Text('Lihat pesanan'),
      ),
    ]);
  }
}

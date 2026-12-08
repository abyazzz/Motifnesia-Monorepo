import 'package:flutter/material.dart';
import 'package:motifnesia_mobile/app/routes/navigation.dart';
import 'package:motifnesia_mobile/core/api/api_contract.dart';
import 'package:motifnesia_mobile/shared/layouts/api_page.dart';
import 'package:motifnesia_mobile/shared/widgets/layout_blocks.dart';
import 'package:motifnesia_mobile/shared/widgets/metrics.dart';
import 'package:motifnesia_mobile/views/customer/components/payment_deadline.dart';
import 'package:motifnesia_mobile/views/customer/components/snap_payment.dart';

class MembershipPaymentPage extends ApiPage {
  const MembershipPaymentPage(super.arguments, {super.key});

  @override
  ApiPageState<MembershipPaymentPage> createState() =>
      _MembershipPaymentPageState();
}

class _MembershipPaymentPageState extends ApiPageState<MembershipPaymentPage>
    with SnapPayment<MembershipPaymentPage> {
  @override
  Future<void> checkStatus() async {
    if (busy || asMap(data['purchase'])['payment_status'] != 'pending') return;
    await action('$path/refresh');
  }

  @override
  Widget buildContent() {
    final purchase = asMap(data['purchase']);
    final pending = purchase['payment_status'] == 'pending';
    final deadline = text(purchase['payment_deadline_at']);
    return StackGroup([
      Block(
        child: StackGroup([
          PageHeading(
            text(purchase['plan_name'], 'Membership'),
            subtitle: paymentLabel(purchase['payment_status']),
          ),
          detailLine('Nomor pembayaran', purchase['order_number']),
          detailLine(
            'Metode',
            purchase['midtrans_channel'] == 'other_qris'
                ? 'QRIS'
                : 'Mandiri Bill Payment',
          ),
          detailLine('Masa aktif', '${purchase['duration_days']} hari'),
          detailLine('Total pembayaran', money(purchase['total_bayar'])),
          if (pending) PaymentDeadline(deadline, onElapsed: checkStatus),
        ]),
      ),
      if (pending &&
          truth(data['gatewayReady']) &&
          DateTime.tryParse(deadline)?.isAfter(DateTime.now()) == true)
        snapButton('$path/start'),
      if (snapUrl != null && pending)
        const Text(
          'Selesaikan pembayaran di Midtrans, lalu kembali ke Motifnesia.',
        ),
      if (pending && !truth(data['gatewayReady']))
        const Text('Midtrans Sandbox belum tersedia. Coba lagi nanti.'),
      if (pending)
        OutlinedButton(
          onPressed: busy ? null : checkStatus,
          child: const Text('Cek status'),
        ),
      FilledButton.tonal(
        onPressed: () {
          final navigator = Navigator.of(context);
          if (navigator.canPop()) {
            navigator.pop();
          } else {
            replaceStack(context, '/membership');
          }
        },
        child: const Text('Kembali ke membership'),
      ),
    ]);
  }
}

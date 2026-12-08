import 'dart:async';
import 'package:flutter/material.dart';

class PaymentDeadline extends StatefulWidget {
  const PaymentDeadline(this.deadline, {super.key, this.onElapsed});
  final String deadline;
  final VoidCallback? onElapsed;

  @override
  State<PaymentDeadline> createState() => _PaymentDeadlineState();
}

class _PaymentDeadlineState extends State<PaymentDeadline> {
  Timer? timer;
  @override
  void initState() {
    super.initState();
    final deadline = DateTime.tryParse(widget.deadline);
    if (deadline != null && deadline.isAfter(DateTime.now())) {
      timer = Timer.periodic(const Duration(seconds: 1), (tick) {
        setState(() {});
        if (!deadline.isAfter(DateTime.now())) {
          tick.cancel();
          widget.onElapsed?.call();
        }
      });
    }
  }

  @override
  void dispose() {
    timer?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final deadline = DateTime.tryParse(widget.deadline);
    if (deadline == null) return const SizedBox.shrink();
    final remaining = deadline.difference(DateTime.now());
    if (remaining <= Duration.zero)
      return const Text('Batas waktu pembayaran telah lewat.');
    return Text(
      'Waktu tersisa ${remaining.inHours} jam ${remaining.inMinutes % 60} menit ${remaining.inSeconds % 60} detik',
    );
  }
}

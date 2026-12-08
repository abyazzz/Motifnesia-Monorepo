import 'package:flutter/material.dart';
import 'package:motifnesia_mobile/app/routes/navigation.dart';
import 'package:motifnesia_mobile/core/api/api_contract.dart';
import 'package:motifnesia_mobile/core/api/motifnesia_api.dart';
import 'package:motifnesia_mobile/shared/forms/form_view.dart';
import 'package:motifnesia_mobile/shared/layouts/api_page.dart';
import 'package:motifnesia_mobile/shared/widgets/action_controls.dart';
import 'package:motifnesia_mobile/shared/widgets/layout_blocks.dart';
import 'package:motifnesia_mobile/shared/widgets/metrics.dart';
import 'package:motifnesia_mobile/views/customer/components/variant.dart';

class OrderReceiptPage extends ApiPage {
  const OrderReceiptPage(super.arguments, {super.key});

  @override
  ApiPageState<OrderReceiptPage> createState() => _OrderReceiptPageState();
}

class _OrderReceiptPageState extends ApiPageState<OrderReceiptPage> {
  @override
  String get apiPath => '/orders/${uri.pathSegments.last}';

  @override
  Widget buildContent() {
    final order = asMap(data['order']);
    final shipment = asMap(order['shipment']);
    final status = text(order['payment_status']);
    final milestones = records(order['statusHistory']);
    final actions = {
      for (final item in records(data['itemActions']))
        text(item['order_item_id']): item,
    };
    return StackGroup([
      Block(
        child: StackGroup([
          PageHeading(
            text(order['order_number'], 'Pesanan'),
            subtitle: paymentLabel(status),
          ),
          detailLine(
            'Status pengiriman',
            asMap(order['deliveryStatus'])['nama_status'],
          ),
          detailLine('Total pembayaran', money(order['total_bayar'])),
          detailLine('Alamat', order['alamat']),
          if (status == 'pending' && text(order['midtrans_channel']).isNotEmpty)
            FilledButton(
              onPressed: () =>
                  openPage(context, '/payment?order=${idOf(order)}'),
              child: const Text('Lanjut bayar'),
            ),
        ]),
      ),
      for (final item in records(order['orderItems']))
        Block(
          child: StackGroup([
            PageHeading(
              productName(item),
              subtitle: '${variantLabel(item)} · ×${item['qty']}',
            ),
            detailLine('Subtotal', money(item['subtotal'])),
            _itemActions(actions[idOf(item)] ?? {}),
          ]),
        ),
      if (status == 'verified')
        Block(
          child: StackGroup([
            const PageHeading('Progres pengiriman'),
            for (final milestone in milestones)
              detailLine(
                text(
                  asMap(milestone['deliveryStatus'])['nama_status'],
                  'Status diperbarui',
                ),
                dateTimeWib(milestone['changed_at']),
              ),
            detailLine(
              'Penerimaan',
              text(order['customer_confirmed_at']).isEmpty
                  ? 'Belum dikonfirmasi'
                  : 'Sudah dikonfirmasi',
            ),
            if (truth(data['canConfirmReceipt']))
              FilledButton(
                onPressed: busy
                    ? null
                    : () => confirm(
                        'Konfirmasi barang sudah diterima?',
                        '/orders/${idOf(order)}/confirm-arrived',
                      ),
                child: const Text('Pesanan sudah diterima'),
              ),
          ]),
        ),
      if (shipment.isNotEmpty)
        Block(
          child: StackGroup([
            const PageHeading('Bukti pengiriman'),
            for (final entry in const {
              'recipient_name': 'Penerima',
              'recipient_phone': 'Nomor HP',
              'carrier': 'Ekspedisi',
              'service': 'Layanan',
              'tracking_number': 'Nomor resi',
              'address': 'Alamat',
              'notes': 'Catatan',
            }.entries)
              if (text(shipment[entry.key]).isNotEmpty)
                detailLine(entry.value, shipment[entry.key]),
            if (text(shipment['dispatched_at']).isNotEmpty)
              detailLine(
                'Waktu penyerahan',
                dateTimeWib(shipment['dispatched_at']),
              ),
            actionButton(
              'Lihat foto paket',
              Icons.image_outlined,
              () => openProof(
                '/orders/${idOf(order)}/shipment/photo',
                'Bukti pengiriman',
              ),
            ),
          ]),
        ),
    ]);
  }

  Widget _itemActions(Json item) => actionGroup([
    if (truth(item['can_review']))
      actionButton(
        'Beri ulasan',
        Icons.rate_review_outlined,
        () => prompt(
          'Beri ulasan',
          '/order-reviews',
          const [
            FormFieldSpec(
              'rating',
              'Rating',
              kind: FieldKind.rating,
              initial: 5,
            ),
            FormFieldSpec(
              'deskripsi_ulasan',
              'Ulasan',
              kind: FieldKind.multiline,
              required: false,
              maxLength: 1000,
            ),
          ],
          extra: {'order_item_id': item['order_item_id']},
          label: 'Kirim ulasan',
          icon: Icons.rate_review_outlined,
        ),
      ),
    if (truth(item['has_reviewed']))
      actionButton('Lihat ulasan', Icons.star_outline, () => _showReview(item)),
    if (truth(item['can_return']))
      actionButton(
        'Ajukan retur',
        Icons.assignment_return_outlined,
        () => _openReturn('/returns/create/${item['order_item_id']}'),
      ),
    if (whole(item['return_id']) > 0)
      actionButton(
        'Lihat retur',
        Icons.assignment_return_outlined,
        () => _openReturn('/returns/${item['return_id']}'),
      ),
  ]);

  Future<void> _openReturn(String path) async {
    await Navigator.pushNamed(context, path);
    if (mounted) await reload();
  }

  Future<void> _showReview(Json item) async {
    try {
      final result = await api.get('/order-reviews/${item['order_item_id']}');
      if (!mounted) return;
      final review = asMap(result['review']);
      await showDialog<void>(
        context: context,
        builder: (dialog) => AlertDialog(
          title: const Text('Ulasan saya'),
          content: Text(
            '★ ${text(review['rating'])}\n${text(review['deskripsi_ulasan'])}',
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(dialog),
              child: const Text('Tutup'),
            ),
          ],
        ),
      );
    } on ApiFailure catch (error) {
      feedback(error.message);
    }
  }
}

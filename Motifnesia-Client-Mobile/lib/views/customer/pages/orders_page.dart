import 'package:flutter/material.dart';
import 'package:motifnesia_mobile/core/api/api_contract.dart';
import 'package:motifnesia_mobile/shared/layouts/api_page.dart';
import 'package:motifnesia_mobile/shared/widgets/layout_blocks.dart';
import 'package:motifnesia_mobile/shared/widgets/photo.dart';
import 'package:motifnesia_mobile/views/customer/components/variant.dart';

class OrdersPage extends ApiPage {
  const OrdersPage(super.arguments, {super.key});

  @override
  ApiPageState<OrdersPage> createState() => _OrdersPageState();
}

class _OrdersPageState extends ApiPageState<OrdersPage> {
  bool get returns =>
      query.containsKey('tab') ? query['tab'] == 'returns' : path == '/returns';

  @override
  String get apiPath => returns ? '/returns' : '/profile';

  @override
  Widget buildContent() {
    final groups = <String, List<Json>>{};
    for (final item in records(data['purchaseHistory'])) {
      (groups[text(item['order_id'])] ??= []).add(item);
    }

    final items = records(data['returns']);
    return StackGroup([
      SegmentedButton<bool>(
        segments: const [
          ButtonSegment(value: false, label: Text('Pembelian')),
          ButtonSegment(value: true, label: Text('Retur Saya')),
        ],
        selected: {returns},
        onSelectionChanged: (selected) {
          if (selected.single != returns) {
            reload(filters: {'tab': selected.single ? 'returns' : 'purchases'});
          }
        },
      ),
      if (returns) ...[
        if (items.isEmpty) emptyMessage('Belum ada pengajuan retur.'),
        for (final record in items)
          Block(
            child: ListTile(
              contentPadding: EdgeInsets.zero,
              title: Text(productName(asMap(record['produk']))),
              subtitle: Text(
                'Retur #${idOf(record)} · ${text(record['stage_label'], text(record['status']))}',
              ),
              trailing: const Icon(Icons.chevron_right),
              onTap: () => _details('/returns/${idOf(record)}'),
            ),
          ),
        pagination(data['returns']),
      ] else ...[
        if (groups.isEmpty) emptyMessage('Belum ada pesanan.'),
        for (final order in groups.entries)
          Block(
            child: StackGroup([
              PageHeading(
                text(
                  order.value.first['order_number'],
                  'Pesanan #${order.key}',
                ),
                subtitle: text(order.value.first['status_nama']),
              ),
              for (final item in order.value.take(3))
                ListTile(
                  contentPadding: EdgeInsets.zero,
                  leading: Photo(
                    api,
                    productImage(item),
                    width: 44,
                    height: 44,
                  ),
                  title: Text(productName(item)),
                  subtitle: Text('${variantLabel(item)} · ×${item['qty']}'),
                ),
              if (order.value.length > 3)
                Text('+ ${order.value.length - 3} produk'),
              Row(
                mainAxisAlignment: MainAxisAlignment.end,
                children: [
                  TextButton(
                    onPressed: () => _details('/orders/${order.key}'),
                    child: const Text('Detail pesanan'),
                  ),
                  if (order.value.first['payment_status'] == 'pending' &&
                      text(order.value.first['midtrans_channel']).isNotEmpty)
                    FilledButton.tonal(
                      onPressed: () => _details('/payment?order=${order.key}'),
                      child: const Text('Lanjut bayar'),
                    ),
                ],
              ),
            ], gap: 6),
          ),
      ],
    ]);
  }

  Future<void> _details(String path) async {
    await Navigator.pushNamed(context, path);
    if (mounted) await reload();
  }
}

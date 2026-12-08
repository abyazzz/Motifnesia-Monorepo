import 'package:flutter/material.dart';
import 'package:motifnesia_mobile/app/routes/navigation.dart';
import 'package:motifnesia_mobile/core/api/api_contract.dart';
import 'package:motifnesia_mobile/core/catalog/product_sizes.dart';
import 'package:motifnesia_mobile/core/api/motifnesia_api.dart';
import 'package:motifnesia_mobile/views/customer/components/item_price.dart';
import 'package:motifnesia_mobile/views/customer/components/variant.dart';
import 'package:motifnesia_mobile/shared/layouts/api_page.dart';
import 'package:motifnesia_mobile/shared/widgets/layout_blocks.dart';
import 'package:motifnesia_mobile/shared/widgets/metrics.dart';
import 'package:motifnesia_mobile/shared/widgets/photo.dart';

class CartPage extends ApiPage {
  const CartPage(super.arguments, {super.key});

  @override
  ApiPageState<CartPage> createState() => _CartPageState();
}

class _CartPageState extends ApiPageState<CartPage> {
  final selection = <String>{};

  @override
  Widget buildContent() {
    final items = records(
      data['items'],
    ).where((item) => asMap(item['produk']).isNotEmpty).toList();
    if (items.isEmpty)
      return Notice(
        icon: Icons.shopping_bag_outlined,
        title: 'Keranjang masih kosong',
        end: FilledButton(
          onPressed: () => replaceStack(context, '/homePage'),
          child: const Text('Mulai belanja'),
        ),
      );
    final discount = number(data['tierDiscountPercent']);
    var runningSubtotal = 0.0;
    final itemDiscounts = <String, num>{};
    for (final item in items) {
      final chosen = selection.isEmpty || selection.contains(idOf(item));
      if (!chosen) continue;
      final before = (runningSubtotal * discount).floor();
      runningSubtotal += _subtotal(item);
      itemDiscounts[idOf(item)] = (runningSubtotal * discount).floor() - before;
    }
    final total = selection.isEmpty
        ? 0
        : runningSubtotal - (runningSubtotal * discount).floor();
    return StackGroup([
      CheckboxListTile(
        contentPadding: EdgeInsets.zero,
        title: const Text('Pilih semua'),
        value: items.every((item) => selection.contains(idOf(item))),
        onChanged: (checked) => setState(() {
          selection.clear();
          if (checked == true) selection.addAll(items.map(idOf));
        }),
      ),
      for (final item in items)
        Block(
          child: StackGroup([
            Row(
              children: [
                Checkbox(
                  value: selection.contains(idOf(item)),
                  onChanged: (value) => setState(
                    () => value == true
                        ? selection.add(idOf(item))
                        : selection.remove(idOf(item)),
                  ),
                ),
                Photo(
                  api,
                  productImage(asMap(item['produk'])),
                  width: 62,
                  height: 62,
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: StackGroup([
                    Text(productName(asMap(item['produk']))),
                  ], gap: 3),
                ),
                ItemPrice(
                  number(asMap(item['produk'])['harga']) * whole(item['qty']),
                  _subtotal(item) -
                      (itemDiscounts[idOf(item)] ??
                          (_subtotal(item) * discount).floor()),
                ),
              ],
            ),
            _variantFields(item),
            Wrap(
              spacing: 4,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                IconButton(
                  tooltip: 'Kurangi jumlah',
                  onPressed: busy || whole(item['qty']) <= 1
                      ? null
                      : () => _cartQty(item, whole(item['qty']) - 1),
                  icon: const Icon(Icons.remove),
                ),
                Text(text(item['qty'], '1')),
                IconButton(
                  tooltip: 'Tambah jumlah',
                  onPressed: busy
                      ? null
                      : () => _cartQty(item, whole(item['qty']) + 1),
                  icon: const Icon(Icons.add),
                ),
                IconButton(
                  tooltip: 'Hapus dari keranjang',
                  onPressed: () => confirm(
                    'Hapus produk ini?',
                    '/cart/${idOf(item)}',
                    method: 'DELETE',
                  ),
                  icon: const Icon(Icons.delete_outline),
                ),
              ],
            ),
          ], gap: 6),
        ),
      Block(
        child: StackGroup([
          detailLine('Total produk terpilih', money(total)),
          FilledButton(
            onPressed:
                busy || !items.any((item) => selection.contains(idOf(item)))
                ? null
                : () => action(
                    '/cart/checkout',
                    fields: {
                      'selected_items': items
                          .map(idOf)
                          .where(selection.contains)
                          .toList(),
                    },
                    follow: true,
                  ),
            child: const Text('Checkout'),
          ),
        ]),
      ),
    ]);
  }

  double _subtotal(Json item) =>
      (number(productPrice(asMap(item['produk']))) * whole(item['qty']))
          .toDouble();

  Widget _variantFields(Json item) {
    final product = asMap(item['produk']);
    final sleeve = text(item['jenis_lengan']);
    final size = text(item['ukuran']);
    final stocks = sleeveStocks(product, sleeve);
    return Wrap(
      spacing: 12,
      runSpacing: 4,
      children: [
        Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Text('Jenis lengan'),
            DropdownButton<String>(
              value: sleeveLabels.containsKey(sleeve) ? sleeve : null,
              items: [
                for (final entry in sleeveLabels.entries)
                  DropdownMenuItem(
                    value: entry.key,
                    enabled: sleeveAvailable(product, entry.key),
                    child: Text(
                      entry.value,
                      style: _availability(sleeveAvailable(product, entry.key)),
                    ),
                  ),
              ],
              onChanged: busy
                  ? null
                  : (next) {
                      if (next == null || next == sleeve) return;
                      final nextStocks = sleeveStocks(product, next);
                      final nextSize = whole(nextStocks[size]) > 0
                          ? size
                          : productSizes
                                .where((value) => whole(nextStocks[value]) > 0)
                                .firstOrNull;
                      if (nextSize != null) _variant(item, next, nextSize);
                    },
            ),
          ],
        ),
        Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Text('Ukuran'),
            DropdownButton<String>(
              value: productSizes.contains(size) ? size : null,
              items: [
                for (final value in productSizes)
                  DropdownMenuItem(
                    value: value,
                    enabled: whole(stocks[value]) > 0,
                    child: Text(
                      value,
                      style: _availability(whole(stocks[value]) > 0),
                    ),
                  ),
              ],
              onChanged: busy
                  ? null
                  : (next) {
                      if (next != null && next != size)
                        _variant(item, sleeve, next);
                    },
            ),
          ],
        ),
      ],
    );
  }

  TextStyle? _availability(bool available) =>
      available ? null : TextStyle(color: Theme.of(context).disabledColor);

  Future<void> _variant(Json item, String sleeve, String size) async {
    if (busy) return;
    setState(() => busy = true);
    try {
      final result = asMap(
        await api.request(
          'POST',
          '/cart/update',
          data: {'cart_id': idOf(item), 'jenis_lengan': sleeve, 'ukuran': size},
        ),
      );
      if (mounted) {
        final merged = asList(result['merged_cart_ids']).map(text).toSet();
        if (selection.intersection(merged).isNotEmpty)
          selection.add(idOf(item));
        selection.removeAll(merged);
        await reload();
      }
    } on ApiFailure catch (error) {
      feedback(error.message);
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  void _cartQty(Json item, int count) =>
      action('/cart/update', fields: {'cart_id': idOf(item), 'qty': count});
}

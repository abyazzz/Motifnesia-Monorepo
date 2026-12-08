import 'dart:math';
import 'package:flutter/material.dart';
import 'package:motifnesia_mobile/core/api/api_contract.dart';
import 'package:motifnesia_mobile/core/api/motifnesia_api.dart';
import 'package:motifnesia_mobile/shared/forms/form_view.dart';
import 'package:motifnesia_mobile/shared/layouts/api_page.dart';
import 'package:motifnesia_mobile/shared/widgets/layout_blocks.dart';
import 'package:motifnesia_mobile/shared/widgets/metrics.dart';
import 'package:motifnesia_mobile/shared/widgets/photo.dart';
import 'package:motifnesia_mobile/views/customer/components/address_cards.dart';
import 'package:motifnesia_mobile/views/customer/components/item_price.dart';
import 'package:motifnesia_mobile/views/customer/components/variant.dart';

class CheckoutPage extends ApiPage {
  const CheckoutPage(super.arguments, {super.key});

  @override
  ApiPageState<CheckoutPage> createState() => _CheckoutPageState();
}

class _CheckoutPageState extends ApiPageState<CheckoutPage>
    with AddressCards<CheckoutPage> {
  String? selectedAddress;

  @override
  String get apiPath => '/checkout/midtrans';

  Future<void> _addAddress() async {
    final before = records(data['shippingAddresses']).map(idOf).toSet();
    await prompt('Tambah alamat lain', '/profile/addresses', addressFields({}));
    if (!mounted) return;
    try {
      final payload = await response;
      final added = records(
        payload['shippingAddresses'],
      ).where((address) => !before.contains(idOf(address))).lastOrNull;
      if (added != null && mounted)
        setState(() => selectedAddress = idOf(added));
    } on ApiFailure {
      // The checkout screen displays the fetch error and allows retry.
    }
  }

  @override
  Widget buildContent() {
    final shipping = records(data['metodePengiriman']);
    final payment = records(data['metodePembayaran']);
    final vouchers = records(data['memberVouchers']);
    final addresses = records(data['shippingAddresses']);
    final products = records(data['products']);
    final addressId = addresses.any((item) => idOf(item) == selectedAddress)
        ? selectedAddress
        : (addresses.isEmpty ? null : idOf(addresses.first));
    final legacyAddress = text(data['defaultAddress']);
    return StackGroup([
      Block(
        child: StackGroup([
          const PageHeading('Alamat pengiriman'),
          if (addresses.isEmpty && legacyAddress.isNotEmpty)
            Text(legacyAddress),
          for (final address in addresses)
            ListTile(
              contentPadding: EdgeInsets.zero,
              selected: addressId == idOf(address),
              leading: Icon(
                addressId == idOf(address)
                    ? Icons.radio_button_checked
                    : Icons.radio_button_unchecked,
              ),
              title: Text(text(address['label'], 'Alamat')),
              subtitle: Text(text(address['formatted_address'])),
              onTap: () => setState(() => selectedAddress = idOf(address)),
            ),
          TextButton.icon(
            onPressed: _addAddress,
            icon: const Icon(Icons.add_location_alt_outlined),
            label: const Text('Tambah alamat lain'),
          ),
        ]),
      ),
      Block(
        child: StackGroup([
          PageHeading('Produk (${products.length} item)'),
          for (final product in products)
            Row(
              children: [
                Photo(api, productImage(product), width: 46, height: 46),
                const SizedBox(width: 10),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(productName(product)),
                      Text(
                        '${variantLabel(product)} · ×${whole(product['qty'])}',
                      ),
                    ],
                  ),
                ),
                ItemPrice(
                  number(product['harga_asli'] ?? product['harga']) *
                      whole(product['qty']),
                  number(productPrice(product)) * whole(product['qty']) -
                      number(product['diskon_member_item']),
                ),
              ],
            ),
        ]),
      ),
      if (addressId == null && legacyAddress.length < 10)
        const Notice(
          icon: Icons.location_on_outlined,
          title: 'Tambahkan alamat untuk melanjutkan.',
        )
      else if (shipping.isEmpty || payment.isEmpty)
        const Notice(
          icon: Icons.info_outline,
          title: 'Metode pengiriman atau pembayaran belum tersedia.',
        )
      else
        inlineForm(
          [
            FormFieldSpec(
              'metode_pengiriman_id',
              'Metode pengiriman',
              kind: FieldKind.choice,
              initial: idOf(shipping.first),
              options: {
                for (final method in shipping)
                  idOf(
                    method,
                  ): '${text(method['nama_pengiriman'])} · ${money(method['harga'])}',
              },
            ),
            FormFieldSpec(
              'metode_pembayaran_id',
              'Metode pembayaran',
              kind: FieldKind.choice,
              initial: idOf(payment.first),
              options: {
                for (final method in payment)
                  idOf(method): text(method['nama_pembayaran']),
              },
            ),
            if (vouchers.isNotEmpty)
              FormFieldSpec(
                'voucher_code',
                'Voucher member',
                kind: FieldKind.choice,
                required: false,
                initial: '',
                options: {
                  '': 'Tanpa voucher',
                  for (final voucher in vouchers)
                    text(
                      voucher['voucher_code'],
                    ): '${text(voucher['voucher_code'])} · ${text(asMap(voucher['reward'])['discount_label'])}',
                },
              ),
          ],
          apiPath,
          label: 'Konfirmasi & Bayar',
          extra: addressId == null
              ? {'alamat': legacyAddress}
              : {'address_id': addressId},
          destination: (result) => whole(result['order_id']) > 0
              ? '/payment?order=${result['order_id']}'
              : null,
          summary: (values) => _totals(values, shipping, vouchers),
        ),
    ]);
  }

  Widget _totals(Json values, List<Json> shipping, List<Json> vouchers) {
    final method = shipping
        .where((item) => idOf(item) == text(values['metode_pengiriman_id']))
        .firstOrNull;
    final voucher = vouchers
        .where(
          (item) => text(item['voucher_code']) == text(values['voucher_code']),
        )
        .firstOrNull;
    final reward = asMap(voucher?['terms'] ?? voucher?['reward']);
    final fee = number(method?['harga']);
    final subtotal = number(data['subtotalProduk']);
    final tier = number(data['tierDiscount']);
    final value = number(reward['discount_value']);
    final cap = number(reward['max_discount_value']);
    final percent = ((subtotal - tier) * value / 100).floor();
    final discount = switch (reward['discount_type']) {
      'fixed' => value,
      'percent' => cap > 0 ? min(percent, cap) : percent,
      'free_shipping' => fee,
      _ => 0,
    };
    return StackGroup([
      detailLine('Subtotal produk', money(subtotal)),
      detailLine('Ongkos kirim', money(fee)),
      if (tier > 0) detailLine('Diskon member', money(-tier)),
      if (discount > 0)
        detailLine(
          'Potongan voucher',
          money(-min(discount, subtotal - tier + fee)),
        ),
      const Divider(),
      detailLine(
        'Total pembayaran',
        money(max(0, subtotal + fee - tier - discount)),
      ),
    ], gap: 2);
  }
}

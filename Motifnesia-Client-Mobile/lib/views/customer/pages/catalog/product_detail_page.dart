import 'package:flutter/material.dart';
import 'package:motifnesia_mobile/app/routes/navigation.dart';
import 'package:motifnesia_mobile/core/api/api_contract.dart';
import 'package:motifnesia_mobile/core/api/motifnesia_api.dart';
import 'package:motifnesia_mobile/core/catalog/product_sizes.dart';
import 'package:motifnesia_mobile/shared/forms/form_view.dart';
import 'package:motifnesia_mobile/shared/forms/form_dialog.dart';
import 'package:motifnesia_mobile/shared/layouts/api_page.dart';
import 'package:motifnesia_mobile/shared/widgets/action_controls.dart';
import 'package:motifnesia_mobile/shared/widgets/layout_blocks.dart';
import 'package:motifnesia_mobile/shared/widgets/metrics.dart';
import 'package:motifnesia_mobile/shared/widgets/photo.dart';
import 'package:motifnesia_mobile/shared/widgets/photo_gallery.dart';
import 'package:motifnesia_mobile/views/customer/components/variant.dart';
import 'package:motifnesia_mobile/views/customer/components/product_grid.dart';

class ProductDetailPage extends ApiPage {
  const ProductDetailPage(super.arguments, {super.key});

  @override
  ApiPageState<ProductDetailPage> createState() => _ProductDetailPageState();
}

class _ProductDetailPageState extends ApiPageState<ProductDetailPage> {
  late String? size = uri.queryParameters['ukuran'];
  late String? sleeve = uri.queryParameters['jenis_lengan'];
  final gallery = PageController();
  int selectedPhoto = 0;

  @override
  void dispose() {
    gallery.dispose();
    super.dispose();
  }

  void _login() {
    final destination = Uri(
      path: path,
      queryParameters: {
        if (sleeve != null) 'jenis_lengan': sleeve!,
        if (size != null) 'ukuran': size!,
      },
    );
    openPage(
      context,
      Uri(
        path: '/login',
        queryParameters: {'next': destination.toString()},
      ).toString(),
    );
  }

  @override
  Widget buildContent() {
    final product = asMap(data['product']);
    final code = idOf(product);
    final photos = records(
      product['photos'],
    ).map((photo) => photo['url']).toList();
    if (photos.isEmpty) photos.add(productImage(product));
    final currentPhoto = selectedPhoto < photos.length ? selectedPhoto : 0;
    final variants = sleeveStocks(product, sleeve);
    final currentStock = whole(variants[size]);
    final reviews = records(data['reviews']);
    final related = records(data['relatedProducts']);
    final discount = number(session.viewer['tier_discount']);
    return StackGroup([
      AspectRatio(
        aspectRatio: 1.22,
        child: PageView.builder(
          controller: gallery,
          itemCount: photos.length,
          onPageChanged: (index) => setState(() => selectedPhoto = index),
          itemBuilder: (context, index) => GestureDetector(
            onTap: () => showPhotoGallery(
              context,
              title: productName(product),
              count: photos.length,
              initial: index,
              photo: (index) => Photo(api, photos[index], fit: BoxFit.contain),
            ),
            child: Photo(api, photos[index], fit: BoxFit.contain),
          ),
        ),
      ),
      if (photos.length > 1)
        Wrap(
          spacing: 6,
          children: [
            for (final (index, photo) in photos.indexed)
              OutlinedButton(
                onPressed: () => gallery.animateToPage(
                  index,
                  duration: const Duration(milliseconds: 180),
                  curve: Curves.easeOut,
                ),
                style: OutlinedButton.styleFrom(
                  padding: const EdgeInsets.all(4),
                  side: BorderSide(
                    color: currentPhoto == index
                        ? Theme.of(context).colorScheme.primary
                        : Theme.of(context).colorScheme.outlineVariant,
                  ),
                ),
                child: Semantics(
                  label: 'Lihat foto ${index + 1}',
                  selected: currentPhoto == index,
                  child: Photo(api, photo, width: 48, height: 48),
                ),
              ),
          ],
        ),
      PageHeading(productName(product), subtitle: text(product['kategori'])),
      Wrap(
        spacing: 10,
        crossAxisAlignment: WrapCrossAlignment.center,
        children: [
          Text(
            money(productPrice(product)),
            style: TextStyle(
              fontSize: 23,
              fontWeight: FontWeight.w800,
              color: Theme.of(context).colorScheme.primary,
            ),
          ),
          if (whole(product['diskon_persen']) > 0)
            Text(
              money(product['harga']),
              style: const TextStyle(decoration: TextDecoration.lineThrough),
            ),
        ],
      ),
      if (discount > 0 && truth(session.viewer['membership_active']))
        Text(
          'Estimasi harga member ${money(number(productPrice(product)) * (1 - discount))}',
        ),
      Block(
        child: StackGroup([
          const PageHeading('Jenis lengan'),
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              for (final entry in sleeveLabels.entries)
                ChoiceChip(
                  label: Text(entry.value),
                  selected: sleeve == entry.key,
                  onSelected: !sleeveAvailable(product, entry.key)
                      ? null
                      : (_) => setState(() {
                          sleeve = entry.key;
                          if (whole(sleeveStocks(product, sleeve)[size]) <= 0)
                            size = null;
                        }),
                ),
            ],
          ),
          PageHeading(
            'Pilih ukuran',
            trailing: TextButton(
              onPressed: _sizeGuide,
              child: const Text('Cari Ukuran Anda'),
            ),
          ),
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              for (final item in productSizes)
                ChoiceChip(
                  label: Text(item),
                  selected: size == item,
                  onSelected: whole(variants[item]) <= 0
                      ? null
                      : (_) => setState(() => size = item),
                ),
            ],
          ),
          AnimatedSwitcher(
            duration: MediaQuery.disableAnimationsOf(context)
                ? Duration.zero
                : const Duration(milliseconds: 160),
            layoutBuilder: (current, previous) => Stack(
              alignment: Alignment.centerLeft,
              children: [...previous, ?current],
            ),
            child: Text(
              sleeve == null
                  ? 'Pilih jenis lengan terlebih dahulu.'
                  : size == null
                  ? 'Pilih ukuran untuk melihat ketersediaan.'
                  : 'Stok varian: $currentStock',
              key: ValueKey((sleeve, size, currentStock)),
            ),
          ),
          actionGroup([
            FilledButton.icon(
              onPressed: currentStock <= 0 || busy
                  ? null
                  : () {
                      if (!session.signedIn) {
                        _login();
                        return;
                      }
                      action(
                        '/cart/add',
                        fields: {
                          'product_id': code,
                          'ukuran': size,
                          'jenis_lengan': sleeve,
                          'qty': 1,
                        },
                        refresh: false,
                      );
                    },
              icon: const Icon(Icons.shopping_bag_outlined),
              label: const Text('Tambah ke keranjang'),
            ),
            IconButton.outlined(
              tooltip: 'Tambahkan ke favorit',
              icon: const Icon(Icons.favorite_border),
              onPressed: busy
                  ? null
                  : () => session.signedIn
                        ? action(
                            '/favorites/store',
                            fields: {'produk_id': code},
                            refresh: false,
                          )
                        : _login(),
            ),
          ]),
          actionGroup([
            actionButton(
              'Tanya admin',
              Icons.forum_outlined,
              () => openPage(context, '/chat?product_id=$code'),
            ),
          ]),
        ]),
      ),
      Block(
        child: StackGroup([
          const PageHeading('Detail produk'),
          Text(text(product['deskripsi'], 'Deskripsi belum tersedia.')),
          detailLine('Material', product['material']),
          detailLine('Proses', product['proses']),
          detailLine('SKU', product['sku']),
          if (text(product['filosofi_motif']).isNotEmpty) ...[
            const Divider(),
            const PageHeading('Filosofi motif'),
            Text(text(product['filosofi_motif'])),
          ],
        ]),
      ),
      PageHeading('Ulasan', subtitle: '${reviews.length} ulasan'),
      if (reviews.isEmpty) emptyMessage('Belum ada ulasan untuk produk ini.'),
      for (final review in reviews)
        Block(
          child: StackGroup([
            Text(
              text(asMap(review['user'])['name'], 'Pelanggan'),
              style: Theme.of(context).textTheme.titleMedium,
            ),
            Text(
              '★ ${text(review['rating'])}  ·  ${date(review['created_at'])}',
            ),
            Text(text(review['deskripsi_ulasan'] ?? review['review'])),
          ], gap: 5),
        ),
      if (related.isNotEmpty) ...[
        const PageHeading('Koleksi lainnya'),
        ProductGrid(api: api, products: related),
      ],
    ], gap: 15);
  }

  void _sizeGuide() {
    String? suggested;
    showFormDialog<void>(
      context,
      title: 'Panduan ukuran',
      icon: Icons.straighten_outlined,
      builder: (sheet) => StatefulBuilder(
        builder: (context, setSheet) => StackGroup([
          FormView(
            label: 'Cari ukuran',
            fields: const [
              FormFieldSpec(
                'height',
                'Tinggi badan (cm)',
                kind: FieldKind.number,
              ),
              FormFieldSpec(
                'weight',
                'Berat badan (kg)',
                kind: FieldKind.number,
              ),
            ],
            onSubmit: (fields, _) async {
              final height = number(fields['height']) / 100;
              final weight = number(fields['weight']);
              if (height <= 0 || weight <= 0)
                throw const ApiFailure(
                  0,
                  'Masukkan tinggi dan berat yang valid.',
                  {},
                );
              final bmi = weight / (height * height);
              setSheet(
                () => suggested = bmi < 18.5
                    ? 'S'
                    : bmi < 23
                    ? 'M'
                    : bmi < 27.5
                    ? 'L'
                    : 'XL',
              );
            },
          ),
          if (suggested != null)
            Notice(
              icon: Icons.straighten_outlined,
              title: 'Rekomendasi ukuran $suggested',
              detail: 'Cek ketersediaan ukuran di detail produk.',
              end: FilledButton(
                onPressed: () {
                  final product = asMap(data['product']);
                  final selected =
                      sleeve ??
                      sleeveLabels.keys
                          .where(
                            (value) =>
                                whole(sleeveStocks(product, value)[suggested]) >
                                0,
                          )
                          .firstOrNull;
                  if (selected == null ||
                      whole(sleeveStocks(product, selected)[suggested]) <= 0) {
                    feedback(
                      'Ukuran rekomendasi habis untuk jenis lengan ini.',
                    );
                  } else {
                    setState(() {
                      sleeve = selected;
                      size = suggested;
                    });
                  }
                  Navigator.pop(sheet);
                },
                child: const Text('Terapkan ukuran'),
              ),
            ),
          const PageHeading('Dimensi pakaian (cm)'),
          Table(
            defaultVerticalAlignment: TableCellVerticalAlignment.middle,
            children: [
              for (final row in const [
                ['Ukuran', 'Lingkar dada', 'Panjang baju', 'Lebar bahu'],
                ['S', '100', '70', '42'],
                ['M', '104', '72', '44'],
                ['L', '108', '74', '46'],
                ['XL', '112', '76', '48'],
              ])
                TableRow(
                  children: [
                    for (final value in row)
                      Padding(
                        padding: const EdgeInsets.all(4),
                        child: Text(value, textAlign: TextAlign.center),
                      ),
                  ],
                ),
            ],
          ),
        ]),
      ),
    );
  }
}

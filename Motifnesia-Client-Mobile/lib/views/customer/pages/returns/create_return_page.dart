import 'package:flutter/material.dart';
import 'package:motifnesia_mobile/app/routes/navigation.dart';
import 'package:motifnesia_mobile/core/api/api_contract.dart';
import 'package:motifnesia_mobile/core/api/motifnesia_api.dart';
import 'package:motifnesia_mobile/shared/forms/form_view.dart';
import 'package:motifnesia_mobile/shared/layouts/api_page.dart';
import 'package:motifnesia_mobile/shared/widgets/layout_blocks.dart';
import 'package:motifnesia_mobile/shared/widgets/photo.dart';
import 'package:motifnesia_mobile/views/customer/components/variant.dart';

class CreateReturnPage extends ApiPage {
  const CreateReturnPage(super.arguments, {super.key});

  @override
  ApiPageState<CreateReturnPage> createState() => _CreateReturnPageState();
}

class _CreateReturnPageState extends ApiPageState<CreateReturnPage> {
  @override
  Widget buildContent() {
    final item = asMap(data['orderItem']);
    final product = asMap(item['produk']);
    return StackGroup([
      ListTile(
        contentPadding: EdgeInsets.zero,
        leading: Photo(api, productImage(product), width: 56, height: 56),
        title: Text(productName(product)),
        subtitle: Text('${variantLabel(item)} · ×${item['qty']}'),
      ),
      const Text(
        'Unggah 1–3 foto JPG atau PNG, maksimal 2 MB per foto. Pastikan kerusakan, cacat, atau ketidaksesuaian terlihat jelas.',
      ),
      FormView(
        embedded: true,
        label: 'Ajukan retur',
        fields: [
          const FormFieldSpec(
            'reason',
            'Alasan retur',
            kind: FieldKind.choice,
            options: {
              'Ukuran tidak sesuai': 'Ukuran tidak sesuai',
              'Barang rusak/cacat': 'Barang rusak/cacat',
              'Salah kirim produk': 'Salah kirim produk',
              'Tidak sesuai deskripsi': 'Tidak sesuai deskripsi',
              'Berubah pikiran': 'Berubah pikiran',
              'Lainnya': 'Lainnya',
            },
          ),
          const FormFieldSpec(
            'description',
            'Keterangan',
            kind: FieldKind.multiline,
            required: false,
          ),
          for (var i = 1; i <= 3; i++)
            FormFieldSpec(
              'photo$i',
              'Foto $i',
              kind: FieldKind.image,
              required: i == 1,
            ),
        ],
        onSubmit: (fields, files) async {
          final photos = files.values.toList();
          if (photos.any(
            (photo) =>
                photo.bytes.length > 2 * 1024 * 1024 ||
                !RegExp(
                  r'\.(jpe?g|png)$',
                  caseSensitive: false,
                ).hasMatch(photo.name),
          )) {
            throw const ApiFailure(
              422,
              'Pilih foto JPG atau PNG berukuran maksimal 2 MB.',
              {},
            );
          }
          final result = asMap(
            await api.request(
              'POST',
              '/returns',
              data: {...fields, 'order_item_id': uri.pathSegments.last},
              files: {
                for (final (index, photo) in photos.indexed)
                  'photos[$index]': photo,
              },
            ),
          );
          if (!mounted) return;
          feedback(text(result['message']));
          replaceStack(context, '/orders?tab=returns');
        },
      ),
    ]);
  }
}

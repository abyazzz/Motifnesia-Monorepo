import 'package:flutter/material.dart';
import 'package:motifnesia_mobile/app/routes/navigation.dart';
import 'package:motifnesia_mobile/core/api/api_contract.dart';
import 'package:motifnesia_mobile/shared/forms/form_view.dart';
import 'package:motifnesia_mobile/shared/layouts/api_page.dart';
import 'package:motifnesia_mobile/shared/widgets/action_controls.dart';
import 'package:motifnesia_mobile/shared/widgets/layout_blocks.dart';
import 'package:motifnesia_mobile/shared/widgets/metrics.dart';
import 'package:motifnesia_mobile/views/customer/components/variant.dart';

class ReturnDetailPage extends ApiPage {
  const ReturnDetailPage(super.arguments, {super.key});

  @override
  ApiPageState<ReturnDetailPage> createState() => _ReturnDetailPageState();
}

class _ReturnDetailPageState extends ApiPageState<ReturnDetailPage> {
  @override
  Widget buildContent() {
    final record = asMap(data['return']);
    final original = asMap(record['orderItem']);
    final replacement = asMap(record['replacementProduct']);
    final stage = text(record['return_stage']);
    final alternatives = records(data['alternatives']);
    final photos = asList(record['photo_ids']);
    final proof = '$path/proof';
    return StackGroup([
      Block(
        child: StackGroup([
          PageHeading(
            'Retur #${idOf(record)}',
            subtitle: text(record['stage_label'], text(record['status'])),
          ),
          detailLine('Produk', productName(asMap(record['produk']))),
          detailLine('Varian', variantLabel(original)),
          detailLine('Jumlah', original['qty']),
          detailLine('Alasan', record['reason']),
          if (text(record['description']).isNotEmpty)
            detailLine('Keterangan', record['description']),
          if (text(record['admin_note']).isNotEmpty)
            detailLine('Catatan admin', record['admin_note']),
          if (text(record['inspection_note']).isNotEmpty)
            detailLine('Hasil pemeriksaan', record['inspection_note']),
          if (replacement.isNotEmpty) ...[
            detailLine('Pengganti', productName(replacement)),
            detailLine(
              'Varian pengganti',
              variantLabel({
                'jenis_lengan': record['replacement_sleeve'],
                'ukuran': record['replacement_size'],
              }),
            ),
          ],
          if (truth(record['photo_proof']))
            actionButton(
              'Lihat foto pengajuan',
              Icons.photo_library_outlined,
              () => openProofGallery(
                photos.isEmpty
                    ? ['$proof/return']
                    : photos.map((id) => '$proof/return/$id').toList(),
                'Foto pengajuan retur',
              ),
            ),
        ]),
      ),
      if (stage == 'awaiting_resolution_choice')
        Block(
          child: StackGroup([
            const PageHeading('Pilih penyelesaian'),
            Text(
              alternatives.isEmpty
                  ? 'Produk pengganti dengan harga yang sama sedang habis.'
                  : 'Pilih produk lain dengan harga yang sama atau ajukan pengembalian dana.',
            ),
            if (alternatives.isNotEmpty)
              actionButton(
                'Tukar produk lain',
                Icons.swap_horiz,
                busy ? null : () => _chooseAlternative(alternatives),
              ),
            actionButton(
              'Pilih pengembalian dana',
              Icons.account_balance_outlined,
              busy
                  ? null
                  : () => confirm(
                      'Lanjutkan dengan pengembalian dana?',
                      '$path/resolution',
                      fields: {'decision': 'refund'},
                    ),
            ),
          ]),
        ),
      if (stage == 'approved_waiting_courier')
        Notice(
          icon: Icons.local_shipping_outlined,
          title: 'Kirim barang ke Motifnesia',
          detail:
              'Hubungi admin untuk arahan pengiriman, lalu unggah foto bukti serah terima paket.',
          end: actionButton(
            'Unggah bukti kurir',
            Icons.upload_file_outlined,
            busy
                ? null
                : () => prompt(
                    'Bukti serah terima kurir',
                    '$path/courier-proof',
                    const [
                      FormFieldSpec(
                        'courier_photo',
                        'Foto bukti kurir',
                        kind: FieldKind.image,
                      ),
                      FormFieldSpec(
                        'courier_note',
                        'Catatan kurir',
                        required: false,
                      ),
                    ],
                  ),
          ),
        ),
      if (truth(record['courier_photo']))
        actionButton(
          'Lihat bukti kurir',
          Icons.local_shipping_outlined,
          () => openProof('$proof/courier', 'Bukti pengiriman retur'),
        ),
      if (stage == 'replacement_dispatched')
        Block(
          child: StackGroup([
            const PageHeading('Pengiriman produk pengganti'),
            detailLine('Ekspedisi', record['replacement_carrier']),
            detailLine('Nomor resi', record['replacement_tracking_number']),
          ]),
        ),
      if (record['action_type'] == 'Refund')
        Block(
          child: StackGroup([
            const PageHeading('Pengembalian dana'),
            detailLine('Jumlah', money(record['refund_amount'])),
            if (text(record['refund_reference']).isNotEmpty)
              detailLine('Referensi transfer', record['refund_reference']),
            if (truth(record['refund_proof']))
              actionButton(
                'Lihat bukti transfer',
                Icons.image_outlined,
                () => openProof('$proof/refund', 'Bukti pengembalian dana'),
              ),
          ]),
        ),
      if (stage == 'request_submitted')
        actionButton(
          'Batalkan retur',
          Icons.close,
          busy
              ? null
              : () => confirm(
                  'Batalkan pengajuan retur?',
                  '$path/cancel',
                  method: 'PATCH',
                ),
        ),
      actionButton(
        'Bantuan & Chat',
        Icons.chat_bubble_outline,
        () => openPage(context, '/chat'),
      ),
    ]);
  }

  Future<void> _chooseAlternative(List<Json> alternatives) {
    final groups = <String, List<Json>>{};
    for (final item in alternatives) {
      (groups[text(item['produk_id'])] ??= []).add(item);
    }
    return showModalBottomSheet<void>(
      context: context,
      useSafeArea: true,
      showDragHandle: true,
      builder: (sheet) => ListView(
        padding: const EdgeInsets.fromLTRB(16, 0, 16, 24),
        children: [
          const PageHeading('Pilih produk pengganti'),
          for (final group in groups.values)
            ExpansionTile(
              title: Text(productName(asMap(group.first['produk']))),
              children: [
                for (final item in group)
                  ListTile(
                    title: Text(variantLabel(item)),
                    subtitle: Text('Stok ${whole(item['stok'])}'),
                    onTap: () {
                      Navigator.pop(sheet);
                      confirm(
                        'Tukar dengan varian ini?',
                        '$path/resolution',
                        fields: {
                          'decision': 'exchange',
                          'variant_id': idOf(item),
                        },
                      );
                    },
                  ),
              ],
            ),
        ],
      ),
    );
  }
}

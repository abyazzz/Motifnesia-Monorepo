import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:motifnesia_mobile/core/api/api_contract.dart';
import 'package:motifnesia_mobile/core/api/motifnesia_api.dart';
import 'package:motifnesia_mobile/shared/forms/form_view.dart';
import 'package:motifnesia_mobile/shared/widgets/layout_blocks.dart';
import 'package:motifnesia_mobile/shared/widgets/photo.dart';

class ProductForm extends StatefulWidget {
  const ProductForm({
    super.key,
    required this.api,
    required this.fields,
    required this.onSubmit,
    this.photos = const [],
    this.onDelete,
  });

  final MotifnesiaApi api;
  final List<FormFieldSpec> fields;
  final FormSubmit onSubmit;
  final List<Json> photos;
  final Future<void> Function()? onDelete;

  @override
  State<ProductForm> createState() => _ProductFormState();
}

class _ProductFormState extends State<ProductForm> {
  final additions = <Attachment>[];
  final replacements = <String, Attachment>{};
  final removals = <String>{};
  String? error;
  bool picking = false;
  bool deleting = false;

  int get photoCount =>
      widget.photos.length - removals.length + additions.length;

  Future<void> pick({String? photoId}) async {
    setState(() {
      picking = true;
      error = null;
    });
    try {
      final selected = await FilePicker.platform.pickFiles(
        type: FileType.custom,
        allowedExtensions: ['jpg', 'jpeg', 'png', 'webp', 'gif'],
        allowMultiple: photoId == null,
        withData: true,
      );
      if (!mounted || selected == null) return;
      if (photoId == null && photoCount + selected.files.length > 5) {
        setState(() => error = 'Pilih maksimal 5 foto.');
        return;
      }
      if (selected.files.any(
        (file) => file.bytes == null || file.size > 2 * 1024 * 1024,
      )) {
        setState(
          () => error =
              'Pilih gambar yang bisa dibuka dengan ukuran maksimal 2 MB per foto.',
        );
        return;
      }
      final attachments = selected.files.map(
        (file) => Attachment(file.name, file.bytes!),
      );
      setState(() {
        if (photoId == null) {
          additions.addAll(attachments);
        } else {
          replacements[photoId] = attachments.single;
        }
      });
    } on Exception {
      if (mounted) setState(() => error = 'Gambar tidak dapat dibuka.');
    } finally {
      if (mounted) setState(() => picking = false);
    }
  }

  Future<void> deleteProduct() async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialog) => AlertDialog(
        title: const Text('Hapus Produk'),
        content: const Text(
          'Hapus produk ini dari katalog? Riwayat pesanan tetap tersimpan.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialog, false),
            child: const Text('Batal'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(dialog, true),
            child: const Text('Hapus Produk'),
          ),
        ],
      ),
    );
    if (confirmed != true || !mounted) return;
    setState(() {
      deleting = true;
      error = null;
    });
    try {
      await widget.onDelete!();
    } on ApiFailure catch (problem) {
      if (mounted) setState(() => error = problem.message);
    } finally {
      if (mounted) setState(() => deleting = false);
    }
  }

  Widget preview(Attachment photo) => Image.memory(
    photo.bytes,
    width: 52,
    height: 52,
    fit: BoxFit.cover,
    errorBuilder: (_, _, _) => const Icon(Icons.broken_image_outlined),
  );

  Widget photosField(bool enabled) {
    enabled = enabled && !picking && !deleting;
    return StackGroup([
      const PageHeading(
        'Foto produk',
        subtitle: '1–5 foto, maksimal 2 MB per foto.',
      ),
      for (final (index, photo) in widget.photos.indexed)
        ListTile(
          contentPadding: EdgeInsets.zero,
          leading: replacements.containsKey(idOf(photo))
              ? preview(replacements[idOf(photo)]!)
              : Photo(widget.api, photo['url'], width: 52, height: 52),
          title: Text('Foto ${index + 1}'),
          subtitle: Text(
            removals.contains(idOf(photo))
                ? 'Akan dihapus'
                : (replacements[idOf(photo)]?.name ?? ''),
          ),
          trailing: Wrap(
            children: [
              IconButton(
                tooltip: 'Ganti foto ${index + 1}',
                onPressed: enabled && !removals.contains(idOf(photo))
                    ? () => pick(photoId: idOf(photo))
                    : null,
                icon: const Icon(Icons.upload_outlined),
              ),
              IconButton(
                tooltip: removals.contains(idOf(photo))
                    ? 'Batalkan hapus foto'
                    : 'Hapus foto ${index + 1}',
                onPressed: enabled
                    ? () => setState(() {
                        final id = idOf(photo);
                        if (removals.contains(id)) {
                          if (photoCount < 5) {
                            removals.remove(id);
                          } else {
                            error =
                                'Hapus satu foto baru sebelum mengembalikan foto ini.';
                          }
                        } else {
                          removals.add(id);
                          replacements.remove(id);
                        }
                      })
                    : null,
                icon: Icon(
                  removals.contains(idOf(photo))
                      ? Icons.undo
                      : Icons.delete_outline,
                ),
              ),
            ],
          ),
        ),
      for (final (index, photo) in additions.indexed)
        ListTile(
          contentPadding: EdgeInsets.zero,
          leading: preview(photo),
          title: Text(photo.name),
          trailing: IconButton(
            tooltip: 'Batalkan foto baru ${index + 1}',
            icon: const Icon(Icons.close),
            onPressed: enabled
                ? () => setState(() => additions.removeAt(index))
                : null,
          ),
        ),
      OutlinedButton.icon(
        icon: const Icon(Icons.add_photo_alternate_outlined),
        label: const Text('Tambah foto'),
        onPressed: enabled && photoCount < 5 ? pick : null,
      ),
    ]);
  }

  @override
  Widget build(BuildContext context) => AbsorbPointer(
    absorbing: deleting || picking,
    child: FormView(
      title: widget.onDelete == null ? 'Produk baru' : 'Edit Data Produk',
      label: widget.onDelete == null ? 'Simpan Produk' : 'Simpan Perubahan',
      embedded: widget.onDelete == null,
      fields: widget.fields,
      extraFields: photosField,
      footer: (enabled) => StackGroup([
        if (widget.onDelete != null)
          TextButton(
            onPressed: enabled && !deleting ? deleteProduct : null,
            style: TextButton.styleFrom(
              foregroundColor: Theme.of(context).colorScheme.error,
            ),
            child: Text(deleting ? 'Menghapus…' : 'Hapus Produk'),
          ),
        if (error != null)
          Text(
            error!,
            style: TextStyle(color: Theme.of(context).colorScheme.error),
          ),
      ]),
      onSubmit: (values, _) async {
        if (photoCount < 1 || photoCount > 5) {
          throw const ApiFailure(
            422,
            'Produk harus memiliki 1 sampai 5 foto.',
            {},
          );
        }
        await widget.onSubmit(
          {
            ...values,
            if (removals.isNotEmpty) 'remove_photo_ids': removals.toList(),
          },
          {
            for (final (index, photo) in additions.indexed)
              'images[$index]': photo,
            for (final entry in replacements.entries)
              'replace_images[${entry.key}]': entry.value,
          },
        );
      },
    ),
  );
}

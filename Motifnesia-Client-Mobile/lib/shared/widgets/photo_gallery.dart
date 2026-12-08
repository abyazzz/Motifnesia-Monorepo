import 'dart:typed_data';

import 'package:flutter/material.dart';

Future<void> showPhotoGallery(
  BuildContext context, {
  required String title,
  required int count,
  int initial = 0,
  required Widget Function(int) photo,
}) => showDialog<void>(
  context: context,
  builder: (dialog) =>
      _Gallery(title: title, count: count, initial: initial, photo: photo),
);

class _Gallery extends StatefulWidget {
  const _Gallery({
    required this.title,
    required this.count,
    required this.initial,
    required this.photo,
  });
  final String title;
  final int count;
  final int initial;
  final Widget Function(int) photo;

  @override
  State<_Gallery> createState() => _GalleryState();
}

class _GalleryState extends State<_Gallery> {
  late int index = widget.initial;
  late final controller = PageController(initialPage: widget.initial);

  @override
  void dispose() {
    controller.dispose();
    super.dispose();
  }

  void _move(int direction) => controller.animateToPage(
    index + direction,
    duration: const Duration(milliseconds: 180),
    curve: Curves.easeOut,
  );

  @override
  Widget build(BuildContext context) => Dialog.fullscreen(
    child: SafeArea(
      child: Column(
        children: [
          ListTile(
            title: Text(widget.title),
            trailing: IconButton(
              tooltip: 'Tutup',
              onPressed: () => Navigator.pop(context),
              icon: const Icon(Icons.close),
            ),
          ),
          Expanded(
            child: PageView.builder(
              controller: controller,
              itemCount: widget.count,
              onPageChanged: (value) => setState(() => index = value),
              itemBuilder: (context, page) => InteractiveViewer(
                maxScale: 5,
                child: Center(child: widget.photo(page)),
              ),
            ),
          ),
          if (widget.count > 1)
            Row(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                IconButton(
                  tooltip: 'Foto sebelumnya',
                  onPressed: index > 0 ? () => _move(-1) : null,
                  icon: const Icon(Icons.chevron_left),
                ),
                Text('${index + 1} dari ${widget.count}'),
                IconButton(
                  tooltip: 'Foto berikutnya',
                  onPressed: index + 1 < widget.count ? () => _move(1) : null,
                  icon: const Icon(Icons.chevron_right),
                ),
              ],
            ),
          const SizedBox(height: 12),
        ],
      ),
    ),
  );
}

class ProofImage extends StatefulWidget {
  const ProofImage({required this.load, super.key});

  final Future<Uint8List> Function() load;

  @override
  State<ProofImage> createState() => _ProofImageState();
}

class _ProofImageState extends State<ProofImage> {
  late Future<Uint8List> image = widget.load();

  @override
  Widget build(BuildContext context) => FutureBuilder<Uint8List>(
    future: image,
    builder: (context, snapshot) {
      if (snapshot.hasError) {
        return TextButton(
          onPressed: () => setState(() => image = widget.load()),
          child: const Text('Foto gagal dimuat. Coba lagi.'),
        );
      }
      final bytes = snapshot.data;
      return bytes == null
          ? const CircularProgressIndicator()
          : Image.memory(bytes, fit: BoxFit.contain);
    },
  );
}

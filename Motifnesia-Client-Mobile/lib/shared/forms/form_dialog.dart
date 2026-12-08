import 'package:flutter/material.dart';
import 'package:motifnesia_mobile/shared/widgets/layout_blocks.dart';

Future<T?> showFormDialog<T>(
  BuildContext context, {
  required String title,
  required WidgetBuilder builder,
  IconData? icon,
}) => showDialog<T>(
  context: context,
  builder: (dialog) {
    final colors = Theme.of(dialog).colorScheme;
    return Dialog(
      child: SingleChildScrollView(
        keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
        padding: const EdgeInsets.fromLTRB(18, 12, 18, 18),
        child: StackGroup([
          Row(
            children: [
              if (icon != null) ...[
                DecoratedBox(
                  decoration: BoxDecoration(
                    borderRadius: BorderRadius.circular(12),
                    color: colors.primaryContainer,
                  ),
                  child: Padding(
                    padding: const EdgeInsets.all(9),
                    child: Icon(
                      icon,
                      size: 20,
                      color: colors.onPrimaryContainer,
                    ),
                  ),
                ),
                const SizedBox(width: 10),
              ],
              Expanded(child: PageHeading(title)),
              IconButton(
                tooltip: 'Tutup dialog',
                onPressed: () => Navigator.pop(dialog),
                icon: const Icon(Icons.close_rounded),
              ),
            ],
          ),
          builder(dialog),
        ], gap: 14),
      ),
    );
  },
);

import 'package:flutter/material.dart';
import 'package:motifnesia_mobile/app/routes/app_route.dart';
import 'package:motifnesia_mobile/shared/layouts/app_scaffold.dart';
import 'package:motifnesia_mobile/shared/widgets/layout_blocks.dart';

class AdminWorkflowPage extends StatelessWidget {
  const AdminWorkflowPage(this.arguments, {super.key});

  final PageArguments arguments;

  @override
  Widget build(BuildContext context) {
    final message = arguments.uri.path == '/admin/refunds'
        ? 'Pencatatan transfer dan bukti pengembalian dana belum tersedia.'
        : 'Pencatatan penerimaan dan hasil pemeriksaan barang retur belum tersedia.';

    return AppScaffold(
      arguments: arguments,
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [Block(child: Text(message))],
      ),
    );
  }
}

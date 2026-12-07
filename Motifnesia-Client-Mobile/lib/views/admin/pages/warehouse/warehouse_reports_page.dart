import 'package:flutter/material.dart';
import 'package:motifnesia_mobile/app/routes/navigation.dart';
import 'package:motifnesia_mobile/core/api/api_contract.dart';
import 'package:motifnesia_mobile/shared/layouts/api_page.dart';
import 'package:motifnesia_mobile/shared/widgets/layout_blocks.dart';
import 'package:motifnesia_mobile/shared/widgets/metrics.dart';

class WarehouseReportsPage extends ApiPage {
  const WarehouseReportsPage(super.arguments, {super.key});

  @override
  ApiPageState<WarehouseReportsPage> createState() => _WarehouseReportsState();
}

class _WarehouseReportsState extends ApiPageState<WarehouseReportsPage> {
  bool get isProcurementReport => uri.queryParameters['tab'] == 'procurements';

  @override
  String get apiPath =>
      isProcurementReport ? '/admin/stock-procurements' : '/admin/warehouse';

  @override
  Widget buildContent() {
    final matrix = records(data['matrix']);
    final balances = [
      for (final row in matrix) ...asMap(row['sizes']).values.map(asMap),
    ];
    final stats = asMap(data['stats']);
    final summary = isProcurementReport
        ? {
            for (final entry in asMap(data['statusLabels']).entries)
              text(entry.value): stats[entry.key] ?? 0,
          }
        : {
            'Produk': matrix.length,
            'Stok gudang': balances.fold<int>(
              0,
              (sum, item) => sum + whole(item['warehouse']),
            ),
            'Stok sistem': balances.fold<int>(
              0,
              (sum, item) => sum + whole(item['system']),
            ),
            'Produk dengan selisih': matrix
                .where(
                  (row) => asMap(
                    row['sizes'],
                  ).values.any((size) => whole(asMap(size)['difference']) != 0),
                )
                .length,
          };

    return StackGroup([
      PageHeading(
        isProcurementReport ? 'Ringkasan Pengadaan' : 'Ringkasan Persediaan',
      ),
      metrics(context, summary),
      TextButton(
        onPressed: () => openPage(context, apiPath),
        child: Text(
          isProcurementReport
              ? 'Lihat daftar pengadaan'
              : 'Lihat rincian stok dan mutasi',
        ),
      ),
    ]);
  }
}

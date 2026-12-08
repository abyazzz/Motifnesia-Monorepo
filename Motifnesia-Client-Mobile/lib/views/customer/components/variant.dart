import 'package:motifnesia_mobile/core/api/api_contract.dart';

const sleeveLabels = {'pendek': 'Lengan Pendek', 'panjang': 'Lengan Panjang'};

Json sleeveStocks(Json product, String? sleeve) =>
    asMap(asMap(product['variant_stocks'])[sleeve]);

bool sleeveAvailable(Json product, String sleeve) =>
    sleeveStocks(product, sleeve).values.any((value) => whole(value) > 0);

String variantLabel(Json item) => [
  sleeveLabels[item['jenis_lengan']],
  text(item['ukuran']),
].whereType<String>().where((label) => label.isNotEmpty).join(' · ');

import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:motifnesia_mobile/core/api/motifnesia_api.dart';
import 'package:motifnesia_mobile/app/motifnesia_app.dart';
import 'package:motifnesia_mobile/app/routes/app_router.dart';
import 'package:motifnesia_mobile/core/session/session_controller.dart';

void main() {
  testWidgets('Katalog bisa dibuka pada viewport mobile', (tester) async {
    FlutterSecureStorage.setMockInitialValues({});
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);

    final api = MotifnesiaApi(
      client: MockClient((request) async {
        expect(request.url.path, '/api/v1/homePage');
        return http.Response(
          jsonEncode({
            'page': 'customer.pages.homePage',
            'data': {
              'products': {
                '_type': 'collection',
                'items': [
                  {
                    'id': 1,
                    'nama': 'Batik Tulis Uji',
                    'harga': 150000,
                    'stok': 5,
                  },
                ],
              },
              'slides': {'_type': 'collection', 'items': []},
              'filterOptions': {},
            },
            'viewer': null,
          }),
          200,
          headers: {'Content-Type': 'application/json'},
        );
      }),
    );

    await tester.pumpWidget(MotifnesiaApp(api: api));
    await tester.pumpAndSettle();
    expect(find.text('Batik Nusantara'), findsOneWidget);
    expect(find.text('Batik Tulis Uji'), findsOneWidget);
    expect(find.text('Keranjang'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('Admin Gudang melihat antrean pengemasan dan menu gudang', (
    tester,
  ) async {
    const viewer = {
      'role': 'admin',
      'admin_role': 'gudang',
      'full_name': 'Admin Gudang',
      'home': '/admin/order-status',
      'abilities': ['is-gudang'],
    };
    final api = MotifnesiaApi(
      client: MockClient((request) async {
        expect(request.url.path, '/api/v1/admin/order-status');
        return http.Response(
          jsonEncode({
            'viewer': viewer,
            'data': {
              'orders': [
                {
                  'id': 1,
                  'order_number': 'ORD-UJI',
                  'payment_status': 'verified',
                  'deliveryStatus': {'nama_status': 'Diproses'},
                  'orderItems': [
                    {'nama_produk': 'Batik Uji', 'qty': 2},
                  ],
                },
                {
                  'id': 2,
                  'order_number': 'ORD-BELUM-BAYAR',
                  'payment_status': 'waiting_verification',
                  'deliveryStatus': {'nama_status': 'Diproses'},
                },
              ],
            },
          }),
          200,
          headers: {'Content-Type': 'application/json'},
        );
      }),
    )..token = 'fixture-token';
    final session = SessionController(api)
      ..ready = true
      ..viewer = {...viewer};
    addTearDown(session.dispose);
    final router = AppRouter(session: session, toggleTheme: () {});

    await tester.pumpWidget(
      MaterialApp(onGenerateRoute: router.onGenerateRoute),
    );
    await tester.pumpAndSettle();
    expect(find.text('Pengemasan Pesanan'), findsOneWidget);
    expect(find.text('ORD-UJI'), findsOneWidget);
    expect(find.text('ORD-BELUM-BAYAR'), findsNothing);

    await tester.tap(find.byTooltip('Open navigation menu'));
    await tester.pumpAndSettle();
    expect(find.text('Pemeriksaan Retur'), findsOneWidget);
    expect(find.text('Laporan Gudang'), findsOneWidget);
    expect(find.text('Pengembalian Dana'), findsNothing);
    expect(find.text('Membership'), findsNothing);
    expect(tester.takeException(), isNull);
  });
}

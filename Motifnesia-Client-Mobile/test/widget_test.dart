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
    final navbar = tester.getRect(find.byType(NavigationBar));
    expect(navbar.left, greaterThanOrEqualTo(12));
    expect(navbar.right, lessThanOrEqualTo(378));
    expect(navbar.bottom, lessThanOrEqualTo(832));
    expect(tester.takeException(), isNull);
  });

  testWidgets('Tab Pesanan tamu menyimpan tujuan setelah masuk', (
    tester,
  ) async {
    FlutterSecureStorage.setMockInitialValues({});
    final requested = <String>[];
    final api = MotifnesiaApi(
      client: MockClient((request) async {
        requested.add(request.url.path);
        return switch (request.url.path) {
          '/api/v1/homePage' => _json({'data': {}}),
          '/api/v1/login' => _json({
            'viewer': {'role': 'customer'},
            'token': 'test-token',
          }),
          '/api/v1/profile' => _json({
            'data': {
              'purchaseHistory': [
                {
                  'order_id': 42,
                  'order_number': 'ORD-UJI',
                  'nama': 'Batik Uji',
                  'qty': 1,
                },
              ],
            },
          }),
          _ => throw StateError('Unexpected endpoint ${request.url.path}'),
        };
      }),
    );
    await tester.pumpWidget(MotifnesiaApp(api: api));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Pesanan'));
    await tester.pumpAndSettle();
    expect(find.text('Masuk untuk membuka Pesanan'), findsOneWidget);

    await tester.tap(find.text('Masuk'));
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextFormField).at(0), 'pelanggan');
    await tester.enterText(find.byType(TextFormField).at(1), 'password-test');
    await tester.ensureVisible(find.widgetWithText(FilledButton, 'Masuk'));
    await tester.tap(find.widgetWithText(FilledButton, 'Masuk'));
    await tester.pumpAndSettle();
    expect(find.text('ORD-UJI'), findsOneWidget);
    expect(find.text('Retur Saya'), findsOneWidget);
    expect(requested, containsAllInOrder(['/api/v1/login', '/api/v1/profile']));
  });

  testWidgets(
    'Masuk dari detail mempertahankan varian tanpa menambah keranjang',
    (tester) async {
      FlutterSecureStorage.setMockInitialValues({});
      final requests = <String>[];
      final api = MotifnesiaApi(
        client: MockClient((request) async {
          requests.add(request.url.path);
          if (request.url.path == '/api/v1/login') {
            return _json({
              'viewer': {'role': 'customer'},
              'token': 'fixture-token',
            });
          }
          expect(request.method, 'GET');
          if (request.url.path == '/api/v1/homePage')
            return _json({'data': {}});
          expect(request.url.path, '/api/v1/products/4');
          return _json({
            'data': {
              'product': {
                'id': 4,
                'nama': 'Batik Lengan Panjang',
                'harga': 180000,
                'variant_stocks': {
                  'panjang': {'M': 4},
                },
              },
            },
          });
        }),
      );
      final session = SessionController(api)..ready = true;
      addTearDown(session.dispose);
      await tester.pumpWidget(
        _route(session, '/products/4?jenis_lengan=panjang&ukuran=M'),
      );
      await tester.pumpAndSettle();
      final favorite = find.byTooltip('Tambahkan ke favorit');
      await tester.ensureVisible(favorite);
      await tester.pumpAndSettle();
      await tester.tap(favorite);
      await tester.pumpAndSettle();
      await tester.enterText(find.byType(TextFormField).at(0), 'pelanggan');
      await tester.enterText(find.byType(TextFormField).at(1), 'password-test');
      await tester.ensureVisible(find.widgetWithText(FilledButton, 'Masuk'));
      await tester.tap(find.widgetWithText(FilledButton, 'Masuk'));
      await tester.pumpAndSettle();
      expect(find.text('Stok varian: 4'), findsOneWidget);
      expect(
        requests,
        containsAllInOrder([
          '/api/v1/products/4',
          '/api/v1/login',
          '/api/v1/products/4',
        ]),
      );
    },
  );

  testWidgets('Akses admin Mobile ditolak dan token dicabut', (tester) async {
    FlutterSecureStorage.setMockInitialValues({});
    const viewer = {'role': 'admin', 'admin_role': 'gudang'};
    final api = MotifnesiaApi(
      client: MockClient((request) async {
        return switch (request.url.path) {
          '/api/v1/login' => _json({
            'viewer': viewer,
            'token': 'fixture-token',
          }),
          '/api/v1/logout' => _json({'success': true}),
          _ => throw StateError('Unexpected endpoint ${request.url.path}'),
        };
      }),
    );
    final session = SessionController(api)..ready = true;
    addTearDown(session.dispose);
    await expectLater(session.login({}), throwsA(isA<ApiFailure>()));
    expect(session.signedIn, isFalse);

    await tester.pumpWidget(_route(session, '/admin/order-status'));
    await tester.pumpAndSettle();
    expect(find.text('Halaman tidak ditemukan'), findsOneWidget);
    expect(find.text('Pesanan'), findsNothing);
  });

  testWidgets('Checkout Midtrans memakai ID alamat dan ID pesanan', (
    tester,
  ) async {
    const size = Size(390, 844);
    tester.view.physicalSize = size;
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    var settled = false;
    final api = MotifnesiaApi(
      client: MockClient((request) async {
        if (request.url.path == '/api/v1/checkout/midtrans') {
          if (request.method == 'POST') {
            expect(jsonDecode(request.body), {
              'address_id': '8',
              'metode_pengiriman_id': '1',
              'metode_pembayaran_id': '2',
            });
            return _json({'order_id': 42, 'redirect_url': '/payment'});
          }
          return _json({
            'data': {
              'shippingAddresses': [
                {
                  'id': 7,
                  'label': 'Rumah',
                  'formatted_address': 'Alamat rumah pelanggan',
                },
                {
                  'id': 8,
                  'label': 'Kantor',
                  'formatted_address': 'Alamat kantor pelanggan',
                },
              ],
              'metodePengiriman': [
                {'id': 1, 'nama_pengiriman': 'Reguler', 'harga': 20000},
              ],
              'metodePembayaran': [
                {'id': 2, 'nama_pembayaran': 'Mandiri Bill Payment'},
                {'id': 3, 'nama_pembayaran': 'QRIS'},
              ],
              'subtotalProduk': 180000,
              'tierDiscount': 12600,
              'products': [
                {
                  'nama': 'Batik Uji',
                  'qty': 1,
                  'ukuran': 'S',
                  'jenis_lengan': 'pendek',
                  'harga_asli': 180000,
                  'harga_diskon': 180000,
                  'diskon_member_item': 12600,
                },
              ],
            },
          });
        }
        if (request.url.path == '/api/v1/payment/midtrans/status') {
          expect(jsonDecode(request.body), {'order_id': 42});
          settled = true;
          return _json({'payment_status': 'verified'});
        }
        if (request.url.path == '/api/v1/payment') {
          expect(request.url.queryParameters['order'], '42');
          return _json({
            'data': {
              'paymentOrder': {
                'id': 42,
                'number': 'ORD-UJI',
                'status': settled ? 'verified' : 'pending',
                'items': [
                  {
                    'nama_produk': 'Batik Uji',
                    'jenis_lengan': 'pendek',
                    'ukuran': 'S',
                    'qty': 1,
                  },
                ],
              },
              'midtrans': {
                'clientKey': 'public-test-key',
                'canStart': !settled,
                'started': true,
              },
            },
          });
        }
        throw StateError('Unexpected endpoint ${request.url.path}');
      }),
    )..token = 'test-token';
    final session = SessionController(api)
      ..viewer = {'role': 'customer'}
      ..ready = true;
    addTearDown(session.dispose);

    await tester.pumpWidget(_route(session, '/checkout'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Kantor'));
    await tester.pumpAndSettle();
    expect(find.text('Rp 167.400'), findsOneWidget);
    final confirm = find.widgetWithText(FilledButton, 'Konfirmasi & Bayar');
    await tester.ensureVisible(confirm);
    await tester.pumpAndSettle();
    await tester.tap(confirm);
    await tester.pumpAndSettle();
    expect(find.text('ORD-UJI'), findsOneWidget);
    expect(find.text('Bayar sekarang'), findsOneWidget);
    expect(find.textContaining('Lengan Pendek · S · ×1'), findsOneWidget);
    await tester.tap(find.text('Cek status'));
    await tester.pumpAndSettle();
    expect(find.text('Lunas'), findsOneWidget);
    expect(find.text('Bayar sekarang'), findsNothing);
  });
  testWidgets(
    'Tanya admin membuka draft produk dan mengirim hanya lewat tombol',
    (tester) async {
      tester.view.physicalSize = const Size(390, 780);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      const attachment = {
        'id': 4,
        'name': 'Batik Lampiran',
        'sku': 'BTK-4',
        'price': 150000,
      };
      final sends = <Map<String, dynamic>>[];
      final api = MotifnesiaApi(
        client: MockClient((request) async {
          switch (request.url.path) {
            case '/api/v1/products/4':
              return _json({
                'data': {
                  'product': {
                    'id': 4,
                    'nama': 'Batik Lampiran',
                    'harga': 150000,
                    'variant_stocks': {
                      'pendek': {'M': 4},
                    },
                  },
                },
              });
            case '/api/v1/chat':
              expect(request.method, 'GET');
              expect(request.url.queryParameters['product_id'], '4');
              return _json({
                'data': {'draftProduct': attachment, 'messages': []},
              });
            case '/api/v1/chat/send':
              sends.add(
                Map<String, dynamic>.from(jsonDecode(request.body) as Map),
              );
              if (sends.length == 1) {
                return http.Response('{"message":"Tidak terhubung"}', 503);
              }
              return _json({
                'success': true,
                'chat_id': 5,
                'message': {
                  'id': 9,
                  'message': 'Apakah M tersedia?',
                  'product': attachment,
                  'is_admin': false,
                  'created_at': '10:30',
                },
              });
            case '/api/v1/chat/messages':
              return _json({'success': true, 'chat_id': null, 'messages': []});
            case '/api/v1/chat/5/messages':
              return _json({
                'success': true,
                'chat_id': 5,
                'status': 'active',
                'messages': [],
              });
            default:
              throw StateError('Unexpected endpoint ${request.url.path}');
          }
        }),
      )..token = 'test-token';
      final session = SessionController(api)
        ..viewer = {'id': 1, 'role': 'customer'}
        ..ready = true;
      addTearDown(session.dispose);
      await tester.pumpWidget(_route(session, '/products/4'));
      await tester.pumpAndSettle();
      final ask = find.text('Tanya admin');
      await tester.ensureVisible(ask);
      await tester.pumpAndSettle();
      await tester.tap(ask);
      await tester.pumpAndSettle();

      expect(sends, isEmpty);
      expect(find.text('Lampiran produk · Belum terkirim'), findsOneWidget);
      expect(find.text('Batik Lampiran'), findsOneWidget);
      await tester.enterText(find.byType(TextField), 'Apakah M tersedia?');
      await tester.tap(find.byTooltip('Kirim pesan'));
      await tester.pumpAndSettle();
      expect(find.text('Tidak terhubung'), findsOneWidget);
      expect(find.text('Lampiran produk · Belum terkirim'), findsOneWidget);
      await tester.tap(find.byTooltip('Kirim pesan'));
      await tester.pumpAndSettle();
      expect(sends, hasLength(2));
      expect(sends.last['product_id'], 4);
      expect(sends.last['message'], 'Apakah M tersedia?');
      expect(sends.last['client_id'], sends.first['client_id']);
      expect(find.text('Lampiran produk · Belum terkirim'), findsNothing);
      expect(find.text('Apakah M tersedia?'), findsOneWidget);
      expect(tester.takeException(), isNull);
      await tester.pumpWidget(const SizedBox());
    },
  );

  testWidgets(
    'Ulasan memakai dialog tengah dan mengirim bintang yang dipilih',
    (tester) async {
      tester.view.physicalSize = const Size(320, 680);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      final reviews = <Map<String, dynamic>>[];
      final api = MotifnesiaApi(
        client: MockClient((request) async {
          if (request.url.path == '/api/v1/order-reviews') {
            reviews.add(
              Map<String, dynamic>.from(jsonDecode(request.body) as Map),
            );
            return _json({
              'success': true,
              'message': 'Ulasan berhasil dikirim',
            });
          }
          expect(request.url.path, '/api/v1/orders/9');
          return _json({
            'data': {
              'order': {
                'id': 9,
                'payment_status': 'verified',
                'order_number': 'ORD-UJI',
                'orderItems': [
                  {'id': 15, 'nama_produk': 'Batik Tulis', 'qty': 1},
                ],
              },
              'itemActions': [
                {'order_item_id': 15, 'can_review': reviews.isEmpty},
              ],
            },
          });
        }),
      )..token = 'test-token';
      final session = SessionController(api)
        ..viewer = {'id': 1, 'role': 'customer'}
        ..ready = true;
      addTearDown(session.dispose);
      await tester.pumpWidget(_route(session, '/orders/9'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Beri ulasan'));
      await tester.pumpAndSettle();
      final dialog = find.byType(Dialog);
      expect(dialog, findsOneWidget);
      expect(tester.getCenter(dialog).dy, closeTo(340, 2));
      expect(find.byType(DropdownButtonFormField<String>), findsNothing);
      await tester.tap(find.byTooltip('3 bintang'));
      await tester.pumpAndSettle();
      expect(find.text('Rating · 3 dari 5'), findsOneWidget);
      await tester.enterText(find.byType(TextFormField), 'Kainnya nyaman.');
      await tester.tap(find.text('Kirim ulasan'));
      await tester.pumpAndSettle();
      expect(reviews.single, {
        'order_item_id': 15,
        'rating': 3,
        'deskripsi_ulasan': 'Kainnya nyaman.',
      });
      expect(dialog, findsNothing);
      expect(tester.takeException(), isNull);
    },
  );
}

http.Response _json(Map<String, Object?> data) => http.Response(
  jsonEncode(data),
  200,
  headers: {'Content-Type': 'application/json'},
);

Widget _route(SessionController session, String path) {
  final router = AppRouter(session: session, toggleTheme: () {});
  return MaterialApp(
    initialRoute: path,
    onGenerateInitialRoutes: (initial) => [
      router.onGenerateRoute(RouteSettings(name: initial)),
    ],
    onGenerateRoute: router.onGenerateRoute,
  );
}

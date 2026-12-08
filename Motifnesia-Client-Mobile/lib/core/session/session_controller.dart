import 'dart:async';
import 'package:flutter/foundation.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:motifnesia_mobile/core/api/api_contract.dart';
import 'package:motifnesia_mobile/core/api/motifnesia_api.dart';

class SessionController extends ChangeNotifier {
  SessionController(this.api) {
    api.onExpired = clear;
  }

  final MotifnesiaApi api;
  static const _storage = FlutterSecureStorage();
  static const _storageKey = 'motifnesia.api.token';
  Json viewer = {};
  bool ready = false;
  bool get signedIn => api.token != null;
  String get role => text(viewer['role']);
  String get home => '/homePage';
  int get unreadNotifications => whole(viewer['unread_notifications']);

  Future<void> restore() async {
    if (!kIsWeb) {
      try {
        api.token = await _storage.read(key: _storageKey);
        if (signedIn) {
          viewer = asMap((await api.get('/viewer'))['viewer']);
          if (role != 'customer') await logout();
        }
      } on Exception {
        clear();
      }
    }
    ready = true;
    notifyListeners();
  }

  Future<String> login(Json fields) async {
    final result = asMap(await api.request('POST', '/login', data: fields));
    final token = text(result['token']);
    if (token.isEmpty)
      throw const ApiFailure(0, 'Token masuk tidak tersedia.', {});
    api.token = token;
    final account = asMap(result['viewer']);
    if (account['role'] != 'customer') {
      try {
        await logout();
      } on ApiFailure {
        // The local session was already cleared by logout.
      }
      throw const ApiFailure(
        403,
        'Aplikasi Mobile khusus pelanggan. Gunakan Web untuk akun internal.',
        {},
      );
    }
    viewer = account;
    if (!kIsWeb) unawaited(_persist(token));
    notifyListeners();
    return home;
  }

  void updateViewer(Object? data) {
    final next = asMap(data);
    if (signedIn && next.isNotEmpty && !mapEquals(next, viewer)) {
      viewer = next;
      notifyListeners();
    }
  }

  Future<void> logout() async {
    try {
      if (signedIn) await api.request('POST', '/logout');
    } finally {
      clear();
    }
  }

  void clear() {
    api.token = null;
    viewer = {};
    if (!kIsWeb) unawaited(_persist(null));
    notifyListeners();
  }

  Future<void> _persist(String? token) async {
    try {
      if (token == null) {
        await _storage.delete(key: _storageKey);
      } else {
        await _storage.write(key: _storageKey, value: token);
      }
    } on Exception {
      // The session is still usable in memory when the platform keystore is unavailable.
    }
  }

  @override
  void dispose() {
    api.onExpired = null;
    super.dispose();
  }
}

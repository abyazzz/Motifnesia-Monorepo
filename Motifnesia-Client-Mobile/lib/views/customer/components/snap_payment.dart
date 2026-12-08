import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:motifnesia_mobile/core/api/api_contract.dart';
import 'package:motifnesia_mobile/core/api/motifnesia_api.dart';
import 'package:motifnesia_mobile/shared/layouts/api_page.dart';
import 'package:url_launcher/url_launcher.dart';

mixin SnapPayment<T extends ApiPage> on ApiPageState<T> {
  Uri? snapUrl;
  bool _waitingForBrowser = false;
  bool _updating = false;

  Future<void> checkStatus();

  @override
  void initState() {
    super.initState();
    _observer = _PaymentLifecycle(() {
      if (_waitingForBrowser) {
        _waitingForBrowser = false;
        unawaited(checkStatus());
      }
    });
    WidgetsBinding.instance.addObserver(_observer);
  }

  late final _PaymentLifecycle _observer;

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(_observer);
    super.dispose();
  }

  Future<void> startSnap(String endpoint, {Json fields = const {}}) async {
    if (_updating) return;
    if (snapUrl != null) {
      await _openBrowser(snapUrl!);
      return;
    }
    setState(() => _updating = true);
    try {
      final result = asMap(await api.request('POST', endpoint, data: fields));
      if (!mounted) return;
      final url = Uri.tryParse(text(result['snap_url']));
      if (url == null ||
          url.scheme != 'https' ||
          url.userInfo.isNotEmpty ||
          url.host != 'app.sandbox.midtrans.com' ||
          url.port != 443 ||
          !url.path.startsWith('/snap/')) {
        throw const ApiFailure(
          0,
          'Tautan pembayaran Midtrans belum tersedia.',
          {},
        );
      }
      setState(() => snapUrl = url);
      // Web requires a direct tap to open a separate browser tab.
      if (!kIsWeb) await _openBrowser(url);
    } on ApiFailure catch (error) {
      feedback(error.message);
    } finally {
      if (mounted) setState(() => _updating = false);
    }
  }

  Future<void> _openBrowser(Uri url) async {
    try {
      _waitingForBrowser = true;
      final launched = await launchUrl(
        url,
        mode: kIsWeb ? LaunchMode.platformDefault : LaunchMode.inAppBrowserView,
        webOnlyWindowName: '_blank',
      );
      if (!launched) throw StateError('browser launch');
    } on Exception {
      _waitingForBrowser = false;
      feedback('Browser pembayaran tidak dapat dibuka. Coba lagi.');
    }
  }

  Widget snapButton(String endpoint, {Json fields = const {}}) =>
      FilledButton.icon(
        onPressed: _updating || busy
            ? null
            : () => startSnap(endpoint, fields: fields),
        icon: const Icon(Icons.open_in_new),
        label: Text(snapUrl == null ? 'Bayar sekarang' : 'Buka Midtrans'),
      );
}

class _PaymentLifecycle extends WidgetsBindingObserver {
  _PaymentLifecycle(this.resume);
  final VoidCallback resume;

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) resume();
  }
}

import 'package:flutter/material.dart';
import 'package:motifnesia_mobile/core/api/api_contract.dart';
import 'package:motifnesia_mobile/core/api/motifnesia_api.dart';

class LoginReturn extends StatelessWidget {
  const LoginReturn({super.key, this.nextPath});

  final String? nextPath;

  @override
  Widget build(BuildContext context) {
    return TextButton(
      onPressed: () => Navigator.of(
        context,
      ).pushReplacementNamed(authPath('/login', nextPath)),
      child: const Text('Kembali ke login'),
    );
  }
}

Future<void> submitAndReturnToLogin(
  BuildContext context,
  MotifnesiaApi api,
  String path,
  Json fields, {
  String? nextPath,
}) async {
  final result = asMap(await api.request('POST', path, data: fields));
  if (!context.mounted) return;
  final message = text(result['message']);
  if (message.isNotEmpty) {
    ScaffoldMessenger.of(
      context,
    ).showSnackBar(SnackBar(content: Text(message)));
  }
  Navigator.of(context).pushReplacementNamed(authPath('/login', nextPath));
}

String authPath(String path, String? nextPath) => nextPath == null
    ? path
    : Uri(path: path, queryParameters: {'next': nextPath}).toString();

import 'package:flutter/material.dart';
import 'package:motifnesia_mobile/app/routes/app_route.dart';
import 'package:motifnesia_mobile/app/routes/navigation.dart';
import 'package:motifnesia_mobile/shared/forms/form_view.dart';
import 'package:motifnesia_mobile/shared/layouts/auth_layout.dart';
import 'package:motifnesia_mobile/views/auth/components/login_return.dart';

class LoginPage extends StatelessWidget {
  const LoginPage(this.arguments, {super.key});

  final PageArguments arguments;

  @override
  Widget build(BuildContext context) {
    return AuthLayout(
      toggleTheme: arguments.toggleTheme,
      title: 'Masuk ke Motifnesia',
      submitLabel: 'Masuk',
      fields: const [
        FormFieldSpec(
          'username',
          'Username atau email',
          icon: Icons.person_outline_rounded,
          autofill: AutofillHints.username,
        ),
        FormFieldSpec(
          'password',
          'Sandi',
          kind: FieldKind.secret,
          icon: Icons.lock_outline_rounded,
          autofill: AutofillHints.password,
        ),
      ],
      onSubmit: (fields, _) async {
        final session = arguments.session;
        final home = await session.login(fields);
        if (context.mounted) {
          replaceStack(context, arguments.nextPath ?? home);
        }
      },
      links: [
        TextButton(
          onPressed: () =>
              openPage(context, authPath('/forgot', arguments.nextPath)),
          child: const Text('Lupa sandi?'),
        ),
        TextButton(
          onPressed: () =>
              openPage(context, authPath('/register', arguments.nextPath)),
          child: const Text('Daftar akun'),
        ),
      ],
    );
  }
}

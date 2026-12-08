import 'package:flutter/material.dart';
import 'package:motifnesia_mobile/app/routes/app_route.dart';
import 'package:motifnesia_mobile/shared/forms/form_view.dart';
import 'package:motifnesia_mobile/shared/layouts/auth_layout.dart';
import 'package:motifnesia_mobile/views/auth/components/login_return.dart';
import 'package:motifnesia_mobile/views/auth/components/security_fields.dart';

class ForgotPasswordPage extends StatelessWidget {
  const ForgotPasswordPage(this.arguments, {super.key});

  final PageArguments arguments;

  @override
  Widget build(BuildContext context) {
    return AuthLayout(
      toggleTheme: arguments.toggleTheme,
      title: 'Atur ulang sandi',
      submitLabel: 'Simpan sandi',
      fields: const [
        FormFieldSpec(
          'username',
          'Username atau email',
          icon: Icons.person_outline_rounded,
          autofill: AutofillHints.username,
        ),
        securityQuestionField,
        securityAnswerField,
        FormFieldSpec(
          'new_password',
          'Sandi baru',
          kind: FieldKind.secret,
          icon: Icons.lock_outline_rounded,
          autofill: AutofillHints.newPassword,
        ),
        FormFieldSpec(
          'new_password_confirmation',
          'Ulangi sandi baru',
          kind: FieldKind.secret,
          icon: Icons.lock_outline_rounded,
          autofill: AutofillHints.newPassword,
        ),
      ],
      onSubmit: (fields, _) => submitAndReturnToLogin(
        context,
        arguments.session.api,
        '/forgot',
        fields,
        nextPath: arguments.nextPath,
      ),
      links: [LoginReturn(nextPath: arguments.nextPath)],
    );
  }
}

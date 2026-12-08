import 'package:flutter/material.dart';
import 'package:motifnesia_mobile/app/routes/navigation.dart';
import 'package:motifnesia_mobile/shared/forms/form_view.dart';
import 'package:motifnesia_mobile/shared/widgets/action_controls.dart';
import 'package:motifnesia_mobile/shared/widgets/brand.dart';
import 'package:motifnesia_mobile/shared/widgets/layout_blocks.dart';

class AuthLayout extends StatelessWidget {
  const AuthLayout({
    super.key,
    required this.toggleTheme,
    required this.title,
    required this.submitLabel,
    required this.fields,
    required this.onSubmit,
    required this.links,
  });

  final VoidCallback toggleTheme;
  final String title;
  final String submitLabel;
  final List<FormFieldSpec> fields;
  final FormSubmit onSubmit;
  final List<Widget> links;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final reducedMotion = MediaQuery.disableAnimationsOf(context);
    return Scaffold(
      appBar: AppBar(
        title: const Brand(),
        actions: [
          IconButton(
            tooltip: 'Ganti tema',
            onPressed: toggleTheme,
            icon: const Icon(Icons.brightness_6_outlined),
          ),
          const SizedBox(width: 6),
        ],
      ),
      body: SafeArea(
        child: SingleChildScrollView(
          keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 26),
          child: Center(
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 460),
              child: TweenAnimationBuilder<double>(
                tween: Tween(begin: reducedMotion ? 1 : 0, end: 1),
                duration: reducedMotion
                    ? Duration.zero
                    : const Duration(milliseconds: 240),
                curve: Curves.easeOutCubic,
                builder: (context, value, child) => Opacity(
                  opacity: value,
                  child: Transform.translate(
                    offset: Offset(0, 8 * (1 - value)),
                    child: child,
                  ),
                ),
                child: Card(
                  clipBehavior: Clip.antiAlias,
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      SizedBox(
                        height: 116,
                        child: Image.asset(
                          catalogPortrait,
                          fit: BoxFit.cover,
                          excludeFromSemantics: true,
                        ),
                      ),
                      Padding(
                        padding: const EdgeInsets.fromLTRB(20, 18, 20, 10),
                        child: StackGroup([
                          Text(title, style: theme.textTheme.headlineMedium),
                          AutofillGroup(
                            child: FormView(
                              label: submitLabel,
                              fields: fields,
                              onSubmit: onSubmit,
                            ),
                          ),
                          const Divider(),
                          actionGroup([
                            ...links,
                            TextButton(
                              onPressed: () =>
                                  replaceStack(context, '/homePage'),
                              child: const Text('Lihat koleksi'),
                            ),
                          ]),
                        ], gap: 14),
                      ),
                    ],
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

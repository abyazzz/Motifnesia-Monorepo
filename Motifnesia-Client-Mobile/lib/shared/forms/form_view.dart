import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:motifnesia_mobile/core/api/api_contract.dart';
import 'package:motifnesia_mobile/core/api/motifnesia_api.dart';
import 'package:motifnesia_mobile/shared/widgets/action_controls.dart';
import 'package:motifnesia_mobile/shared/widgets/layout_blocks.dart';

enum FieldKind {
  text,
  secret,
  email,
  number,
  multiline,
  choice,
  image,
  toggle,
  rating,
}

class FormFieldSpec {
  const FormFieldSpec(
    this.key,
    this.label, {
    this.kind = FieldKind.text,
    this.initial,
    this.options = const {},
    this.required = true,
    this.icon,
    this.autofill,
    this.maxLength,
  });
  final String key;
  final String label;
  final FieldKind kind;
  final Object? initial;
  final Map<String, String> options;
  final bool required;
  final IconData? icon;
  final String? autofill;
  final int? maxLength;
}

typedef FormSubmit =
    Future<void> Function(Json values, Map<String, Attachment> files);

class FormView extends StatefulWidget {
  const FormView({
    super.key,
    this.title,
    this.label = 'Simpan',
    required this.fields,
    required this.onSubmit,
    this.embedded = false,
    this.summary,
    this.extraFields,
    this.footer,
  });
  final String? title;
  final String label;
  final List<FormFieldSpec> fields;
  final FormSubmit onSubmit;
  final bool embedded;
  final Widget Function(Json)? summary;
  final Widget Function(bool enabled)? extraFields;
  final Widget Function(bool enabled)? footer;

  @override
  State<FormView> createState() => _FormViewState();
}

class _FormViewState extends State<FormView> {
  final key = GlobalKey<FormState>();
  late final Json values = {
    for (final field in widget.fields)
      if (field.initial != null) field.key: field.initial,
  };
  final files = <String, Attachment>{};
  bool sending = false;
  final revealed = <String>{};
  final fieldErrors = <String, String>{};
  String? error;

  Future<void> submit() async {
    if (sending || !key.currentState!.validate()) return;
    final missing = widget.fields.where(
      (f) =>
          f.kind == FieldKind.image && f.required && !files.containsKey(f.key),
    );
    if (missing.isNotEmpty) {
      setState(
        () => error =
            'Pilih ${missing.first.label.toLowerCase()} terlebih dahulu.',
      );
      return;
    }
    setState(() {
      sending = true;
      error = null;
      fieldErrors.clear();
    });
    try {
      await widget.onSubmit(values, files);
    } on ApiFailure catch (problem) {
      if (mounted) {
        setState(() {
          for (final field in widget.fields) {
            final messages = asList(problem.errors[field.key]);
            if (messages.isNotEmpty)
              fieldErrors[field.key] = text(messages.first);
          }
          if (fieldErrors.isEmpty) error = problem.message;
        });
      }
    } on Exception {
      if (mounted)
        setState(() => error = 'Form belum berhasil dikirim. Coba lagi.');
    } finally {
      if (mounted) setState(() => sending = false);
    }
  }

  Future<void> pick(FormFieldSpec field) async {
    try {
      final result = await FilePicker.platform.pickFiles(
        type: FileType.image,
        withData: true,
      );
      final file = result?.files.single;
      final bytes = file?.bytes;
      if (!mounted || file == null || bytes == null) return;
      setState(() => files[field.key] = Attachment(file.name, bytes));
    } on Exception {
      if (mounted) setState(() => error = 'Gambar tidak dapat dibuka.');
    }
  }

  Widget input(FormFieldSpec field) {
    String? validate(String? value) =>
        field.required && (value == null || value.trim().isEmpty)
        ? '${field.label} wajib diisi.'
        : null;
    if (field.kind == FieldKind.choice) {
      final current = text(values[field.key]);
      return DropdownButtonFormField<String>(
        value: field.options.containsKey(current) ? current : null,
        isExpanded: true,
        decoration: InputDecoration(
          labelText: field.label,
          errorText: fieldErrors[field.key],
        ),
        items: field.options.entries
            .map(
              (option) => DropdownMenuItem(
                value: option.key,
                child: Text(option.value, overflow: TextOverflow.ellipsis),
              ),
            )
            .toList(),
        onChanged: sending
            ? null
            : (value) {
                change(field, value);
              },
        validator: validate,
      );
    }
    if (field.kind == FieldKind.rating) {
      final current = whole(values[field.key]);
      final colors = Theme.of(context).colorScheme;
      return StackGroup([
        Text(
          '${field.label} · $current dari 5',
          style: Theme.of(context).textTheme.titleMedium,
        ),
        Wrap(
          alignment: WrapAlignment.center,
          children: [
            for (var score = 1; score <= 5; score++)
              Semantics(
                selected: current == score,
                child: IconButton(
                  tooltip: '$score bintang',
                  onPressed: sending
                      ? null
                      : () => change(field, score, forceRebuild: true),
                  style: IconButton.styleFrom(minimumSize: const Size(48, 48)),
                  icon: Icon(
                    score <= current
                        ? Icons.star_rounded
                        : Icons.star_border_rounded,
                    color: score <= current
                        ? colors.primary
                        : colors.onSurfaceVariant,
                    size: 30,
                  ),
                ),
              ),
          ],
        ),
        if (fieldErrors[field.key] case final message?)
          Text(message, style: TextStyle(color: colors.error)),
      ], gap: 2);
    }
    if (field.kind == FieldKind.image) {
      return actionButton(
        files[field.key]?.name ?? 'Pilih ${field.label.toLowerCase()}',
        Icons.upload_file_outlined,
        sending ? null : () => pick(field),
      );
    }
    if (field.kind == FieldKind.toggle) {
      return SwitchListTile(
        contentPadding: EdgeInsets.zero,
        title: Text(field.label),
        value: truth(values[field.key]),
        onChanged: sending
            ? null
            : (value) => setState(() => values[field.key] = value),
      );
    }
    final reveal = revealed.contains(field.key);
    return TextFormField(
      initialValue: text(values[field.key]),
      enabled: !sending,
      maxLength: field.maxLength,
      autofillHints: field.autofill == null ? null : [field.autofill!],
      obscureText: field.kind == FieldKind.secret && !reveal,
      minLines: field.kind == FieldKind.multiline ? 2 : 1,
      maxLines: field.kind == FieldKind.multiline ? 5 : 1,
      keyboardType: switch (field.kind) {
        FieldKind.number => const TextInputType.numberWithOptions(
          decimal: true,
          signed: true,
        ),
        FieldKind.email => TextInputType.emailAddress,
        FieldKind.multiline => TextInputType.multiline,
        _ => TextInputType.text,
      },
      decoration: InputDecoration(
        labelText: field.label,
        prefixIcon: field.icon == null ? null : Icon(field.icon, size: 20),
        errorText: fieldErrors[field.key],
        suffixIcon: field.kind == FieldKind.secret
            ? IconButton(
                tooltip: reveal ? 'Sembunyikan sandi' : 'Tampilkan sandi',
                onPressed: () => setState(() {
                  if (!revealed.remove(field.key)) revealed.add(field.key);
                }),
                icon: Icon(
                  reveal
                      ? Icons.visibility_off_outlined
                      : Icons.visibility_outlined,
                ),
              )
            : null,
      ),
      validator: validate,
      onChanged: (value) =>
          change(field, field.kind == FieldKind.secret ? value : value.trim()),
    );
  }

  void change(FormFieldSpec field, Object? value, {bool forceRebuild = false}) {
    values[field.key] = value;
    if (fieldErrors.remove(field.key) != null ||
        widget.summary != null ||
        forceRebuild) {
      setState(() {});
    }
  }

  @override
  Widget build(BuildContext context) {
    final form = Form(
      key: key,
      child: StackGroup([
        if (widget.title != null) PageHeading(widget.title!),
        for (final field in widget.fields) input(field),
        if (widget.summary != null) widget.summary!(values),
        if (widget.extraFields != null) widget.extraFields!(!sending),
        if (error != null)
          Semantics(
            liveRegion: true,
            child: Text(
              error!,
              style: TextStyle(color: Theme.of(context).colorScheme.error),
            ),
          ),
        FilledButton(
          onPressed: sending ? null : submit,
          child: sending
              ? const SizedBox.square(
                  dimension: 19,
                  child: CircularProgressIndicator(strokeWidth: 2),
                )
              : Text(widget.label),
        ),
        if (widget.footer != null) widget.footer!(!sending),
      ]),
    );
    return widget.embedded ? Block(child: form) : form;
  }
}

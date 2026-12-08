import 'package:flutter/material.dart';

ThemeData motifnesiaTheme(Brightness brightness) {
  final dark = brightness == Brightness.dark;
  const gold = Color(0xffdfb975);
  final colors = ColorScheme.fromSeed(seedColor: gold, brightness: brightness)
      .copyWith(
        primary: dark ? gold : const Color(0xff79551c),
        onPrimary: dark ? const Color(0xff2d210f) : Colors.white,
        primaryContainer: dark
            ? const Color(0xff48371f)
            : const Color(0xfff4dfb6),
        onPrimaryContainer: dark
            ? const Color(0xffffe5bd)
            : const Color(0xff432f10),
        surface: dark ? const Color(0xff211e1a) : const Color(0xfffffcf5),
        onSurface: dark ? const Color(0xfff7eee0) : const Color(0xff2c241b),
        onSurfaceVariant: dark
            ? const Color(0xffc7bcae)
            : const Color(0xff65594c),
        surfaceContainerLow: dark
            ? const Color(0xff26221d)
            : const Color(0xfff8f1e6),
        surfaceContainer: dark
            ? const Color(0xff2c2721)
            : const Color(0xfff4eadb),
        surfaceContainerHigh: dark
            ? const Color(0xff332d25)
            : const Color(0xfff6eddf),
        outline: dark ? const Color(0xff837366) : const Color(0xff9a8874),
        outlineVariant: dark
            ? const Color(0xff4c4237)
            : const Color(0xffdbcdb9),
      );
  final base = ThemeData(useMaterial3: true, colorScheme: colors);
  final border = OutlineInputBorder(borderRadius: BorderRadius.circular(14));
  final subtleBorder = border.copyWith(
    borderSide: BorderSide(color: colors.outlineVariant),
  );

  return base.copyWith(
    scaffoldBackgroundColor: dark
        ? const Color(0xff151310)
        : const Color(0xfff9f4eb),
    appBarTheme: AppBarTheme(
      backgroundColor: Colors.transparent,
      foregroundColor: colors.onSurface,
      surfaceTintColor: Colors.transparent,
      scrolledUnderElevation: 0,
      toolbarHeight: 60,
      titleTextStyle: base.textTheme.titleLarge?.copyWith(
        color: colors.onSurface,
        fontWeight: FontWeight.w700,
        fontSize: 20,
      ),
    ),
    cardTheme: CardThemeData(
      color: colors.surface,
      surfaceTintColor: Colors.transparent,
      elevation: 0,
      margin: EdgeInsets.zero,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(20),
        side: BorderSide(color: colors.outlineVariant.withValues(alpha: .65)),
      ),
    ),
    textTheme: base.textTheme.copyWith(
      headlineMedium: base.textTheme.headlineMedium?.copyWith(
        fontFamily: 'serif',
        fontWeight: FontWeight.w700,
        letterSpacing: -.5,
      ),
      headlineSmall: base.textTheme.headlineSmall?.copyWith(
        fontFamily: 'serif',
        fontWeight: FontWeight.w700,
        letterSpacing: -.3,
      ),
      titleMedium: base.textTheme.titleMedium?.copyWith(
        fontWeight: FontWeight.w700,
      ),
      bodyMedium: base.textTheme.bodyMedium?.copyWith(height: 1.43),
    ),
    filledButtonTheme: FilledButtonThemeData(
      style: FilledButton.styleFrom(
        minimumSize: const Size(48, 48),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
        textStyle: const TextStyle(fontWeight: FontWeight.w700),
      ),
    ),
    outlinedButtonTheme: OutlinedButtonThemeData(
      style: OutlinedButton.styleFrom(
        minimumSize: const Size(48, 48),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
        side: BorderSide(color: colors.outlineVariant),
      ),
    ),
    inputDecorationTheme: InputDecorationTheme(
      filled: true,
      fillColor: colors.surfaceContainerLow,
      contentPadding: const EdgeInsets.symmetric(horizontal: 15, vertical: 15),
      border: border,
      enabledBorder: subtleBorder,
      disabledBorder: subtleBorder,
      focusedBorder: border.copyWith(
        borderSide: BorderSide(color: colors.primary, width: 1.5),
      ),
    ),
    dialogTheme: DialogThemeData(
      backgroundColor: colors.surface,
      surfaceTintColor: Colors.transparent,
      constraints: const BoxConstraints(minWidth: 260, maxWidth: 460),
      insetPadding: const EdgeInsets.symmetric(horizontal: 18, vertical: 18),
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(24),
        side: BorderSide(color: colors.outlineVariant),
      ),
    ),
    bottomSheetTheme: BottomSheetThemeData(
      backgroundColor: colors.surface,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(25)),
      ),
    ),
    snackBarTheme: SnackBarThemeData(
      behavior: SnackBarBehavior.floating,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
    ),
    navigationBarTheme: NavigationBarThemeData(
      height: 64,
      backgroundColor: colors.surface,
      surfaceTintColor: Colors.transparent,
      indicatorColor: colors.primaryContainer,
      labelTextStyle: WidgetStateProperty.resolveWith(
        (states) => TextStyle(
          fontSize: 11,
          fontWeight: states.contains(WidgetState.selected)
              ? FontWeight.w700
              : FontWeight.w500,
          color: states.contains(WidgetState.selected)
              ? colors.onSurface
              : colors.onSurfaceVariant,
        ),
      ),
      iconTheme: WidgetStateProperty.resolveWith(
        (states) => IconThemeData(
          color: states.contains(WidgetState.selected)
              ? colors.onPrimaryContainer
              : colors.onSurfaceVariant,
          size: 22,
        ),
      ),
    ),
  );
}

import 'package:flutter/material.dart';
import 'package:motifnesia_mobile/app/routes/app_route.dart';
import 'package:motifnesia_mobile/app/routes/auth_routes.dart';
import 'package:motifnesia_mobile/app/routes/customer_routes.dart';
import 'package:motifnesia_mobile/app/routes/navigation.dart';
import 'package:motifnesia_mobile/core/api/api_contract.dart';
import 'package:motifnesia_mobile/core/session/session_controller.dart';
import 'package:motifnesia_mobile/shared/widgets/layout_blocks.dart';
import 'package:motifnesia_mobile/shared/layouts/app_scaffold.dart';

const _routes = [...customerRoutes, ...authRoutes];

class AppRouter {
  const AppRouter({required this.session, required this.toggleTheme});

  final SessionController session;
  final VoidCallback toggleTheme;

  Route<void> onGenerateRoute(RouteSettings settings) {
    final path = clientPath(settings.name) ?? '/';
    return MaterialPageRoute<void>(
      settings: RouteSettings(name: path, arguments: settings.arguments),
      builder: (_) => ListenableBuilder(
        listenable: session,
        builder: (context, _) => _buildPage(context, path),
      ),
    );
  }

  Widget _buildPage(BuildContext context, String path) {
    if (!session.ready) {
      return const Scaffold(body: Center(child: CircularProgressIndicator()));
    }

    var current = path;
    if (current == '/' ||
        (session.signedIn &&
            authRoutes.any(
              (route) => route.accepts(Uri.parse(current).path),
            ))) {
      current = session.home;
    }
    final uri = Uri.parse(current);
    AppRoute? route;
    for (final candidate in _routes) {
      if (candidate.accepts(uri.path)) {
        route = candidate;
        break;
      }
    }

    if (route == null) {
      return FullMessage(
        'Halaman tidak ditemukan',
        onBack: () => replaceStack(context, session.home),
      );
    }

    if (route.role != null && !session.signedIn) {
      if (AppScaffold.tabs.any((tab) => tab.$1 == uri.path)) {
        return AppScaffold(
          arguments: PageArguments(
            route: route,
            uri: uri,
            session: session,
            toggleTheme: toggleTheme,
          ),
          body: Center(
            child: Padding(
              padding: const EdgeInsets.all(24),
              child: Notice(
                icon: route.icon,
                title: 'Masuk untuk membuka ${route.title}',
                end: FilledButton(
                  onPressed: () => openPage(
                    context,
                    Uri(
                      path: '/login',
                      queryParameters: {'next': current},
                    ).toString(),
                  ),
                  child: const Text('Masuk'),
                ),
              ),
            ),
          ),
        );
      }
      return loginRoute.builder(
        PageArguments(
          route: loginRoute,
          uri: Uri(path: loginRoute.route),
          session: session,
          toggleTheme: toggleTheme,
          nextPath: current,
        ),
      );
    }

    return KeyedSubtree(
      key: ValueKey(current),
      child: route.builder(
        PageArguments(
          route: route,
          uri: uri,
          session: session,
          toggleTheme: toggleTheme,
          nextPath: authRoutes.any((route) => route.accepts(uri.path))
              ? permittedCustomerPath(uri.queryParameters['next'])
              : null,
        ),
      ),
    );
  }
}

String? permittedCustomerPath(Object? value) {
  final candidate = clientPath(value);
  if (candidate == null) return null;
  return customerRoutes.any((route) => route.accepts(Uri.parse(candidate).path))
      ? candidate
      : null;
}

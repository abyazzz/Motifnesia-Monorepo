import 'package:flutter/material.dart';
import 'package:motifnesia_mobile/app/routes/app_route.dart';
import 'package:motifnesia_mobile/app/routes/navigation.dart';
import 'package:motifnesia_mobile/shared/widgets/brand.dart';

class AppScaffold extends StatelessWidget {
  const AppScaffold({super.key, required this.arguments, required this.body});

  static const tabs = [
    ('/homePage', 'Beranda', Icons.home_outlined, Icons.home),
    ('/favorites', 'Favorit', Icons.favorite_border, Icons.favorite),
    ('/cart', 'Keranjang', Icons.shopping_bag_outlined, Icons.shopping_bag),
    ('/orders', 'Pesanan', Icons.receipt_long_outlined, Icons.receipt_long),
    ('/profile', 'Akun', Icons.person_outline, Icons.person),
  ];

  final PageArguments arguments;
  final Widget body;

  @override
  Widget build(BuildContext context) {
    final path = arguments.uri.path;
    final index = tabs.indexWhere((tab) => tab.$1 == path);
    final session = arguments.session;
    return Scaffold(
      appBar: AppBar(
        automaticallyImplyLeading: index < 0,
        leading: index < 0 && !Navigator.of(context).canPop()
            ? BackButton(onPressed: () => replaceStack(context, '/homePage'))
            : null,
        title: index == 0 ? const Brand() : Text(arguments.route.title),
        actions: [
          if (index >= 0 && session.signedIn)
            IconButton(
              tooltip: 'Notifikasi',
              onPressed: () => openPage(context, '/notifications'),
              icon: Badge.count(
                count: session.unreadNotifications,
                isLabelVisible: session.unreadNotifications > 0,
                child: const Icon(Icons.notifications_outlined),
              ),
            ),
        ],
      ),
      body: body,
      bottomNavigationBar:
          index < 0 || MediaQuery.viewInsetsOf(context).bottom > 0
          ? null
          : SafeArea(
              top: false,
              minimum: const EdgeInsets.fromLTRB(14, 0, 14, 12),
              child: Align(
                heightFactor: 1,
                child: ConstrainedBox(
                  constraints: const BoxConstraints(maxWidth: 480),
                  child: Material(
                    color: Theme.of(context).colorScheme.surface,
                    elevation: 5,
                    shadowColor: Colors.black54,
                    shape: RoundedRectangleBorder(
                      borderRadius: BorderRadius.circular(23),
                      side: BorderSide(
                        color: Theme.of(context).colorScheme.outlineVariant,
                      ),
                    ),
                    clipBehavior: Clip.antiAlias,
                    child: NavigationBar(
                      selectedIndex: index,
                      backgroundColor: Colors.transparent,
                      animationDuration: MediaQuery.disableAnimationsOf(context)
                          ? Duration.zero
                          : const Duration(milliseconds: 220),
                      labelBehavior: MediaQuery.sizeOf(context).width < 350
                          ? NavigationDestinationLabelBehavior.onlyShowSelected
                          : NavigationDestinationLabelBehavior.alwaysShow,
                      destinations: [
                        for (final tab in tabs)
                          NavigationDestination(
                            icon: Icon(tab.$3),
                            selectedIcon: Icon(tab.$4),
                            label: tab.$2,
                          ),
                      ],
                      onDestinationSelected: (selected) {
                        final target = tabs[selected].$1;
                        if (target != path) replaceStack(context, target);
                      },
                    ),
                  ),
                ),
              ),
            ),
    );
  }
}

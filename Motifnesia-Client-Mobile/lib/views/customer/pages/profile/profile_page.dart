import 'package:flutter/material.dart';
import 'package:motifnesia_mobile/app/routes/app_route.dart';
import 'package:motifnesia_mobile/app/routes/navigation.dart';
import 'package:motifnesia_mobile/core/api/api_contract.dart';
import 'package:motifnesia_mobile/core/api/motifnesia_api.dart';
import 'package:motifnesia_mobile/shared/layouts/api_page.dart';
import 'package:motifnesia_mobile/shared/layouts/app_scaffold.dart';
import 'package:motifnesia_mobile/shared/widgets/layout_blocks.dart';
import 'package:motifnesia_mobile/shared/widgets/metrics.dart';
import 'package:motifnesia_mobile/shared/widgets/photo.dart';
import 'package:motifnesia_mobile/views/customer/components/address_cards.dart';

class ProfilePage extends StatelessWidget {
  const ProfilePage(this.arguments, {super.key});

  final PageArguments arguments;

  @override
  Widget build(BuildContext context) {
    if (arguments.session.signedIn) return _CustomerProfile(arguments);
    return AppScaffold(
      arguments: arguments,
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          Notice(
            icon: Icons.person_outline,
            title: 'Akun Motifnesia',
            detail: 'Masuk untuk menyimpan favorit dan melacak pesanan.',
            end: FilledButton(
              onPressed: () => openPage(context, '/login?next=%2Fprofile'),
              child: const Text('Masuk'),
            ),
          ),
          ListTile(
            title: const Text('Daftar akun'),
            onTap: () => openPage(context, '/register'),
          ),
          ListTile(
            title: const Text('Lupa kata sandi'),
            onTap: () => openPage(context, '/forgot'),
          ),
          _themeTile(arguments),
        ],
      ),
    );
  }

  static Widget _themeTile(PageArguments arguments) => ListTile(
    leading: const Icon(Icons.brightness_6_outlined),
    title: const Text('Ganti tema'),
    onTap: arguments.toggleTheme,
  );
}

class _CustomerProfile extends ApiPage {
  const _CustomerProfile(super.arguments);

  @override
  ApiPageState<_CustomerProfile> createState() => _ProfilePageState();
}

class _ProfilePageState extends ApiPageState<_CustomerProfile> {
  @override
  Widget buildContent() {
    final profile = asMap(data['userProfile']);
    return StackGroup([
      Block(
        child: StackGroup([
          ListTile(
            contentPadding: EdgeInsets.zero,
            leading: Photo(
              api,
              profile['profile_pic_url'],
              width: 52,
              height: 52,
            ),
            title: Text(text(profile['full_name'], 'Akun saya')),
            subtitle: Text(text(profile['email'])),
          ),
          detailLine('Username', profile['username']),
          detailLine('Telepon', profile['phone_number']),
          detailLine('Tanggal lahir', date(profile['birth_date'])),
          detailLine('Jumlah pesanan', data['totalOrders']),
          detailLine('Total belanja', money(session.viewer['total_spending'])),
        ]),
      ),
      for (final (label, icon, target) in const [
        ('Ubah profil', Icons.edit_outlined, '/profile/edit'),
        ('Alamat', Icons.location_on_outlined, '/profile/addresses'),
        ('Membership', Icons.workspace_premium_outlined, '/membership'),
        ('Bantuan & Chat', Icons.chat_bubble_outline, '/chat'),
      ])
        ListTile(
          leading: Icon(icon),
          title: Text(label),
          trailing: const Icon(Icons.chevron_right),
          onTap: () async {
            await Navigator.pushNamed(context, target);
            if (mounted) await reload();
          },
        ),
      ProfilePage._themeTile(widget.arguments),
      ListTile(
        leading: const Icon(Icons.logout),
        title: const Text('Keluar'),
        onTap: () async {
          try {
            await session.logout();
          } on ApiFailure {
            // Logout clears the local session even when the API is unavailable.
          }
        },
      ),
    ]);
  }
}

class AddressesPage extends ApiPage {
  const AddressesPage(super.arguments, {super.key});

  @override
  ApiPageState<AddressesPage> createState() => _AddressesPageState();
}

class _AddressesPageState extends ApiPageState<AddressesPage>
    with AddressCards<AddressesPage> {
  @override
  String get apiPath => '/profile';

  @override
  Widget buildContent() => StackGroup(addressCards(editable: true));
}

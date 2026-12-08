import 'dart:math';

import 'package:flutter/material.dart';
import 'package:motifnesia_mobile/app/routes/navigation.dart';
import 'package:motifnesia_mobile/core/api/api_contract.dart';
import 'package:motifnesia_mobile/shared/forms/form_view.dart';
import 'package:motifnesia_mobile/shared/layouts/api_page.dart';
import 'package:motifnesia_mobile/shared/widgets/action_controls.dart';
import 'package:motifnesia_mobile/shared/widgets/layout_blocks.dart';
import 'package:motifnesia_mobile/shared/widgets/metrics.dart';

class MembershipPage extends ApiPage {
  const MembershipPage(super.arguments, {super.key});

  @override
  ApiPageState<MembershipPage> createState() => _MembershipPageState();
}

class _MembershipPageState extends ApiPageState<MembershipPage> {
  final _redeemKeys = <String, String>{};

  @override
  Widget buildContent() {
    final user = asMap(data['user']);
    final benefits = asMap(user['membership_tier_info']);
    final active = truth(user['membership_active']);
    final rewards = records(data['rewards']);
    final plans = records(data['plans']);
    final tiers = records(data['tiers']);
    final activePurchase = asMap(data['activePurchase']);
    final pendingPurchase = asMap(data['pendingPurchase']);
    final purchases = records(data['purchases']);
    return StackGroup([
      Notice(
        icon: Icons.workspace_premium_outlined,
        title: active
            ? '${text(benefits['name'], 'Member')} · ${whole(user['reward_points'])} poin'
            : 'Membership Motifnesia',
        detail: active
            ? 'Diskon ${(100 * number(benefits['discount'])).round()}% · Pengali poin ${text(benefits['multiplier'], '1')}×'
            : 'Dapatkan poin dan tukarkan dengan voucher belanja.',
      ),
      if (!active && truth(user['is_member']))
        actionButton(
          'Hubungi admin',
          Icons.chat_bubble_outline,
          () => openPage(context, '/chat'),
        )
      else if (!active)
        inlineForm(
          [
            FormFieldSpec(
              'name',
              'Nama lengkap',
              initial: user['full_name'] ?? user['name'],
            ),
            FormFieldSpec(
              'email',
              'Email',
              initial: user['email'],
              kind: FieldKind.email,
            ),
            FormFieldSpec(
              'phone',
              'Nomor telepon',
              initial: user['phone_number'],
            ),
          ],
          '/membership/register',
          label: 'Daftar membership',
          follow: false,
        )
      else ...[
        Block(
          child: StackGroup([
            detailLine('Total belanja', money(user['total_spending'])),
            if (text(benefits['next_tier']).isNotEmpty)
              detailLine('Tier berikutnya', benefits['next_tier']),
            LinearProgressIndicator(
              value: (number(benefits['progress_percentage']) / 100)
                  .clamp(0.0, 1.0)
                  .toDouble(),
            ),
            actionGroup([
              actionButton(
                'Riwayat poin',
                Icons.history,
                () => openPage(context, '/membership/history'),
              ),
              actionButton(
                'Voucher saya',
                Icons.confirmation_num_outlined,
                () => openPage(context, '/membership/vouchers'),
              ),
            ]),
          ]),
        ),
        if (activePurchase.isNotEmpty)
          Notice(
            icon: Icons.workspace_premium_outlined,
            title: text(activePurchase['plan_name'], 'Paket aktif'),
            detail: 'Aktif sampai ${date(activePurchase['ends_at'])}',
          ),
        if (pendingPurchase.isNotEmpty)
          actionButton(
            'Lanjutkan pembayaran membership',
            Icons.payment_outlined,
            () => _payment(pendingPurchase),
          ),
        if (plans.isNotEmpty) const PageHeading('Paket membership'),
        for (final plan in plans)
          Block(
            child: StackGroup([
              PageHeading(
                text(plan['name']),
                subtitle: text(plan['description']),
              ),
              detailLine('Harga', money(plan['price'])),
              detailLine('Masa aktif', '${plan['duration_days']} hari'),
              detailLine(
                'Diskon tambahan',
                '${number(plan['discount_percent'])}%',
              ),
              if (pendingPurchase.isEmpty &&
                  (activePurchase.isEmpty ||
                      text(activePurchase['membership_plan_id']) == idOf(plan)))
                FilledButton.tonal(
                  onPressed: busy
                      ? null
                      : () => prompt(
                          'Pilih metode pembayaran',
                          '/membership/plans/${idOf(plan)}/buy',
                          const [
                            FormFieldSpec(
                              'payment_channel',
                              'Metode pembayaran',
                              kind: FieldKind.choice,
                              initial: 'echannel',
                              options: {
                                'echannel': 'Mandiri Bill Payment',
                                'other_qris': 'QRIS',
                              },
                            ),
                          ],
                          follow: true,
                        ),
                  child: Text(
                    activePurchase.isEmpty ? 'Beli paket' : 'Perpanjang paket',
                  ),
                ),
            ]),
          ),
        if (purchases.isNotEmpty)
          const PageHeading('Riwayat pembayaran membership'),
        for (final purchase in purchases)
          ListTile(
            title: Text(text(purchase['plan_name'], 'Membership')),
            subtitle: Text(
              '${date(purchase['created_at'])} · ${paymentLabel(purchase['payment_status'])}',
            ),
            trailing: const Icon(Icons.chevron_right),
            onTap: () => _payment(purchase),
          ),
        const PageHeading('Tukar poin'),
        if (rewards.isEmpty) emptyMessage('Belum ada reward aktif.'),
        for (final reward in rewards)
          Block(
            child: StackGroup([
              PageHeading(
                text(reward['title']),
                subtitle: text(reward['description']),
              ),
              detailLine('Manfaat', reward['discount_label']),
              detailLine('Poin diperlukan', reward['points_required']),
              FilledButton(
                onPressed:
                    whole(user['reward_points']) <
                            whole(reward['points_required']) ||
                        busy
                    ? null
                    : () {
                        final id = idOf(reward);
                        action(
                          '/membership/redeem/$id',
                          fields: {
                            'request_key': _redeemKeys.putIfAbsent(id, _uuid),
                          },
                          follow: true,
                          onSuccess: () => _redeemKeys.remove(id),
                        );
                      },
                child: const Text('Tukar poin'),
              ),
            ]),
          ),
      ],
      if (tiers.isNotEmpty)
        Block(
          child: StackGroup([
            const PageHeading('Tingkat membership'),
            for (final tier in tiers)
              detailLine(
                text(tier['name']),
                '${money(tier['minimum_spending'])} · Diskon ${number(tier['discount_percent'])}%',
              ),
          ]),
        ),
    ]);
  }

  Future<void> _payment(Json purchase) async {
    await Navigator.pushNamed(
      context,
      '/membership/payments/${idOf(purchase)}',
    );
    if (mounted) await reload();
  }

  String _uuid() {
    final random = Random.secure();
    final values = List.generate(16, (_) => random.nextInt(256));
    values[6] = (values[6] & 0x0f) | 0x40;
    values[8] = (values[8] & 0x3f) | 0x80;
    final hex = values
        .map((value) => value.toRadixString(16).padLeft(2, '0'))
        .join();
    return '${hex.substring(0, 8)}-${hex.substring(8, 12)}-${hex.substring(12, 16)}-${hex.substring(16, 20)}-${hex.substring(20)}';
  }
}

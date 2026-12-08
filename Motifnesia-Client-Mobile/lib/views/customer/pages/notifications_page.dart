import 'package:flutter/material.dart';
import 'package:motifnesia_mobile/app/routes/app_router.dart';
import 'package:motifnesia_mobile/app/routes/navigation.dart';
import 'package:motifnesia_mobile/core/api/api_contract.dart';
import 'package:motifnesia_mobile/shared/layouts/api_page.dart';
import 'package:motifnesia_mobile/shared/widgets/action_controls.dart';
import 'package:motifnesia_mobile/shared/widgets/layout_blocks.dart';
import 'package:motifnesia_mobile/shared/widgets/notification_card.dart';

class NotificationsPage extends ApiPage {
  const NotificationsPage(super.arguments, {super.key});

  @override
  ApiPageState<NotificationsPage> createState() => _NotificationsPageState();
}

class _NotificationsPageState extends ApiPageState<NotificationsPage> {
  @override
  Widget buildContent() {
    final items = records(data['notifications']);
    return StackGroup([
      actionGroup([
        actionButton(
          'Tandai semua dibaca',
          Icons.done_all,
          busy ? null : () => action('/notifications/mark-all-read'),
        ),
      ]),
      if (items.isEmpty) emptyMessage('Belum ada notifikasi.'),
      for (final item in items)
        NotificationCard(
          notification: item,
          actions: [
            if (_link(item) case final String link)
              actionButton(
                'Lihat detail',
                Icons.chevron_right,
                busy
                    ? null
                    : () {
                        if (truth(item['is_read'])) {
                          openPage(context, link);
                        } else {
                          action(
                            '/notifications/${idOf(item)}/read',
                            onSuccess: () => openPage(context, link),
                          );
                        }
                      },
              )
            else if (!truth(item['is_read']))
              actionButton(
                'Tandai dibaca',
                Icons.done,
                busy ? null : () => action('/notifications/${idOf(item)}/read'),
              ),
          ],
        ),
      pagination(data['notifications']),
    ]);
  }

  String? _link(Json notification) {
    final context = asMap(notification['data']);
    if (notification['type'] == 'return' && whole(context['return_id']) > 0) {
      return '/returns/${context['return_id']}';
    }
    final value = permittedCustomerPath(notification['link']);
    if (value == '/profile' && notification['type'] == 'order')
      return '/orders';
    if (value == '/returns') return '/orders?tab=returns';
    return value;
  }
}

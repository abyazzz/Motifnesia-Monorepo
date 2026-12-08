import 'package:flutter/material.dart';
import 'package:motifnesia_mobile/core/api/api_contract.dart';
import 'package:motifnesia_mobile/shared/layouts/api_page.dart';
import 'package:motifnesia_mobile/shared/widgets/chat_panel.dart';

class CustomerChatPage extends ApiPage {
  const CustomerChatPage(super.arguments, {super.key});

  @override
  ApiPageState<CustomerChatPage> createState() => _CustomerChatPageState();
}

class _CustomerChatPageState extends ApiPageState<CustomerChatPage> {
  @override
  Widget layoutContent(Widget content) => Center(
    child: ConstrainedBox(
      constraints: const BoxConstraints(maxWidth: 680),
      child: content,
    ),
  );

  @override
  Widget buildContent() => ChatPanel(
    api: api,
    chat: asMap(data['chat']),
    messages: records(data['messages']),
    pastChats: records(data['pastChats']),
    archive: truth(data['archive']),
    draft: asMap(data['draftProduct']),
  );
}

import 'dart:async';
import 'dart:math';

import 'package:flutter/material.dart';
import 'package:motifnesia_mobile/app/routes/navigation.dart';
import 'package:motifnesia_mobile/core/api/api_contract.dart';
import 'package:motifnesia_mobile/core/api/motifnesia_api.dart';
import 'package:motifnesia_mobile/shared/widgets/layout_blocks.dart';
import 'package:motifnesia_mobile/shared/widgets/photo.dart';

class ChatPanel extends StatefulWidget {
  const ChatPanel({
    super.key,
    required this.api,
    required this.chat,
    required this.messages,
    required this.pastChats,
    required this.archive,
    required this.draft,
  });

  final MotifnesiaApi api;
  final Json chat;
  final List<Json> messages;
  final List<Json> pastChats;
  final bool archive;
  final Json draft;

  @override
  State<ChatPanel> createState() => _ChatPanelState();
}

class _ChatPanelState extends State<ChatPanel> {
  final _input = TextEditingController();
  final _scroll = ScrollController();
  late final List<Json> _messages = List.of(widget.messages);
  late final List<Json> _pastChats = List.of(widget.pastChats);
  late Json _draft = widget.draft;
  late int _chatId = whole(widget.chat['id']);
  late String _status = text(widget.chat['status']);
  late int _cursor = _messages.isEmpty ? 0 : whole(_messages.last['id']);
  late final Timer _timer;
  ({String text, int productId, String id})? _attempt;
  bool _sending = false;
  bool _polling = false;
  bool _closing = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    if (!widget.archive) {
      _timer = Timer.periodic(const Duration(seconds: 3), (_) => _poll());
    }
    _scrollToEnd();
  }

  @override
  void dispose() {
    if (!widget.archive) _timer.cancel();
    _input.dispose();
    _scroll.dispose();
    super.dispose();
  }

  void _scrollToEnd({bool animate = false}) {
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted || !_scroll.hasClients) return;
      final end = _scroll.position.maxScrollExtent;
      if (animate && !MediaQuery.disableAnimationsOf(context)) {
        _scroll.animateTo(
          end,
          duration: const Duration(milliseconds: 210),
          curve: Curves.easeOutCubic,
        );
      } else {
        _scroll.jumpTo(end);
      }
    });
  }

  void _switchThread(int id) {
    if (_chatId == id) return;
    _chatId = id;
    _messages.clear();
    _cursor = 0;
  }

  void _merge(List<Json> updates) {
    final seen = _messages.map(idOf).toSet();
    _messages.addAll(updates.where((item) => seen.add(idOf(item))));
    _messages.sort((a, b) => whole(a['id']).compareTo(whole(b['id'])));
  }

  Future<void> _poll() async {
    if (_polling ||
        _sending ||
        _closing ||
        !mounted ||
        ModalRoute.of(context)?.isCurrent == false) {
      return;
    }
    _polling = true;
    final startId = _chatId;
    final current = _chatId == 0 || _status == 'closed';
    try {
      final response = await widget.api.get(
        current ? '/chat/messages' : '/chat/$_chatId/messages',
        query: {
          'last_message_id': '$_cursor',
          if (current && _chatId != 0) 'known_chat_id': '$_chatId',
        },
      );
      if (!mounted || _sending || _closing || startId != _chatId) return;
      final incoming = records(response['messages']);
      final id = whole(response['chat_id']);
      final status = text(response['status']);
      if (incoming.isEmpty && id == _chatId && status == _status) return;
      final nearEnd = !_scroll.hasClients || _scroll.position.extentAfter < 72;
      setState(() {
        if (status == 'closed' && _status != 'closed') _rememberClosed();
        _switchThread(id);
        _status = status;
        _merge(incoming);
        if (incoming.isNotEmpty) _cursor = whole(incoming.last['id']);
      });
      if (nearEnd && incoming.isNotEmpty) _scrollToEnd();
    } on ApiFailure {
      // Show the last successful history until the connection comes back.
    } finally {
      _polling = false;
    }
  }

  Future<void> _send() async {
    final message = _input.text.trim();
    if (_sending || _closing || (message.isEmpty && _draft.isEmpty)) return;
    final productId = whole(_draft['id']);
    if (_attempt?.text != message || _attempt?.productId != productId) {
      _attempt = (text: message, productId: productId, id: _newMessageId());
    }
    setState(() {
      _sending = true;
      _error = null;
    });
    try {
      final result = asMap(
        await widget.api.request(
          'POST',
          '/chat/send',
          data: {
            if (_status == 'active') 'chat_id': _chatId,
            if (productId > 0) 'product_id': productId,
            'message': message,
            'client_id': _attempt!.id,
          },
        ),
      );
      if (!mounted) return;
      setState(() {
        _switchThread(whole(result['chat_id']));
        _status = 'active';
        _merge([asMap(result['message'])]);
        _draft = {};
        _attempt = null;
        _input.clear();
      });
      _scrollToEnd(animate: true);
    } on ApiFailure catch (problem) {
      if (mounted) setState(() => _error = problem.message);
    } finally {
      if (mounted) setState(() => _sending = false);
    }
    if (mounted) unawaited(_poll());
  }

  Future<void> _close() async {
    final accepted = await showDialog<bool>(
      context: context,
      builder: (dialog) => AlertDialog(
        title: const Text('Akhiri percakapan?'),
        content: const Text('Pesan akan tetap tersedia di riwayat chat.'),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialog),
            child: const Text('Batal'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(dialog, true),
            child: const Text('Akhiri'),
          ),
        ],
      ),
    );
    if (!mounted || accepted != true || _sending || _closing) return;
    setState(() => _closing = true);
    try {
      await widget.api.request('POST', '/chat/$_chatId/close');
      if (!mounted) return;
      setState(() {
        _rememberClosed();
        _status = 'closed';
        _error = null;
      });
    } on ApiFailure catch (problem) {
      if (mounted) setState(() => _error = problem.message);
    } finally {
      if (mounted) setState(() => _closing = false);
    }
  }

  void _rememberClosed() {
    if (_chatId > 0 &&
        !_pastChats.any((chat) => whole(chat['id']) == _chatId)) {
      _pastChats.insert(0, {
        'id': _chatId,
        'subject': 'Percakapan #$_chatId',
        'last_message_at': DateTime.now().toIso8601String(),
      });
    }
  }

  String _newMessageId() {
    final random = Random.secure();
    final bytes = List.generate(16, (_) => random.nextInt(256));
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    final value = bytes
        .map((byte) => byte.toRadixString(16).padLeft(2, '0'))
        .join();
    return [
      value.substring(0, 8),
      value.substring(8, 12),
      value.substring(12, 16),
      value.substring(16, 20),
      value.substring(20),
    ].join('-');
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final colors = theme.colorScheme;
    return LayoutBuilder(
      builder: (context, bounds) => Column(
        children: [
          if (widget.archive ||
              (bounds.maxHeight > 265 &&
                  (_status.isNotEmpty || _pastChats.isNotEmpty)))
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 0, 8, 0),
              child: Row(
                children: [
                  Expanded(
                    child: Text(
                      _status == 'closed'
                          ? 'Percakapan selesai'
                          : _status == 'active'
                          ? 'Percakapan aktif'
                          : 'Percakapan',
                      style: theme.textTheme.titleMedium,
                    ),
                  ),
                  if (_status == 'active' && !widget.archive)
                    IconButton(
                      tooltip: 'Akhiri chat',
                      onPressed: _sending || _closing ? null : _close,
                      icon: const Icon(Icons.close_rounded),
                    ),
                  if (_pastChats.isNotEmpty)
                    PopupMenuButton<int>(
                      tooltip: 'Riwayat chat',
                      icon: const Icon(Icons.history_rounded),
                      onSelected: (id) {
                        if (id != _chatId || !widget.archive) {
                          openPage(context, '/chat?chat_id=$id');
                        }
                      },
                      itemBuilder: (_) => [
                        for (final chat in _pastChats)
                          PopupMenuItem(
                            value: whole(chat['id']),
                            child: Text(
                              '${text(chat['subject'], 'Percakapan')} · '
                              '${date(chat['last_message_at'] ?? chat['created_at'])}',
                            ),
                          ),
                      ],
                    ),
                ],
              ),
            ),
          Expanded(
            child: _messages.isEmpty
                ? _draft.isNotEmpty
                      ? const SizedBox.shrink()
                      : Center(
                          child: Padding(
                            padding: const EdgeInsets.symmetric(horizontal: 20),
                            child: Text(
                              'Tanyakan produk, pesanan, atau retur ke admin.',
                              textAlign: TextAlign.center,
                              style: TextStyle(color: colors.onSurfaceVariant),
                            ),
                          ),
                        )
                : ListView.builder(
                    controller: _scroll,
                    padding: const EdgeInsets.fromLTRB(14, 8, 14, 12),
                    itemCount: _messages.length,
                    itemBuilder: (context, index) => _bubble(_messages[index]),
                  ),
          ),
          if (widget.archive)
            Padding(
              padding: const EdgeInsets.all(12),
              child: OutlinedButton(
                onPressed: () =>
                    Navigator.of(context).pushReplacementNamed('/chat'),
                child: const Text('Buka chat aktif'),
              ),
            )
          else
            ConstrainedBox(
              constraints: BoxConstraints(maxHeight: bounds.maxHeight * .76),
              child: SingleChildScrollView(
                reverse: true,
                padding: const EdgeInsets.fromLTRB(12, 2, 12, 12),
                child: _composer(),
              ),
            ),
        ],
      ),
    );
  }

  Widget _bubble(Json item) {
    final colors = Theme.of(context).colorScheme;
    final fromMe = !truth(item['is_admin']);
    final ink = fromMe ? colors.onPrimaryContainer : colors.onSurface;
    final product = asMap(item['product']);
    final message = text(item['message']);
    final promo = text(item['promo_title']);
    final time = text(item['created_at']);
    return Align(
      alignment: fromMe ? Alignment.centerRight : Alignment.centerLeft,
      child: FractionallySizedBox(
        widthFactor: product.isNotEmpty ? .9 : .86,
        alignment: fromMe ? Alignment.centerRight : Alignment.centerLeft,
        child: Align(
          alignment: fromMe ? Alignment.centerRight : Alignment.centerLeft,
          child: Container(
            margin: const EdgeInsets.symmetric(vertical: 4),
            padding: const EdgeInsets.all(12),
            decoration: BoxDecoration(
              color: fromMe
                  ? colors.primaryContainer
                  : colors.surfaceContainerHigh,
              borderRadius: BorderRadius.circular(18).copyWith(
                bottomRight: fromMe ? const Radius.circular(5) : null,
                bottomLeft: fromMe ? null : const Radius.circular(5),
              ),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              mainAxisSize: MainAxisSize.min,
              children: [
                if (product.isNotEmpty) _product(product),
                if (promo.isNotEmpty)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 5),
                    child: Text(
                      'Promo · $promo',
                      style: TextStyle(color: ink, fontWeight: FontWeight.w800),
                    ),
                  ),
                if (message.isNotEmpty)
                  Padding(
                    padding: EdgeInsets.only(top: product.isEmpty ? 0 : 5),
                    child: Text(message, style: TextStyle(color: ink)),
                  ),
                if (time.isNotEmpty)
                  Padding(
                    padding: const EdgeInsets.only(top: 5),
                    child: Text(
                      time,
                      style: TextStyle(
                        color: ink.withValues(alpha: .72),
                        fontSize: 11,
                      ),
                    ),
                  ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Widget _composer() {
    final colors = Theme.of(context).colorScheme;
    return Block(
      padding: const EdgeInsets.all(10),
      child: StackGroup([
        if (_draft.isNotEmpty)
          Padding(
            padding: const EdgeInsets.fromLTRB(2, 2, 2, 0),
            child: StackGroup([
              Text(
                'Lampiran produk · Belum terkirim',
                style: TextStyle(
                  color: colors.primary,
                  fontWeight: FontWeight.w700,
                ),
              ),
              _product(_draft),
            ], gap: 6),
          ),
        if (_error != null)
          Semantics(
            liveRegion: true,
            child: Text(_error!, style: TextStyle(color: colors.error)),
          ),
        Row(
          crossAxisAlignment: CrossAxisAlignment.end,
          children: [
            Expanded(
              child: TextField(
                controller: _input,
                readOnly: _sending || _closing,
                maxLength: 1000,
                maxLines: 4,
                minLines: 1,
                keyboardType: TextInputType.multiline,
                textInputAction: TextInputAction.newline,
                decoration: InputDecoration(
                  labelText: _draft.isEmpty
                      ? 'Tulis pesan'
                      : 'Pertanyaan (opsional)',
                  counterText: '',
                ),
              ),
            ),
            const SizedBox(width: 8),
            ValueListenableBuilder(
              valueListenable: _input,
              builder: (context, input, _) => IconButton.filled(
                tooltip: 'Kirim pesan',
                style: IconButton.styleFrom(minimumSize: const Size(48, 48)),
                onPressed:
                    _sending ||
                        _closing ||
                        (_draft.isEmpty && input.text.trim().isEmpty)
                    ? null
                    : _send,
                icon: _sending
                    ? const SizedBox.square(
                        dimension: 18,
                        child: CircularProgressIndicator(strokeWidth: 2),
                      )
                    : const Icon(Icons.send_rounded),
              ),
            ),
          ],
        ),
      ], gap: 8),
    );
  }

  Widget _product(Json product) {
    final colors = Theme.of(context).colorScheme;
    return Material(
      color: colors.surfaceContainer,
      borderRadius: BorderRadius.circular(12),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: () => openPage(context, '/products/${idOf(product)}'),
        child: Padding(
          padding: const EdgeInsets.all(8),
          child: Row(
            children: [
              Photo(
                widget.api,
                product['image_url'],
                width: 50,
                height: 54,
                radius: 8,
              ),
              const SizedBox(width: 9),
              Expanded(
                child: StackGroup([
                  Text(
                    text(product['name'], 'Produk'),
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                    style: TextStyle(
                      color: colors.onSurface,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                  Text(
                    '${text(product['sku'])} · ${money(product['price'])}',
                    style: TextStyle(
                      color: colors.onSurfaceVariant,
                      fontSize: 12,
                    ),
                  ),
                ], gap: 3),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

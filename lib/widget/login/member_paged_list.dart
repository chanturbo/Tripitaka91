import 'package:flutter/material.dart';

import 'member_api.dart';
import 'report_ui.dart';

/// Builds one row of a [MemberPagedList]. [reload] refetches from page 1,
/// for after an action changed the list on the server.
typedef MemberRowBuilder =
    Widget Function(
      BuildContext context,
      Map<String, dynamic> row,
      int index,
      bool compact,
      VoidCallback reload,
    );

/// A page of its own for a member-page list, styled like the member tabs.
class MemberListPage extends StatelessWidget {
  const MemberListPage({super.key, required this.title, required this.body});
  final String title;
  final Widget body;
  @override
  Widget build(BuildContext context) {
    final theme = reportTheme(context);
    return Theme(
      data: theme,
      child: Scaffold(
        appBar: AppBar(title: Text(title)),
        backgroundColor: theme.scaffoldBackgroundColor,
        body: SafeArea(
          top: false,
          child: Center(
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 1100),
              child: body,
            ),
          ),
        ),
      ),
    );
  }
}

/// An endless list over a paged `app_member_api.php` action.
///
/// Give it a new key when [params] change so it starts again from page 1.
class MemberPagedList extends StatefulWidget {
  const MemberPagedList({
    super.key,
    required this.action,
    required this.filter,
    required this.empty,
    required this.itemBuilder,
    this.params = const {},
  });
  final String action;
  final Map<String, String> params;
  final Widget filter;
  final String empty;
  final MemberRowBuilder itemBuilder;
  @override
  State<MemberPagedList> createState() => _MemberPagedListState();
}

class _MemberPagedListState extends State<MemberPagedList> {
  final _scroll = ScrollController();
  final _rows = <Map<String, dynamic>>[];
  int _page = 1;
  int _generation = 0;
  bool _loading = false, _hasMore = true, _compact = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _scroll.addListener(() {
      if (_scroll.position.extentAfter < 300 && _error == null) _load();
    });
    _load();
  }

  @override
  void dispose() {
    _scroll.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    if (_loading || !_hasMore) return;
    final generation = _generation;
    setState(() {
      _loading = true;
      _error = null;
    });
    String? error;
    ({List<Map<String, dynamic>> rows, bool hasMore})? batch;
    try {
      batch = await MemberApi.page(widget.action, _page, widget.params);
    } on MemberApiException catch (e) {
      error = e.message;
    } catch (_) {
      error = 'โหลดข้อมูลไม่สำเร็จ';
    }
    if (!mounted || generation != _generation) return;
    setState(() {
      _loading = false;
      _error = error;
      if (batch != null) {
        _rows.addAll(batch.rows);
        _hasMore = batch.hasMore;
        _page++;
      }
    });
  }

  void _reload() {
    setState(() {
      _generation++;
      _rows.clear();
      _page = 1;
      _hasMore = true;
      _loading = false;
      _error = null;
    });
    _load();
  }

  @override
  Widget build(BuildContext context) {
    return ReportFeed(
      controller: _scroll,
      filter: widget.filter,
      compact: _compact,
      onToggle: () => setState(() => _compact = !_compact),
      count: _rows.length,
      loading: _loading,
      retry: _error == null ? null : (_rows.isEmpty ? _reload : _load),
      extra: _error == null
          ? null
          : Padding(
              padding: const EdgeInsets.only(top: 10),
              child: Text(
                _error!,
                style: TextStyle(color: Theme.of(context).colorScheme.error),
              ),
            ),
      empty: widget.empty,
      itemBuilder: (context, index) =>
          widget.itemBuilder(context, _rows[index], index, _compact, _reload),
    );
  }
}

/// A card for member-page items that are not a plain wrong/right word pair.
class MemberCard extends StatelessWidget {
  const MemberCard({
    super.key,
    required this.number,
    required this.title,
    required this.compact,
    this.location,
    this.status,
    this.children = const [],
    this.actions = const [],
  });
  final int number;
  final String title;
  final bool compact;
  final String? location;
  final Widget? status;
  final List<Widget> children, actions;

  @override
  Widget build(BuildContext context) {
    final c = Theme.of(context).colorScheme;
    final header = Wrap(
      spacing: 10,
      runSpacing: 6,
      crossAxisAlignment: WrapCrossAlignment.center,
      children: [
        Text(
          '#$number',
          style: TextStyle(color: c.primary, fontWeight: FontWeight.w700),
        ),
        if (location != null)
          Text(
            location!,
            style: TextStyle(
              color: c.onSurfaceVariant,
              fontWeight: FontWeight.w600,
            ),
          ),
        ?status,
      ],
    );
    final body = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        ...children,
        if (actions.isNotEmpty) ...[
          Divider(height: 24, color: c.outlineVariant),
          Wrap(
            spacing: 8,
            runSpacing: 6,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: actions,
          ),
        ],
      ],
    );
    return Card(
      clipBehavior: Clip.antiAlias,
      child: compact
          ? Theme(
              data: Theme.of(
                context,
              ).copyWith(dividerColor: Colors.transparent),
              child: ExpansionTile(
                tilePadding: const EdgeInsets.symmetric(
                  horizontal: 14,
                  vertical: 3,
                ),
                title: Text(
                  title,
                  style: const TextStyle(fontWeight: FontWeight.w600),
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                ),
                subtitle: header,
                childrenPadding: const EdgeInsets.fromLTRB(14, 6, 14, 14),
                children: [body],
              ),
            )
          : Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  header,
                  const SizedBox(height: 10),
                  Text(
                    title,
                    style: const TextStyle(
                      fontWeight: FontWeight.w700,
                      fontSize: 15,
                    ),
                  ),
                  body,
                ],
              ),
            ),
    );
  }
}

/// A labelled block of text inside a [MemberCard].
class MemberText extends StatelessWidget {
  const MemberText(this.label, this.text, {super.key, this.highlight});
  final String label, text;

  /// Marked wherever it occurs in [text].
  final String? highlight;

  @override
  Widget build(BuildContext context) {
    final c = Theme.of(context).colorScheme;
    final mark = highlight;
    final parts = mark == null || mark.isEmpty ? [text] : text.split(mark);
    final spans = <TextSpan>[];
    for (var i = 0; i < parts.length; i++) {
      if (i > 0) {
        spans.add(
          TextSpan(
            text: mark,
            style: TextStyle(
              fontWeight: FontWeight.w700,
              color: c.error,
              backgroundColor: c.error.withValues(alpha: .11),
            ),
          ),
        );
      }
      spans.add(TextSpan(text: parts[i]));
    }
    return Padding(
      padding: const EdgeInsets.only(top: 10),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            label,
            style: TextStyle(
              fontSize: 12,
              color: c.onSurfaceVariant,
              fontWeight: FontWeight.w600,
            ),
          ),
          const SizedBox(height: 3),
          Text.rich(
            TextSpan(children: spans),
            style: const TextStyle(fontSize: 14, height: 1.55),
          ),
        ],
      ),
    );
  }
}

/// "เล่ม 1 · หน้า 12ก · บรรทัด 9" from a row's position fields.
String memberLocation(
  Object? book,
  Object? page,
  Object? pageSub,
  Object? line,
) => 'เล่ม $book  ·  หน้า $page${pageSub ?? ''}  ·  บรรทัด $line';

/// Shows [message] from a member action, in red when it failed.
void showMemberResult(BuildContext context, bool success, String message) {
  final c = Theme.of(context).colorScheme;
  ScaffoldMessenger.maybeOf(context)?.showSnackBar(
    SnackBar(content: Text(message), backgroundColor: success ? null : c.error),
  );
}

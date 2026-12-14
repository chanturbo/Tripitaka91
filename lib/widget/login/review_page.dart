import 'package:flutter/material.dart';

import 'member_api.dart';
import 'member_paged_list.dart';
import 'report_ui.dart';

/// "ช่วยตรวจสอบ": reports the system could not apply on its own and that need
/// a person to decide (member.php's review section): pick between conflicting
/// proposals, type the correct line, confirm an earlier full-line edit, or
/// flag that a report does not match the text.
class ReviewPage extends StatefulWidget {
  const ReviewPage({super.key});
  @override
  State<ReviewPage> createState() => _ReviewPageState();
}

class _ReviewPageState extends State<ReviewPage> {
  String _bucket = '';

  static const _buckets = {
    '': 'ทั้งหมด',
    'conflict': 'ข้อเสนอขัดแย้งกัน',
    'ambiguous_occurrence': 'คำซ้ำในบรรทัด',
    'manual_fulltext_changed': 'ข้อความเปลี่ยนไปแล้ว',
    'no_match,noop_or_empty,line_not_found': 'ไม่พบ/ไม่ตรง',
  };

  static const _labels = {
    'conflict': 'ข้อเสนอขัดแย้งกัน',
    'ambiguous_occurrence': 'คำซ้ำในบรรทัด',
    'manual_fulltext_changed': 'ข้อความเปลี่ยนไปแล้ว',
    'no_match': 'ไม่พบคำนี้ในบรรทัด',
    'noop_or_empty': 'ไม่มีอะไรต้องแก้',
    'line_not_found': 'ไม่พบบรรทัดนี้',
  };

  static Map<String, String> _position(Map<String, dynamic> row) => {
    'book': '${row['book']}',
    'page': '${row['page']}',
    'page_sub': '${row['page_sub'] ?? ''}',
    'line': '${row['line']}',
  };

  Future<void> _run(
    BuildContext context,
    String action,
    Map<String, String> params,
    VoidCallback reload,
  ) async {
    try {
      final result = await MemberApi.call(action, params);
      if (!context.mounted) return;
      final ok = result['success'] == true;
      showMemberResult(
        context,
        ok,
        '${result['message'] ?? (ok ? 'บันทึกเรียบร้อยแล้ว' : 'บันทึกไม่สำเร็จ')}',
      );
      if (ok) reload();
    } on MemberApiException catch (e) {
      if (context.mounted) showMemberResult(context, false, e.message);
    }
  }

  Future<void> _propose(
    BuildContext context,
    Map<String, dynamic> row,
    String prefill,
    VoidCallback reload,
  ) async {
    final text = await showDialog<String>(
      context: context,
      builder: (_) => _ProposeDialog(
        location: memberLocation(
          row['book'],
          row['page'],
          row['page_sub'],
          row['line'],
        ),
        current: '${(row['detail'] as Map?)?['current_text'] ?? ''}',
        prefill: prefill,
      ),
    );
    if (text == null || !context.mounted) return;
    await _run(context, 'review_propose', {
      ..._position(row),
      'book_detail_new': text,
    }, reload);
  }

  Future<void> _confirmExisting(
    BuildContext context,
    Map<String, dynamic> row,
    VoidCallback reload,
  ) async {
    final ok = await confirmMemberReport(
      context,
      'ยืนยันคำแก้เดิมนี้หรือไม่',
      Text('${(row['detail'] as Map?)?['book_detail_new'] ?? ''}'),
    );
    if (ok && context.mounted) {
      await _run(context, 'review_confirm', _position(row), reload);
    }
  }

  Future<void> _flag(
    BuildContext context,
    Map<String, dynamic> row,
    VoidCallback reload,
  ) async {
    final ok = await confirmMemberReport(
      context,
      'แจ้งว่ารายการนี้ไม่ตรงกับตัวบทหรือไม่',
      const Text('ผู้ดูแลระบบจะตรวจสอบรายการนี้อีกครั้ง'),
    );
    if (ok && context.mounted) {
      await _run(context, 'review_flag_invalid', _position(row), reload);
    }
  }

  Widget _row(
    BuildContext context,
    Map<String, dynamic> row,
    int index,
    bool compact,
    VoidCallback reload,
  ) {
    final c = Theme.of(context).colorScheme;
    final bucket = '${row['bucket']}';
    final detail = row['detail'] is Map ? row['detail'] as Map : const {};
    final current = '${detail['current_text'] ?? ''}';
    final reporters = row['reporters'] is List
        ? (row['reporters'] as List).join(', ')
        : '';
    final children = <Widget>[];
    final actions = <Widget>[];
    switch (bucket) {
      case 'conflict':
        children.add(MemberText('เนื้อหาปัจจุบัน', current));
        children.add(
          const MemberText('เลือกข้อเสนอที่ถูกต้อง แล้วตรวจก่อนส่ง', ''),
        );
        final variants = detail['variants'] is Map
            ? (detail['variants'] as Map).keys.map((k) => '$k')
            : const <String>[];
        for (final text in variants) {
          actions.add(
            ReportAction(
              text,
              Icons.touch_app_outlined,
              onPressed: () => _propose(context, row, text, reload),
            ),
          );
        }
        actions.add(
          ReportAction(
            'พิมพ์ข้อความที่ถูกต้อง',
            Icons.edit_outlined,
            primary: true,
            onPressed: () => _propose(context, row, '', reload),
          ),
        );
      case 'ambiguous_occurrence':
        final ambiguous = detail['ambiguous'];
        final word = ambiguous is List && ambiguous.isNotEmpty
            ? ambiguous.first is List && (ambiguous.first as List).isNotEmpty
                  ? '${(ambiguous.first as List).first}'
                  : null
            : null;
        children.add(MemberText('เนื้อหาปัจจุบัน', current, highlight: word));
        children.add(
          const MemberText(
            'พบคำที่แจ้งซ้ำกันหลายครั้งในบรรทัดนี้',
            'โปรดพิมพ์บรรทัดที่ถูกต้องทั้งบรรทัด',
          ),
        );
        actions.add(
          ReportAction(
            'พิมพ์ข้อความที่ถูกต้อง',
            Icons.edit_outlined,
            primary: true,
            onPressed: () => _propose(context, row, current, reload),
          ),
        );
      case 'manual_fulltext_changed':
        final proposed = '${detail['book_detail_new'] ?? ''}';
        children.addAll([
          MemberText(
            'ที่แจ้งไว้ (เนื้อหาเดิมตอนแจ้ง)',
            '${detail['reported_old'] ?? ''}',
          ),
          MemberText('เนื้อหาปัจจุบัน', current),
          MemberText('ข้อความที่เสนอแก้', proposed),
        ]);
        actions.addAll([
          ReportAction(
            'ยืนยันคำแก้เดิม',
            Icons.check_rounded,
            primary: true,
            onPressed: () => _confirmExisting(context, row, reload),
          ),
          ReportAction(
            'พิมพ์ใหม่',
            Icons.edit_outlined,
            onPressed: () => _propose(context, row, proposed, reload),
          ),
        ]);
      default:
        children.add(
          bucket == 'line_not_found'
              ? const MemberText('', 'ไม่พบบรรทัดนี้ในฐานข้อมูลปัจจุบัน')
              : MemberText('เนื้อหาปัจจุบัน', current.isEmpty ? '–' : current),
        );
        if (reporters.isNotEmpty) {
          children.add(MemberText('ผู้แจ้ง', reporters));
        }
        actions.add(
          row['already_flagged'] == true
              ? ReportAction('คุณแจ้งไว้แล้ว', Icons.flag, color: c.outline)
              : ReportAction(
                  'แจ้งว่าไม่ตรง',
                  Icons.flag_outlined,
                  color: c.error,
                  onPressed: () => _flag(context, row, reload),
                ),
        );
        actions.add(
          ReportAction(
            '${row['flag_count'] ?? 0} คนแจ้ง',
            Icons.people_outline,
            color: c.onSurfaceVariant,
          ),
        );
    }
    return MemberCard(
      number: index + 1,
      compact: compact,
      title: _labels[bucket] ?? bucket,
      location: memberLocation(
        row['book'],
        row['page'],
        row['page_sub'],
        row['line'],
      ),
      status: reporters.isEmpty
          ? null
          : ReportAction(
              'แจ้งโดย $reporters',
              Icons.person_outline,
              color: c.onSurfaceVariant,
            ),
      actions: actions,
      children: children,
    );
  }

  @override
  Widget build(BuildContext context) {
    return MemberListPage(
      title: 'ช่วยตรวจสอบ',
      body: MemberPagedList(
        key: ValueKey(_bucket),
        action: 'review_list',
        params: {if (_bucket.isNotEmpty) 'bucket': _bucket},
        filter: ReportFilter(
          values: _buckets,
          selected: _bucket,
          onChange: (value) => setState(() => _bucket = value),
        ),
        empty: 'ไม่พบรายการที่รอตรวจสอบ',
        itemBuilder: _row,
      ),
    );
  }
}

class _ProposeDialog extends StatefulWidget {
  const _ProposeDialog({
    required this.location,
    required this.current,
    required this.prefill,
  });
  final String location, current, prefill;
  @override
  State<_ProposeDialog> createState() => _ProposeDialogState();
}

class _ProposeDialogState extends State<_ProposeDialog> {
  late final _text = TextEditingController(text: widget.prefill);
  String? _error;

  @override
  void dispose() {
    _text.dispose();
    super.dispose();
  }

  void _submit() {
    final text = _text.text.trim();
    if (text.isEmpty) {
      setState(() => _error = 'กรุณากรอกข้อความที่ถูกต้อง');
      return;
    }
    Navigator.pop(context, text);
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      scrollable: true,
      title: const Text('เสนอข้อความที่ถูกต้อง'),
      content: SizedBox(
        width: 560,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(widget.location),
            if (widget.current.isNotEmpty)
              MemberText('เนื้อหาปัจจุบัน', widget.current),
            const SizedBox(height: 14),
            TextField(
              controller: _text,
              autofocus: true,
              minLines: 3,
              maxLines: 8,
              decoration: InputDecoration(
                labelText: 'ข้อความที่ถูกต้องทั้งบรรทัด',
                errorText: _error,
                border: const OutlineInputBorder(),
              ),
            ),
          ],
        ),
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.pop(context),
          child: const Text('ยกเลิก'),
        ),
        FilledButton(onPressed: _submit, child: const Text('ส่งข้อเสนอ')),
      ],
    );
  }
}

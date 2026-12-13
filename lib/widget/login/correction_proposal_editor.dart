import 'dart:convert';
import 'report_ui.dart';

import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;
import 'package:provider/provider.dart';
import 'package:tripitaka91/utils/constants/api_constants.dart';
import 'package:tripitaka91/utils/providers/user_provider.dart';

typedef CorrectionPosition = ({
  String book,
  String page,
  String pageSub,
  String line,
});

class CorrectionProposalEditor extends StatefulWidget {
  const CorrectionProposalEditor({
    super.key,
    required this.position,
    required this.onClose,
  });

  final CorrectionPosition position;
  final VoidCallback onClose;

  @override
  State<CorrectionProposalEditor> createState() =>
      _CorrectionProposalEditorState();
}

class _CorrectionProposalEditorState extends State<CorrectionProposalEditor> {
  final _text = TextEditingController();
  Map<String, dynamic>? _detail;
  String _message = '';
  bool _busy = false;
  bool _sent = false;

  @override
  void initState() {
    super.initState();
    _request();
  }

  @override
  void dispose() {
    _text.dispose();
    super.dispose();
  }

  Future<void> _request({bool submit = false}) async {
    if (_busy) return;
    final user = context.read<UserProvider>().user;
    if (user == null) {
      setState(() => _message = 'กรุณาเข้าสู่ระบบก่อนเสนอคำแก้');
      return;
    }
    final position = widget.position;
    final fields = {
      'token': tSecretAPIKey,
      'username': user.username,
      'action': submit ? 'proposal_submit' : 'proposal_detail',
      'book': position.book,
      'page': position.page,
      'page_sub': position.pageSub,
      'line': position.line,
      if (submit) 'proposal': _text.text,
      if (submit) 'revision': _detail!['revision'] as String,
    };

    setState(() {
      _busy = true;
      _message = submit ? 'กำลังส่งข้อเสนอ...' : 'กำลังโหลดข้อมูลบรรทัด...';
    });
    try {
      final response = await http.post(
        Uri.parse(tURLupdateLogEdit),
        body: fields,
      );
      if (!mounted) return;
      if (response.statusCode != 200) throw const FormatException();
      final result = jsonDecode(utf8.decode(response.bodyBytes));
      if (result['success'] != true || submit) {
        setState(() {
          _message = '${result['message'] ?? 'ดำเนินการไม่สำเร็จ'}';
          if (!submit) _detail = null;
          if (submit) _sent = result['success'] == true;
        });
        return;
      }
      final detail = result['data'] as Map<String, dynamic>;
      final proposals = detail['proposals'] as List<dynamic>;
      _text.text =
          (proposals.length == 1 ? proposals.first : detail['current_text'])
              as String;
      setState(() {
        _detail = detail;
        _message = '';
        _sent = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(
        () => _message = submit
            ? 'ส่งข้อเสนอไม่สำเร็จ กรุณาลองอีกครั้ง'
            : 'โหลดข้อมูลไม่สำเร็จ',
      );
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final position = widget.position;
    final detail = _detail;
    final theme = Theme.of(context);
    return SingleChildScrollView(
      padding: const EdgeInsets.all(16),
      child: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 860),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              TextButton.icon(
                onPressed: widget.onClose,
                icon: const Icon(Icons.arrow_back),
                label: const Text('กลับไปที่รายการ'),
              ),
              Text('ตรวจและเสนอคำแก้', style: theme.textTheme.headlineSmall),
              Text(
                'เล่ม ${position.book} หน้า ${position.page}${position.pageSub} บรรทัด ${position.line}',
              ),
              if (_message.isNotEmpty)
                Semantics(liveRegion: true, child: Text(_message)),
              if (detail != null && !_sent) ...[
                const SizedBox(height: 16),
                Text('คำแจ้งของสมาชิก', style: theme.textTheme.titleMedium),
                for (final report in detail['reports'] as List<dynamic>)
                  Padding(
                    padding: const EdgeInsets.only(top: 10),
                    child: Card(
                      child: Padding(
                        padding: const EdgeInsets.all(14),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            ReportComparison(
                              original:
                                  report['tripitaka91_wordincorrect']
                                      ?.toString() ??
                                  '–',
                              proposed:
                                  report['tripitaka91_wordcorrect']
                                      ?.toString() ??
                                  '–',
                            ),
                            const SizedBox(height: 10),
                            Text('แจ้งโดย ${report['tripitaka91_user']}'),
                            if ((report['tripitaka91_wordcorrectcomment'] ?? '')
                                .toString()
                                .trim()
                                .isNotEmpty)
                              Text(
                                report['tripitaka91_wordcorrectcomment']
                                    .toString(),
                                style: TextStyle(
                                  color: theme.colorScheme.onSurfaceVariant,
                                ),
                              ),
                          ],
                        ),
                      ),
                    ),
                  ),
                for (final proposal in detail['proposals'] as List<dynamic>)
                  Text('ข้อเสนอเดิม: $proposal'),
                const SizedBox(height: 16),
                Text('ข้อความปัจจุบัน', style: theme.textTheme.titleMedium),
                const SizedBox(height: 8),
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(14),
                    child: SelectableText(
                      detail['current_text'] as String,
                      style: const TextStyle(fontSize: 17, height: 1.55),
                    ),
                  ),
                ),
                const SizedBox(height: 16),
                TextField(
                  controller: _text,
                  enabled: !_busy,
                  minLines: 3,
                  maxLines: 4,
                  maxLength: 150,
                  decoration: const InputDecoration(
                    labelText: 'ข้อความที่เสนอแก้เต็มบรรทัด',
                    border: OutlineInputBorder(),
                  ),
                ),
                const Text(
                  'ส่งไว้รอตรวจยืนยัน หากเปลี่ยนคำเสนอเดิม ระบบจะเริ่มนับการยืนยันใหม่จากผู้เสนอครั้งนี้',
                ),
                const SizedBox(height: 12),
                FilledButton.icon(
                  icon: const Icon(Icons.send_outlined, size: 18),
                  onPressed: _busy ? null : () => _request(submit: true),
                  label: const Text('ส่งข้อเสนอ'),
                ),
              ],
              TextButton(
                onPressed: _busy ? null : () => _request(),
                child: const Text('โหลดข้อมูลล่าสุด'),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

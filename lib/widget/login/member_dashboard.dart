import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;
import 'package:intl/intl.dart';
import 'package:tripitaka91/utils/constants/api_constants.dart';
import 'package:tripitaka91/utils/models/users.dart';
import 'report_ui.dart';

typedef OpenMemberReport = void Function(int tab, String status);

class MemberWelcome extends StatelessWidget {
  const MemberWelcome({
    super.key,
    required this.user,
    required this.edit,
    required this.read,
  });
  final Users user;
  final VoidCallback edit, read;

  @override
  Widget build(BuildContext context) {
    final name = '${user.firstNameid}${user.firstName} ${user.lastName}'.trim();
    final display = name.isEmpty ? user.username : name;
    final admin = user.levelAccess == '1';
    return DecoratedBox(
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(22),
        gradient: const LinearGradient(
          colors: [Color(0xff203657), Color(0xff354e96)],
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
        ),
      ),
      child: LayoutBuilder(
        builder: (context, box) {
          final wide =
              box.maxWidth >= 800 * MediaQuery.textScalerOf(context).scale(1);
          final identity = Row(
            children: [
              CircleAvatar(
                radius: wide ? 34 : 25,
                backgroundColor: const Color(0xffe5ecff),
                foregroundColor: const Color(0xff294488),
                child: Text(
                  display.isEmpty
                      ? '–'
                      : display.characters.first.toUpperCase(),
                  style: TextStyle(
                    fontSize: wide ? 30 : 23,
                    fontWeight: FontWeight.bold,
                  ),
                ),
              ),
              const SizedBox(width: 14),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Icon(
                          admin
                              ? Icons.verified_user_outlined
                              : Icons.person_outline,
                          size: 16,
                          color: const Color(0xffffd78c),
                        ),
                        const SizedBox(width: 6),
                        Expanded(
                          child: Text(
                            admin ? 'ผู้ดูแลระบบ' : 'สมาชิก Tripitaka91',
                            style: const TextStyle(
                              color: Color(0xffffdfaa),
                              fontWeight: FontWeight.w600,
                              fontSize: 13,
                            ),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 4),
                    Text(
                      'สวัสดี $display',
                      style: TextStyle(
                        color: Colors.white,
                        fontSize: wide ? 24 : 20,
                        fontWeight: FontWeight.bold,
                      ),
                    ),
                    if (user.email.isNotEmpty)
                      Text(
                        user.email,
                        style: const TextStyle(
                          color: Color(0xffe2eaff),
                          fontSize: 14,
                        ),
                      ),
                  ],
                ),
              ),
            ],
          );
          final actions = Wrap(
            spacing: 10,
            runSpacing: 6,
            children: [
              FilledButton.icon(
                style: FilledButton.styleFrom(
                  backgroundColor: Colors.white,
                  foregroundColor: const Color(0xff294488),
                  padding: const EdgeInsets.symmetric(horizontal: 14),
                ),
                onPressed: read,
                icon: const Icon(Icons.menu_book_rounded, size: 18),
                label: const Text('อ่านพระไตรปิฎก'),
              ),
              OutlinedButton.icon(
                style: OutlinedButton.styleFrom(
                  backgroundColor: Colors.white.withValues(alpha: .06),
                  foregroundColor: Colors.white,
                  side: const BorderSide(color: Color(0xff9bb1df)),
                  padding: const EdgeInsets.symmetric(horizontal: 14),
                ),
                onPressed: edit,
                icon: const Icon(Icons.edit_outlined, size: 17),
                label: const Text('แก้ไขโปรไฟล์'),
              ),
            ],
          );
          return Padding(
            padding: EdgeInsets.all(wide ? 26 : 18),
            child: wide
                ? Row(
                    children: [
                      Expanded(child: identity),
                      const SizedBox(width: 16),
                      actions,
                    ],
                  )
                : Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    spacing: 15,
                    children: [identity, actions],
                  ),
          );
        },
      ),
    );
  }
}

class DashboardPanel extends StatelessWidget {
  const DashboardPanel(
    this.title,
    this.icon,
    this.child, {
    super.key,
    this.trailing,
  });
  final String title;
  final IconData icon;
  final Widget child;
  final Widget? trailing;
  @override
  Widget build(BuildContext context) {
    final c = Theme.of(context).colorScheme;
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              children: [
                Icon(icon, color: c.primary, size: 21),
                const SizedBox(width: 9),
                Expanded(
                  child: Text(
                    title,
                    style: const TextStyle(
                      fontSize: 17,
                      fontWeight: FontWeight.bold,
                    ),
                  ),
                ),
                ?trailing,
              ],
            ),
            const SizedBox(height: 12),
            child,
          ],
        ),
      ),
    );
  }
}

class _Counts {
  final int total, pending, confirmed, disputes;
  _Counts(Map<String, dynamic> data)
    : total = data['total'] as int,
      pending = data['pending'] as int,
      confirmed = data['confirmed'] as int,
      disputes = data['pending_disputes'] as int? ?? 0;
}

class _Summary {
  final _Counts text, speech, systemText, systemSpeech;
  _Summary(Map<String, dynamic> data)
    : text = _Counts(data['text']),
      speech = _Counts(data['speech']),
      systemText = _Counts(data['system_text']),
      systemSpeech = _Counts(data['system_speech']);
}

class MemberActivity extends StatefulWidget {
  const MemberActivity({
    super.key,
    required this.username,
    required this.open,
    required this.disputes,
  });
  final String username;
  final OpenMemberReport open;
  final VoidCallback disputes;
  @override
  State<MemberActivity> createState() => _MemberActivityState();
}

class _MemberActivityState extends State<MemberActivity> {
  Future<_Summary>? _summary;
  final _number = NumberFormat.decimalPattern('en_US');
  TabController? _tabs;
  bool _away = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final tabs = DefaultTabController.maybeOf(context);
    if (tabs == _tabs) return;
    _tabs?.removeListener(_tabChanged);
    _tabs = tabs;
    _tabs?.addListener(_tabChanged);
  }

  void _tabChanged() {
    if (_tabs!.index != 0) {
      _away = true;
    } else if (_away && !_tabs!.indexIsChanging) {
      _away = false;
      _refresh();
    }
  }

  @override
  void dispose() {
    _tabs?.removeListener(_tabChanged);
    super.dispose();
  }

  Future<_Summary> _fetch() async {
    final response = await http
        .post(
          Uri.parse(tURLshowlogEditSum),
          body: {
            'token': tSecretAPIKey,
            'username': widget.username,
            'dashboard': '1',
          },
        )
        .timeout(const Duration(seconds: 20));
    if (response.statusCode != 200) throw const FormatException();
    final data = jsonDecode(utf8.decode(response.bodyBytes));
    if (data['success'] != true) throw const FormatException();
    return _Summary(data);
  }

  void _refresh() {
    setState(() {
      _summary = null;
    });
  }

  Widget _grid(List<Widget> tiles, {int? maxColumns}) => LayoutBuilder(
    builder: (context, box) {
      final width = box.maxWidth / MediaQuery.textScalerOf(context).scale(1);
      final cols = width >= 720
          ? (maxColumns ?? tiles.length)
          : width >= 246
          ? 2
          : 1;
      const gap = 10.0;
      return Wrap(
        spacing: gap,
        runSpacing: gap,
        children: [
          for (final (index, tile) in tiles.indexed)
            SizedBox(
              width:
                  cols == 2 && tiles.length.isOdd && index == tiles.length - 1
                  ? box.maxWidth
                  : (box.maxWidth - gap * (cols - 1)) / cols,
              child: tile,
            ),
        ],
      );
    },
  );

  Widget _stat(
    String label,
    IconData icon,
    Color accent,
    int count,
    VoidCallback tap,
  ) {
    return Material(
      color: accent.withValues(alpha: .075),
      borderRadius: BorderRadius.circular(14),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: tap,
        child: Padding(
          padding: const EdgeInsets.all(12),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Icon(icon, size: 20, color: accent),
                  const Spacer(),
                  Icon(
                    Icons.arrow_forward_ios_rounded,
                    size: 13,
                    color: accent,
                  ),
                ],
              ),
              const SizedBox(height: 8),
              FittedBox(
                fit: BoxFit.scaleDown,
                child: Text(
                  _number.format(count),
                  style: TextStyle(
                    fontSize: 25,
                    height: 1.25,
                    color: accent,
                    fontWeight: FontWeight.bold,
                  ),
                ),
              ),
              const SizedBox(height: 3),
              Text(
                label,
                style: const TextStyle(
                  fontSize: 14,
                  fontWeight: FontWeight.w600,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _stats(_Counts data, bool speech) {
    final c = Theme.of(context).colorScheme;
    final tab = speech ? 1 : 3;
    final amber = c.brightness == Brightness.dark
        ? const Color(0xffffca81)
        : const Color(0xff92520d);
    return _grid([
      _stat(
        'ทั้งหมด',
        Icons.inbox_outlined,
        c.primary,
        data.total,
        () => widget.open(tab, 'all'),
      ),
      _stat(
        'รอดำเนินการ',
        Icons.schedule_rounded,
        amber,
        data.pending,
        () => widget.open(tab, 'pending'),
      ),
      _stat(
        'แก้ไขแล้ว',
        Icons.check_circle_outline,
        reportGreen(context),
        data.confirmed,
        () => widget.open(tab, 'confirmed'),
      ),
      if (!speech)
        _stat(
          'ข้อโต้แย้งรอตรวจ',
          Icons.forum_outlined,
          c.error,
          data.disputes,
          widget.disputes,
        ),
    ]);
  }

  Widget _progress(String title, _Counts data, Color accent) {
    final fraction = data.total == 0 ? 0.0 : data.confirmed / data.total;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Wrap(
          alignment: WrapAlignment.spaceBetween,
          spacing: 8,
          children: [
            Text(
              title,
              style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 16),
            ),
            Text(
              '${(fraction * 100).toStringAsFixed(1)}%',
              style: TextStyle(
                fontSize: 16,
                color: accent,
                fontWeight: FontWeight.bold,
              ),
            ),
          ],
        ),
        const SizedBox(height: 9),
        LinearProgressIndicator(
          value: fraction,
          minHeight: 9,
          color: accent,
          backgroundColor: accent.withValues(alpha: .12),
          borderRadius: BorderRadius.circular(8),
          semanticsLabel: '$title แก้ไขแล้ว',
        ),
        const SizedBox(height: 8),
        Text(
          'แก้ไขแล้ว ${_number.format(data.confirmed)} จาก ${_number.format(data.total)} รายการ  ·  รอดำเนินการ ${_number.format(data.pending)}',
          style: TextStyle(
            color: Theme.of(context).colorScheme.onSurfaceVariant,
          ),
        ),
      ],
    );
  }

  @override
  Widget build(BuildContext context) {
    final c = Theme.of(context).colorScheme;
    return FutureBuilder<_Summary>(
      future: _summary ??= _fetch(),
      builder: (context, snapshot) {
        final data = snapshot.data;
        final loading = snapshot.connectionState == ConnectionState.waiting;
        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 16,
          children: [
            DashboardPanel(
              'กิจกรรมของฉัน',
              Icons.bar_chart_rounded,
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  if (loading) const LinearProgressIndicator(),
                  if (snapshot.hasError)
                    OutlinedButton.icon(
                      onPressed: _refresh,
                      icon: const Icon(Icons.refresh),
                      label: const Text('โหลดสถิติไม่สำเร็จ ลองอีกครั้ง'),
                    ),
                  if (data != null) ...[
                    const Text(
                      'คำผิดคำถูก',
                      style: TextStyle(fontWeight: FontWeight.w600),
                    ),
                    const SizedBox(height: 8),
                    _stats(data.text, false),
                    const SizedBox(height: 18),
                    const Text(
                      'การอ่านออกเสียง',
                      style: TextStyle(fontWeight: FontWeight.w600),
                    ),
                    const SizedBox(height: 8),
                    _stats(data.speech, true),
                  ],
                ],
              ),
              trailing: IconButton(
                tooltip: 'อัปเดตสถิติ',
                onPressed: loading ? null : _refresh,
                icon: Icon(Icons.refresh_rounded, color: c.primary),
              ),
            ),
            DashboardPanel(
              'เครื่องมือสมาชิก',
              Icons.grid_view_rounded,
              _grid([
                for (final (icon, label, tab, filter) in const [
                  (Icons.edit_outlined, 'คำผิดที่ฉันแจ้ง', 3, 'all'),
                  (Icons.fact_check_outlined, 'รอยืนยันคำแก้', 4, '0'),
                  (Icons.manage_search_rounded, 'ช่วยเสนอคำแก้', 4, '4'),
                  (
                    Icons.record_voice_over_outlined,
                    'คำอ่านที่ฉันแจ้ง',
                    1,
                    'all',
                  ),
                  (Icons.headphones_outlined, 'ช่วยยืนยันคำอ่าน', 2, '0'),
                ])
                  OutlinedButton(
                    style: OutlinedButton.styleFrom(
                      padding: const EdgeInsets.symmetric(
                        vertical: 16,
                        horizontal: 6,
                      ),
                    ),
                    onPressed: () => widget.open(tab, filter),
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Icon(icon, size: 24),
                        const SizedBox(height: 9),
                        Text(label, textAlign: TextAlign.center),
                      ],
                    ),
                  ),
              ], maxColumns: 5),
            ),
            if (data != null)
              DashboardPanel(
                'ภาพรวมทั้งระบบ',
                Icons.trending_up_rounded,
                _grid([
                  _progress('คำผิดคำถูก', data.systemText, c.primary),
                  _progress(
                    'การอ่านออกเสียง',
                    data.systemSpeech,
                    reportGreen(context),
                  ),
                ], maxColumns: 2),
              ),
          ],
        );
      },
    );
  }
}

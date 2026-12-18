import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';
import 'member_api.dart';

const _types = {
  "apply": "อนุมัติ",
  "revert": "ย้อนกลับ",
  "report": "แจ้งคำผิด",
  "proposal": "เสนอคำแก้",
  "confirm": "ยืนยัน",
  "dispute": "เปิดข้อโต้แย้ง",
  "accepted": "รับข้อโต้แย้ง",
  "rejected": "ปิดข้อโต้แย้ง",
  "comment": "อภิปราย",
  "request": "ขอผู้เชี่ยวชาญตรวจ",
  "reference": "หลักฐาน",
  "verdict": "ความเห็นผู้เชี่ยวชาญ",
  "withdraw": "ถอนคำขอตรวจ",
};
const _categories = {
  "ocr": "อักษรตกจาก OCR",
  "marks": "สระหรือวรรณยุกต์",
  "space": "เว้นวรรค",
  "old": "สะกดแบบเดิม",
  "pali": "ศัพท์บาลี",
  "missing": "ข้อความตกหล่น",
  "meaning": "อาจเปลี่ยนความหมาย",
  "other": "ทั่วไป",
};
typedef _Row = Map<String, dynamic>;
typedef _Params = Map<String, String>;

void openReviewCommunity(
  BuildContext context, [
  String? book,
  String? page,
  String? sub,
  String? line,
]) {
  Navigator.of(context).push(
    MaterialPageRoute<void>(
      builder: (_) => ReviewCommunity(
        position: book == null
            ? null
            : {'book': book, 'page': page!, 'page_sub': sub!, 'line': line!},
      ),
    ),
  );
}

class ReviewCommunity extends StatefulWidget {
  const ReviewCommunity({
    super.key,
    this.position,
    this.fetch = MemberApi.call,
  });
  final Map<String, String>? position;
  final Future<Map<String, dynamic>> Function(String, Map<String, String>)
  fetch;
  @override
  State<ReviewCommunity> createState() => _ReviewCommunityState();
}

class _ReviewCommunityState extends State<ReviewCommunity> {
  _Row data = {};
  bool busy = false;
  String? error;
  String get op => widget.position != null
      ? 'line'
      : queue
      ? 'queue'
      : 'inbox';
  bool queue = false;
  int offset = 0;
  String filter = 'all';
  List<_Row> get events => (data['events'] as List? ?? []).cast<_Row>();
  @override
  void initState() {
    super.initState();
    load();
  }

  Future<_Row> call(_Params params) async {
    final response = await widget.fetch('community', {
      ...?widget.position,
      ...params,
    });
    if (response['success'] != true) {
      throw MemberApiException(response['message'] ?? 'ไม่สำเร็จ');
    }
    return response;
  }

  Future<void> load([_Params? change]) async {
    if (busy) return;
    setState(() {
      busy = true;
      error = null;
    });
    try {
      if (change != null) await call(change);
      data = await call({'op': op, 'offset': '$offset'});
    } catch (e) {
      error = e is MemberApiException
          ? e.message
          : 'โหลดข้อมูลไม่ได้ กรุณาลองอีกครั้ง';
    } finally {
      if (mounted) {
        setState(() {
          busy = false;
        });
      }
    }
  }

  String label(_Row r) {
    final suffix = r['line'].toString() == '0' ? '' : ' บรรทัด ${r["line"]}';
    return 'เล่ม ${r["book"]} หน้า ${r["page"]}${r["page_sub"]}$suffix';
  }

  _Params position(_Row r) => {
    for (final key in ['book', 'page', 'page_sub', 'line'])
      key: r[key].toString(),
  };
  void open(_Row e) {
    if (!queue && e['id'] != null) load({'op': 'seen', 'id': '${e["id"]}'});
    Navigator.push(
      context,
      MaterialPageRoute<void>(
        builder: (_) =>
            ReviewCommunity(position: position(e), fetch: widget.fetch),
      ),
    ).then((_) {
      if (mounted) load();
    });
  }

  Future<void> compose([_Row? parent, bool verdict = false]) async {
    final sources = <String, String>{};
    String kind = verdict ? 'verdict' : 'comment',
        category = parent?['category'] ?? 'other',
        body = '',
        url = '';
    final change = await showDialog<_Params>(
      context: context,
      builder: (context) => StatefulBuilder(
        builder: (context, update) => AlertDialog(
          insetPadding: const EdgeInsets.symmetric(
            horizontal: 18,
            vertical: 24,
          ),
          titleTextStyle: Theme.of(context).textTheme.titleMedium?.copyWith(
            fontWeight: FontWeight.w700,
            fontSize: 16,
          ),
          title: Text(
            verdict
                ? 'บันทึกผลตรวจ'
                : parent == null
                ? 'ร่วมตรวจชำระ'
                : 'ตอบ #${parent["id"]}',
          ),
          content: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                if (!verdict)
                  DropdownButton<String>(
                    isExpanded: true,
                    value: kind,
                    items: [
                      for (final k in ['comment', 'reference', 'request'])
                        DropdownMenuItem(value: k, child: Text(_types[k]!)),
                    ],
                    onChanged: (k) => update(() => kind = k!),
                  ),
                DropdownButton<String>(
                  isExpanded: true,
                  value: category,
                  items: [
                    for (final e in _categories.entries)
                      DropdownMenuItem(value: e.key, child: Text(e.value)),
                  ],
                  onChanged: (k) => update(() => category = k!),
                ),
                TextField(
                  minLines: 3,
                  maxLines: 5,
                  style: const TextStyle(fontSize: 14, height: 1.5),
                  maxLength: 2000,
                  decoration: const InputDecoration(
                    border: OutlineInputBorder(),
                    alignLabelWithHint: true,
                    labelText: 'สมาชิกทุกคนอ่านได้',
                    hintText: 'เหตุผลหรือฉบับ เล่ม หน้า บรรทัด',
                  ),
                  onChanged: (s) => update(() => body = s),
                ),
                if (kind == 'reference') ...[
                  TextField(
                    keyboardType: TextInputType.url,
                    decoration: const InputDecoration(
                      labelText: 'ลิงก์ https (ถ้ามี)',
                    ),
                    onChanged: (s) => url = s,
                  ),
                  for (final field in const {
                    'title': 'ชื่อหนังสือ',
                    'edition': 'ฉบับ',
                    'publisher': 'สำนักพิมพ์',
                    'published_year': 'ปีพิมพ์',
                    'citation': 'เล่ม หน้า บรรทัด',
                    'excerpt': 'ข้อความจากต้นฉบับ',
                  }.entries)
                    TextFormField(
                      initialValue: sources[field.key],
                      decoration: InputDecoration(labelText: field.value),
                      onChanged: (s) => sources[field.key] = s,
                    ),
                ],
              ],
            ),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(context),
              child: const Text('ยกเลิก'),
            ),
            FilledButton(
              onPressed: body.trim().isEmpty
                  ? null
                  : () => Navigator.pop(context, {
                      'op': kind,
                      'body': body,
                      'category': category,
                      if (kind == 'reference') 'url': url,
                      if (kind == 'reference') ...sources,
                      if (parent != null) 'id': '${parent["id"]}',
                    }),
              child: const Text('ส่ง'),
            ),
          ],
        ),
      ),
    );
    if (change != null && mounted) await load(change);
  }

  Future<void> withdraw(_Row e) async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text('ถอนคำขอตรวจ #${e["id"]}'),
        content: const Text(
          'ถอนเฉพาะคำขอนี้ หากมีคำขออื่นค้างอยู่ บรรทัดนี้จะยังรอผลตรวจจากผู้เชี่ยวชาญ',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('ยกเลิก'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, true),
            child: const Text('ถอนคำขอ'),
          ),
        ],
      ),
    );
    if (ok == true && mounted) {
      await load({'op': 'withdraw', 'id': '${e["id"]}'});
    }
  }

  ColorScheme get colors => Theme.of(context).colorScheme;

  Widget heading(String text) => Padding(
    padding: const EdgeInsets.only(top: 16, bottom: 8),
    child: Text(
      text,
      style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w700),
    ),
  );

  Widget empty(String text) => Container(
    padding: const EdgeInsets.symmetric(vertical: 20, horizontal: 12),
    alignment: Alignment.center,
    decoration: BoxDecoration(
      color: colors.surfaceContainerLow,
      borderRadius: BorderRadius.circular(12),
    ),
    child: Text(
      text,
      textAlign: TextAlign.center,
      style: TextStyle(fontSize: 14, color: colors.onSurfaceVariant),
    ),
  );

  String group(_Row e) => switch (e['kind']) {
    'reference' => 'reference',
    'comment' || 'request' || 'verdict' || 'withdraw' => 'talk',
    _ => 'history',
  };

  Widget timeline(_Row e) {
    final (icon, accent) = switch (group(e)) {
      'talk' => (Icons.forum_outlined, colors.primary),
      'reference' => (Icons.menu_book_outlined, colors.tertiary),
      _ => (Icons.history, colors.secondary),
    };
    final id = e['id'].toString();
    final url = e['url'] as String?;
    final author = e['alias_id'] == null
        ? 'ระบบ/ไม่ระบุ'
        : 'สมาชิก ${e["alias_id"]}';
    return Card.outlined(
      margin: const EdgeInsets.only(bottom: 12),
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Wrap(
              crossAxisAlignment: WrapCrossAlignment.center,
              spacing: 8,
              runSpacing: 4,
              children: [
                Container(
                  decoration: BoxDecoration(
                    color: accent.withAlpha(22),
                    borderRadius: BorderRadius.circular(7),
                  ),
                  padding: const EdgeInsets.symmetric(
                    horizontal: 8,
                    vertical: 4,
                  ),
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Icon(icon, size: 16, color: accent),
                      const SizedBox(width: 5),
                      Flexible(
                        child: Text(
                          _types[e['kind']] ?? 'กิจกรรม',
                          style: TextStyle(
                            fontSize: 13,
                            fontWeight: FontWeight.w700,
                            color: accent,
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
                Text(
                  '#$id${e["parent_id"] == null ? "" : " ↳ #${e['parent_id']}"}',
                  style: TextStyle(
                    fontSize: 12,
                    color: colors.onSurfaceVariant,
                  ),
                ),
              ],
            ),
            const SizedBox(height: 6),
            Text(
              '$author · ${e["happened"] ?? ""} ${_categories[e["category"]] ?? ""}',
              style: TextStyle(fontSize: 13, color: colors.onSurfaceVariant),
            ),
            const SizedBox(height: 10),
            if (e['previous_text'] != null)
              Text(
                e['previous_text'],
                style: TextStyle(
                  fontSize: 14,
                  color: colors.error,
                  decoration: TextDecoration.lineThrough,
                ),
              ),
            if (e['body'] != null)
              SelectableText(
                e['body'],
                style: const TextStyle(fontSize: 15, height: 1.55),
              ),
            if (e['revision_no'] != null)
              Text(
                'รุ่น ${e["revision_no"]} · ${e["source"]}',
                style: TextStyle(fontSize: 13, color: colors.onSurfaceVariant),
              ),
            if (e['reason'] != null) Text('เหตุผล · ${e["reason"]}'),
            if ((e['bibliography'] ?? '') != '')
              SelectableText(e['bibliography']),
            if (url != null) ...[
              TextButton(
                onPressed: () async {
                  if (!await launchUrl(
                        Uri.parse(url),
                        mode: LaunchMode.externalApplication,
                      ) &&
                      mounted) {
                    setState(() => error = 'เปิดลิงก์ไม่ได้');
                  }
                },
                child: Text(url),
              ),
              if (RegExp(
                r'\.(jpe?g|png|webp)$',
                caseSensitive: false,
              ).hasMatch(Uri.parse(url).path))
                ExpansionTile(
                  title: const Text('เทียบภาพต้นฉบับ'),
                  children: [
                    Text(data['text']),
                    Image.network(
                      url,
                      errorBuilder: (_, _, _) => const Text('เปิดภาพไม่ได้'),
                    ),
                  ],
                ),
            ],
            const Divider(height: 18),
            Wrap(
              children: [
                TextButton(
                  onPressed: () => compose(e),
                  child: const Text('ตอบกลับ'),
                ),
                for (final v in [1, -1])
                  TextButton(
                    onPressed: () => load({
                      'op': 'vote',
                      'id': id,
                      'value': e['mine'].toString() == '$v' ? '0' : '$v',
                    }),
                    child: Text(
                      '${e["mine"].toString() == "$v" ? "✓ " : ""}${v == 1 ? "เห็นด้วย" : "ไม่เห็นด้วย"} ${e[v == 1 ? "agree" : "disagree"]}',
                    ),
                  ),
                if (e['kind'] == 'request' && e['status'] == 'reviewed')
                  const Text('ตรวจแล้ว')
                else if (e['kind'] == 'request' && e['status'] == 'withdrawn')
                  const Text('ถอนแล้ว')
                else if (e['kind'] == 'request' &&
                    e['status'] == 'pending') ...[
                  if (data['expert'] == true)
                    TextButton(
                      onPressed: () => compose(e, true),
                      child: const Text('บันทึกผลตรวจ'),
                    ),
                  if (e['own'].toString() == '1' || data['admin'] == true)
                    TextButton(
                      onPressed: () => withdraw(e),
                      child: const Text('ถอนคำขอ'),
                    ),
                ],
              ],
            ),
          ],
        ),
      ),
    );
  }

  List<Widget> lineView() {
    final versions = {'ปัจจุบัน': data['text'] as String};
    for (final e in events.where(
      (e) => ['apply', 'revert'].contains(e['kind']),
    )) {
      versions['หลัง #${e["id"]}'] = e['body'];
      versions['ก่อน #${e["id"]}'] = e['previous_text'];
    }
    final visible = events
        .where((e) => filter == 'all' || group(e) == filter)
        .toList();
    return [
      Container(
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(
          color: colors.primary.withAlpha(15),
          border: BorderDirectional(
            start: BorderSide(color: colors.primary, width: 3),
          ),
          borderRadius: BorderRadius.circular(10),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              label(widget.position!),
              style: TextStyle(
                fontSize: 14,
                fontWeight: FontWeight.w700,
                color: colors.primary,
              ),
            ),
            const SizedBox(height: 8),
            SelectableText(
              data['text'],
              style: const TextStyle(fontSize: 16, height: 1.6),
            ),
          ],
        ),
      ),
      const SizedBox(height: 6),
      Wrap(
        crossAxisAlignment: WrapCrossAlignment.center,
        spacing: 6,
        children: [
          for (final page in [false, true])
            Builder(
              builder: (_) {
                final on = data[page ? 'watchPage' : 'watchLine'] == true;
                return TextButton.icon(
                  icon: Icon(
                    on ? Icons.bookmark : Icons.bookmark_border,
                    size: 17,
                  ),
                  onPressed: () => load({
                    'op': on ? 'unwatch' : 'watch',
                    'scope': page ? 'page' : 'line',
                  }),
                  label: Text(
                    '${on ? "เลิกติดตาม" : "ติดตาม"}${page ? "หน้า" : "บรรทัด"}',
                  ),
                );
              },
            ),
          FilledButton.icon(
            icon: const Icon(Icons.edit_outlined, size: 17),
            onPressed: () => compose(),
            label: const Text('อภิปราย / เพิ่มหลักฐาน'),
          ),
        ],
      ),
      if (versions.length > 1) ReviewDiff(versions: versions),
      heading('กิจกรรม · ${visible.length}'),
      Wrap(
        spacing: 6,
        children: [
          for (final item in const {
            'all': 'ทั้งหมด',
            'history': 'ประวัติ',
            'talk': 'อภิปราย',
            'reference': 'หลักฐาน',
          }.entries)
            ChoiceChip(
              label: Text(item.value),
              selected: filter == item.key,
              onSelected: (_) => setState(() => filter = item.key),
            ),
        ],
      ),
      const SizedBox(height: 8),
      if (visible.isEmpty) empty('ยังไม่มีรายการในหมวดนี้'),
      for (final e in visible) timeline(e),
    ];
  }

  List<Widget> inbox() {
    return [
      Wrap(
        children: [
          for (final q in [false, true])
            ChoiceChip(
              label: Text(q ? 'รอผู้เชี่ยวชาญ' : 'แจ้งเตือนและติดตาม'),
              selected: q == queue,
              onSelected: (_) {
                queue = q;
                offset = 0;
                data = {};
                load();
              },
            ),
        ],
      ),
      if (!queue) ...[
        heading('การมีส่วนร่วมของฉัน'),
        if ((data['stats'] as Map).isEmpty)
          empty('ยังไม่มีข้อมูลการมีส่วนร่วม')
        else
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              for (final entry in (data['stats'] as Map).entries)
                Container(
                  decoration: BoxDecoration(
                    color: colors.surfaceContainerLow,
                    borderRadius: BorderRadius.circular(10),
                  ),
                  padding: const EdgeInsets.symmetric(
                    horizontal: 14,
                    vertical: 10,
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        _types[entry.key] ?? 'กิจกรรม',
                        style: TextStyle(
                          fontSize: 13,
                          color: colors.onSurfaceVariant,
                        ),
                      ),
                      Text(
                        '${entry.value}',
                        style: TextStyle(
                          fontSize: 18,
                          fontWeight: FontWeight.bold,
                          color: colors.primary,
                        ),
                      ),
                    ],
                  ),
                ),
            ],
          ),
        heading('กำลังติดตาม'),
        if ((data['watches'] as List).isEmpty)
          empty('แตะเลขบรรทัดในหน้าอ่านเพื่อเลือกติดตาม'),
        for (final w in data['watches'])
          ListTile(
            title: Text(label(w)),
            onTap: w['line'].toString() == '0' ? null : () => open(w),
            trailing: TextButton(
              onPressed: () => load({
                ...position(w),
                'op': 'unwatch',
                'scope': w['line'].toString() == '0' ? 'page' : 'line',
              }),
              child: const Text('เลิกติดตาม'),
            ),
          ),
        heading('แจ้งเตือนที่ยังไม่ได้อ่าน'),
      ],
      if (events.isEmpty) empty('ไม่มีรายการ'),
      for (final e in events)
        ListTile(
          title: Text('${label(e)} · ${_types[e["kind"]]}'),
          subtitle: Text('${e["happened"]} ${e["body"] ?? ""}'),
          onTap: () => open(e),
        ),
      Wrap(
        children: [
          if (offset > 0)
            TextButton(
              onPressed: () {
                offset -= 40;
                load();
              },
              child: const Text('ก่อนหน้า'),
            ),
          if (data['more'] == true)
            TextButton(
              onPressed: () {
                offset += 40;
                load();
              },
              child: const Text('ถัดไป'),
            ),
        ],
      ),
    ];
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(
      title: const Text(
        'ประวัติและอภิปราย',
        style: TextStyle(fontSize: 17, fontWeight: FontWeight.w700),
      ),
      actions: [
        IconButton(
          tooltip: 'โหลดข้อมูลใหม่',
          onPressed: busy ? null : () => load(),
          icon: const Icon(Icons.refresh),
        ),
      ],
    ),
    body: SafeArea(
      child: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 820),
          child: Theme(
            data: Theme.of(context).copyWith(
              textButtonTheme: TextButtonThemeData(
                style: TextButton.styleFrom(
                  padding: const EdgeInsets.symmetric(horizontal: 9),
                  textStyle: const TextStyle(
                    fontSize: 13,
                    fontWeight: FontWeight.w600,
                  ),
                ),
              ),
              filledButtonTheme: FilledButtonThemeData(
                style: FilledButton.styleFrom(
                  textStyle: const TextStyle(
                    fontSize: 14,
                    fontWeight: FontWeight.w600,
                  ),
                ),
              ),
              chipTheme: Theme.of(context).chipTheme.copyWith(
                showCheckmark: false,
                labelStyle: const TextStyle(fontSize: 13),
                labelPadding: const EdgeInsets.symmetric(horizontal: 5),
              ),
              listTileTheme: ListTileThemeData(
                contentPadding: const EdgeInsets.symmetric(horizontal: 6),
                titleTextStyle: TextStyle(
                  fontSize: 14,
                  fontWeight: FontWeight.w600,
                  color: colors.onSurface,
                ),
                subtitleTextStyle: TextStyle(
                  fontSize: 13,
                  color: colors.onSurfaceVariant,
                ),
              ),
            ),
            child: AbsorbPointer(
              absorbing: busy,
              child: ListView(
                padding: const EdgeInsets.all(14),
                children: [
                  if (busy) const LinearProgressIndicator(),
                  if (error != null)
                    Text(
                      error!,
                      style: TextStyle(color: colors.error, fontSize: 14),
                    ),
                  if (data.isNotEmpty)
                    ...(widget.position == null ? inbox() : lineView()),
                ],
              ),
            ),
          ),
        ),
      ),
    ),
  );
}

class ReviewDiff extends StatefulWidget {
  const ReviewDiff({super.key, required this.versions});
  final Map<String, String> versions;
  @override
  State<ReviewDiff> createState() => _ReviewDiffState();
}

class _ReviewDiffState extends State<ReviewDiff> {
  late String from = widget.versions.keys.elementAt(2),
      to = widget.versions.keys.first;
  @override
  Widget build(BuildContext context) {
    final a = widget.versions[from]!.characters.toList(),
        b = widget.versions[to]!.characters.toList();
    int i = 0, j = 0;
    while (i < a.length && i < b.length && a[i] == b[i]) {
      i++;
    }
    while (i + j < a.length &&
        i + j < b.length &&
        a[a.length - j - 1] == b[b.length - j - 1]) {
      j++;
    }
    return ExpansionTile(
      title: const Text(
        'เปรียบเทียบเวอร์ชัน',
        style: TextStyle(fontSize: 14, fontWeight: FontWeight.w600),
      ),
      children: [
        for (final old in [true, false]) ...[
          DropdownButton<String>(
            value: old ? from : to,
            items: [
              for (final name in widget.versions.keys)
                DropdownMenuItem(value: name, child: Text(name)),
            ],
            onChanged: (s) => setState(() {
              if (old) {
                from = s!;
              } else {
                to = s!;
              }
            }),
          ),
          for (final parts in [old ? a : b])
            Text.rich(
              TextSpan(
                children: [
                  TextSpan(text: parts.take(i).join()),
                  TextSpan(
                    text: parts.sublist(i, parts.length - j).join(),
                    style: TextStyle(
                      decoration: old
                          ? TextDecoration.lineThrough
                          : TextDecoration.underline,
                      backgroundColor: old
                          ? Colors.red.withAlpha(50)
                          : Colors.green.withAlpha(50),
                    ),
                  ),
                  TextSpan(text: parts.skip(parts.length - j).join()),
                ],
              ),
            ),
        ],
        if (i == a.length && i == b.length) const Text('ข้อความเหมือนกัน'),
      ],
    );
  }
}

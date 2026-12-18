import 'package:flutter/material.dart';

ThemeData reportTheme(BuildContext context) {
  final parent = Theme.of(context);
  final dark = parent.brightness == Brightness.dark;
  final colors =
      ColorScheme.fromSeed(
        seedColor: const Color(0xff364ec4),
        brightness: parent.brightness,
      ).copyWith(
        primary: dark ? const Color(0xffb3c5ff) : const Color(0xff324db9),
        surface: dark ? const Color(0xff202938) : Colors.white,
        onSurface: dark ? const Color(0xffedf2ff) : const Color(0xff22344b),
        onSurfaceVariant: dark
            ? const Color(0xffbdc8de)
            : const Color(0xff55657d),
        outlineVariant: dark
            ? const Color(0xff394961)
            : const Color(0xffdce4f1),
        surfaceContainerLow: dark
            ? const Color(0xff161d29)
            : const Color(0xfff4f7fc),
      );
  final rounded = RoundedRectangleBorder(
    borderRadius: BorderRadius.circular(12),
  );
  final border = OutlineInputBorder(
    borderRadius: BorderRadius.circular(12),
    borderSide: BorderSide(color: colors.outlineVariant),
  );
  return ThemeData(
    colorScheme: colors,
    fontFamily: 'Sarabun',
    useMaterial3: true,
    textTheme: const TextTheme(
      headlineSmall: TextStyle(fontSize: 20),
      titleLarge: TextStyle(fontSize: 18),
      titleMedium: TextStyle(fontSize: 14),
      titleSmall: TextStyle(fontSize: 13),
      bodyLarge: TextStyle(fontSize: 14),
      bodyMedium: TextStyle(fontSize: 13),
      labelLarge: TextStyle(fontSize: 13),
    ),
    scaffoldBackgroundColor: colors.surfaceContainerLow,
    dialogTheme: DialogThemeData(
      backgroundColor: colors.surface,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(22)),
      titleTextStyle: TextStyle(
        fontFamily: 'Sarabun',
        fontSize: 17,
        fontWeight: FontWeight.w700,
        color: colors.onSurface,
      ),
      insetPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 22),
    ),
    inputDecorationTheme: InputDecorationTheme(
      filled: true,
      fillColor: colors.surface,
      border: border,
      enabledBorder: border,
      focusedBorder: border.copyWith(
        borderSide: BorderSide(color: colors.primary, width: 1.6),
      ),
      isDense: true,
      contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 14),
    ),
    outlinedButtonTheme: OutlinedButtonThemeData(
      style: OutlinedButton.styleFrom(
        shape: rounded,
        side: BorderSide(color: colors.outlineVariant),
        backgroundColor: colors.surface,
      ),
    ),
    filledButtonTheme: FilledButtonThemeData(
      style: FilledButton.styleFrom(shape: rounded),
    ),
    elevatedButtonTheme: ElevatedButtonThemeData(
      style: ElevatedButton.styleFrom(
        shape: rounded,
        backgroundColor: colors.primary,
        foregroundColor: colors.onPrimary,
        elevation: 0,
      ),
    ),
    popupMenuTheme: PopupMenuThemeData(shape: rounded, color: colors.surface),
    cardTheme: CardThemeData(
      elevation: 0,
      color: colors.surface,
      margin: EdgeInsets.zero,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(16),
        side: BorderSide(color: colors.outlineVariant),
      ),
    ),
  );
}

Color reportGreen(BuildContext context) =>
    Theme.of(context).brightness == Brightness.dark
    ? const Color(0xff76dfbf)
    : const Color(0xff096d59);

Color _onActionColor(Color background) =>
    ThemeData.estimateBrightnessForColor(background) == Brightness.dark
    ? Colors.white
    : const Color(0xff17212e);

class ReportComparison extends StatelessWidget {
  const ReportComparison({
    super.key,
    required this.original,
    required this.proposed,
    this.speech = false,
  });
  final String original, proposed;
  final bool speech;
  @override
  Widget build(BuildContext context) {
    final c = Theme.of(context).colorScheme;
    Widget side(String label, String value, Color color, IconData icon) =>
        Container(
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 11),
          decoration: BoxDecoration(
            color: color.withValues(alpha: .065),
            borderRadius: BorderRadius.circular(12),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Row(
                children: [
                  Icon(icon, size: 16, color: color),
                  const SizedBox(width: 6),
                  Expanded(
                    child: Text(
                      label,
                      style: TextStyle(
                        color: color,
                        fontSize: 12,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 4),
              Text(
                value,
                style: TextStyle(
                  fontSize: 16,
                  fontWeight: FontWeight.w700,
                  color: color,
                  height: 1.45,
                ),
              ),
            ],
          ),
        );
    final before = side(
      speech ? 'คำต้นฉบับ' : 'คำที่น่าจะผิด',
      original,
      speech ? c.primary : c.error,
      speech ? Icons.text_fields_rounded : Icons.spellcheck,
    );
    final after = side(
      speech ? 'คำอ่านที่เสนอ' : 'คำที่น่าจะถูก',
      proposed,
      reportGreen(context),
      speech ? Icons.graphic_eq : Icons.check_circle_outline,
    );
    return LayoutBuilder(
      builder: (context, box) =>
          box.maxWidth < 390 * MediaQuery.textScalerOf(context).scale(1)
          ? Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 8,
              children: [before, after],
            )
          : Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: 12,
              children: [
                Expanded(child: before),
                Expanded(child: after),
              ],
            ),
    );
  }
}

class ReportPassage extends StatelessWidget {
  const ReportPassage(
    this.label,
    this.text,
    this.words, {
    super.key,
    this.revised = false,
  });
  final String label, text, words;
  final bool revised;
  @override
  Widget build(BuildContext context) {
    final c = Theme.of(context).colorScheme;
    final accent = revised ? reportGreen(context) : c.error;
    final terms = words
        .split(',')
        .map((s) => s.trim())
        .where((s) => s.isNotEmpty)
        .map(RegExp.escape)
        .join('|');
    final spans = <TextSpan>[];
    var start = 0;
    if (terms.isNotEmpty) {
      for (final match in RegExp(terms).allMatches(text)) {
        spans.add(TextSpan(text: text.substring(start, match.start)));
        spans.add(
          TextSpan(
            text: match.group(0),
            style: TextStyle(
              fontWeight: FontWeight.w700,
              color: accent,
              backgroundColor: accent.withValues(alpha: .11),
            ),
          ),
        );
        start = match.end;
      }
    }
    spans.add(TextSpan(text: text.substring(start)));
    return Padding(
      padding: const EdgeInsets.only(top: 12),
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

class ReportEntry extends StatelessWidget {
  const ReportEntry({
    super.key,
    required this.number,
    required this.compact,
    required this.original,
    required this.proposed,
    required this.actions,
    this.speech = false,
    this.location,
    this.note,
    this.status,
    this.details = const [],
  });
  final int number;
  final bool compact, speech;
  final String original, proposed;
  final String? location, note;
  final Widget? status;
  final List<Widget> actions, details;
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
    final content = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (!compact) ...[header, const SizedBox(height: 12)],
        ReportComparison(
          original: original,
          proposed: proposed,
          speech: speech,
        ),
        ...details,
        if (note != null && note!.trim().isNotEmpty && note!.trim() != '-')
          Padding(
            padding: const EdgeInsets.only(top: 10),
            child: Text(
              'หมายเหตุ  $note',
              style: TextStyle(color: c.onSurfaceVariant),
            ),
          ),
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
                title: Text.rich(
                  TextSpan(
                    children: [
                      TextSpan(text: original),
                      TextSpan(
                        text: '   →   ',
                        style: TextStyle(color: c.onSurfaceVariant),
                      ),
                      TextSpan(
                        text: proposed,
                        style: TextStyle(color: reportGreen(context)),
                      ),
                    ],
                  ),
                  style: const TextStyle(fontWeight: FontWeight.w600),
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                ),
                subtitle: header,
                childrenPadding: const EdgeInsets.fromLTRB(14, 6, 14, 14),
                children: [content],
              ),
            )
          : Padding(padding: const EdgeInsets.all(16), child: content),
    );
  }
}

class ReportAction extends StatelessWidget {
  const ReportAction(
    this.label,
    this.icon, {
    super.key,
    this.onPressed,
    this.color,
    this.primary = false,
    this.outlined = false,
  });
  final String label;
  final IconData icon;
  final VoidCallback? onPressed;
  final Color? color;
  final bool primary, outlined;
  @override
  Widget build(BuildContext context) {
    final c = Theme.of(context).colorScheme;
    final ink = color ?? c.primary;
    final active = onPressed != null;
    final foreground = primary
        ? (color == null ? c.onPrimary : _onActionColor(ink))
        : ink;
    return Material(
      color: primary
          ? ink
          : outlined
          ? Colors.transparent
          : ink.withValues(alpha: .085),
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(10),
        side: outlined && !primary
            ? BorderSide(color: ink.withValues(alpha: .35))
            : BorderSide.none,
      ),
      child: InkWell(
        onTap: onPressed,
        borderRadius: BorderRadius.circular(10),
        child: Container(
          constraints: BoxConstraints(minHeight: active ? 42 : 30),
          padding: EdgeInsets.symmetric(
            horizontal: active ? 12 : 9,
            vertical: 5,
          ),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Icon(icon, size: active ? 18 : 15, color: foreground),
              const SizedBox(width: 6),
              Flexible(
                child: Text(
                  label,
                  style: TextStyle(
                    fontSize: active ? 13 : 12,
                    fontWeight: FontWeight.w600,
                    color: foreground,
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class ReportFilter extends StatelessWidget {
  const ReportFilter({
    super.key,
    required this.values,
    required this.selected,
    required this.onChange,
  });
  final Map<String, String> values;
  final String selected;
  final ValueChanged<String> onChange;
  @override
  Widget build(BuildContext context) {
    final c = Theme.of(context).colorScheme;
    return LayoutBuilder(
      builder: (context, box) {
        if (box.maxWidth <
            values.length * 155 * MediaQuery.textScalerOf(context).scale(1)) {
          return DropdownButtonFormField<String>(
            key: ValueKey(selected),
            initialValue: selected,
            isExpanded: true,
            decoration: const InputDecoration(
              prefixIcon: Icon(Icons.layers_outlined, size: 20),
            ),
            items: [
              for (final e in values.entries)
                DropdownMenuItem(
                  value: e.key,
                  child: Text(
                    e.value,
                    overflow: TextOverflow.ellipsis,
                    style: const TextStyle(fontSize: 13),
                  ),
                ),
            ],
            onChanged: (v) {
              if (v != null && selected != v) onChange(v);
            },
          );
        }
        return Wrap(
          spacing: 6,
          runSpacing: 4,
          children: [
            for (final entry in values.entries)
              ChoiceChip(
                label: Text(entry.value),
                selected: selected == entry.key,
                showCheckmark: false,
                labelStyle: TextStyle(
                  color: selected == entry.key ? c.onPrimary : c.onSurface,
                  fontSize: 13,
                  fontWeight: FontWeight.w600,
                ),
                selectedColor: c.primary,
                backgroundColor: c.surface,
                side: BorderSide(
                  color: selected == entry.key ? c.primary : c.outlineVariant,
                ),
                onSelected: (use) {
                  if (use) onChange(entry.key);
                },
              ),
          ],
        );
      },
    );
  }
}

class ReportFeed extends StatelessWidget {
  const ReportFeed({
    super.key,
    required this.controller,
    required this.filter,
    required this.compact,
    required this.onToggle,
    required this.count,
    required this.loading,
    required this.itemBuilder,
    this.extra,
    this.retry,
    this.empty = 'ไม่พบข้อมูล',
    this.queue,
  });
  final ScrollController controller;
  final Widget filter;
  final Widget? extra, queue;
  final bool compact, loading;
  final VoidCallback onToggle;
  final VoidCallback? retry;
  final int count;
  final IndexedWidgetBuilder itemBuilder;
  final String empty;
  @override
  Widget build(BuildContext context) {
    final c = Theme.of(context).colorScheme;
    final tools = Padding(
      padding: const EdgeInsets.fromLTRB(14, 14, 14, 10),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Expanded(child: filter),
              if (queue == null) ...[
                const SizedBox(width: 8),
                IconButton.outlined(
                  tooltip: compact ? 'แสดงแบบการ์ด' : 'แสดงแบบลิสต์',
                  style: IconButton.styleFrom(
                    backgroundColor: c.surface,
                    foregroundColor: c.primary,
                    side: BorderSide(color: c.outlineVariant),
                    shape: RoundedRectangleBorder(
                      borderRadius: BorderRadius.circular(12),
                    ),
                    minimumSize: const Size(46, 46),
                  ),
                  icon: Icon(
                    compact
                        ? Icons.view_agenda_outlined
                        : Icons.view_list_outlined,
                  ),
                  onPressed: onToggle,
                ),
              ],
            ],
          ),
          ?extra,
        ],
      ),
    );
    if (queue != null) {
      return Column(
        children: [
          tools,
          Expanded(child: queue!),
        ],
      );
    }
    final message = Center(
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 24, horizontal: 16),
        child: retry != null
            ? OutlinedButton.icon(
                icon: const Icon(Icons.refresh),
                onPressed: retry,
                label: const Text('โหลดข้อมูลไม่สำเร็จ ลองอีกครั้ง'),
              )
            : loading
            ? const CircularProgressIndicator(strokeWidth: 3)
            : Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Icon(
                    Icons.inbox_outlined,
                    size: 42,
                    color: c.onSurfaceVariant,
                  ),
                  const SizedBox(height: 10),
                  Text(empty, textAlign: TextAlign.center),
                ],
              ),
      ),
    );
    return CustomScrollView(
      controller: controller,
      keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
      slivers: [
        SliverToBoxAdapter(child: tools),
        if (count == 0)
          SliverFillRemaining(hasScrollBody: false, child: message)
        else
          SliverPadding(
            padding: const EdgeInsets.fromLTRB(14, 4, 14, 20),
            sliver: SliverList.builder(
              itemCount: count + ((loading || retry != null) ? 1 : 0),
              itemBuilder: (context, index) => index == count
                  ? message
                  : Padding(
                      padding: EdgeInsets.only(bottom: compact ? 6 : 12),
                      child: itemBuilder(context, index),
                    ),
            ),
          ),
      ],
    );
  }
}

String reportLocation(Map record) =>
    'เล่ม ${record['tripitaka91_book']}  ·  หน้า ${record['tripitaka91_page']}${record['tripitaka91_page_sub'] ?? ''}  ·  บรรทัด ${record['tripitaka91_line']}';

Widget reportStatus(
  BuildContext context,
  dynamic applied,
  dynamic confirmations,
) {
  if (applied.toString() == '1') {
    return ReportAction(
      'แก้ไขแล้ว',
      Icons.check_circle_outline,
      color: reportGreen(context),
    );
  }
  final count = int.tryParse(confirmations.toString()) ?? 0;
  return count > 0
      ? ReportAction('ยืนยันแล้ว $count ท่าน', Icons.people_outline)
      : ReportAction(
          'รอตรวจสอบ',
          Icons.schedule,
          color: Theme.of(context).colorScheme.onSurfaceVariant,
        );
}

Future<bool> confirmMemberReport(
  BuildContext context,
  String title,
  Widget detail, {
  Color? accent,
}) async {
  return await showDialog<bool>(
        context: context,
        builder: (dialog) => Dialog(
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 520),
            child: SingleChildScrollView(
              padding: const EdgeInsets.all(22),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Icon(
                    Icons.fact_check_outlined,
                    color: accent ?? Theme.of(dialog).colorScheme.primary,
                    size: 32,
                  ),
                  const SizedBox(height: 10),
                  Text(
                    title,
                    textAlign: TextAlign.center,
                    style: Theme.of(dialog).dialogTheme.titleTextStyle,
                  ),
                  const SizedBox(height: 18),
                  detail,
                  const SizedBox(height: 20),
                  Wrap(
                    alignment: WrapAlignment.end,
                    spacing: 10,
                    children: [
                      TextButton(
                        onPressed: () => Navigator.pop(dialog, false),
                        child: const Text('ยกเลิก'),
                      ),
                      FilledButton.icon(
                        style: accent == null
                            ? null
                            : FilledButton.styleFrom(
                                backgroundColor: accent,
                                foregroundColor: _onActionColor(accent),
                              ),
                        onPressed: () => Navigator.pop(dialog, true),
                        icon: const Icon(Icons.check, size: 18),
                        label: const Text('ยืนยัน'),
                      ),
                    ],
                  ),
                ],
              ),
            ),
          ),
        ),
      ) ??
      false;
}

void showReportPeople(
  BuildContext context,
  String title,
  Future<List<dynamic>> people, {
  required bool reporters,
}) {
  showDialog<void>(
    context: context,
    builder: (context) {
      final c = Theme.of(context).colorScheme;
      return Dialog(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 510, maxHeight: 540),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Padding(
                padding: const EdgeInsets.fromLTRB(18, 12, 8, 12),
                child: Row(
                  children: [
                    Icon(Icons.people_alt_outlined, color: c.primary),
                    const SizedBox(width: 10),
                    Expanded(
                      child: Text(
                        title,
                        style: Theme.of(context).dialogTheme.titleTextStyle,
                      ),
                    ),
                    IconButton(
                      tooltip: 'ปิด',
                      onPressed: () => Navigator.pop(context),
                      icon: const Icon(Icons.close),
                    ),
                  ],
                ),
              ),
              Divider(height: 1, color: c.outlineVariant),
              Flexible(
                child: FutureBuilder<List<dynamic>>(
                  future: people,
                  builder: (context, snapshot) {
                    if (!snapshot.hasData || snapshot.data!.isEmpty) {
                      return SingleChildScrollView(
                        padding: const EdgeInsets.all(26),
                        child: snapshot.hasError
                            ? const Text('โหลดรายชื่อไม่สำเร็จ')
                            : snapshot.hasData
                            ? const Text('ยังไม่มีรายชื่อ')
                            : const CircularProgressIndicator(),
                      );
                    }
                    return ListView.separated(
                      shrinkWrap: true,
                      padding: const EdgeInsets.all(16),
                      itemCount: snapshot.data!.length,
                      separatorBuilder: (_, _) =>
                          Divider(height: 24, color: c.outlineVariant),
                      itemBuilder: (context, index) {
                        final user = snapshot.data![index];
                        final original =
                            user['tripitaka91_wordincorrect']?.toString() ?? '';
                        final proposed =
                            user['tripitaka91_wordcorrect']?.toString() ?? '';
                        final note =
                            user['tripitaka91_wordcorrectcomment']
                                ?.toString() ??
                            '';
                        return Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            ListTile(
                              contentPadding: EdgeInsets.zero,
                              leading: CircleAvatar(
                                backgroundColor: c.primaryContainer,
                                child: Text('${index + 1}'),
                              ),
                              title: Text(
                                '${user['first_nameid'] ?? ''}${user['firstName'] ?? ''} ${user['lastName'] ?? ''}',
                                style: const TextStyle(
                                  fontWeight: FontWeight.w600,
                                ),
                              ),
                              subtitle: Text(
                                reporters
                                    ? 'วันที่แจ้ง ${user['tripitaka91_dateadd_local'] ?? '–'}'
                                    : 'วันที่ยืนยัน ${user['tripitaka91_dateconfirm_local'] ?? '–'}',
                              ),
                            ),
                            if (reporters &&
                                (original.isNotEmpty || proposed.isNotEmpty))
                              ReportComparison(
                                original: original,
                                proposed: proposed,
                              ),
                            if (note.trim().isNotEmpty) Text('หมายเหตุ  $note'),
                          ],
                        );
                      },
                    );
                  },
                ),
              ),
            ],
          ),
        ),
      );
    },
  );
}

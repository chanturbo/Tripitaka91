import 'package:flutter/material.dart';
import 'package:tripitaka91/widget/screen/respond_screen.dart';

enum ReaderScreen {
  mobile,
  tablet,
  desktop;

  String get preferenceKey => 'readerFlow.$name';

  static ReaderScreen forWidth(double width) {
    if (width <= ResponsiveLayoutClass.mobileMaxWidth) return mobile;
    if (width <= ResponsiveLayoutClass.tabletMaxWidth) return tablet;
    return desktop;
  }
}

const readerTabSpaces = '    ';
final _readerTabTag = RegExp(
  r'<\s*(/?)\s*(?:w:)?tab\s*/?\s*>',
  caseSensitive: false,
);
final _readerFootnotes = RegExp(
  r'<\s*sup\s*>\s*([๐-๙0-9]+)\s*<\s*/\s*sup\s*>|sup([๐-๙0-9]+)sup',
  caseSensitive: false,
);

String normalizeReaderFootnotes(String text) => text.replaceAllMapped(
  _readerFootnotes,
  (match) => 'sup${match[1] ?? match[2]}sup',
);

// แปลงแท็ก TAB เป็นอักขระ Tab ก่อนลบแท็กเก่า เพื่อรักษาตำแหน่งเยื้องไว้
String normalizeReaderTabs(String text) => text.replaceAllMapped(
  _readerTabTag,
  (match) => match.group(1) == '/' ? '' : '\t',
);

// เก็บเชิงอรรถที่สมบูรณ์ไว้ก่อนล้างแท็กเดิม รวมถึง SUP ตัวพิมพ์ใหญ่
String cleanReaderText(String raw) {
  if (raw == 'LineNull') return '';
  var text = normalizeReaderFootnotes(normalizeReaderTabs(raw));
  for (final tag in const [
    '<  /B>',
    '<  /SUP>',
    '<  /H1>',
    '<  /H2>',
    '< /B>',
    '< /H1>',
    '< /H2>',
    '<ฺฺB>',
    '<ฺฺ/B>',
    '</็H2>',
    '<H/1>',
    '</H2 >',
    '</3 1>',
    '</SUP',
    '/SUP>',
    'SUP>',
    '</H >',
    '/B>',
    '</H4',
    '</H3',
    '</H2',
    '</H1',
    '</I',
    '</B',
    'H1>',
    'B>',
    '</',
    '<',
    '>',
  ]) {
    text = text.replaceAll(tag, '');
  }
  return text;
}

String readerDisplayText(
  String text, {
  required bool flow,
  required bool isSmallScreen,
}) {
  final normalized = normalizeReaderFootnotes(normalizeReaderTabs(text));
  if (flow) return normalized.trim().replaceAll(RegExp(r'[ \t]+'), ' ');

  // จอเล็กยังย่อช่องว่างปกติเหมือนเดิม แต่คงระยะของ Tab ที่ระบุไว้
  final spaced = isSmallScreen
      ? normalized.replaceAll(RegExp(r' {2,}'), '  ')
      : normalized;
  return spaced.replaceAll('\t', readerTabSpaces);
}

typedef ReaderStyleRange = ({int start, String text, bool bold, bool italic});
typedef _ResolvedReaderStyle = ({TextRange range, bool bold, bool italic});

bool _overlapsFootnote(TextRange range, RegExpMatch note) =>
    range.start < note.end && range.end > note.start;

// ช่วงจาก Docx บางครั้งเริ่มหรือจบกลางแท็กเชิงอรรถ ตรวจข้อความต้นฉบับ
// ให้ตรงจริงก่อน แล้วขยายช่วงให้ครอบเชิงอรรถทั้งตัว จับคู่ด้วยลำดับของเชิงอรรถ
// เพื่อหลีกเลี่ยงการเลือกเลขซ้ำผิดตำแหน่ง
TextRange? _resolveRawFootnoteStyle(
  String raw,
  String text,
  ReaderStyleRange item,
  List<RegExpMatch> rawNotes,
  List<RegExpMatch> notes, {
  required bool flow,
  required bool isSmallScreen,
}) {
  if (rawNotes.isEmpty || rawNotes.length != notes.length) return null;
  var start = item.start;
  if (start < 0 || start > raw.length || !raw.startsWith(item.text, start)) {
    start = raw.indexOf(item.text);
    if (start < 0 || raw.indexOf(item.text, start + 1) >= 0) return null;
  }
  final rawRange = TextRange(start: start, end: start + item.text.length);
  final first = rawNotes.indexWhere(
    (note) => _overlapsFootnote(rawRange, note),
  );
  if (first < 0) return null;
  final last = rawNotes.lastIndexWhere(
    (note) => _overlapsFootnote(rawRange, note),
  );
  final expandedStart = start < rawNotes[first].start
      ? start
      : rawNotes[first].start;
  final expandedEnd = rawRange.end > rawNotes[last].end
      ? rawRange.end
      : rawNotes[last].end;
  final snippet = readerDisplayText(
    cleanReaderText(raw.substring(expandedStart, expandedEnd)),
    flow: flow,
    isSmallScreen: isSmallScreen,
  );
  final anchor = _readerFootnotes.firstMatch(snippet);
  if (anchor == null) return null;
  final offset = notes[first].start - anchor.start;
  if (offset < 0 || !text.startsWith(snippet, offset)) return null;
  return TextRange(start: offset, end: offset + snippet.length);
}

/// Resolve formatting on the entire line before rendering individual spans.
/// A verified style can cover a whole footnote, never part of its markup.
void appendStyledReaderText(
  List<InlineSpan> target, {
  required String rawLine,
  required String text,
  required List<ReaderStyleRange> ordered,
  required TextStyle style,
  required RegExp? search,
  required Color? highlight,
  required bool flow,
  required bool isSmallScreen,
}) {
  final rawNotes = _readerFootnotes.allMatches(rawLine).toList();
  final notes = _readerFootnotes.allMatches(text).toList();
  final styles = <_ResolvedReaderStyle>[];
  var cursor = 0;
  for (final item in ordered) {
    if (item.text.isEmpty) continue;
    var range = _resolveRawFootnoteStyle(
      rawLine,
      text,
      item,
      rawNotes,
      notes,
      flow: flow,
      isSmallScreen: isSmallScreen,
    );
    if (range == null) {
      final needle = readerDisplayText(
        item.text,
        flow: flow,
        isSmallScreen: isSmallScreen,
      );
      if (needle.isEmpty) continue;
      var index = text.indexOf(needle, cursor);
      while (index >= 0) {
        final candidate = TextRange(start: index, end: index + needle.length);
        final cutsNote = notes.any(
          (note) =>
              _overlapsFootnote(candidate, note) &&
              (candidate.start > note.start || candidate.end < note.end),
        );
        if (!cutsNote) {
          range = candidate;
          break;
        }
        index = text.indexOf(needle, index + 1);
      }
    }
    if (range == null) continue;
    styles.add((range: range, bold: item.bold, italic: item.italic));
    if (range.end > cursor) cursor = range.end;
  }

  final boundaries = <int>{0, text.length};
  for (final item in styles) {
    boundaries.addAll([item.range.start, item.range.end]);
  }
  final offsets = boundaries.toList()..sort();
  for (var i = 0; i < offsets.length - 1; i++) {
    final start = offsets[i];
    final end = offsets[i + 1];
    final covering = styles.where(
      (item) => item.range.start <= start && item.range.end >= end,
    );
    var segmentStyle = style;
    if (covering.any((item) => item.bold)) {
      segmentStyle = segmentStyle.copyWith(fontWeight: FontWeight.bold);
    }
    if (covering.any((item) => item.italic)) {
      segmentStyle = segmentStyle.copyWith(fontStyle: FontStyle.italic);
    }
    appendReaderText(
      target,
      text.substring(start, end),
      segmentStyle,
      search,
      highlight,
    );
  }
}

// Parse footnotes first so a numeric search cannot split a supNNNsup token.
void appendReaderText(
  List<InlineSpan> target,
  String text,
  TextStyle style,
  RegExp? search,
  Color? highlight,
) {
  void appendPlain(String part) {
    if (part.isEmpty) return;
    if (search == null) {
      target.add(TextSpan(text: part, style: style));
      return;
    }
    part.splitMapJoin(
      search,
      onMatch: (match) {
        target.add(
          TextSpan(
            text: match[0],
            style: style.copyWith(color: highlight),
          ),
        );
        return '';
      },
      onNonMatch: (value) {
        if (value.isNotEmpty) target.add(TextSpan(text: value, style: style));
        return '';
      },
    );
  }

  int last = 0;
  for (final match in _readerFootnotes.allMatches(text)) {
    appendPlain(text.substring(last, match.start));
    final number = match[1] ?? match[2]!;
    target.add(
      WidgetSpan(
        alignment: PlaceholderAlignment.top,
        child: Transform.translate(
          offset: const Offset(0, -4),
          child: Text(
            '[$number]',
            style: style.copyWith(
              fontSize: style.fontSize! * .6,
              color: search?.hasMatch(number) == true ? highlight : style.color,
            ),
          ),
        ),
      ),
    );
    last = match.end;
  }
  appendPlain(text.substring(last));
}

/// Keep the request alive while controls rebuild the same PageView item.
class ReaderPageLoader<T> extends StatefulWidget {
  const ReaderPageLoader({
    required super.key,
    required this.load,
    required this.builder,
  });
  final Future<T> Function() load;
  final AsyncWidgetBuilder<T> builder;

  @override
  State<ReaderPageLoader<T>> createState() => _ReaderPageLoaderState<T>();
}

class _ReaderPageLoaderState<T> extends State<ReaderPageLoader<T>> {
  late final Future<T> _page = widget.load();

  @override
  Widget build(BuildContext context) =>
      FutureBuilder<T>(future: _page, builder: widget.builder);
}

class ReaderPageText extends StatelessWidget {
  const ReaderPageText({
    super.key,
    required this.spans,
    required this.isSmallScreen,
  });

  final List<InlineSpan> spans;
  final bool isSmallScreen;

  @override
  Widget build(BuildContext context) {
    // SelectionArea เลือกเฉพาะข้อความจริงใน Text.rich และไม่นำอักขระ
    // U+FFFC ที่แทน WidgetSpan ไปใส่ในคลิปบอร์ด
    final text = Text.rich(
      TextSpan(children: spans),
      textAlign: isSmallScreen ? TextAlign.center : TextAlign.left,
    );
    return SelectionArea(
      child: isSmallScreen ? text : Center(child: IntrinsicWidth(child: text)),
    );
  }
}

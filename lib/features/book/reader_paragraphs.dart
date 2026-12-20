import 'package:flutter/material.dart';

enum _Kind { heading, numbered, list, verse, prose, blank }

// Match paragraph boundaries in tri91ParagraphStart (tri91_process.php).
class ReaderParagraphs {
  static final number = RegExp(r'^\[[๐-๙0-9]+\]');
  static final ending = RegExp(r'^จบ(?:\s|$)');
  static final _list = RegExp(r'^[๐-๙0-9]+[.)]\s');
  static final _columns = RegExp(r'\S {6,}\S');
  final _blocks = <({_Kind kind, List<InlineSpan> spans, bool alignLeft})>[];
  _Kind? _previous;
  int _indent = 0;
  bool _hyphenated = false;

  static bool isHeading(String line) =>
      line.length - line.trimLeft().length >= 22 ||
      line.trim() == 'คำนำ' ||
      ending.hasMatch(line.trimLeft());

  void add(
    String line,
    List<InlineSpan> spans, {
    bool heading = false,
    // บังคับให้บรรทัดนี้ชิดซ้ายแม้จะถูกจัดเป็นบรรทัดหัวเรื่อง (ซึ่งปกติจัด
    // กึ่งกลาง) — ใช้เมื่อบรรทัดนี้มีไอคอนแจ้งคำผิดแทรกอยู่ด้วย เพราะการจัด
    // กึ่งกลางทั้งก้อน (ไอคอน+ข้อความ) จะดันไอคอนให้ห่างจากขอบซ้ายจริงมาก
    // เกินไป ซึ่งดูแปลกกว่าการให้บรรทัดนั้นชิดซ้ายตามปกติ — ไม่เปลี่ยน kind
    // เพื่อไม่ให้กระทบ logic การรวม/ย่อหน้าที่อิงจาก kind เดิม
    bool forceLeftAlign = false,
  }) {
    final text = line.trim();
    final indent = line.length - line.trimLeft().length;
    final _Kind kind;
    if (text.isEmpty) {
      kind = _Kind.blank;
    } else if (heading || isHeading(line)) {
      kind = _Kind.heading;
    } else if (_list.hasMatch(text)) {
      kind = _Kind.list;
    } else if (number.hasMatch(text)) {
      kind = _Kind.numbered;
    } else if (indent >= 12 || _columns.hasMatch(text)) {
      kind = _Kind.verse;
    } else {
      kind = _Kind.prose;
    }
    if (kind == _Kind.prose &&
        (_previous == _Kind.prose ||
            _previous == _Kind.numbered ||
            _previous == _Kind.list) &&
        indent < _indent + 3 &&
        !(indent >= 8 && indent <= 10 && indent == _indent)) {
      final previousSpans = _blocks.last.spans;
      if (_hyphenated) {
        // Remove the printed line-break hyphen only when the lines join.
        final last = previousSpans.lastOrNull;
        if (last is TextSpan && last.text != null && last.text!.endsWith('-')) {
          previousSpans[previousSpans.length - 1] = TextSpan(
            text: last.text!.substring(0, last.text!.length - 1),
            style: last.style,
            recognizer: last.recognizer,
          );
        }
      } else {
        previousSpans.add(const TextSpan(text: ' '));
      }
      _blocks.last.spans.addAll(spans);
    } else if (kind != _Kind.blank || spans.isNotEmpty) {
      _blocks.add((kind: kind, spans: [...spans], alignLeft: forceLeftAlign));
    }
    _previous = kind;
    _indent = indent;
    _hyphenated = text.endsWith('-');
  }

  Widget build(TextStyle style) {
    final size = style.fontSize!;
    return SelectionArea(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final block in _blocks)
            Padding(
              padding: block.kind == _Kind.verse
                  ? EdgeInsets.only(left: size)
                  : EdgeInsets.only(bottom: size * .4),
              child: Text.rich(
                TextSpan(
                  children: [
                    if (block.kind == _Kind.prose)
                      WidgetSpan(child: SizedBox(width: size * 1.5)),
                    ...block.spans,
                  ],
                ),
                style: style,
                textAlign: block.kind == _Kind.heading && !block.alignLeft
                    ? TextAlign.center
                    : TextAlign.left,
              ),
            ),
        ],
      ),
    );
  }
}

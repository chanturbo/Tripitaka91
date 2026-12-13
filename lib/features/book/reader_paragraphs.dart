import 'package:flutter/material.dart';

enum _Kind { heading, numbered, list, verse, prose, blank }

// Match paragraph boundaries in tri91ParagraphStart (tri91_process.php).
class ReaderParagraphs {
  static final number = RegExp(r'^\[[๐-๙0-9]+\]');
  static final ending = RegExp(r'^จบ(?:\s|$)');
  static final _list = RegExp(r'^[๐-๙0-9]+[.)]\s');
  static final _columns = RegExp(r'\S {6,}\S');
  final _blocks = <({_Kind kind, List<InlineSpan> spans})>[];
  _Kind? _previous;
  int _indent = 0;
  bool _hyphenated = false;

  static bool isHeading(String line) =>
      line.length - line.trimLeft().length >= 22 ||
      line.trim() == 'คำนำ' ||
      ending.hasMatch(line.trimLeft());

  void add(String line, List<InlineSpan> spans, {bool heading = false}) {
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
      if (!_hyphenated) _blocks.last.spans.add(const TextSpan(text: ' '));
      _blocks.last.spans.addAll(spans);
    } else if (kind != _Kind.blank || spans.isNotEmpty) {
      _blocks.add((kind: kind, spans: [...spans]));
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
                textAlign: block.kind == _Kind.heading
                    ? TextAlign.center
                    : TextAlign.left,
              ),
            ),
        ],
      ),
    );
  }
}

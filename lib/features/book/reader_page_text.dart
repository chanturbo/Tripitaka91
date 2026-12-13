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

  final notes = RegExp(
    r'<sup>([๐-๙0-9]+)</sup>|sup([๐-๙0-9]+)sup',
    caseSensitive: false,
  );
  int last = 0;
  for (final match in notes.allMatches(text)) {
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
    final text = SelectableText.rich(
      TextSpan(children: spans),
      textAlign: isSmallScreen ? TextAlign.center : TextAlign.left,
    );
    if (isSmallScreen) return text;

    // จัดทั้งกลุ่มไว้กึ่งกลางโดยรักษาระยะเยื้องของแต่ละบรรทัด
    return Center(child: IntrinsicWidth(child: text));
  }
}

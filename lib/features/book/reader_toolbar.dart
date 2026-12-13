import 'package:flutter/material.dart';
import 'package:tripitaka91/widget/auto_text/auto_text.dart';
import 'package:tripitaka91/widget/screen/respond_screen.dart';

class ReaderDictionaryButton extends StatelessWidget {
  const ReaderDictionaryButton({
    super.key,
    required this.compact,
    required this.onPressed,
  });
  final bool compact;
  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) {
    if (compact) {
      return IconButton(
        icon: const Icon(Icons.menu_book_rounded),
        tooltip: 'พจนานุกรม',
        onPressed: onPressed,
      );
    }
    return Padding(
      padding: const EdgeInsets.only(left: 5),
      child: TextButton(
        style: TextButton.styleFrom(backgroundColor: Colors.blue),
        onPressed: onPressed,
        child: const ATextDiskplaySmall(text: 'พจนานุกรม'),
      ),
    );
  }
}

class ReaderToolbar extends StatelessWidget {
  const ReaderToolbar({
    super.key,
    required this.audio,
    required this.actions,
    required this.flow,
    required this.onModeChanged,
    required this.showLineNumbers,
    required this.onToggleLines,
  });

  final List<Widget> audio;
  final List<Widget> actions;
  final bool flow;
  final ValueChanged<bool> onModeChanged;
  final bool showLineNumbers;
  final VoidCallback? onToggleLines;

  @override
  Widget build(BuildContext context) {
    return LayoutBuilder(
      builder: (context, constraints) {
        final width = constraints.maxWidth;
        final compact = width <= ResponsiveLayoutClass.mobileMaxWidth;
        final buttonWidth = ((width - 60) / 7).clamp(36.0, 44.0);
        final bar = SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          child: ConstrainedBox(
            constraints: BoxConstraints(minWidth: constraints.maxWidth),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Row(children: audio),
                Row(
                  children: [
                    if (width < 480)
                      PopupMenuButton<bool>(
                        tooltip: flow
                            ? 'รูปแบบการอ่าน: อ่านสบาย'
                            : 'รูปแบบการอ่าน: ต้นฉบับ',
                        initialValue: flow,
                        onSelected: onModeChanged,
                        itemBuilder: (_) => const [
                          PopupMenuItem(value: true, child: Text('อ่านสบาย')),
                          PopupMenuItem(value: false, child: Text('ต้นฉบับ')),
                        ],
                        child: SizedBox(
                          width: buttonWidth,
                          height: 44,
                          child: Icon(
                            flow ? Icons.wrap_text : Icons.article_outlined,
                            size: 21,
                          ),
                        ),
                      )
                    else
                      SegmentedButton<bool>(
                        segments: const [
                          ButtonSegment(value: true, label: Text('อ่านสบาย')),
                          ButtonSegment(value: false, label: Text('ต้นฉบับ')),
                        ],
                        selected: {flow},
                        showSelectedIcon: false,
                        onSelectionChanged: (values) =>
                            onModeChanged(values.single),
                      ),
                    if (onToggleLines != null)
                      IconButton(
                        icon: const Icon(Icons.format_list_numbered),
                        isSelected: showLineNumbers,
                        tooltip: showLineNumbers
                            ? 'ซ่อนเลขบรรทัด'
                            : 'แสดงเลขบรรทัด',
                        onPressed: onToggleLines,
                      ),
                  ],
                ),
                Row(children: actions),
              ],
            ),
          ),
        );
        if (!compact) return bar;
        return IconButtonTheme(
          data: IconButtonThemeData(
            style: IconButton.styleFrom(
              iconSize: 21,
              padding: EdgeInsets.zero,
              minimumSize: Size(buttonWidth, 44),
              fixedSize: Size(buttonWidth, 44),
              tapTargetSize: MaterialTapTargetSize.shrinkWrap,
              visualDensity: VisualDensity.standard,
            ),
          ),
          child: bar,
        );
      },
    );
  }
}

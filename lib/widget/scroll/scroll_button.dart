import 'package:flutter/material.dart';
import 'package:tripitaka91/widget/auto_text/auto_text.dart';
import 'package:tripitaka91/widget/right_clipper/left_clipper.dart';
import 'package:tripitaka91/widget/right_clipper/right_clipper.dart';

class ScrollControlButton extends StatelessWidget {
  final ScrollController scrollController;
  final double offset;
  final String buttonText;
  final bool isLeftButton;
  final Color color;
  final bool iconOnly;
  const ScrollControlButton({
    super.key,
    required this.scrollController,
    required this.offset,
    required this.buttonText,
    required this.isLeftButton,
    required this.color,
    this.iconOnly = false,
  });

  void _scroll() {
    final newOffset = isLeftButton
        ? scrollController.offset - offset
        : scrollController.offset + offset;
    scrollController.animateTo(
      newOffset,
      duration: const Duration(milliseconds: 100),
      curve: Curves.linear,
    );
  }

  @override
  Widget build(BuildContext context) {
    if (iconOnly) {
      return SizedBox(
        width: 48,
        child: IconButton(
          tooltip: isLeftButton ? 'เลื่อนซ้าย' : 'เลื่อนขวา',
          onPressed: _scroll,
          icon: Icon(isLeftButton ? Icons.chevron_left : Icons.chevron_right),
        ),
      );
    }

    return Container(
      alignment: Alignment.topLeft,
      child: ClipPath(
        clipper: isLeftButton
            ? LeftTriangleRectangleClipper()
            : RightTriangleRectangleClipper(),
        child: InkWell(
          onTap: _scroll,
          child: Container(
            width: 60.0,
            height: 25.0,
            color: color,
            child: Center(child: ATextDiskplaySmall(text: buttonText)),
          ),
        ),
      ),
    );
  }
}

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:tripitaka91/features/book/toc_widgets.dart';

void main() {
  testWidgets('Reader TOC follows the page across variable-height rows', (
    tester,
  ) async {
    final controller = ScrollController();
    final listKey = GlobalKey();

    Future<void> showPage(int page, int selectedIndex) async {
      await tester.pumpWidget(
        MaterialApp(
          home: Scaffold(
            body: SizedBox(
              key: listKey,
              width: 260,
              height: 350,
              child: ReaderTocList(
                controller: controller,
                itemCount: 240,
                selectedIndex: selectedIndex,
                currentPage: page,
                itemBuilder: (context, index) => SizedBox(
                  key: ValueKey(index),
                  height: index < 80 ? 160 : (index < 160 ? 52 : 110),
                  child: Text('Topic $index'),
                ),
              ),
            ),
          ),
        ),
      );
      await tester.pumpAndSettle();
      final row = tester.getRect(find.byKey(ValueKey(selectedIndex)));
      final viewport = tester.getRect(find.byKey(listKey));
      expect(row.top, greaterThanOrEqualTo(viewport.top - 1));
      expect(row.bottom, lessThanOrEqualTo(viewport.bottom + 1));
    }

    await showPage(220, 205);
    await showPage(22, 21);
    await showPage(112, 110);
    controller.jumpTo(0);
    await tester.pumpAndSettle();
    await showPage(113, 110);
    await tester.pumpWidget(const SizedBox());
    controller.dispose();
  });

  testWidgets('Compact TOC row wraps all actions in a narrow panel', (
    tester,
  ) async {
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: SizedBox(
            width: 150,
            child: TocRow(
              number: 1,
              title: const Text('ชื่อหัวข้อธรรม'),
              highlighted: true,
              compact: true,
              stacked: true,
              showNumber: false,
              actionsBuilder: (color) => List.generate(
                5,
                (index) => TocRowAction(
                  icon: Icons.copy_rounded,
                  tooltip: 'Action $index',
                  color: color,
                  onTap: () {},
                ),
              ),
              onTap: () {},
            ),
          ),
        ),
      ),
    );
    expect(find.byType(TocRowAction), findsNWidgets(5));
    expect(tester.takeException(), isNull);
  });

  testWidgets(
      'Compact TOC places page and actions on the same row when they fit', (
    tester,
  ) async {
    Future<void> showRow(double width) async {
      await tester.pumpWidget(
        MaterialApp(
          home: Scaffold(
            body: SizedBox(
              width: width,
              child: TocRow(
                number: 89,
                title: const Text('ชื่อหัวข้อธรรม'),
                compact: true,
                stacked: true,
                compactSubtitle: const Text('หน้า 170'),
                actionsBuilder: (color) => List.generate(
                  5,
                  (index) => TocRowAction(
                    icon: Icons.copy_rounded,
                    tooltip: 'Action $index',
                    color: color,
                    onTap: () {},
                  ),
                ),
                onTap: () {},
              ),
            ),
          ),
        ),
      );
    }

    await showRow(340);
    final page = tester.getRect(find.text('หน้า 170'));
    final title = tester.getRect(find.text('ชื่อหัวข้อธรรม'));
    expect(page.left, title.left);
    for (final action in find.byType(TocRowAction).evaluate()) {
      final rect = tester.getRect(find.byWidget(action.widget));
      expect(rect.center.dy, closeTo(page.center.dy, 0.1));
      expect(rect.left, greaterThan(page.right));
    }

    await showRow(150);
    expect(find.byType(TocRowAction), findsNWidgets(5));
    expect(tester.takeException(), isNull);
  });
}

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
}

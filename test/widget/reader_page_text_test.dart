import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:tripitaka91/features/book/reader_page_text.dart';
import 'package:tripitaka91/features/book/reader_paragraphs.dart';
import 'package:tripitaka91/features/book/reader_toolbar.dart';

void main() {
  testWidgets('Toolbar actions fit on phones and keep labels on wide screens', (
    tester,
  ) async {
    bool flow = true;
    bool lines = false;
    bool dictionary = false;
    bool contents = false;
    for (final width in [760.0, 386.0, 356.0, 316.0]) {
      final compact = width < 480;
      await tester.pumpWidget(
        MaterialApp(
          home: Scaffold(
            body: SizedBox(
              width: width,
              child: ReaderToolbar(
                audio: [
                  IconButton(
                    icon: const Icon(Icons.volume_up),
                    onPressed: () {},
                  ),
                  IconButton(icon: const Icon(Icons.pause), onPressed: () {}),
                  const SizedBox(width: 52, child: Text('1x')),
                ],
                actions: [
                  IconButton(
                    icon: const Icon(Icons.visibility),
                    onPressed: () {},
                  ),
                  if (compact)
                    IconButton(
                      icon: const Icon(Icons.toc_rounded),
                      onPressed: () => contents = true,
                    ),
                  ReaderDictionaryButton(
                    compact: compact,
                    onPressed: () => dictionary = true,
                  ),
                ],
                flow: flow,
                onModeChanged: (value) => flow = value,
                showLineNumbers: lines,
                onToggleLines: () => lines = !lines,
              ),
            ),
          ),
        ),
      );
      final speaker = find.byIcon(Icons.volume_up);
      final toggle = find.byIcon(Icons.format_list_numbered);
      final mode = compact
          ? find.byIcon(Icons.wrap_text)
          : find.byType(SegmentedButton<bool>);
      for (final control in [mode, toggle]) {
        expect(
          tester.getCenter(control).dy,
          closeTo(tester.getCenter(speaker).dy, 1),
        );
      }
      if (compact) {
        expect(
          tester.getRect(find.byType(ReaderDictionaryButton)).right,
          lessThanOrEqualTo(width + .01),
        );
      }
      if (width == 316) {
        await tester.tap(mode);
        await tester.pumpAndSettle();
        await tester.tap(find.text('ต้นฉบับ'));
        await tester.pumpAndSettle();
        await tester.tap(toggle);
        await tester.tap(find.byIcon(Icons.toc_rounded));
        await tester.tap(find.byTooltip('พจนานุกรม'));
        expect([flow, lines, contents, dictionary], [false, true, true, true]);
      }
      expect(tester.takeException(), isNull);
    }
  });

  test('Each reader layout has a separate preference key', () {
    expect(ReaderScreen.forWidth(600), ReaderScreen.mobile);
    expect(ReaderScreen.forWidth(601), ReaderScreen.tablet);
    expect(ReaderScreen.forWidth(900), ReaderScreen.tablet);
    expect(ReaderScreen.forWidth(901), ReaderScreen.desktop);
    expect(ReaderScreen.values.map((s) => s.preferenceKey).toSet().length, 3);
  });

  testWidgets('Mode and line toggles reuse the page request', (tester) async {
    int requests = 0;
    Future<void> render(int page, String mode) async {
      await tester.pumpWidget(
        MaterialApp(
          home: ReaderPageLoader<int>(
            key: ValueKey(page),
            load: () async {
              requests++;
              return page;
            },
            builder: (_, data) => Text('$mode ${data.data}'),
          ),
        ),
      );
      await tester.pumpAndSettle();
      expect(find.text('$mode $page'), findsOneWidget);
    }

    await render(460, 'อ่านสบาย');
    await render(460, 'ต้นฉบับ');
    expect(requests, 1);
    await render(461, 'ต้นฉบับ');
    expect(requests, 2);
  });

  testWidgets('A numeric search keeps the footnote and number styling', (
    tester,
  ) async {
    final spans = <InlineSpan>[];
    appendReaderText(
      spans,
      '[๒] ข้อความsup๒sup',
      const TextStyle(fontSize: 24, fontWeight: FontWeight.bold),
      RegExp('๒'),
      Colors.red,
    );
    await tester.pumpWidget(
      MaterialApp(home: Text.rich(TextSpan(children: spans))),
    );
    expect(find.text('[๒]'), findsOneWidget);
    final hit = spans.whereType<TextSpan>().singleWhere((s) => s.text == '๒');
    expect(hit.style!.fontWeight, FontWeight.bold);
    expect(hit.style!.color, Colors.red);
  });

  testWidgets('Introduction and book 57 page 460 keep their boundaries', (
    tester,
  ) async {
    final blocks = ReaderParagraphs();
    for (final line in [
      '                                             คำนำ',
      '          1. ทรงสอน',
      '          2. ทรงแสดง',
      '          เคยยะ',
      '          เวยยากรณะ',
      '                            ๘. เอกปทชาดก',
      '         [๓๒๕] คุณพ่อครับ',
      '           ประโยชน์หลายอย่าง',
      '           ผมเถิด.',
      '         [๓๒๖] ลูกเอ๋ย',
      '           หมั่นเพียร',
      '                       อรรถกถาเอกปทชาดกที่ ๘',
      '         พระศาสดา-',
      'ปรารภ',
    ]) {
      blocks.add(line, [TextSpan(text: line.trim())]);
    }
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: SingleChildScrollView(
            child: blocks.build(const TextStyle(fontSize: 26)),
          ),
        ),
      ),
    );
    final texts = tester.widgetList<Text>(find.byType(Text)).toList();
    expect(texts.length, 10);
    for (final index in [0, 5, 8]) {
      expect(texts[index].textAlign, TextAlign.center);
    }
    expect(
      texts[6].textSpan!.toPlainText(),
      '[๓๒๕] คุณพ่อครับ ประโยชน์หลายอย่าง ผมเถิด.',
    );
    expect(
      texts.last.textSpan!.toPlainText(includePlaceholders: false),
      'พระศาสดา-ปรารภ',
    );
  });

  testWidgets('Flow joins prose but preserves headings, verse and references', (
    tester,
  ) async {
    final paragraphs = ReaderParagraphs();
    void line(String text, {bool heading = false}) {
      paragraphs.add(text, [
        if (text.isNotEmpty) TextSpan(text: text.trim()),
      ], heading: heading);
    }

    line('เอกปทชาดก', heading: true);
    line('   [๓๒๕] คุณพ่อครับ');
    line('เหตุอย่างเดียว');
    line('[๓๒๖] ลูกเอ๋ย');
    line('');
    line('ความเพียร');
    line('ทำให้ได้ประโยชน์');
    line('            คาถาวรรคแรก');
    line('            คาถาวรรคสอง');
    line('จบ เอกปทชาดก');
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: SingleChildScrollView(
            child: SizedBox(
              width: 288,
              child: paragraphs.build(const TextStyle(fontSize: 26)),
            ),
          ),
        ),
      ),
    );
    final blocks = tester.widgetList<Text>(find.byType(Text)).toList();
    expect(blocks.length, 7);
    expect(blocks.first.textAlign, TextAlign.center);
    expect(blocks.last.textAlign, TextAlign.center);
    expect(blocks[1].textAlign, TextAlign.left);
    expect(
      blocks[1].textSpan!.toPlainText(),
      '[๓๒๕] คุณพ่อครับ เหตุอย่างเดียว',
    );
    expect(
      blocks[3].textSpan!.toPlainText(includePlaceholders: false),
      'ความเพียร ทำให้ได้ประโยชน์',
    );
    expect(tester.takeException(), isNull);
  });

  testWidgets('Centers the page as a block within the available width', (
    tester,
  ) async {
    Future<Rect> render(double width, {bool mobile = false}) async {
      await tester.pumpWidget(
        MaterialApp(
          home: Scaffold(
            body: SingleChildScrollView(
              child: SizedBox(
                width: width,
                child: ReaderPageText(
                  isSmallScreen: mobile,
                  spans: const [
                    WidgetSpan(child: SizedBox(width: 40)),
                    TextSpan(text: 'Title\n  Paragraph'),
                    WidgetSpan(child: Text('[1]')),
                  ],
                ),
              ),
            ),
          ),
        ),
      );
      return tester.getRect(find.byType(SelectableText));
    }

    for (final width in [480.0, 676.0]) {
      final rect = await render(width);
      expect(rect.width, lessThan(width));
      expect(rect.center.dx, closeTo(width / 2, 0.01));
    }
    expect((await render(140)).width, lessThanOrEqualTo(140));
    expect((await render(360, mobile: true)).width, 360);
  });
}

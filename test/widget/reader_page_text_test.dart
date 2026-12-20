import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:tripitaka91/features/book/reader_page_text.dart';
import 'package:tripitaka91/features/book/reader_paragraphs.dart';
import 'package:tripitaka91/features/book/reader_toolbar.dart';

void main() {
  testWidgets('Footnote style is resolved before splitting and highlighting', (
    tester,
  ) async {
    const raw = '                            สุขวรรค<sup>๑</sup>ที่   ๑๕';
    final spans = <InlineSpan>[];
    appendStyledReaderText(
      spans,
      rawLine: raw,
      text: readerDisplayText(
        cleanReaderText(raw),
        flow: false,
        isSmallScreen: false,
      ),
      ordered: const [
        (start: 28, text: 'สุขวรรค', bold: true, italic: false),
        (start: 36, text: 'sup>๑</s', bold: true, italic: false),
        (start: 40, text: '๑', bold: false, italic: true),
      ],
      style: const TextStyle(fontSize: 24),
      search: RegExp('๑'),
      highlight: Colors.red,
      flow: false,
      isSmallScreen: false,
    );
    await tester.pumpWidget(
      MaterialApp(home: Text.rich(TextSpan(children: spans))),
    );
    final note = tester.widget<Text>(find.text('[๑]'));
    expect(note.style!.fontSize, closeTo(14.4, 0.001));
    expect(note.style!.fontWeight, FontWeight.bold);
    expect(note.style!.fontStyle, FontStyle.italic);
    expect(note.style!.color, Colors.red);
    expect(spans.whereType<WidgetSpan>(), hasLength(1));
    expect(
      spans.whereType<TextSpan>().map((span) => span.text).join(),
      '                            สุขวรรคที่   ๑๕',
    );
    expect(tester.takeException(), isNull);
  });

  testWidgets(
    'Styles on repeated and uppercase footnotes stay in their positions',
    (tester) async {
      const raw = 'ก<SUP>๑</SUP>ข<sup>๑</sup>คsup๒sup';
      final spans = <InlineSpan>[];
      appendStyledReaderText(
        spans,
        rawLine: raw,
        text: readerDisplayText(
          cleanReaderText(raw),
          flow: true,
          isSmallScreen: true,
        ),
        ordered: [
          (
            start: raw.indexOf('sup>๑</s'),
            text: 'sup>๑</s',
            bold: true,
            italic: false,
          ),
          (
            start: raw.indexOf('sup๒sup'),
            text: 'sup๒sup',
            bold: false,
            italic: true,
          ),
        ],
        style: const TextStyle(fontSize: 24),
        search: RegExp('sup'),
        highlight: Colors.red,
        flow: true,
        isSmallScreen: true,
      );
      await tester.pumpWidget(
        MaterialApp(home: Text.rich(TextSpan(children: spans))),
      );
      final repeatedNotes = tester.widgetList<Text>(find.text('[๑]')).toList();
      expect(repeatedNotes, hasLength(2));
      expect(repeatedNotes.first.style!.fontWeight, isNull);
      expect(repeatedNotes.last.style!.fontWeight, FontWeight.bold);
      expect(repeatedNotes.last.style!.color, isNull);
      expect(
        tester.widget<Text>(find.text('[๒]')).style!.fontStyle,
        FontStyle.italic,
      );
      expect(
        spans.whereType<TextSpan>().map((span) => span.text).join(),
        'กขค',
      );
    },
  );

  test('Reader TAB tags keep indentation and adapt to reading mode', () {
    const text = '<TAB>ข้อความ<Tab />อีกคำ\tท้าย<TAB></TAB>สุดท้าย';
    expect(normalizeReaderTabs(text), '\tข้อความ\tอีกคำ\tท้าย\tสุดท้าย');
    expect(normalizeReaderTabs('<w:tab/><TABLE> TAB'), '\t<TABLE> TAB');
    expect(
      readerDisplayText(text, flow: false, isSmallScreen: false),
      '    ข้อความ    อีกคำ    ท้าย    สุดท้าย',
    );
    expect(
      readerDisplayText('   ก<TAB>   ข', flow: false, isSmallScreen: true),
      '  ก      ข',
    );
    expect(
      readerDisplayText(text, flow: true, isSmallScreen: false),
      'ข้อความ อีกคำ ท้าย สุดท้าย',
    );
    expect(
      readerDisplayText('ก  \t<TAB>   ข', flow: true, isSmallScreen: true),
      'ก ข',
    );
  });

  testWidgets('Copying reader text omits widgets and preserves footnotes', (
    tester,
  ) async {
    String? copied;
    tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(
      SystemChannels.platform,
      (call) async {
        if (call.method == 'Clipboard.setData') {
          copied = (call.arguments as Map)['text'] as String?;
        }
        return null;
      },
    );
    addTearDown(() {
      tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(
        SystemChannels.platform,
        null,
      );
    });

    const style = TextStyle(fontSize: 20);
    final spans = <InlineSpan>[
      const WidgetSpan(child: SizedBox(width: 40)),
      const TextSpan(text: 'Title\n', style: style),
      const WidgetSpan(child: SizedBox(width: 20, height: 20)),
    ];
    const rawLine = 'First<TAB>sup๒sup note\n';
    appendStyledReaderText(
      spans,
      rawLine: rawLine,
      text: readerDisplayText(
        cleanReaderText(rawLine),
        flow: false,
        isSmallScreen: false,
      ),
      ordered: [
        (
          start: rawLine.indexOf('sup๒sup'),
          text: 'sup๒sup',
          bold: true,
          italic: false,
        ),
      ],
      style: style,
      search: null,
      highlight: null,
      flow: false,
      isSmallScreen: false,
    );
    var markerTaps = 0;
    final marker = WidgetSpan(
      child: SelectionContainer.disabled(
        child: GestureDetector(
          behavior: HitTestBehavior.opaque,
          onTap: () => markerTaps++,
          child: const Icon(Icons.edit),
        ),
      ),
    );
    spans.addAll([marker, const TextSpan(text: 'Second\n', style: style)]);

    for (final mobile in [false, true]) {
      await tester.pumpWidget(
        MaterialApp(
          home: Scaffold(
            body: ReaderPageText(spans: spans, isSmallScreen: mobile),
          ),
        ),
      );
      await tester.pumpAndSettle();
      await tester.tap(find.byIcon(Icons.edit));
      final area = tester.state<SelectionAreaState>(find.byType(SelectionArea));
      area.selectableRegion.selectAll();
      await tester.pump();
      final text = find.byWidgetPredicate(
        (widget) => widget is Text && widget.textSpan != null,
      );
      Actions.invoke(tester.element(text.first), CopySelectionTextIntent.copy);
      await tester.pump();
      expect(copied, 'Title\nFirst    [๒] note\nSecond\n');
      expect(copied, isNot(contains('\uFFFC')));
    }
    expect(markerTaps, 2);

    final flowSpans = <InlineSpan>[marker];
    appendReaderText(flowSpans, 'ข้อความsup๒sup ต่อเนื่อง', style, null, null);
    final paragraphs = ReaderParagraphs();
    paragraphs.add('ข้อความต่อเนื่อง', flowSpans);
    await tester.pumpWidget(
      MaterialApp(home: Scaffold(body: paragraphs.build(style))),
    );
    await tester.pumpAndSettle();
    final area = tester.state<SelectionAreaState>(find.byType(SelectionArea));
    area.selectableRegion.selectAll();
    await tester.pump();
    final text = find.byWidgetPredicate(
      (widget) => widget is Text && widget.textSpan != null,
    );
    Actions.invoke(tester.element(text.first), CopySelectionTextIntent.copy);
    await tester.pump();
    expect(copied, 'ข้อความ[๒] ต่อเนื่อง');
  });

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
      'พระศาสดาปรารภ',
    );
  });

  testWidgets('Flow removes only hyphens at joined source lines', (
    tester,
  ) async {
    final paragraphs = ReaderParagraphs();
    paragraphs.add('          สัญจร-  ', const [
      TextSpan(text: 'สัญจร'),
      TextSpan(text: '-', style: TextStyle(fontWeight: FontWeight.bold)),
    ]);
    paragraphs.add('อยู่ พระ-สุคต-', const [TextSpan(text: 'อยู่ พระ-สุคต-')]);
    paragraphs.add('          ย่อหน้าใหม่', const [
      TextSpan(text: 'ย่อหน้าใหม่'),
    ]);
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(body: paragraphs.build(const TextStyle(fontSize: 26))),
      ),
    );
    final texts = tester.widgetList<Text>(find.byType(Text)).toList();
    expect(texts, hasLength(2));
    expect(
      texts.first.textSpan!.toPlainText(includePlaceholders: false),
      'สัญจรอยู่ พระ-สุคต-',
    );
    expect(
      texts.last.textSpan!.toPlainText(includePlaceholders: false),
      'ย่อหน้าใหม่',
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
      return tester.getRect(
        find.byWidgetPredicate(
          (widget) => widget is Text && widget.textSpan != null,
        ),
      );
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

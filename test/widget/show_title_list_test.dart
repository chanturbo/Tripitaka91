import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:provider/provider.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:tripitaka91/features/book/show_title_list.dart';
import 'package:tripitaka91/features/book/show_title_sub.dart';
import 'package:tripitaka91/features/book/toc_widgets.dart';
import 'package:tripitaka91/utils/providers/user_provider.dart';

void main() {
  testWidgets('Category TOC shows the total before all pages are loaded', (
    tester,
  ) async {
    SharedPreferences.setMockInitialValues({});
    tester.view.devicePixelRatio = 1;
    tester.view.physicalSize = const Size(390, 680);
    addTearDown(tester.view.reset);

    final client = MockClient((request) async {
      expect(request.bodyFields['wordsearch'], 'หมวด%ธรรม');
      return http.Response(
        jsonEncode({
          'success': true,
          'message': [
            for (int i = 1; i <= 10; i++)
              'หัวข้อ $i|1|$i|1|1/$i/1|1|$i|FALSE|0|0|',
          ],
          'total_records': '1234',
        }),
        200,
        headers: {'content-type': 'application/json; charset=utf-8'},
      );
    });

    await http.runWithClient(() async {
      await tester.pumpWidget(
        ChangeNotifierProvider(
          create: (_) => UserProvider(),
          child: const MaterialApp(
            home: ShowTitlePages(
              wordSearch: 'หมวด ธรรม',
              isM: true,
              menuMain: '1',
              menuList: [],
              online: true,
            ),
          ),
        ),
      );
      await tester.pumpAndSettle();
      expect(find.text('สารบัญหัวข้อธรรม (1,234 รายการ)'), findsOneWidget);
      expect(tester.takeException(), isNull);
      await tester.pumpWidget(const SizedBox());
    }, () => client);
  });

  test('TOC count distinguishes older API responses from a known total', () {
    expect(
      tocTitleWithCount(null, 50),
      'สารบัญหัวข้อธรรม (โหลดแล้ว 50 รายการ)',
    );
    expect(tocTitleWithCount(0, 0), 'สารบัญหัวข้อธรรม (0 รายการ)');
  });

  for (final width in [820.0, 1280.0]) {
    testWidgets('Wide TOC header stays pinned at width $width', (tester) async {
      SharedPreferences.setMockInitialValues({});
      tester.view.devicePixelRatio = 1;
      tester.view.physicalSize = Size(width, 680);
      addTearDown(tester.view.reset);

      final requestedPages = <int>[];
      final client = MockClient((request) async {
        final page = int.parse(request.bodyFields['page']!);
        requestedPages.add(page);
        final entries = page <= 2
            ? List.generate(10, (index) {
                final number = (page - 1) * 10 + index + 1;
                return 'หัวข้อธรรม $number การศึกษาและการพิจารณาธรรม '
                    'อธิบายรายละเอียดของข้อธรรมในพระไตรปิฎก'
                    '|1|$number|1|1/$number/1|1|$number|FALSE|0|0|';
              })
            : <String>[];
        return http.Response(
          jsonEncode({
            'success': true,
            'message': entries,
            'total_records': page == 1 ? 20 : null,
          }),
          200,
          headers: {'content-type': 'application/json; charset=utf-8'},
        );
      });

      await http.runWithClient(() async {
        await tester.pumpWidget(
          ChangeNotifierProvider(
            create: (_) => UserProvider(),
            child: MaterialApp(
              home: Scaffold(
                appBar: AppBar(title: const Text('เล่ม 1')),
                body: const SearchShowPagesTitleList(
                  bookid: '1',
                  isMobile: false,
                  online: true,
                  bookHeader: SizedBox(
                    height: 240,
                    child: Center(child: Text('ข้อมูลหนังสือ')),
                  ),
                ),
              ),
            ),
          ),
        );
        await tester.pumpAndSettle();
        expect(requestedPages, contains(1));
        expect(find.text('สารบัญหัวข้อธรรม (20 รายการ)'), findsOneWidget);
        expect(find.text('ข้อมูลหนังสือ').hitTestable(), findsOneWidget);
        expect(find.byType(TocSectionHeader).hitTestable(), findsOneWidget);

        final scrollView = tester.widget<CustomScrollView>(
          find.byType(CustomScrollView),
        );
        final controller = scrollView.controller!;

        // เลื่อนไปท้ายข้อมูลชุดแรก โหลดชุดถัดไป แล้วเลื่อนให้ข้อมูลหนังสือพ้นจอ
        controller.jumpTo(controller.position.maxScrollExtent);
        await tester.pumpAndSettle();
        expect(requestedPages, contains(2));
        expect(find.text('สารบัญหัวข้อธรรม (20 รายการ)'), findsOneWidget);
        await tester.drag(find.byType(CustomScrollView), const Offset(0, -380));
        await tester.pumpAndSettle();
        expect(find.text('ข้อมูลหนังสือ').hitTestable(), findsNothing);
        final header = find.byType(TocSectionHeader);
        final viewportTop = tester.getTopLeft(find.byType(CustomScrollView)).dy;
        expect(header.hitTestable(), findsOneWidget);
        expect(tester.getTopLeft(header).dy, closeTo(viewportTop, 1));
        expect(find.byTooltip('ส่งออกเป็น PDF').hitTestable(), findsOneWidget);
        expect(find.text('เล่ม 1').hitTestable(), findsOneWidget);
        expect(find.byType(TocRow).hitTestable(), findsWidgets);

        controller.jumpTo(controller.position.maxScrollExtent);
        await tester.pumpAndSettle();
        expect(tester.getTopLeft(header).dy, closeTo(viewportTop, 1));
        expect(header.hitTestable(), findsOneWidget);

        controller.jumpTo(0);
        await tester.pumpAndSettle();
        expect(find.text('ข้อมูลหนังสือ').hitTestable(), findsOneWidget);
        expect(find.byType(TocSectionHeader).hitTestable(), findsOneWidget);
        expect(tester.takeException(), isNull);
        await tester.pumpWidget(const SizedBox());
      }, () => client);
    });
  }
}

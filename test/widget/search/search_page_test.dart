import 'dart:async';
import 'dart:convert';
import 'dart:ui' show PointerDeviceKind;

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:tripitaka91/utils/constants/api_constants.dart';
import 'package:tripitaka91/widget/search/data_search_widget.dart';
import 'package:tripitaka91/widget/search/search_page.dart';

void main() {
  testWidgets('shows history and suggestions and resubmits on the same route', (
    tester,
  ) async {
    SharedPreferences.setMockInitialValues({});
    final oldResults = Completer<http.Response>();
    final searchedTitles = <String>[];
    final client = MockClient((request) async {
      if (request.url == Uri.parse(tURLLogSearch)) {
        if (request.bodyFields['action'] == 'read') {
          return http.Response(
            jsonEncode({
              'success': true,
              'data': [
                {
                  'username': 'guest',
                  'keyword': 'ปัญญา',
                  'count': 1,
                  'timestamp': '2026-01-01',
                },
              ],
            }),
            200,
            headers: {'content-type': 'application/json; charset=utf-8'},
          );
        }
        return http.Response('{"success":true}', 200);
      }

      final keyword = request.bodyFields['wordsearch'];
      if (request.url == Uri.parse(tURLtitleSearchTotal)) {
        searchedTitles.add(keyword!);
        if (keyword == 'ศีล') return oldResults.future;
      }

      return http.Response(
        jsonEncode({
          'total_records': keyword == 'เมตตา' ? '2' : '3',
          'detail_records': '1#1',
        }),
        200,
      );
    });
    addTearDown(client.close);

    await http.runWithClient(() async {
      final navigator = GlobalKey<NavigatorState>();
      await tester.pumpWidget(
        MaterialApp(
          navigatorKey: navigator,
          home: Builder(
            builder: (context) => Scaffold(
              body: TextButton(
                onPressed: () => showSearch(
                  context: context,
                  delegate: DataSearch(isM: true, online: true),
                ),
                child: const Text('หน้าแรก'),
              ),
            ),
          ),
        ),
      );
      unawaited(
        navigator.currentState!.push<void>(
          MaterialPageRoute(
            builder: (_) => const SearchPages(
              title: 'ศีล',
              isM: true,
              online: true,
              volumeHelper: false,
            ),
          ),
        ),
      );
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 400));

      final field = find.byType(TextField);
      expect(tester.widget<TextField>(field).controller!.text, 'ศีล');
      await tester.tap(field);
      await tester.pump();
      await tester.pump();
      expect(find.text('ปัญญา'), findsOneWidget);
      await tester.tap(find.text('ปัญญา'), kind: PointerDeviceKind.mouse);
      await tester.pumpAndSettle();
      expect(tester.widget<TextField>(field).controller!.text, 'ปัญญา');
      expect(find.text('หัวข้อธรรมสำคัญ พบจำนวน 3 รายการ'), findsOneWidget);

      await tester.tap(find.byTooltip('ล้างคำค้นหา'));
      await tester.pump();
      await tester.pump();
      expect(find.text('ปัญญา'), findsOneWidget);

      await tester.enterText(field, 'ศีลธ');
      await tester.pump();
      expect(find.text('ปัญญา'), findsNothing);
      final suggestion = find.widgetWithText(ListTile, 'ศีลธรรม');
      expect(suggestion, findsOneWidget);
      await tester.tap(
        find.descendant(
          of: suggestion,
          matching: find.byTooltip('แก้ไขคำค้นหา'),
        ),
        kind: PointerDeviceKind.mouse,
      );
      await tester.pump();
      expect(tester.widget<TextField>(field).controller!.text, 'ศีลธรรม');
      expect(searchedTitles, ['ศีล', 'ปัญญา']);
      await tester.tap(suggestion, kind: PointerDeviceKind.mouse);
      await tester.pumpAndSettle();
      expect(searchedTitles, ['ศีล', 'ปัญญา', 'ศีลธรรม']);

      await tester.enterText(field, ' เมตตา ');
      await tester.testTextInput.receiveAction(TextInputAction.search);
      await tester.pumpAndSettle();
      expect(tester.widget<TextField>(field).controller!.text, 'เมตตา');
      expect(find.text('หัวข้อธรรมสำคัญ พบจำนวน 2 รายการ'), findsOneWidget);

      await tester.enterText(field, 'สติ');
      await tester.tap(find.byTooltip('ค้นหา'));
      await tester.pumpAndSettle();
      expect(find.text('หัวข้อธรรมสำคัญ พบจำนวน 3 รายการ'), findsOneWidget);

      oldResults.complete(http.Response('{"total_records":"99"}', 200));
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
      expect(searchedTitles, ['ศีล', 'ปัญญา', 'ศีลธรรม', 'เมตตา', 'สติ']);
      expect(find.text('หัวข้อธรรมสำคัญ พบจำนวน 3 รายการ'), findsOneWidget);

      navigator.currentState!.pop();
      await tester.pumpAndSettle();
      expect(find.text('หน้าแรก'), findsOneWidget);

      await tester.tap(find.text('หน้าแรก'));
      await tester.pumpAndSettle();
      expect(find.text('ปัญญา'), findsOneWidget);
      await tester.enterText(field, 'ศีลธ');
      await tester.pumpAndSettle();
      await tester.tap(find.text('ศีลธรรม'));
      await tester.pumpAndSettle();
      expect(find.byType(SearchPages), findsOneWidget);
      expect(tester.widget<TextField>(field).controller!.text, 'ศีลธรรม');
      expect(searchedTitles.last, 'ศีลธรรม');
    }, () => client);
  });
}

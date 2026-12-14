// The live server may still run the older show_log*_withuser.php and
// show_logedit_sum.php. These replay the replies those versions give, as
// captured from production on 2026-12-14, and check the member screens cope.
import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:tripitaka91/widget/login/member_tab_show.dart';
import 'package:tripitaka91/widget/login/report_fetch.dart';
import 'package:tripitaka91/widget/login/report_ui.dart';

http.Response _json(Object body) => http.Response(
  jsonEncode(body),
  200,
  headers: {'content-type': 'application/json; charset=utf-8'},
);

const _noMoreRows = {
  'success': false,
  'message': 'โหลดข้อมูลหมดแล้ว/ไม่พบข้อมูล',
};

Map<String, Object> _row(int i, int applied) => {
  'tripitaka91_book': 1,
  'tripitaka91_page': i,
  'tripitaka91_line': 1,
  'tripitaka91_wordincorrect': 'ผิด$i',
  'tripitaka91_wordcorrect': 'ถูก$i',
  'book_detail_old': 'ข้อความ ผิด$i',
  'book_suscess': applied,
  'book_confirm': 0,
};

void main() {
  group('reportRows', () {
    test('accepts both server versions', () {
      expect(reportRows({'success': true, 'message': []}), isEmpty);
      expect(reportRows(_noMoreRows), isEmpty);
      expect(
        reportRows({'success': false, 'message': 'Token ไม่ถูกต้อง'}),
        isNull,
      );
      expect(reportRows('oops'), isNull);
    });
  });

  test(
    'old server: filters client-side and pages past unmatched rows',
    () async {
      // Page 1 is full of pending rows, page 2 has the one applied row, then
      // the old "no more rows" reply.
      final pages = <int, Object>{
        1: {
          'success': true,
          'message': [for (var i = 0; i < 50; i++) _row(i, 0)],
        },
        2: {
          'success': true,
          'message': [_row(50, 1), _row(51, 0)],
        },
      };
      final asked = <String>[];
      final batch = await http.runWithClient(
        () => fetchReportBatch(
          url: 'https://example.test/show_logedit_withuser.php',
          body: {'token': 't', 'username': 'u'},
          page: 1,
          status: 'confirmed',
          appliedKey: 'book_suscess',
        ),
        () => MockClient((req) async {
          final page = int.parse(req.bodyFields['page']!);
          asked.add('${req.bodyFields['status']}:$page');
          return _json(pages[page] ?? _noMoreRows);
        }),
      );
      expect(asked, ['confirmed:1', 'confirmed:2']);
      expect(batch.rows.map((r) => r['tripitaka91_page']), [50]);
      expect(batch.hasMore, isFalse);
      expect(batch.nextPage, 3);
    },
  );

  test('old server: an empty list is not an error', () async {
    final batch = await http.runWithClient(
      () => fetchReportBatch(
        url: 'https://example.test/show_logedit_withuser.php',
        body: const {},
        page: 1,
        status: 'all',
        appliedKey: 'book_suscess',
      ),
      () => MockClient((_) async => _json(_noMoreRows)),
    );
    expect(batch.rows, isEmpty);
    expect(batch.hasMore, isFalse);
  });

  testWidgets('old server: report tab shows the empty state, not an error', (
    tester,
  ) async {
    SharedPreferences.setMockInitialValues({
      'usersList': '{"username":"tester","permission_logedit":"1"}',
    });
    await http.runWithClient(() async {
      await tester.pumpWidget(
        const MaterialApp(home: MemberTabShow(indexShow: 3)),
      );
      await tester.pumpAndSettle();
      expect(find.byType(ReportEntry), findsNothing);
      expect(find.text('ไม่พบคำแจ้งในเล่มที่เลือก'), findsOneWidget);
      expect(tester.takeException(), isNull);
    }, () => MockClient((_) async => _json(_noMoreRows)));
  });

  testWidgets('old server: dashboard shows the total and dashes', (
    tester,
  ) async {
    SharedPreferences.setMockInitialValues({
      'usersList': jsonEncode({
        'username': 'tester',
        'firstName': 'ทดสอบ',
        'lastName': 'ระบบ',
        'email': 'tester@example.com',
        'level_access': '2',
      }),
    });
    tester.view.devicePixelRatio = 1;
    tester.view.physicalSize = const Size(1280, 1060);
    addTearDown(tester.view.reset);
    await http.runWithClient(
      () async {
        await tester.pumpWidget(
          const MaterialApp(home: MemberTabShow(indexShow: 0)),
        );
        await tester.pumpAndSettle();
        expect(find.text('1,234'), findsOneWidget);
        expect(find.text('–'), findsWidgets);
        expect(find.text('โหลดสถิติไม่สำเร็จ ลองอีกครั้ง'), findsNothing);
        expect(find.text('ภาพรวมทั้งระบบ'), findsNothing);
        expect(tester.takeException(), isNull);
      },
      () =>
          MockClient((_) async => _json({'success': true, 'total_logs': 1234})),
    );
  });
}

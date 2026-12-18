import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:tripitaka91/widget/login/review_community.dart';

void main() {
  testWidgets('disabled community keeps the report flow closed', (
    tester,
  ) async {
    await tester.pumpWidget(
      MaterialApp(
        home: ReviewCommunity(
          fetch: (_, _) async => {
            'success': false,
            'enabled': false,
            'message': 'ปิดชั่วคราว',
          },
        ),
      ),
    );
    await tester.pumpAndSettle();
    expect(find.text('ปิดชั่วคราว'), findsOneWidget);
    expect(find.text('ส่ง'), findsNothing);
  });
  for (final dark in [false, true]) {
    testWidgets('narrow timeline with enlarged Thai text dark=$dark', (
      tester,
    ) async {
      tester.view.physicalSize = const Size(320, 780);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      await tester.pumpWidget(
        MaterialApp(
          theme: dark ? ThemeData.dark() : ThemeData.light(),
          home: MediaQuery(
            data: const MediaQueryData(textScaler: TextScaler.linear(1.3)),
            child: ReviewCommunity(
              position: const {
                'book': '91',
                'page': '145',
                'page_sub': 'ข',
                'line': '15',
              },
              fetch: (_, _) async => {
                'success': true,
                'text': 'ตัวอย่างข้อความพระไตรปิฎก',
                'events': [
                  {
                    'id': 23,
                    'kind': 'request',
                    'body': 'ขอตรวจสอบตัวบท',
                    'agree': 12,
                    'disagree': 3,
                    'reviewed': 0,
                    'status': 'pending',
                    'own': 1,
                    'happened': '2026-12-14 15:42:00',
                  },
                ],
              },
            ),
          ),
        ),
      );
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
      await tester.ensureVisible(find.text('หลักฐาน'));
      await tester.tap(find.text('หลักฐาน'));
      await tester.pumpAndSettle();
      expect(find.text('ยังไม่มีรายการในหมวดนี้'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });
  }
  testWidgets('inbox with no activity', (tester) async {
    await tester.pumpWidget(
      MaterialApp(
        home: ReviewCommunity(
          fetch: (action, params) async {
            expect(action, 'community');
            expect(params['op'], 'inbox');
            return {'success': true, 'stats': {}, 'watches': [], 'events': []};
          },
        ),
      ),
    );
    await tester.pumpAndSettle();
    expect(find.text('ไม่มีรายการ'), findsOneWidget);
  });
  testWidgets('subpage is kept on reads, watches, discussion and votes', (
    tester,
  ) async {
    final ops = <String>[];
    await tester.pumpWidget(
      MaterialApp(
        home: ReviewCommunity(
          position: const {
            'book': '1',
            'page': '2',
            'page_sub': 'ก',
            'line': '3',
          },
          fetch: (action, params) async {
            expect(params['page_sub'], 'ก');
            ops.add(params['op']!);
            if (params['op'] == 'comment') {
              expect(params['body'], 'ข้อความใหม่');
            }
            return {
              'success': true,
              'text': 'ตัวบท',
              'events': [
                {
                  'id': 1,
                  'kind': 'comment',
                  'body': 'ตัวอย่าง',
                  'agree': 0,
                  'disagree': 0,
                },
              ],
            };
          },
        ),
      ),
    );
    await tester.pumpAndSettle();
    await tester.tap(find.text('ติดตามหน้า'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('เห็นด้วย 0'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('ตอบกลับ'));
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextField), 'ข้อความใหม่');
    await tester.pump();
    await tester.tap(find.text('ส่ง'));
    await tester.pumpAndSettle();
    expect(ops, ['line', 'watch', 'line', 'vote', 'line', 'comment', 'line']);
  });
  testWidgets('requester withdraws a pending request; closed ones show status', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(1000, 3000);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    final ops = <String>[];
    await tester.pumpWidget(
      MaterialApp(
        home: ReviewCommunity(
          position: const {
            'book': '1',
            'page': '2',
            'page_sub': '',
            'line': '3',
          },
          fetch: (action, params) async {
            ops.add(params['op']!);
            if (params['op'] == 'withdraw') expect(params['id'], '7');
            return {
              'success': true,
              'text': 'ตัวบท',
              'events': [
                for (final (id, status, own) in [
                  (7, 'pending', 1),
                  (8, 'pending', 0),
                  (9, 'withdrawn', 1),
                ])
                  {
                    'id': id,
                    'kind': 'request',
                    'status': status,
                    'own': own,
                    'body': 'ขอตรวจ',
                    'agree': 0,
                    'disagree': 0,
                  },
              ],
            };
          },
        ),
      ),
    );
    await tester.pumpAndSettle();
    expect(find.text('ถอนคำขอ'), findsOneWidget);
    expect(find.text('ถอนแล้ว'), findsOneWidget);
    await tester.ensureVisible(find.text('ถอนคำขอ'));
    await tester.tap(find.text('ถอนคำขอ'));
    await tester.pumpAndSettle();
    expect(find.text('ถอนคำขอตรวจ #7'), findsOneWidget);
    expect(
      find.text(
        'ถอนเฉพาะคำขอนี้ หากมีคำขออื่นค้างอยู่ บรรทัดนี้จะยังรอผลตรวจจากผู้เชี่ยวชาญ',
      ),
      findsOneWidget,
    );
    await tester.tap(find.widgetWithText(FilledButton, 'ถอนคำขอ'));
    await tester.pumpAndSettle();
    expect(ops, ['line', 'withdraw', 'line']);
  });
  testWidgets('compare identical Thai text and choose another version', (
    tester,
  ) async {
    await tester.pumpWidget(
      const MaterialApp(
        home: Scaffold(
          body: ReviewDiff(
            versions: {'ปัจจุบัน': 'ทั้ง', 'หลัง': 'ทั้ง', 'ก่อน': 'ทัง'},
          ),
        ),
      ),
    );
    await tester.tap(find.text('เปรียบเทียบเวอร์ชัน'));
    await tester.pumpAndSettle();
    expect(find.text('ข้อความเหมือนกัน'), findsNothing);
    await tester.tap(find.byType(DropdownButton<String>).first);
    await tester.pumpAndSettle();
    await tester.tap(find.text('หลัง').last);
    await tester.pumpAndSettle();
    expect(find.text('ข้อความเหมือนกัน'), findsOneWidget);
  });
}

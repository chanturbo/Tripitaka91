import 'dart:convert';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:tripitaka91/widget/login/member_tab_show.dart';
import 'package:tripitaka91/widget/login/report_ui.dart';

void main() {
  const record = {
    'words': 'พระธรรม',
    'words_speak': 'พระทำ',
    'speak_suscess': 0,
    'words_comfirm': 0,
    'username': 'สมาชิกทดสอบ',
    'tripitaka91_book': 1,
    'tripitaka91_page': 12,
    'tripitaka91_page_sub': 'ก',
    'tripitaka91_line': 9,
    'tripitaka91_wordincorrect': 'คำเดิม',
    'tripitaka91_wordcorrect': 'คำใหม่',
    'book_detail_old': 'ต้นฉบับคำเดิม',
    'book_suscess': 0,
    'book_confirm': 0,
    'wordincorrect': 'คำเดิม',
    'wordcorrect': 'คำใหม่',
    'detail_old': 'ต้นฉบับคำเดิม',
    'detail_new': 'ต้นฉบับคำใหม่',
    'booksuscess': 0,
    'bookconfirm': 0,
    'users': 'สมาชิกทดสอบ',
  };
  for (final dark in [false, true]) {
    for (final tab in [1, 2, 3, 4]) {
      testWidgets(
        'Report tab $tab dark=$dark displays details on mobile and desktop',
        (tester) async {
          SharedPreferences.setMockInitialValues({
            'usersList':
                '{"username":"tester","permission_voice":"1","permission_logedit":"1"}',
          });
          tester.view.devicePixelRatio = 1;
          tester.view.physicalSize = dark
              ? const Size(390, 844)
              : const Size(320, 568);
          addTearDown(tester.view.reset);
          await http.runWithClient(
            () async {
              await tester.pumpWidget(
                MaterialApp(
                  theme: dark ? ThemeData.dark() : ThemeData.light(),
                  home: MemberTabShow(indexShow: tab),
                ),
              );
              await tester.pumpAndSettle(
                const Duration(milliseconds: 100),
                EnginePhase.sendSemanticsUpdate,
                const Duration(seconds: 4),
              );
              expect(find.byType(ReportEntry), findsOneWidget);
              expect(
                find.text(tab <= 2 ? 'คำอ่านที่เสนอ' : 'คำที่น่าจะถูก'),
                findsOneWidget,
              );
              if (tab == 2 || tab == 4) {
                final action = find.text('ยืนยันข้อมูล');
                await tester.ensureVisible(action);
                await tester.pumpAndSettle();
                if (tab == 2) {
                  final confirmAction = find.ancestor(
                    of: action,
                    matching: find.byType(ReportAction),
                  );
                  final material = tester.widget<Material>(
                    find.descendant(
                      of: confirmAction,
                      matching: find.byType(Material),
                    ),
                  );
                  expect(material.color, reportGreen(tester.element(action)));
                }
                await tester.tap(action);
                await tester.pumpAndSettle();
                expect(find.byType(Dialog), findsOneWidget);
                if (tab == 2) {
                  final button = tester.widget<FilledButton>(
                    find.ancestor(
                      of: find.text('ยืนยัน'),
                      matching: find.byWidgetPredicate(
                        (w) => w is FilledButton,
                      ),
                    ),
                  );
                  expect(
                    button.style!.backgroundColor!.resolve({}),
                    reportGreen(tester.element(find.text('ยืนยัน'))),
                  );
                }
                await tester.tap(find.text('ยกเลิก'));
                await tester.pumpAndSettle();
                final people = find.text('ผู้ยืนยัน 0 ท่าน');
                await tester.ensureVisible(people);
                await tester.pumpAndSettle();
                await tester.tap(people);
                await tester.pumpAndSettle();
                expect(find.text('รายชื่อสมาชิกที่ยืนยันแล้ว'), findsOneWidget);
                await tester.tap(find.byTooltip('ปิด'));
                await tester.pumpAndSettle();
              }
              tester
                  .widget<ReportFeed>(find.byType(ReportFeed))
                  .controller
                  .jumpTo(0);
              await tester.pumpAndSettle();
              await tester.tap(find.byTooltip('แสดงแบบลิสต์'));
              await tester.pumpAndSettle();
              expect(find.byType(ExpansionTile), findsOneWidget);
              await tester.ensureVisible(find.byType(ExpansionTile));
              await tester.tap(find.byType(ExpansionTile));
              await tester.pumpAndSettle();
              expect(find.byType(ReportComparison), findsOneWidget);
              tester.view.physicalSize = const Size(667, 320);
              await tester.pumpAndSettle();
              tester.view.physicalSize = const Size(1366, 768);
              await tester.pumpAndSettle();
              if (tab == 4) {
                await tester.tap(find.text('คำแจ้งรอเสนอคำแก้'));
                await tester.pumpAndSettle();
                expect(find.text('ตรวจและเสนอคำแก้'), findsOneWidget);
                tester.view.physicalSize = const Size(320, 568);
                await tester.pumpAndSettle();
                expect(find.text('ตรวจและเสนอคำแก้'), findsOneWidget);
              }
              expect(tester.takeException(), isNull);
            },
            () => MockClient(
              (req) async => http.Response(
                jsonEncode({
                  'success': true,
                  'message': [record],
                  'has_more': false,
                  'page': 1,
                  'total_pages': 2,
                  'total': 30,
                  'data': [
                    {
                      'book': 1,
                      'book_page': 12,
                      'line': 9,
                      'incorrect': 'คำเดิม',
                      'correct': 'คำใหม่',
                      'reporters': 'สมาชิก',
                      'reported_at': '2026-12-13',
                    },
                  ],
                }),
                200,
                headers: {'content-type': 'application/json; charset=utf-8'},
              ),
            ),
          );
        },
      );
    }
  }
}

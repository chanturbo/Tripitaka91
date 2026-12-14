// The member-page features that go through app_member_api.php:
// my disputes, help review, and the admin "return for revision" action.
import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:tripitaka91/widget/login/member_api.dart';
import 'package:tripitaka91/widget/login/member_tab_show.dart';
import 'package:tripitaka91/widget/login/my_disputes_page.dart';
import 'package:tripitaka91/widget/login/review_page.dart';

http.Response _json(Object body, [int status = 200]) => http.Response(
  jsonEncode(body),
  status,
  headers: {'content-type': 'application/json; charset=utf-8'},
);

void _login({String password = r'$2y$10$hash', String level = '2'}) {
  SharedPreferences.setMockInitialValues({
    'usersList': jsonEncode({
      'username': 'tester',
      'password': password,
      'level_access': level,
      'permission_logedit': '1',
    }),
  });
}

Map<String, Object?> _page(List<Map<String, Object?>> data) => {
  'success': true,
  'data': data,
  'page': 1,
  'total': data.length,
  'total_pages': 1,
  'has_more': false,
};

void main() {
  testWidgets('my disputes: lists statuses and sends account proof', (
    tester,
  ) async {
    _login();
    final requests = <Map<String, String>>[];
    await http.runWithClient(
      () async {
        await tester.pumpWidget(const MaterialApp(home: MyDisputesPage()));
        await tester.pumpAndSettle();
        expect(find.text('การแก้ไขนี้ทำให้ความหมายผิด'), findsOneWidget);
        expect(find.text('รอตรวจสอบ'), findsOneWidget);
        expect(find.text('ไม่อนุมัติ'), findsOneWidget);
        expect(find.textContaining('หน้า 12ก'), findsOneWidget);
      },
      () => MockClient((req) async {
        requests.add(req.bodyFields);
        return _json(
          _page([
            {
              'tripitaka91_book': 1,
              'tripitaka91_page': 12,
              'tripitaka91_page_sub': 'ก',
              'tripitaka91_line': 3,
              'tripitaka91_comment': 'การแก้ไขนี้ทำให้ความหมายผิด',
              'tripitaka91_dateadd': '2026-12-01',
              'status': 0,
            },
            {
              'tripitaka91_book': 2,
              'tripitaka91_page': 5,
              'tripitaka91_page_sub': '',
              'tripitaka91_line': 1,
              'tripitaka91_comment': 'อีกรายการ',
              'tripitaka91_dateadd': '2026-12-02',
              'status': 2,
              'resolved_at': '2026-12-03',
            },
          ]),
        );
      }),
    );
    expect(requests.single['action'], 'my_disputes');
    expect(requests.single['username'], 'tester');
    expect(requests.single['password_hash'], r'$2y$10$hash');
    expect(requests.single.containsKey('id_token'), isFalse);
  });

  testWidgets('my disputes: a refused login shows the server message', (
    tester,
  ) async {
    _login();
    await http.runWithClient(
      () async {
        await tester.pumpWidget(const MaterialApp(home: MyDisputesPage()));
        await tester.pumpAndSettle();
        expect(find.text('ยืนยันตัวตนไม่สำเร็จ'), findsOneWidget);
        expect(find.text('โหลดข้อมูลไม่สำเร็จ ลองอีกครั้ง'), findsOneWidget);
      },
      () => MockClient(
        (_) async =>
            _json({'success': false, 'message': 'ยืนยันตัวตนไม่สำเร็จ'}, 401),
      ),
    );
  });

  testWidgets('review: confirm, propose and flag post the web actions', (
    tester,
  ) async {
    _login();
    tester.view.devicePixelRatio = 1;
    tester.view.physicalSize = const Size(1200, 2400);
    addTearDown(tester.view.reset);
    final posted = <Map<String, String>>[];
    await http.runWithClient(
      () async {
        await tester.pumpWidget(const MaterialApp(home: ReviewPage()));
        await tester.pumpAndSettle();
        expect(find.text('ข้อความเปลี่ยนไปแล้ว'), findsWidgets);
        expect(find.text('ข้อเสนอขัดแย้งกัน'), findsWidgets);

        await tester.tap(find.text('ยืนยันคำแก้เดิม'));
        await tester.pumpAndSettle();
        await tester.tap(find.text('ยืนยัน'));
        await tester.pumpAndSettle();

        await tester.tap(find.text('ตัวเลือก ข'));
        await tester.pumpAndSettle();
        expect(find.byType(TextField), findsOneWidget);
        await tester.tap(find.text('ส่งข้อเสนอ'));
        await tester.pumpAndSettle();

        await tester.tap(find.text('แจ้งว่าไม่ตรง'));
        await tester.pumpAndSettle();
        await tester.tap(find.text('ยืนยัน'));
        await tester.pumpAndSettle();
        expect(tester.takeException(), isNull);
      },
      () => MockClient((req) async {
        final f = req.bodyFields;
        if (f['action'] != 'review_list') {
          posted.add(f);
          return _json({'success': true, 'message': 'บันทึกแล้ว'});
        }
        return _json(
          _page([
            {
              'book': 3,
              'page': 7,
              'page_sub': '',
              'line': 2,
              'bucket': 'manual_fulltext_changed',
              'detail': {
                'reported_old': 'เดิม',
                'current_text': 'ปัจจุบัน',
                'book_detail_new': 'ข้อความใหม่',
              },
              'reporters': ['ก'],
              'flag_count': 0,
              'already_flagged': false,
            },
            {
              'book': 4,
              'page': 8,
              'page_sub': 'ข',
              'line': 5,
              'bucket': 'conflict',
              'detail': {
                'current_text': 'ปัจจุบัน',
                'variants': {'ตัวเลือก ก': [], 'ตัวเลือก ข': []},
              },
              'reporters': ['ข', 'ค'],
              'flag_count': 0,
              'already_flagged': false,
            },
            {
              'book': 5,
              'page': 9,
              'page_sub': '',
              'line': 1,
              'bucket': 'no_match',
              'detail': {'current_text': 'ไม่มีคำนี้'},
              'reporters': ['ง'],
              'flag_count': 2,
              'already_flagged': false,
            },
          ]),
        );
      }),
    );
    expect(posted.map((f) => f['action']), [
      'review_confirm',
      'review_propose',
      'review_flag_invalid',
    ]);
    expect(posted[0]['book'], '3');
    expect(posted[1]['book_detail_new'], 'ตัวเลือก ข');
    expect(posted[1]['page_sub'], 'ข');
    expect(posted[2]['line'], '1');
  });

  testWidgets('Google account: one sign-in serves several requests', (
    tester,
  ) async {
    _login(password: '');
    var signIns = 0;
    MemberApi.googleIdToken = () async {
      signIns++;
      return 'google-id-token';
    };
    addTearDown(() => MemberApi.googleIdToken = () async => null);
    final tokens = <String?>[];
    await http.runWithClient(
      () async {
        await MemberApi.call('my_disputes');
        await MemberApi.call('review_list');
      },
      () => MockClient((req) async {
        tokens.add(req.bodyFields['id_token']);
        expect(req.bodyFields.containsKey('password_hash'), isFalse);
        return _json(_page([]));
      }),
    );
    expect(signIns, 1);
    expect(tokens, ['google-id-token', 'google-id-token']);
  });

  for (final admin in [true, false]) {
    testWidgets('pending confirm: return button for admin=$admin', (
      tester,
    ) async {
      _login(level: admin ? '1' : '2');
      tester.view.devicePixelRatio = 1;
      tester.view.physicalSize = const Size(1200, 1600);
      addTearDown(tester.view.reset);
      final posted = <Map<String, String>>[];
      await http.runWithClient(
        () async {
          await tester.pumpWidget(
            const MaterialApp(home: MemberTabShow(indexShow: 4)),
          );
          await tester.pumpAndSettle();
          final button = find.text('ส่งกลับแก้ไข');
          expect(button, admin ? findsOneWidget : findsNothing);
          if (admin) {
            await tester.ensureVisible(button);
            await tester.pumpAndSettle();
            await tester.tap(button);
            await tester.pumpAndSettle();
            await tester.tap(find.text('ยืนยัน'));
            await tester.pumpAndSettle();
          }
          expect(tester.takeException(), isNull);
        },
        () => MockClient((req) async {
          final f = req.bodyFields;
          if (f['action'] == 'pending_confirm_return') {
            posted.add(f);
            return _json({'success': true, 'message': 'ส่งกลับแล้ว'});
          }
          return _json({
            'success': true,
            'message': [
              {
                'tripitaka91_book': 6,
                'tripitaka91_page': 10,
                'tripitaka91_page_sub': '',
                'tripitaka91_line': 4,
                'wordincorrect': 'ผิด',
                'wordcorrect': 'ถูก',
                'detail_old': 'ข้อความผิด',
                'detail_new': 'ข้อความถูก',
                'booksuscess': 0,
                'bookconfirm': 0,
                'users': 'ก',
              },
            ],
          });
        }),
      );
      if (admin) {
        expect(posted.single['book'], '6');
        expect(posted.single['page'], '10');
        expect(posted.single['line'], '4');
        expect(posted.single.containsKey('revision'), isFalse);
      }
    });
  }

  testWidgets('dashboard: buttons open help review and my disputes', (
    tester,
  ) async {
    _login();
    tester.view.devicePixelRatio = 1;
    tester.view.physicalSize = const Size(1280, 1400);
    addTearDown(tester.view.reset);
    const counts = {'total': 3, 'pending': 1, 'confirmed': 2};
    await http.runWithClient(
      () async {
        await tester.pumpWidget(
          const MaterialApp(home: MemberTabShow(indexShow: 0)),
        );
        await tester.pumpAndSettle();
        for (final (label, page) in [
          ('ช่วยตรวจสอบ', ReviewPage),
          ('ข้อโต้แย้งของฉัน', MyDisputesPage),
        ]) {
          final button = find.text(label);
          await tester.ensureVisible(button);
          await tester.pumpAndSettle();
          await tester.tap(button);
          await tester.pumpAndSettle();
          expect(find.byType(page), findsOneWidget, reason: label);
          await tester.pageBack();
          await tester.pumpAndSettle();
        }
        expect(tester.takeException(), isNull);
      },
      () => MockClient(
        (_) async => _json({
          ..._page([]),
          'text': {...counts, 'pending_disputes': 0},
          'speech': counts,
          'system_text': counts,
          'system_speech': counts,
          'total_logs': 3,
          'message': [],
        }),
      ),
    );
  });
}

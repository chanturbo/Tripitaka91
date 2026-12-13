import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:tripitaka91/widget/login/member_tab_show.dart';
import 'package:tripitaka91/widget/login/member_dashboard.dart';

void main() {
  for (final admin in [false, true]) {
    testWidgets('Member dashboard, filters and shortcuts admin=$admin', (
      tester,
    ) async {
      SharedPreferences.setMockInitialValues({
        'usersList': jsonEncode({
          'username': 'tester',
          'firstName': 'ชาญชัย',
          'lastName': 'ทดสอบ',
          'email': 'tester@example.com',
          'level_access': admin ? '1' : '2',
        }),
      });
      tester.view.devicePixelRatio = 1;
      tester.view.physicalSize = admin
          ? const Size(1280, 1060)
          : const Size(320, 640);
      addTearDown(tester.view.reset);
      bool fail = false;
      final requests = <http.Request>[];
      MockClient client() => MockClient((req) async {
        requests.add(req);
        if (fail) return http.Response('', 503);
        const text = {
          'total': 128,
          'pending': 23,
          'confirmed': 105,
          'pending_disputes': 3,
        };
        const speech = {'total': 10, 'pending': 6, 'confirmed': 4};
        return http.Response(
          jsonEncode({
            'success': true,
            'text': text,
            'speech': speech,
            'system_text': text,
            'system_speech': speech,
            'total_logs': 12,
            'data': [],
            'page': 1,
            'total': 0,
            'total_pages': 1,
            'message': [],
            'has_more': false,
          }),
          200,
          headers: {'content-type': 'application/json; charset=utf-8'},
        );
      });
      await http.runWithClient(() async {
        await tester.pumpWidget(
          MaterialApp(
            theme: admin ? ThemeData.light() : ThemeData.dark(),
            home: const MemberTabShow(indexShow: 0),
          ),
        );
        await tester.pumpAndSettle();
        expect(find.text('128'), findsOneWidget);
        expect(find.text('82.0%'), findsOneWidget);
        expect(
          find.text('เครื่องมือผู้ดูแลระบบ'),
          admin ? findsOneWidget : findsNothing,
        );
        expect(find.text('ลบบัญชีผู้ใช้งาน'), findsOneWidget);
        if (admin) {
          await tester.ensureVisible(find.text('เครื่องมือผู้ดูแลระบบ'));
          await tester.pumpAndSettle();
          await tester.tap(find.text('เครื่องมือผู้ดูแลระบบ'));
          await tester.pumpAndSettle();
          expect(find.text('ตรวจสอบข้อโต้แย้งการแก้ไข'), findsOneWidget);
        }
        tester.view.physicalSize = const Size(768, 1024);
        await tester.pumpAndSettle();
        final tabs = DefaultTabController.of(
          tester.element(find.byType(MemberWelcome)),
        );
        for (final (button, tab, status) in [
          ('23', 3, 'pending'),
          ('105', 3, 'confirmed'),
          ('6', 1, 'pending'),
          ('ช่วยเสนอคำแก้', 4, '4'),
          ('รอยืนยันคำแก้', 4, '0'),
          ('ช่วยยืนยันคำอ่าน', 2, '0'),
        ]) {
          final target = find.descendant(
            of: find.byType(MemberActivity),
            matching: find.text(button),
          );
          await tester.ensureVisible(target);
          await tester.pumpAndSettle();
          requests.clear();
          await tester.tap(target);
          await tester.pumpAndSettle();
          expect(tabs.index, tab);
          expect(
            requests.any(
              (r) => r.bodyFields[tab.isOdd ? 'status' : 'opt'] == status,
            ),
            isTrue,
            reason: '$button should load $status',
          );
          tabs.animateTo(0);
          await tester.pumpAndSettle();
          expect(requests.any((r) => r.bodyFields['dashboard'] == '1'), isTrue);
        }
        fail = true;
        final refresh = find.byTooltip('อัปเดตสถิติ');
        await tester.ensureVisible(refresh);
        await tester.pumpAndSettle();
        await tester.tap(refresh);
        await tester.pumpAndSettle();
        expect(find.text('โหลดสถิติไม่สำเร็จ ลองอีกครั้ง'), findsOneWidget);
        fail = false;
        await tester.tap(find.text('โหลดสถิติไม่สำเร็จ ลองอีกครั้ง'));
        await tester.pumpAndSettle();
        expect(find.text('128'), findsOneWidget);
        expect(tester.takeException(), isNull);
      }, client);
    });
  }
}

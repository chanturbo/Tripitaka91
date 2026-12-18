// Editing a dhamma topic title goes through app_member_api.php with the
// account proof, and shows the server's refusal in the dialog.
import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:tripitaka91/widget/dialogs/edit_dhamma_topic_dialog.dart';

http.Response _json(Object body, [int status = 200]) => http.Response(
  jsonEncode(body),
  status,
  headers: {'content-type': 'application/json; charset=utf-8'},
);

Future<void> _openAndSave(WidgetTester tester, {VoidCallback? onSaved}) async {
  await tester.pumpWidget(
    MaterialApp(
      home: Scaffold(
        body: Builder(
          builder: (context) => TextButton(
            onPressed: () => showEditDhammaTopicDialog(
              context: context,
              initialText: 'หัวข้อเดิม',
              tripitaka91No: '12',
              tripitaka91Code: '3.5',
              onSaved: onSaved,
            ),
            child: const Text('open'),
          ),
        ),
      ),
    ),
  );
  await tester.tap(find.text('open'));
  await tester.pumpAndSettle();
  await tester.enterText(find.byType(TextField), '  หัวข้อใหม่  ');
  await tester.tap(find.text('บันทึก'));
  await tester.pumpAndSettle();
}

void main() {
  setUp(() {
    SharedPreferences.setMockInitialValues({
      'usersList': jsonEncode({
        'username': 'admin1',
        'password': r'$2y$10$hash',
        'level_access': '1',
      }),
    });
  });

  testWidgets('saves through admin_edit_title with account proof', (
    tester,
  ) async {
    final requests = <http.Request>[];
    var saved = 0;
    await http.runWithClient(
      () => _openAndSave(tester, onSaved: () => saved++),
      () => MockClient((req) async {
        requests.add(req);
        return _json({'success': true, 'message': 'บันทึกข้อมูลเรียบร้อยแล้ว'});
      }),
    );

    expect(requests, hasLength(1));
    expect(requests.single.url.path, endsWith('app_member_api.php'));
    final body = requests.single.bodyFields;
    expect(body['action'], 'admin_edit_title');
    expect(body['username'], 'admin1');
    expect(body['password_hash'], r'$2y$10$hash');
    expect(body['tripitaka91no'], '12');
    expect(body['tripitaka91code'], '3.5');
    expect(body['titledetail'], 'หัวข้อใหม่');
    expect(saved, 1);
    expect(find.text('บันทึกข้อมูลเรียบร้อยแล้ว'), findsOneWidget);
    expect(find.byType(AlertDialog), findsNothing);
  });

  testWidgets('shows the refusal for a non-admin and stays open', (
    tester,
  ) async {
    var saved = 0;
    await http.runWithClient(
      () => _openAndSave(tester, onSaved: () => saved++),
      () => MockClient(
        (_) async => _json({
          'success': false,
          'message': 'ต้องเป็นผู้ดูแลระบบเท่านั้น',
        }, 403),
      ),
    );

    expect(saved, 0);
    expect(find.byType(AlertDialog), findsOneWidget);
    expect(find.text('ต้องเป็นผู้ดูแลระบบเท่านั้น'), findsOneWidget);
  });
}

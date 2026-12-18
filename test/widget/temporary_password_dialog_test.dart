// The admin password reset shows the server's one-time password once,
// with a copy button, and stays open until the admin closes it.
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:tripitaka91/widget/login/show_userall.dart';

void main() {
  testWidgets('shows, copies and closes the temporary password', (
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

    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: Builder(
            builder: (context) => TextButton(
              onPressed: () =>
                  showTemporaryPasswordDialog(context, 'tester', 'Ab3dEf7hJk'),
              child: const Text('open'),
            ),
          ),
        ),
      ),
    );
    await tester.tap(find.text('open'));
    await tester.pumpAndSettle();

    expect(find.text('รีเซ็ตรหัสผ่านของ tester แล้ว'), findsOneWidget);
    expect(find.text('Ab3dEf7hJk'), findsOneWidget);

    // Tapping outside does not lose the password.
    await tester.tapAt(const Offset(5, 5));
    await tester.pumpAndSettle();
    expect(find.text('Ab3dEf7hJk'), findsOneWidget);

    await tester.tap(find.text('คัดลอก'));
    await tester.pump();
    expect(copied, 'Ab3dEf7hJk');

    await tester.tap(find.text('ปิด'));
    await tester.pumpAndSettle();
    expect(find.text('Ab3dEf7hJk'), findsNothing);
  });
}

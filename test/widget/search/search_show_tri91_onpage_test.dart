import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:tripitaka91/utils/constants/api_constants.dart';
import 'package:tripitaka91/widget/search/search_show_tri91_onpage.dart';

void main() {
  testWidgets('ignores results that arrive after the detail panel is removed', (
    tester,
  ) async {
    SharedPreferences.setMockInitialValues({});
    final response = Completer<http.Response>();
    var requested = false;
    final client = MockClient((request) {
      expect(request.url, Uri.parse(tURLShowSearchTri));
      requested = true;
      return response.future;
    });
    addTearDown(client.close);

    await http.runWithClient(() async {
      await tester.pumpWidget(
        const MaterialApp(
          home: SearchShowPagesOnPage(
            title: '',
            wordSearch: 'ศีล',
            bookid: '1',
            isM: false,
            catalog: 'พระวินัยปิฎก',
            online: true,
          ),
        ),
      );
      await tester.pump();
      expect(requested, isTrue);
      expect(find.byType(CircularProgressIndicator), findsOneWidget);

      await tester.pumpWidget(
        const MaterialApp(home: Scaffold(body: Text('หน้าผลการค้นหา'))),
      );
      response.complete(
        http.Response('{"success":true,"message":["result"]}', 200),
      );
      await tester.pumpAndSettle();

      expect(tester.takeException(), isNull);
      expect(find.text('หน้าผลการค้นหา'), findsOneWidget);
    }, () => client);
  });
}

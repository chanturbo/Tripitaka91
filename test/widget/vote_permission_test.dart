// The step-1 vote rights (confirm a reading / confirm a text correction):
// cached logins pass at once, stale ones ask the server, failures deny.
import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:tripitaka91/utils/models/users.dart';
import 'package:tripitaka91/utils/shared_preferences/shared_user.dart';
import 'package:tripitaka91/widget/login/member_api.dart';
import 'package:tripitaka91/widget/login/vote_permission.dart';

Users _user({String level = '2', String voice = '0', String logEdit = '0'}) =>
    usersFromJson(
      jsonEncode({
        'username': 'tester',
        'level_access': level,
        'permission_voice': voice,
        'permission_logedit': logEdit,
      }),
    );

void main() {
  late int serverCalls;

  setUp(() {
    SharedPreferences.setMockInitialValues({});
    serverCalls = 0;
    fetchMyPermissions = () async {
      serverCalls++;
      return {
        'success': true,
        'permissions': {'voice': false, 'logedit': false},
      };
    };
  });

  test('no login has no right', () async {
    expect(await hasVotePermission(null, VotePermission.logEdit), isFalse);
    expect(serverCalls, 0);
  });

  test('admins and cached rights pass without asking the server', () async {
    expect(
      await hasVotePermission(_user(level: '1'), VotePermission.logEdit),
      isTrue,
    );
    expect(
      await hasVotePermission(_user(logEdit: '1'), VotePermission.logEdit),
      isTrue,
    );
    expect(
      await hasVotePermission(_user(voice: '1'), VotePermission.voice),
      isTrue,
    );
    expect(serverCalls, 0);
  });

  test('a voice right does not grant the text right', () async {
    expect(
      await hasVotePermission(_user(voice: '1'), VotePermission.logEdit),
      isFalse,
    );
    expect(serverCalls, 1);
  });

  test('a right granted after login is picked up and cached', () async {
    fetchMyPermissions = () async => {
      'success': true,
      'permissions': {'voice': false, 'logedit': true},
    };
    final user = _user();
    expect(await hasVotePermission(user, VotePermission.logEdit), isTrue);
    await Future<void>.delayed(Duration.zero);
    expect((await getUsersList())?.permissionLogEdit, '1');
    expect((await getUsersList())?.permissionVoice, '0');
  });

  test('a server without my_permissions denies', () async {
    fetchMyPermissions = () async =>
        throw const MemberApiException('เซิร์ฟเวอร์ยังไม่รองรับส่วนนี้');
    expect(await hasVotePermission(_user(), VotePermission.voice), isFalse);
  });
}

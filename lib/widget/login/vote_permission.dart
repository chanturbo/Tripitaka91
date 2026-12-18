import 'package:tripitaka91/utils/models/users.dart';
import 'package:tripitaka91/utils/shared_preferences/shared_user.dart';

import 'member_api.dart';

/// A member's right to cast a confirmation vote (step 1). Approving a change
/// for real (step 2) stays with admins. The server re-checks every vote, so
/// this only decides whether to let the member try.
enum VotePermission {
  /// Confirm a reading (`users.permission_voice`).
  voice,

  /// Confirm a text correction (`users.permission_logedit`).
  logEdit;

  String get _serverKey => this == voice ? 'voice' : 'logedit';

  bool _cached(Users user) =>
      user.levelAccess == '1' ||
      (this == voice ? user.permissionVoice : user.permissionLogEdit) == '1';
}

/// Overridable in tests: asks the server for the member's current rights.
Future<Map<String, dynamic>> Function() fetchMyPermissions = () =>
    MemberApi.call('my_permissions');

/// Whether [user] may vote. Admins and members whose cached login already
/// carries the right pass at once. Otherwise the server is asked, because the
/// right may have been granted after this login; a grant it reports is saved
/// to the cached login so the next tap needs no request. Any failure (no
/// network, a server without `my_permissions`) counts as no right.
Future<bool> hasVotePermission(Users? user, VotePermission kind) async {
  if (user == null) return false;
  if (kind._cached(user)) return true;
  try {
    final reply = await fetchMyPermissions();
    final rights = reply['permissions'];
    if (reply['success'] != true || rights is! Map) return false;
    if (rights[kind._serverKey] != true) return false;
    if (kind == VotePermission.voice) {
      user.permissionVoice = '1';
    } else {
      user.permissionLogEdit = '1';
    }
    saveUsersList(user);
    return true;
  } catch (_) {
    return false;
  }
}

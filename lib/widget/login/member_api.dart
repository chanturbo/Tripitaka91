import 'dart:async';
import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:http/http.dart' as http;
import 'package:tripitaka91/utils/api_connect/google_auth_helper.dart';
import 'package:tripitaka91/utils/constants/api_constants.dart';
import 'package:tripitaka91/utils/shared_preferences/shared_user.dart';

/// A failure the member can act on; [message] is shown as is.
class MemberApiException implements Exception {
  const MemberApiException(this.message);
  final String message;
  @override
  String toString() => message;
}

/// Client for `app_member_api.php`: the member-page work the website does in
/// member_api.php (my disputes, help review, return for revision).
///
/// The shared app token alone can be pulled out of the app, so every request
/// also proves the account, as web_sso_token.php does: the bcrypt hash cached
/// when the member logged in with a password, or, for Google-only accounts, a
/// fresh Google ID token. The ID token is reused for 50 minutes (Google issues
/// them for an hour) so the member is not sent to Google on every tap.
class MemberApi {
  MemberApi._();

  static String? _idToken;
  static String? _idTokenUser;
  static DateTime? _idTokenAt;
  static const _idTokenLifetime = Duration(minutes: 50);

  /// Overridable in tests.
  @visibleForTesting
  static Future<String?> Function() googleIdToken =
      GoogleAuthHelper.signInAndGetIdToken;

  static Future<String> _freshIdToken(String username) async {
    final at = _idTokenAt;
    if (_idToken != null &&
        _idTokenUser == username &&
        at != null &&
        DateTime.now().difference(at) < _idTokenLifetime) {
      return _idToken!;
    }
    if (kIsWeb) {
      throw const MemberApiException(
        'บัญชีที่เข้าสู่ระบบด้วย Google ใช้ส่วนนี้ได้ในแอปบนมือถือ '
        'หรือที่หน้าสมาชิกบนเว็บไซต์',
      );
    }
    final token = await googleIdToken();
    if (token == null || token.isEmpty) {
      throw const MemberApiException('ยืนยันตัวตนกับ Google ไม่สำเร็จ');
    }
    _idToken = token;
    _idTokenUser = username;
    _idTokenAt = DateTime.now();
    return token;
  }

  /// Runs [action] and returns the decoded reply. A reply with
  /// `success: false` is returned too, for the caller to show its message;
  /// only transport and authentication failures throw.
  static Future<Map<String, dynamic>> call(
    String action, [
    Map<String, String> params = const {},
  ]) async {
    final user = await getUsersList();
    if (user == null) {
      throw const MemberApiException('กรุณาเข้าสู่ระบบก่อน');
    }
    final usePassword = user.password.isNotEmpty;
    final idToken = usePassword ? null : await _freshIdToken(user.username);
    final http.Response response;
    try {
      response = await http
          .post(
            Uri.parse(tURLappMemberApi),
            body: {
              ...params,
              'token': tSecretAPIKey,
              'username': user.username,
              'action': action,
              if (usePassword) 'password_hash': user.password,
              'id_token': ?idToken,
            },
          )
          .timeout(const Duration(seconds: 30));
    } on TimeoutException {
      throw const MemberApiException(
        'เซิร์ฟเวอร์ตอบช้าเกินไป กรุณาลองอีกครั้ง',
      );
    } catch (_) {
      throw const MemberApiException('เชื่อมต่อเซิร์ฟเวอร์ไม่ได้');
    }
    if (response.statusCode == 401) _idToken = null;
    final dynamic data;
    try {
      data = jsonDecode(utf8.decode(response.bodyBytes));
    } catch (_) {
      throw MemberApiException(
        response.statusCode == 404
            ? 'เซิร์ฟเวอร์ยังไม่รองรับส่วนนี้'
            : 'เซิร์ฟเวอร์ตอบกลับไม่ถูกต้อง (${response.statusCode})',
      );
    }
    if (data is! Map<String, dynamic>) {
      throw const MemberApiException('เซิร์ฟเวอร์ตอบกลับไม่ถูกต้อง');
    }
    if (response.statusCode == 401 || response.statusCode == 403) {
      throw MemberApiException(
        '${data['message'] ?? 'ไม่มีสิทธิ์ทำรายการนี้'}',
      );
    }
    return data;
  }

  /// One page of a list action: its rows and whether more pages follow.
  static Future<({List<Map<String, dynamic>> rows, bool hasMore})> page(
    String action,
    int page, [
    Map<String, String> params = const {},
  ]) async {
    final data = await call(action, {...params, 'page': '$page'});
    if (data['success'] != true || data['data'] is! List) {
      throw MemberApiException('${data['message'] ?? 'โหลดข้อมูลไม่สำเร็จ'}');
    }
    return (
      rows: [
        for (final row in data['data'] as List)
          if (row is Map<String, dynamic>) row,
      ],
      hasMore: data['has_more'] == true,
    );
  }
}

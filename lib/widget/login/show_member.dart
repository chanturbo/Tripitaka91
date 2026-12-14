import 'dart:convert';
import 'member_dashboard.dart';
import 'package:flutter/foundation.dart' show kIsWeb;
import 'package:flutter/material.dart';
import 'package:flutter_phoenix/flutter_phoenix.dart';
import 'package:provider/provider.dart';
import 'package:tripitaka91/utils/api_connect/google_auth_helper.dart';
import 'package:tripitaka91/utils/constants/api_constants.dart';
import 'package:tripitaka91/utils/constants/colors.dart';
import 'package:tripitaka91/utils/format_date/format_date.dart';
import 'package:tripitaka91/utils/launch_url/launch_url.dart';
import 'package:tripitaka91/utils/models/users.dart';
import 'package:tripitaka91/utils/providers/user_provider.dart';
import 'package:tripitaka91/utils/shared_preferences/shared_user.dart';
import 'package:tripitaka91/widget/login/change_password_dialog.dart';
import 'package:tripitaka91/widget/login/edit_profile_dialog.dart';
import 'package:http/http.dart' as http;
import 'package:tripitaka91/widget/login/set_voice.dart';
import 'package:tripitaka91/widget/login/show_logedit_dispute.dart';
import 'package:tripitaka91/widget/login/my_disputes_page.dart';
import 'package:tripitaka91/widget/login/review_page.dart';
import 'package:tripitaka91/widget/login/show_userall.dart';
import 'package:tripitaka91/widget/login/user_activity_log.dart';

class MemberDisplay extends StatefulWidget {
  final OpenMemberReport onOpen;
  const MemberDisplay({super.key, required this.onOpen});

  @override
  State<MemberDisplay> createState() => _MemberDisplayState();
}

class _MemberDisplayState extends State<MemberDisplay> {
  late Future<Users?> _usersFuture;
  late FormatDate formatDate;
  late final Future<String> _adminTotal = _logUserSum();
  String totalMembers = '0';
  bool _openingWebMemberPage = false;
  // เปลี่ยนค่าเพื่อสร้างป้ายตัวเลขสมาชิกรอยืนยันใหม่ (โหลดจำนวนล่าสุด) หลังกลับจากหน้ายืนยัน
  int _pendingBadgeVersion = 0;

  @override
  void initState() {
    super.initState();
    _usersFuture = _getUser();
    formatDate = FormatDate();
  }

  /// ลบบัญชีถาวร — ต้องยืนยันด้วยรหัสผ่านปัจจุบัน หรือ Google ID token สดเสมอ
  /// (ไม่ใช่แค่ token กลางของแอป) เพราะ token นั้นฝังอยู่ในตัวแอปที่ถอดได้
  /// ถ้าไม่ตรวจอย่างใดอย่างหนึ่งด้วย ใครก็ตามที่รู้แค่ username ของคนอื่นจะ
  /// สั่งลบบัญชีคนอื่นได้ทันที บัญชีที่สมัครผ่าน Google ตั้งแต่แรกไม่เคยมี
  /// รหัสผ่านจริงให้กรอกเลย (ดู google_auth.php ฝั่งเซิร์ฟเวอร์) จึงต้องมีทาง
  /// ยืนยันด้วย Google ID token แทนได้ ไม่งั้นบัญชีกลุ่มนี้จะลบตัวเองไม่ได้เลย
  /// คืนข้อความจากเซิร์ฟเวอร์ไว้ด้วย (ไม่ใช่แค่ true/false) เพื่อให้แยกแยะ
  /// "รหัสผ่านผิด" กับข้อผิดพลาดอื่นๆ ให้ผู้ใช้เห็นได้ชัดเจน
  Future<(bool success, String message)> _deleteUser(
    String username, {
    String? password,
    String? idToken,
  }) async {
    final response = await http.post(
      Uri.parse(tURLdeleteUser),
      body: {
        'token': tSecretAPIKey,
        'username': username,
        'password': ?password,
        'id_token': ?idToken,
      },
    );

    if (response.statusCode == 200) {
      var jsonResponse = jsonDecode(utf8.decode(response.bodyBytes));
      return (
        jsonResponse['success'] == true,
        (jsonResponse['message'] ?? '').toString(),
      );
    } else {
      return (false, 'ลบไม่สำเร็จ: HTTP ${response.statusCode}');
    }
  }

  Future<void> _finishDelete(
    BuildContext context,
    bool success,
    String message,
  ) async {
    await showDialog(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(success ? 'สำเร็จ' : 'ผิดพลาด'),
        content: Text(
          success
              ? 'ลบบัญชีผู้ใช้สำเร็จ'
              : (message.isNotEmpty ? message : 'เกิดข้อผิดพลาดในการลบ'),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context),
            child: const Text('ตกลง'),
          ),
        ],
      ),
    );

    if (!success || !context.mounted) return;

    await _logOut();
    clearUsersList();

    // ปิดหน้าจอหลังจากทำงานเสร็จ
    if (!context.mounted) return;
    Phoenix.rebirth(context);
  }

  /// เรียก _deleteUser แล้วแสดงผลลัพธ์เสมอ ไม่ว่าจะสำเร็จ ผิดพลาดจากเซิร์ฟเวอร์
  /// หรือเกิด exception ระหว่างเรียก HTTP (เช่น ไม่มีอินเทอร์เน็ต) — เดิมไม่มี
  /// try/catch ตรงนี้ ทำให้ exception หลุดออกไปแบบไม่มี dialog แจ้งผู้ใช้เลย
  Future<void> _runDelete(
    BuildContext context,
    String username, {
    String? password,
    String? idToken,
  }) async {
    bool success = false;
    String message = '';
    try {
      (success, message) = await _deleteUser(
        username,
        password: password,
        idToken: idToken,
      );
    } catch (e) {
      message = 'เกิดข้อผิดพลาด: $e';
    }
    if (!context.mounted) return;
    await _finishDelete(context, success, message);
  }

  void _confirmDelete(BuildContext context, String username) {
    final TextEditingController passwordController = TextEditingController();

    showDialog(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('ยืนยันการลบบัญชีผู้ใช้งาน'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(
              'คุณต้องการลบบัญชีผู้ใช้งาน "$username" ใช่หรือไม่? '
              'การลบนี้ถาวรและไม่สามารถย้อนกลับได้',
            ),
            const SizedBox(height: 16),
            const Text(
              'กรอกรหัสผ่านปัจจุบันเพื่อยืนยัน:',
              style: TextStyle(fontWeight: FontWeight.bold),
            ),
            TextField(controller: passwordController, obscureText: true),
            // google_sign_in บนเว็บไม่รองรับ authenticate() แบบ popup นี้
            // (ต้องใช้ GoogleSignInWebButton + stream แทน) จึงซ่อนทางเลือกนี้
            // บนเว็บ — บัญชี Google-only บนเว็บยังไม่มีทางลบบัญชีในแอปได้เอง
            if (!kIsWeb)
              Align(
                alignment: Alignment.centerLeft,
                child: TextButton(
                  onPressed: () async {
                    // ไม่ปิด dialog นี้ก่อน — ถ้า Google auth ล้มเหลวหรือถูก
                    // ยกเลิก ผู้ใช้ควรยังเห็น dialog ยืนยันเดิมอยู่ (พร้อมข้อความ
                    // แจ้งว่าไม่สำเร็จ) แทนที่จะปิดหายไปแบบไม่มีคำอธิบายใดๆ
                    final idToken =
                        await GoogleAuthHelper.signInAndGetIdToken();
                    if (!ctx.mounted) return;
                    if (idToken == null) {
                      await showDialog(
                        context: ctx,
                        builder: (context) => AlertDialog(
                          title: const Text('ไม่สำเร็จ'),
                          content: const Text(
                            'ยืนยันด้วย Google ไม่สำเร็จ หรือถูกยกเลิก '
                            'กรุณาลองใหม่',
                          ),
                          actions: [
                            TextButton(
                              onPressed: () => Navigator.pop(context),
                              child: const Text('ตกลง'),
                            ),
                          ],
                        ),
                      );
                      return;
                    }
                    // ยืนยันตัวตนกับ Google สำเร็จแล้ว แต่ก่อนลบจริงต้องให้
                    // ผู้ใช้กดยืนยันอีกครั้ง (เทียบเท่าขั้นตอนกดปุ่ม "ลบ" ของ
                    // ทางฝั่งรหัสผ่าน) ไม่ใช่ลบทันทีจาก auth สำเร็จเพียงอย่างเดียว
                    Navigator.pop(ctx); // ปิด dialog กรอกรหัสผ่าน/เลือก Google
                    if (!context.mounted) return;
                    final confirmed = await showDialog<bool>(
                      context: context,
                      builder: (context) => AlertDialog(
                        title: const Text('ยืนยันการลบบัญชีผู้ใช้งาน'),
                        content: Text(
                          'คุณต้องการลบบัญชีผู้ใช้งาน "$username" ใช่หรือไม่? '
                          'การลบนี้ถาวรและไม่สามารถย้อนกลับได้',
                        ),
                        actions: [
                          TextButton(
                            onPressed: () => Navigator.pop(context, false),
                            child: const Text('ยกเลิก'),
                          ),
                          TextButton(
                            onPressed: () => Navigator.pop(context, true),
                            child: const Text(
                              'ลบ',
                              style: TextStyle(color: Colors.red),
                            ),
                          ),
                        ],
                      ),
                    );
                    if (confirmed != true || !context.mounted) return;
                    await _runDelete(context, username, idToken: idToken);
                  },
                  child: const Text(
                    'สมัครผ่าน Google ไม่มีรหัสผ่าน? ยืนยันด้วย Google แทน',
                    style: TextStyle(fontSize: 12),
                  ),
                ),
              ),
          ],
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx),
            child: const Text('ยกเลิก'),
          ),
          TextButton(
            onPressed: () async {
              if (passwordController.text.isEmpty) {
                await showDialog(
                  context: context,
                  builder: (context) => AlertDialog(
                    title: const Text('คำเตือน'),
                    content: const Text('กรุณากรอกรหัสผ่านเพื่อยืนยัน'),
                    actions: [
                      TextButton(
                        onPressed: () => Navigator.pop(context),
                        child: const Text('ตกลง'),
                      ),
                    ],
                  ),
                );
                return;
              }
              Navigator.pop(ctx); // ปิด dialog
              await _runDelete(
                context,
                username,
                password: passwordController.text,
              );
            },
            child: const Text('ลบ', style: TextStyle(color: Colors.red)),
          ),
        ],
      ),
    );
  }

  Future<Users?> _getUser() async {
    return getUsersList();
  }

  /// ขอ token ใช้ครั้งเดียวอายุสั้น (60 วินาที) จาก web_sso_token.php เพื่อให้
  /// เปิดหน้าสมาชิกฝั่งเว็บแบบล็อกอินอัตโนมัติ (ไม่ต้องกรอกรหัสผ่านซ้ำ) —
  /// ต้องส่งหลักฐานยืนยันตัวตนอย่างใดอย่างหนึ่งไปด้วย (passwordHash หรือ
  /// idToken) เพราะ token กลางของแอปอย่างเดียวถอดได้จากตัวแอป ไม่พอให้
  /// ออก session ล็อกอินเต็มรูปแบบของบัญชีใดก็ได้ตามชื่อที่ส่งมา (ดูคอมเมนต์ที่
  /// _openWebMemberPage) คืน null เมื่อขอไม่สำเร็จ (ออฟไลน์/เซิร์ฟเวอร์มีปัญหา/
  /// บัญชีถูกระงับ/ยืนยันตัวตนไม่ผ่าน) เพื่อให้ผู้เรียกใช้ fallback ไปเปิดหน้า
  /// member.php ธรรมดาแทนได้
  Future<String?> _getWebSsoToken(
    String username, {
    String? passwordHash,
    String? idToken,
  }) async {
    try {
      final response = await http.post(
        Uri.parse(tURLwebSsoToken),
        body: {
          'token': tSecretAPIKey,
          'username': username,
          'password_hash': ?passwordHash,
          'id_token': ?idToken,
        },
      );
      if (response.statusCode == 200) {
        final jsonResponse = jsonDecode(utf8.decode(response.bodyBytes));
        if (jsonResponse['success'] == true) {
          return jsonResponse['sso_token'] as String?;
        }
      }
    } catch (_) {
      // เงียบไว้ แล้วให้ผู้เรียกใช้ fallback ไปเปิดลิงก์ธรรมดาแทน
    }
    return null;
  }

  /// บัญชีที่เข้าสู่ระบบด้วยรหัสผ่านจริง จะมี bcrypt hash แคชไว้ในเครื่องจาก
  /// ตอนล็อกอินครั้งล่าสุด (users.password) ใช้เป็นหลักฐานยืนยันตัวตนได้เลย
  /// โดยไม่ต้องให้ผู้ใช้พิมพ์รหัสผ่านซ้ำ — ส่วนบัญชีที่สมัคร/ล็อกอินผ่าน Google
  /// ล้วนๆ จะไม่มี hash นี้ (ฝั่งเซิร์ฟเวอร์ตั้งใจไม่ส่ง hash กลับมาให้ตอน
  /// google_login.php) จึงต้องขอ Google ID token สดแทน (เหมือนขั้นตอนยืนยัน
  /// ก่อนลบบัญชีของบัญชีกลุ่มนี้) และไม่รองรับบนเว็บ (kIsWeb) เพราะ
  /// google_sign_in ฝั่งเว็บไม่มี authenticate() แบบ popup ให้เรียกตรงๆ —
  /// ถ้าหาหลักฐานไม่ได้เลยก็ fallback ไปเปิดลิงก์ member.php ธรรมดาแทน
  Future<void> _openWebMemberPage() async {
    // กันกดซ้ำระหว่างรอผล (โดยเฉพาะบัญชี Google ที่ต้องเปิด account picker
    // ของ Google ให้เลือก) ไม่งั้นกดรัวๆ จะยิง sign-in/ขอ token ซ้ำซ้อนหลายรอบ
    if (_openingWebMemberPage) return;
    _openingWebMemberPage = true;
    try {
      Users? users = await getUsersList();
      String? ssoToken;
      if (users != null) {
        String? idToken;
        if (users.password.isEmpty && !kIsWeb) {
          idToken = await GoogleAuthHelper.signInAndGetIdToken();
        }
        ssoToken = await _getWebSsoToken(
          users.username,
          passwordHash: users.password.isNotEmpty ? users.password : null,
          idToken: idToken,
        );
      }
      final url = ssoToken != null
          ? '${tURLmain}sso_login.php?token=$ssoToken'
          : '${tURLmain}member.php';
      await openLinkInNewTab(url);
    } finally {
      _openingWebMemberPage = false;
    }
  }

  // Admin routes are above the tab's Theme in the navigator.
  MaterialPageRoute<void> _memberRoute({required WidgetBuilder builder}) {
    final textTheme = Theme.of(context).textTheme;
    return MaterialPageRoute<void>(
      builder: (routeContext) {
        final theme = Theme.of(routeContext);
        return Theme(
          data: theme.copyWith(
            textTheme: textTheme,
            appBarTheme: theme.appBarTheme.copyWith(
              titleTextStyle: theme.appBarTheme.titleTextStyle?.copyWith(
                fontSize: 16,
              ),
            ),
          ),
          child: Builder(builder: builder),
        );
      },
    );
  }

  Future<String> _logUserSum() async {
    final response = await http.post(
      Uri.parse(tURLshowUserSum),
      body: {'token': tSecretAPIKey},
    );

    if (response.statusCode == 200) {
      var json = response.body;
      var jsonResponse = jsonDecode(json);

      if (jsonResponse['success'] == true) {
        // ถ้าสำเร็จ คืนค่าจำนวนรายการที่ได้จาก API
        totalMembers = jsonResponse['total_logs'].toString();
        return jsonResponse['total_logs'].toString();
      } else {
        // ถ้าไม่สำเร็จ คืนค่าว่าง
        totalMembers = '0';
        return '0';
      }
    } else {
      // ถ้าเกิด HTTP Error จะ throw Exception
      throw Exception('HTTP Error: ${response.statusCode}');
    }
  }

  Future<bool> _logOut() async {
    Users? users = await getUsersList();
    String tmpUser = 'guest';
    if (users != null) {
      tmpUser = users.username;
    }

    final response = await http.post(
      Uri.parse(tURLlogOut),
      body: {'token': tSecretAPIKey, 'username': tmpUser},
    );

    if (response.statusCode == 200) {
      var json = response.body;
      var jsonResponse = jsonDecode(json);

      if (jsonResponse['success'] == true) {
        // ถ้าสำเร็จ คืนค่าจำนวนรายการที่ได้จาก API
        return true;
      } else {
        // ถ้าไม่สำเร็จ คืนค่าว่าง
        return false;
      }
    } else {
      // ถ้าเกิด HTTP Error จะ throw Exception
      throw Exception('HTTP Error: ${response.statusCode}');
    }
  }

  // เปิดฟอร์มแก้ไขโปรไฟล์ แล้วอัปเดตทั้งหน้านี้และ UserProvider (ทั้งแอปเห็นค่าใหม่ทันที)
  Future<void> _editProfile(Users users) async {
    final updated = await showDialog<Users>(
      context: context,
      barrierDismissible: false,
      builder: (_) => EditProfileDialog(user: users),
    );
    if (updated == null || !mounted) return;
    // อัปเดตอ็อบเจกต์เดิมที่ FutureBuilder ถืออยู่แทนการสร้าง Future ใหม่
    // ไม่งั้นหน้าจะโหลดใหม่ทั้งหน้า (กระพริบ, เลื่อนกลับขึ้นบนสุด, ยิง API ซ้ำ)
    users
      ..firstNameid = updated.firstNameid
      ..firstName = updated.firstName
      ..lastName = updated.lastName
      ..birthDate = updated.birthDate;
    context.read<UserProvider>().setUser(updated);
    setState(() {});
  }

  @override
  Widget build(BuildContext context) {
    return FutureBuilder<Users?>(
      future: _usersFuture,
      builder: (context, snapshot) {
        if (snapshot.connectionState == ConnectionState.waiting) {
          return const Center(child: CircularProgressIndicator());
        } else if (snapshot.hasError) {
          return Center(child: Text('เกิดข้อผิดพลาด: ${snapshot.error}'));
        } else if (!snapshot.hasData || snapshot.data == null) {
          return const Center(child: Text('ไม่พบข้อมูลผู้ใช้'));
        }

        final users = snapshot.data!;
        final c = Theme.of(context).colorScheme;
        final profile = DashboardPanel(
          'ข้อมูลส่วนตัว',
          Icons.person_outline,
          Column(
            children: [
              _ProfileValue(
                Icons.account_circle_outlined,
                'ชื่อผู้ใช้งาน',
                users.username,
              ),
              _ProfileValue(
                Icons.badge_outlined,
                'ชื่อและนามสกุล',
                '${users.firstNameid}${users.firstName} ${users.lastName}'
                    .trim(),
                edit: () => _editProfile(users),
              ),
              _ProfileValue(Icons.email_outlined, 'อีเมล', users.email),
              _ProfileValue(
                Icons.cake_outlined,
                'วันเกิด',
                formatDate.formatDate(users.birthDate),
                edit: () => _editProfile(users),
              ),
              _ProfileValue(
                Icons.record_voice_over_outlined,
                'เสียงอ่าน',
                users.voiceChoice,
              ),
            ],
          ),
        );
        final settings = DashboardPanel(
          'การตั้งค่าบัญชี',
          Icons.settings_outlined,
          Column(
            children: [
              _ActionButton(
                icon: Icons.manage_accounts_outlined,
                label: 'แก้ไขข้อมูลส่วนตัว',
                onPressed: () => _editProfile(users),
              ),
              _ActionButton(
                icon: Icons.record_voice_over_outlined,
                label: 'กำหนดเสียงอ่าน',
                onPressed: () {
                  showDialog<String>(
                    context: context,
                    builder: (BuildContext context) {
                      return SetVoice(
                        tmpUser: users.username, // ส่งค่า tmpUser ไปที่ dialog
                      );
                    },
                  ).then((newVoiceChoice) async {
                    if (newVoiceChoice == null || !context.mounted) return;
                    // อัปเดตผ่าน UserProvider เพื่อให้ทั้งแอป (AppBar ฯลฯ)
                    // เห็นค่าใหม่ทันที ไม่ต้อง logout/รีสตาร์ทแอป
                    users.voiceChoice = newVoiceChoice;
                    // ignore: use_build_context_synchronously
                    context.read<UserProvider>().updateVoiceChoice(
                      newVoiceChoice,
                    );
                    setState(() {});
                  });
                },
              ),
              _ActionButton(
                icon: Icons.lock_outline,
                label: 'เปลี่ยนรหัสผ่าน Tripitaka91',
                onPressed: () async {
                  final changed = await showDialog<bool>(
                    context: context,
                    barrierDismissible: false,
                    builder: (_) => ChangePasswordDialog(
                      username: users.username,
                      signedInWithGoogle: users.password.isEmpty,
                    ),
                  );
                  if (!context.mounted) return;
                  if (changed == true) {
                    ScaffoldMessenger.of(context).showSnackBar(
                      const SnackBar(
                        content: Text(
                          'เปลี่ยนรหัสผ่าน Tripitaka91 เรียบร้อยแล้ว',
                        ),
                      ),
                    );
                  }
                },
              ),
              _ActionButton(
                icon: Icons.open_in_browser_outlined,
                label: 'เปิดหน้าสมาชิกบนเว็บไซต์',
                onPressed: () => _openWebMemberPage(),
              ),
              _ActionButton(
                icon: Icons.logout,
                label: 'ออกจากระบบ',
                color: Theme.of(context).colorScheme.error,
                onPressed: () async {
                  await _logOut();
                  clearUsersList();
                  if (context.mounted) Phoenix.rebirth(context);
                },
              ),
            ],
          ),
        );
        return SingleChildScrollView(
          padding: const EdgeInsets.fromLTRB(14, 16, 14, 28),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 16,
            children: [
              MemberWelcome(
                user: users,
                edit: () => _editProfile(users),
                read: () => openLinkInNewTab(tURLmain),
              ),
              MemberActivity(
                key: ValueKey(users.username),
                username: users.username,
                open: widget.onOpen,
                disputes: () => Navigator.push(
                  context,
                  _memberRoute(builder: (_) => const MyDisputesPage()),
                ),
                review: () => Navigator.push(
                  context,
                  _memberRoute(builder: (_) => const ReviewPage()),
                ),
              ),
              LayoutBuilder(
                builder: (context, box) =>
                    box.maxWidth >=
                        760 * MediaQuery.textScalerOf(context).scale(1)
                    ? Row(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        spacing: 16,
                        children: [
                          Expanded(child: profile),
                          Expanded(child: settings),
                        ],
                      )
                    : Column(
                        spacing: 16,
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [profile, settings],
                      ),
              ),
              if (users.levelAccess == '1')
                Card(
                  clipBehavior: Clip.antiAlias,
                  child: ExpansionTile(
                    leading: Icon(
                      Icons.admin_panel_settings_outlined,
                      color: c.primary,
                    ),
                    title: const Text(
                      'เครื่องมือผู้ดูแลระบบ',
                      style: TextStyle(
                        fontWeight: FontWeight.bold,
                        fontSize: 15,
                      ),
                    ),
                    childrenPadding: const EdgeInsets.all(14),
                    children: [
                      FutureBuilder<String>(
                        future: _adminTotal,
                        builder: (context, snapshot) =>
                            Text('สมาชิกทั้งหมด  ${snapshot.data ?? '–'} คน'),
                      ),
                      const SizedBox(height: 12),
                      LayoutBuilder(
                        builder: (context, box) {
                          final width = box.maxWidth >= 700
                              ? (box.maxWidth - 12) / 2
                              : box.maxWidth;
                          return Wrap(
                            spacing: 12,
                            children: [
                              for (final action in [
                                _ActionButton(
                                  icon: Icons.groups_outlined,
                                  label: 'แสดงสมาชิกทั้งหมด',
                                  onPressed: () {
                                    Navigator.push(
                                      context,
                                      _memberRoute(
                                        builder: (context) => MyUserPage(
                                          totalMember: totalMembers,
                                          filterType: 'ชื่อทั้งหมด',
                                        ),
                                      ),
                                    );
                                  },
                                ),
                                _ActionButton(
                                  icon: Icons.admin_panel_settings_outlined,
                                  label: 'แสดงรายชื่อ Admin',
                                  onPressed: () {
                                    Navigator.push(
                                      context,
                                      _memberRoute(
                                        builder: (context) => MyUserPage(
                                          totalMember: totalMembers,
                                          filterType: 'Admin',
                                        ),
                                      ),
                                    );
                                  },
                                ),
                                _ActionButton(
                                  icon: Icons.how_to_reg_outlined,
                                  label:
                                      'กำหนดผู้มีสิทธิ์ยืนยันการแก้ไขเสียงอ่าน',
                                  onPressed: () {
                                    Navigator.push(
                                      context,
                                      _memberRoute(
                                        builder: (context) => MyUserPage(
                                          totalMember: totalMembers,
                                          filterType:
                                              'ผู้มีสิทธิ์ยืนยันเสียงอ่าน',
                                        ),
                                      ),
                                    );
                                  },
                                ),
                                _ActionButton(
                                  icon: Icons.hourglass_empty,
                                  label: 'สมาชิกรอยืนยัน',
                                  badge: PendingMemberBadge(
                                    key: ValueKey(_pendingBadgeVersion),
                                  ),
                                  onPressed: () async {
                                    await Navigator.push(
                                      context,
                                      _memberRoute(
                                        builder: (context) => MyUserPage(
                                          totalMember: totalMembers,
                                          filterType: 'รอการยืนยัน',
                                        ),
                                      ),
                                    );
                                    if (!mounted) return;
                                    setState(() => _pendingBadgeVersion++);
                                  },
                                ),
                                _ActionButton(
                                  icon: Icons.fact_check_outlined,
                                  label: 'แสดง Log Admin',
                                  onPressed: () {
                                    Navigator.push(
                                      context,
                                      _memberRoute(
                                        builder: (context) =>
                                            const UserActivityLogPage(),
                                      ),
                                    );
                                  },
                                ),
                                _ActionButton(
                                  icon: Icons.report_gmailerrorred_outlined,
                                  label: 'ตรวจสอบข้อโต้แย้งการแก้ไข',
                                  onPressed: () {
                                    Navigator.push(
                                      context,
                                      _memberRoute(
                                        builder: (context) =>
                                            const LogEditDisputePage(),
                                      ),
                                    );
                                  },
                                ),
                              ])
                                SizedBox(width: width, child: action),
                            ],
                          );
                        },
                      ),
                    ],
                  ),
                ),
              Material(
                color: c.error.withValues(alpha: .045),
                shape: RoundedRectangleBorder(
                  borderRadius: BorderRadius.circular(16),
                  side: BorderSide(color: c.error.withValues(alpha: .28)),
                ),
                child: Padding(
                  padding: const EdgeInsets.all(16),
                  child: Wrap(
                    alignment: WrapAlignment.spaceBetween,
                    crossAxisAlignment: WrapCrossAlignment.center,
                    spacing: 12,
                    runSpacing: 8,
                    children: [
                      Text(
                        'การลบบัญชีเป็นการถาวรและไม่สามารถกู้คืนได้',
                        style: TextStyle(color: c.error),
                      ),
                      OutlinedButton.icon(
                        style: OutlinedButton.styleFrom(
                          backgroundColor: Colors.transparent,
                          foregroundColor: c.error,
                          side: BorderSide(color: c.error),
                        ),
                        onPressed: () =>
                            _confirmDelete(context, users.username),
                        icon: const Icon(Icons.delete_outline),
                        label: const Text('ลบบัญชีผู้ใช้งาน'),
                      ),
                    ],
                  ),
                ),
              ),
            ],
          ),
        );
      },
    );
  }
}

class _ProfileValue extends StatelessWidget {
  const _ProfileValue(this.icon, this.label, this.value, {this.edit});
  final IconData icon;
  final String label, value;
  final VoidCallback? edit;
  @override
  Widget build(BuildContext context) {
    final c = Theme.of(context).colorScheme;
    return ListTile(
      contentPadding: EdgeInsets.zero,
      leading: Icon(icon, size: 20, color: c.onSurfaceVariant),
      title: Text(
        label,
        style: TextStyle(fontSize: 12, color: c.onSurfaceVariant),
      ),
      subtitle: Text(
        value.isEmpty ? '–' : value,
        style: TextStyle(
          fontSize: 14,
          color: c.onSurface,
          fontWeight: FontWeight.w600,
        ),
      ),
      onTap: edit,
      trailing: edit == null
          ? null
          : Icon(Icons.edit_outlined, size: 18, color: c.primary),
    );
  }
}

class _ActionButton extends StatelessWidget {
  const _ActionButton({
    required this.icon,
    required this.label,
    required this.onPressed,
    this.badge,
    this.color,
  });
  final IconData icon;
  final String label;
  final VoidCallback onPressed;
  final Widget? badge;

  /// สีเน้นของปุ่ม (ไอคอน+พื้นไอคอน+ตัวอักษร) — null = สี primary ปกติ
  /// ใช้กับปุ่มที่ต้องการให้เด่น/เตือน เช่น ออกจากระบบ
  final Color? color;
  @override
  Widget build(BuildContext context) {
    final c = Theme.of(context).colorScheme;
    final accent = color ?? c.primary;
    return InkWell(
      borderRadius: BorderRadius.circular(12),
      onTap: onPressed,
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 4, vertical: 12),
        child: Row(
          children: [
            Container(
              padding: const EdgeInsets.all(9),
              decoration: BoxDecoration(
                color: accent.withValues(alpha: color == null ? .09 : .12),
                borderRadius: BorderRadius.circular(11),
              ),
              child: Icon(icon, size: 20, color: accent),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Text(
                label,
                style: TextStyle(
                  fontWeight: color == null ? FontWeight.w600 : FontWeight.w700,
                  fontSize: 14,
                  color: color,
                ),
              ),
            ),
            ?badge,
            Icon(
              Icons.chevron_right,
              size: 19,
              color: color ?? c.onSurfaceVariant,
            ),
          ],
        ),
      ),
    );
  }
}

class PendingMemberBadge extends StatefulWidget {
  const PendingMemberBadge({super.key});

  @override
  State<PendingMemberBadge> createState() => _PendingMemberBadgeState();
}

class _PendingMemberBadgeState extends State<PendingMemberBadge> {
  // เก็บ Future ไว้ใน state เพื่อไม่ให้ยิง API ซ้ำทุกครั้งที่ rebuild
  late final Future<int> _countFuture = _fetchPendingCount();

  Future<int> _fetchPendingCount() async {
    final response = await http.post(
      Uri.parse(tURLWaitconfirmUser),
      body: {'token': tSecretAPIKey},
    );
    if (response.statusCode != 200) {
      throw Exception('HTTP Error: ${response.statusCode}');
    }
    final jsonResponse = jsonDecode(response.body);
    if (jsonResponse['success'] != true) return 0;
    return int.tryParse(jsonResponse['total_logs'].toString()) ?? 0;
  }

  @override
  Widget build(BuildContext context) {
    return FutureBuilder<int>(
      future: _countFuture,
      builder: (context, snapshot) {
        final count = snapshot.data ?? 0;
        if (count <= 0) return const SizedBox.shrink();
        return Container(
          constraints: const BoxConstraints(minWidth: 24),
          height: 24,
          padding: const EdgeInsets.symmetric(horizontal: 7),
          alignment: Alignment.center,
          decoration: BoxDecoration(
            color: TColors.error,
            borderRadius: BorderRadius.circular(999),
            boxShadow: [
              BoxShadow(
                color: TColors.error.withValues(alpha: 0.35),
                blurRadius: 6,
                offset: const Offset(0, 2),
              ),
            ],
          ),
          child: Text(
            count > 99 ? '99+' : '$count',
            style: const TextStyle(
              color: Colors.white,
              fontSize: 12,
              fontWeight: FontWeight.w700,
              height: 1.1,
            ),
          ),
        );
      },
    );
  }
}

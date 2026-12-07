import 'dart:convert';

import 'package:flutter/foundation.dart' show kIsWeb;
import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;
import 'package:intl/intl.dart';
import 'package:tripitaka91/utils/api_connect/google_auth_helper.dart';
import 'package:tripitaka91/utils/constants/api_constants.dart';
import 'package:tripitaka91/utils/constants/colors.dart';
import 'package:tripitaka91/utils/constants/sizes.dart';
import 'package:tripitaka91/utils/models/users.dart';
import 'package:tripitaka91/utils/theme/theme_helpers.dart';

/// ฟอร์มแก้ไขข้อมูลโปรไฟล์: คำนำหน้า, ชื่อ, นามสกุล, วันเกิด
/// ชื่อผู้ใช้งานและอีเมลแสดงไว้แต่แก้ไขไม่ได้
/// (เสียงอ่านแก้ที่ปุ่ม "กำหนดเสียงอ่าน" แยกต่างหาก)
///
/// เมื่อบันทึกสำเร็จจะ pop คืนค่า [Users] ตัวใหม่ (สำเนาที่อัปเดตแล้ว)
/// ถ้าผู้ใช้กดยกเลิกจะคืนค่า null
///
/// การยืนยันตัวตน: บัญชีที่ล็อกอินด้วยรหัสผ่านส่ง password hash ที่เก็บไว้ตอนล็อกอิน
/// ส่วนบัญชี Google (ไม่มี hash ในเครื่อง) ต้องเลือกบัญชี Google อีกครั้งเพื่อขอ
/// ID token สด — ทำได้เฉพาะบนมือถือ (บนเว็บไม่มี sign-in แบบ popup)
class EditProfileDialog extends StatefulWidget {
  const EditProfileDialog({super.key, required this.user});

  final Users user;

  @override
  State<EditProfileDialog> createState() => _EditProfileDialogState();
}

class _EditProfileDialogState extends State<EditProfileDialog> {
  final _formKey = GlobalKey<FormState>();
  late final TextEditingController _prefixCtrl;
  late final TextEditingController _firstNameCtrl;
  late final TextEditingController _lastNameCtrl;
  late DateTime _birthDate;
  // วันเกิดเดิมเป็นวันเดียวกับวันสมัคร (บัญชี Google ตั้งให้อัตโนมัติ) → น่าจะยังไม่ได้กรอกจริง
  late bool _birthDateLooksUnset;
  bool _saving = false;
  String? _error;

  static final _firstDate = DateTime(1900);

  bool get _isGoogleAccount => widget.user.password.isEmpty;

  DateTime _clampDate(DateTime d) {
    final now = DateTime.now();
    if (d.isBefore(_firstDate)) return _firstDate;
    if (d.isAfter(now)) return DateTime(now.year, now.month, now.day);
    return d;
  }

  @override
  void initState() {
    super.initState();
    final u = widget.user;
    _prefixCtrl = TextEditingController(text: u.firstNameid);
    _firstNameCtrl = TextEditingController(text: u.firstName);
    _lastNameCtrl = TextEditingController(text: u.lastName);
    _birthDate = _clampDate(u.birthDate);
    final now = DateTime.now();
    _birthDateLooksUnset =
        _birthDate.year == now.year &&
        _birthDate.month == now.month &&
        _birthDate.day == now.day;
  }

  @override
  void dispose() {
    _prefixCtrl.dispose();
    _firstNameCtrl.dispose();
    _lastNameCtrl.dispose();
    super.dispose();
  }

  Future<void> _pickBirthDate() async {
    final now = DateTime.now();
    final picked = await showDatePicker(
      context: context,
      initialDate: _clampDate(_birthDate),
      firstDate: _firstDate,
      lastDate: now,
      helpText: 'เลือกวัน/เดือน/ปีเกิด',
    );
    if (picked != null) {
      setState(() {
        _birthDate = picked;
        _birthDateLooksUnset = false;
      });
    }
  }

  Future<void> _save() async {
    if (!_formKey.currentState!.validate()) return;
    if (_birthDateLooksUnset) {
      setState(() => _error = 'กรุณาเลือกวัน/เดือน/ปีเกิดของท่าน');
      return;
    }
    if (_isGoogleAccount && kIsWeb) {
      setState(
        () => _error =
            'บัญชีที่เข้าสู่ระบบด้วย Google แก้ไขข้อมูลได้จากแอปบนมือถือ หรือหน้าสมาชิกบนเว็บ',
      );
      return;
    }
    setState(() {
      _saving = true;
      _error = null;
    });

    final birth = DateFormat('yyyy-MM-dd').format(_birthDate);
    try {
      String? idToken;
      if (_isGoogleAccount) {
        idToken = await GoogleAuthHelper.signInAndGetIdToken();
        if (!mounted) return;
        if (idToken == null) {
          setState(
            () => _error =
                'ยืนยันตัวตนด้วย Google ไม่สำเร็จ หรือถูกยกเลิก กรุณาลองใหม่',
          );
          return;
        }
      }
      final response = await http.post(
        Uri.parse(tURLuserUpdateProfile),
        body: {
          'token': tSecretAPIKey,
          'username': widget.user.username,
          if (!_isGoogleAccount) 'password_hash': widget.user.password,
          'id_token': ?idToken,
          'first_nameid': _prefixCtrl.text.trim(),
          'first_name': _firstNameCtrl.text.trim(),
          'last_name': _lastNameCtrl.text.trim(),
          'birth_date': birth,
        },
      );
      if (response.statusCode != 200) {
        throw Exception('HTTP ${response.statusCode}');
      }
      final data = jsonDecode(response.body);
      if (!mounted) return;
      if (data['success'] != true) {
        setState(() => _error = '${data['message'] ?? 'บันทึกไม่สำเร็จ'}');
        return;
      }

      // สร้างสำเนา Users ที่อัปเดตแล้ว โดยคงค่าอื่นๆ (สิทธิ์, รหัสผ่าน ฯลฯ) ไว้เหมือนเดิม
      final updated = Users.fromJson({
        ...widget.user.toJson(),
        'first_nameid': _prefixCtrl.text.trim(),
        'firstName': _firstNameCtrl.text.trim(),
        'lastName': _lastNameCtrl.text.trim(),
        'birthDate': birth,
      });
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('บันทึกข้อมูลโปรไฟล์เรียบร้อยแล้ว')),
      );
      Navigator.of(context).pop(updated);
    } catch (e) {
      if (!mounted) return;
      setState(
        () => _error = 'บันทึกไม่สำเร็จ กรุณาตรวจสอบอินเทอร์เน็ตแล้วลองใหม่',
      );
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  InputDecoration _decoration(String label, IconData icon) {
    return InputDecoration(
      labelText: label,
      prefixIcon: Icon(icon, size: 20),
      isDense: true,
      counterText:
          '', // ซ่อนตัวนับ maxLength ให้ฟอร์มดูโล่ง (ยังจำกัดความยาวอยู่)
      filled: true,
      fillColor: TColors.buttonPrimary.withValues(alpha: 0.05),
      border: OutlineInputBorder(
        borderRadius: BorderRadius.circular(TSizes.inputFieldRadius),
      ),
    );
  }

  String? _required(String? v, String what) =>
      (v == null || v.trim().isEmpty) ? 'กรุณากรอก$what' : null;

  Widget _readOnlyRow(IconData icon, String label, String value) {
    final textColor = adaptiveTextColor(context);
    return Padding(
      padding: const EdgeInsets.only(bottom: TSizes.sm),
      child: Row(
        children: [
          Icon(icon, size: 18, color: textColor.withValues(alpha: 0.5)),
          const SizedBox(width: 10),
          SizedBox(
            width: 92,
            child: Text(
              label,
              style: TextStyle(
                fontSize: 13,
                color: textColor.withValues(alpha: 0.6),
              ),
            ),
          ),
          Expanded(
            child: Text(
              value,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: TextStyle(
                fontWeight: FontWeight.w600,
                color: textColor.withValues(alpha: 0.75),
              ),
            ),
          ),
          Icon(
            Icons.lock_outline,
            size: 14,
            color: textColor.withValues(alpha: 0.35),
          ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final textColor = adaptiveTextColor(context);
    // กันปิดฟอร์มด้วยปุ่มย้อนกลับ/Esc ระหว่างกำลังบันทึก (ไม่งั้นค่าในแอปจะไม่ตรงกับเซิร์ฟเวอร์)
    return PopScope(
      canPop: !_saving,
      child: AlertDialog(
        title: const Text('แก้ไขข้อมูลส่วนตัว'),
        contentPadding: const EdgeInsets.fromLTRB(24, 16, 24, 0),
        content: SizedBox(
          width: 440,
          child: SingleChildScrollView(
            child: Form(
              key: _formKey,
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  _readOnlyRow(
                    Icons.person_outline,
                    'ชื่อผู้ใช้งาน',
                    widget.user.username,
                  ),
                  _readOnlyRow(
                    Icons.email_outlined,
                    'E-mail',
                    widget.user.email,
                  ),
                  Text(
                    'ชื่อผู้ใช้งานและอีเมลไม่สามารถแก้ไขได้',
                    style: TextStyle(
                      fontSize: 12,
                      color: textColor.withValues(alpha: 0.5),
                    ),
                  ),
                  const Divider(height: 24),
                  TextFormField(
                    controller: _prefixCtrl,
                    enabled: !_saving,
                    maxLength: 50,
                    decoration: _decoration(
                      'คำนำหน้า (เช่น นาย, นาง, พระ)',
                      Icons.badge_outlined,
                    ),
                  ),
                  const SizedBox(height: TSizes.sm),
                  TextFormField(
                    controller: _firstNameCtrl,
                    enabled: !_saving,
                    maxLength: 100,
                    decoration: _decoration('ชื่อ', Icons.person_outline),
                    validator: (v) => _required(v, 'ชื่อ'),
                  ),
                  const SizedBox(height: TSizes.sm),
                  TextFormField(
                    controller: _lastNameCtrl,
                    enabled: !_saving,
                    maxLength: 100,
                    decoration: _decoration('นามสกุล', Icons.person_outline),
                  ),
                  const SizedBox(height: TSizes.sm),
                  InkWell(
                    borderRadius: BorderRadius.circular(
                      TSizes.inputFieldRadius,
                    ),
                    onTap: _saving ? null : _pickBirthDate,
                    child: InputDecorator(
                      decoration: _decoration(
                        'วัน/เดือน/ปีเกิด',
                        Icons.cake_outlined,
                      ).copyWith(suffixIcon: const Icon(Icons.edit_calendar)),
                      child: Text(
                        _birthDateLooksUnset
                            ? 'แตะเพื่อเลือกวันเกิด'
                            : DateFormat('dd MMMM yyyy').format(_birthDate),
                        style: _birthDateLooksUnset
                            ? TextStyle(color: textColor.withValues(alpha: 0.5))
                            : null,
                      ),
                    ),
                  ),
                  if (_isGoogleAccount) ...[
                    const SizedBox(height: TSizes.md),
                    Text(
                      kIsWeb
                          ? 'บัญชีที่เข้าสู่ระบบด้วย Google แก้ไขข้อมูลได้จากแอปบนมือถือ'
                          : 'บัญชี Google: เมื่อกดบันทึก ระบบจะให้เลือกบัญชี Google อีกครั้งเพื่อยืนยันตัวตน',
                      style: TextStyle(
                        fontSize: 12,
                        color: textColor.withValues(alpha: 0.6),
                      ),
                    ),
                  ],
                  if (_error != null) ...[
                    const SizedBox(height: TSizes.md),
                    Text(
                      _error!,
                      style: const TextStyle(
                        color: TColors.error,
                        fontSize: 13,
                      ),
                    ),
                  ],
                  const SizedBox(height: TSizes.sm),
                ],
              ),
            ),
          ),
        ),
        actions: [
          TextButton(
            onPressed: _saving ? null : () => Navigator.of(context).pop(),
            child: const Text('ยกเลิก'),
          ),
          FilledButton.icon(
            onPressed: _saving ? null : _save,
            icon: _saving
                ? const SizedBox(
                    width: 16,
                    height: 16,
                    child: CircularProgressIndicator(strokeWidth: 2),
                  )
                : const Icon(Icons.save_outlined, size: 18),
            label: const Text('บันทึก'),
          ),
        ],
      ),
    );
  }
}

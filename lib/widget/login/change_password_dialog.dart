import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;
import 'package:provider/provider.dart';
import 'package:tripitaka91/utils/constants/api_constants.dart';
import 'package:tripitaka91/utils/launch_url/launch_url.dart';
import 'package:tripitaka91/utils/providers/user_provider.dart';

class ChangePasswordDialog extends StatefulWidget {
  const ChangePasswordDialog({
    super.key,
    required this.username,
    required this.signedInWithGoogle,
  });

  final String username;
  final bool signedInWithGoogle;

  @override
  State<ChangePasswordDialog> createState() => _ChangePasswordDialogState();
}

class _ChangePasswordDialogState extends State<ChangePasswordDialog> {
  final _currentPassword = TextEditingController();
  final _newPassword = TextEditingController();
  final _confirmation = TextEditingController();
  final _formKey = GlobalKey<FormState>();
  late bool _showPasswordForm = !widget.signedInWithGoogle;
  bool _busy = false;
  String? _error;

  @override
  void dispose() {
    _currentPassword.dispose();
    _newPassword.dispose();
    _confirmation.dispose();
    super.dispose();
  }

  Future<void> _openGoogleAccount() async {
    try {
      await openLinkInNewTab('https://myaccount.google.com/security');
    } catch (_) {
      if (mounted) {
        setState(
          () => _error = 'เปิดหน้าบัญชี Google ไม่สำเร็จ กรุณาลองอีกครั้ง',
        );
      }
    }
  }

  Future<void> _changePassword() async {
    if (_busy || !_formKey.currentState!.validate()) return;
    final provider = context.read<UserProvider>();
    setState(() {
      _busy = true;
      _error = null;
    });

    try {
      final response = await http.post(
        Uri.parse(tURLuserChangePass),
        body: {
          'token': tSecretAPIKey,
          'username': widget.username,
          'email': widget.username,
          'old_password': _currentPassword.text,
          'new_password': _newPassword.text,
          'confirm_password': _confirmation.text,
        },
      );
      final result = jsonDecode(response.body);
      if (response.statusCode != 200 || result['success'] != true) {
        if (mounted) {
          setState(() {
            _error = result['message'] as String? ?? 'เปลี่ยนรหัสผ่านไม่สำเร็จ';
          });
        }
        return;
      }
      final user = provider.user;
      final newHash = result['password_hash'];
      if (!widget.signedInWithGoogle &&
          user != null &&
          user.username == widget.username &&
          newHash is String &&
          newHash.isNotEmpty) {
        user.password = newHash;
        provider.setUser(user);
      }
      if (mounted) Navigator.of(context).pop(true);
    } catch (_) {
      if (mounted) {
        setState(() => _error = 'เปลี่ยนรหัสผ่านไม่สำเร็จ กรุณาลองอีกครั้ง');
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: const Text('เปลี่ยนรหัสผ่าน Tripitaka91'),
      scrollable: true,
      content: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (widget.signedInWithGoogle) ...[
            const Text(
              'หากเข้าสู่ระบบด้วย Google อย่างเดียว ให้จัดการรหัสผ่านจากบัญชี Google',
            ),
            TextButton(
              onPressed: _busy ? null : _openGoogleAccount,
              child: const Text('เปิดบัญชี Google'),
            ),
            if (!_showPasswordForm)
              TextButton(
                onPressed: () => setState(() {
                  _showPasswordForm = true;
                  _error = null;
                }),
                child: const Text('เปลี่ยนรหัสผ่าน Tripitaka91 ที่ใช้อยู่'),
              ),
          ],
          if (_showPasswordForm)
            AutofillGroup(
              child: Form(
                key: _formKey,
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    TextFormField(
                      controller: _currentPassword,
                      enabled: !_busy,
                      decoration: const InputDecoration(
                        labelText: 'รหัสผ่านเดิม',
                      ),
                      obscureText: true,
                      autofillHints: const [AutofillHints.password],
                      validator: (value) => value == null || value.isEmpty
                          ? 'กรุณากรอกรหัสผ่านเดิม'
                          : null,
                    ),
                    TextFormField(
                      controller: _newPassword,
                      enabled: !_busy,
                      decoration: const InputDecoration(
                        labelText: 'รหัสผ่านใหม่',
                        helperText: 'อย่างน้อย 6 ตัวอักษร และไม่เกิน 72 ไบต์',
                      ),
                      obscureText: true,
                      autofillHints: const [AutofillHints.newPassword],
                      validator: (value) {
                        if (value == null ||
                            value.trim().isEmpty ||
                            value.runes.length < 6) {
                          return 'กรุณาตั้งรหัสผ่านใหม่อย่างน้อย 6 ตัวอักษร';
                        }
                        if (utf8.encode(value).length > 72) {
                          return 'รหัสผ่านใหม่ต้องไม่เกิน 72 ไบต์';
                        }
                        if (value == _currentPassword.text) {
                          return 'ตั้งรหัสผ่านใหม่ให้ต่างจากรหัสผ่านเดิม';
                        }
                        return null;
                      },
                    ),
                    TextFormField(
                      controller: _confirmation,
                      enabled: !_busy,
                      decoration: const InputDecoration(
                        labelText: 'ยืนยันรหัสผ่านใหม่',
                      ),
                      obscureText: true,
                      autofillHints: const [AutofillHints.newPassword],
                      validator: (value) => value != _newPassword.text
                          ? 'รหัสผ่านใหม่และการยืนยันไม่ตรงกัน'
                          : null,
                    ),
                  ],
                ),
              ),
            ),
          if (_error case final error?)
            Padding(
              padding: const EdgeInsets.only(top: 12),
              child: Semantics(
                liveRegion: true,
                child: Text(
                  error,
                  style: TextStyle(color: Theme.of(context).colorScheme.error),
                ),
              ),
            ),
        ],
      ),
      actions: [
        TextButton(
          onPressed: _busy ? null : () => Navigator.of(context).pop(),
          child: Text(_showPasswordForm ? 'ยกเลิก' : 'ปิด'),
        ),
        if (_showPasswordForm)
          FilledButton(
            onPressed: _busy ? null : _changePassword,
            child: Text(_busy ? 'กำลังบันทึก…' : 'บันทึกรหัสผ่านใหม่'),
          ),
      ],
    );
  }
}

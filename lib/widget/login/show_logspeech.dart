import 'dart:convert';
import 'package:http/http.dart' as http;
import 'package:flutter/material.dart';
import 'package:tripitaka91/utils/constants/api_constants.dart';
import 'package:tripitaka91/utils/constants/colors.dart';
import 'package:tripitaka91/utils/models/users.dart';
import 'package:tripitaka91/utils/play_audio/audio_manager.dart';
import 'package:tripitaka91/utils/shared_preferences/shared_user.dart';
import 'package:tripitaka91/utils/theme/theme_helpers.dart';
import 'package:tripitaka91/widget/common/circular_icon_button.dart';
import 'package:tripitaka91/widget/common/index_badge.dart';
import 'package:tripitaka91/widget/login/loading_dialog.dart';

class LogSpeechScreen extends StatefulWidget {
  final String username;
  const LogSpeechScreen({super.key, required this.username});

  @override
  State<LogSpeechScreen> createState() => _LogSpeechScreenState();
}

class _LogSpeechScreenState extends State<LogSpeechScreen> {
  List<dynamic> dataTitle = [];
  bool loadingTitle = false;
  int pageTitle = 1;
  int loadedRecordsTitle = 0;
  bool _isListView = false;
  final ScrollController _scrollControllerTitle = ScrollController();

  AudioPlayerManager audioPlayerManager = AudioPlayerManager();
  List<dynamic> dataUser = [];
  List<dynamic> dataUserCurrect = [];
  // ignore: unused_field
  String _searchText = ''; // ข้อความที่ใช้กรอกค้นหา
  final TextEditingController _controlSearchText = TextEditingController();

  @override
  void initState() {
    super.initState();
    _fetchDataSpeech();
    _scrollControllerTitle.addListener(_scrollListener);
  }

  @override
  void dispose() {
    _scrollControllerTitle.removeListener(_scrollListener);
    _scrollControllerTitle.dispose();
    audioPlayerManager.dispose();
    super.dispose();
  }

  void _scrollListener() {
    if (_scrollControllerTitle.offset >=
            _scrollControllerTitle.position.maxScrollExtent &&
        !loadingTitle) {
      _fetchDataSpeech();
    }
  }

  // รีเฟรชข้อมูลทั้งหมดใหม่ตั้งแต่หน้า 1 (ใช้หลังแก้ไข/ลบ หรือเปลี่ยนคำค้นหา)
  void _handleAddData() {
    setState(() {
      dataTitle = [];
      loadedRecordsTitle = 0;
      pageTitle = 1;
    });
    _fetchDataSpeech();
  }

  Future<void> _fetchDataSpeech() async {
    setState(() {
      loadingTitle = true;
    });

    Users? users = await getUsersList();
    String tmpUser = 'guest';
    if (users != null) {
      tmpUser = users.username;
    }

    final response = await http.post(
      Uri.parse(tURLshowlogSpeechWithUser),
      body: {
        'token': tSecretAPIKey,
        'username': tmpUser,
        'page': pageTitle.toString(),
        'searchText': _searchText,
      },
    );

    if (!mounted) return;

    if (response.statusCode == 200) {
      var json = response.body;
      var jsonResponse = jsonDecode(json);

      if (jsonResponse['success'] == true) {
        List<dynamic> newData = jsonResponse['message'];
        setState(() {
          dataTitle.addAll(newData);
          loadedRecordsTitle = dataTitle.length;
          pageTitle++;
          loadingTitle = false;
        });
      } else {
        // ignore: use_build_context_synchronously
        _showSnackbar(context, '${jsonResponse['message']}');
        setState(() {
          loadingTitle = false;
        });
      }
    } else {
      // ignore: avoid_print
      print('HTTP Error: ${response.statusCode}');
      setState(() {
        loadingTitle = false;
      });
    }
  }

  void _showSnackbar(BuildContext context, String info) {
    final snackBar = SnackBar(
      content: Text(info),
      duration: const Duration(seconds: 1),
    );

    ScaffoldMessenger.of(context).showSnackBar(snackBar);
  }

  Future<bool?> _showConfirmDialog(BuildContext context) {
    return showDialog<bool>(
      context: context,
      builder: (BuildContext context) {
        return AlertDialog(
          title: const Text('ยืนยันการดำเนินการ'),
          content: const Text('คุณต้องการดำเนินการต่อ?'),
          actions: <Widget>[
            TextButton(
              onPressed: () {
                Navigator.of(
                  context,
                ).pop(false); // ปิดหน้าต่างและส่งค่า false กลับ
              },
              child: const Text('ยกเลิก'),
            ),
            ElevatedButton(
              onPressed: () {
                Navigator.of(
                  context,
                ).pop(true); // ปิดหน้าต่างและส่งค่า true กลับ
              },
              child: const Text(' ยืนยัน '),
            ),
          ],
        );
      },
    );
  }

  Future<void> _fetchDeleteSpeakConfirm(String words) async {
    Users? users = await getUsersList();
    String tmpUser = 'guest';
    if (users != null) {
      tmpUser = users.username;
    }
    final response = await http.post(
      Uri.parse(tURLdelSpeakConfirm),
      body: {'token': tSecretAPIKey, 'username': tmpUser, 'words': words},
    );

    if (response.statusCode == 200) {
      var json = response.body;
      var jsonResponse = jsonDecode(json);

      if (jsonResponse['success'] == true) {
        // ignore: use_build_context_synchronously
        _showSnackbar(context, 'ลบข้อมูลเรียบร้อยแล้ว');
      } else {
        // ignore: use_build_context_synchronously
        _showSnackbar(context, '${jsonResponse['message']}');
      }
    } else {
      // ignore: avoid_print
      print('HTTP Error: ${response.statusCode}');
    }
  }

  Future<void> _playRecordAudio(dynamic record) async {
    LoadingDialog.show(context);
    String txtTitle = record['words_speak'];
    String namesave = record['words'].trim().replaceAll(RegExp(r'\s+'), '');

    String filename = 'tmp-$namesave';
    await audioPlayerManager.playAudio('4', filename, txtTitle);
    // ignore: use_build_context_synchronously
    LoadingDialog.hide(context);
  }

  bool _canEdit(dynamic record) =>
      '${record['speak_suscess']}' == '0' &&
      '${record['words_comfirm'] ?? 0}' == '0';

  Future<void> _editRecord(dynamic record) async {
    if (!_canEdit(record)) return;
    final saved = await showDialog<bool>(
      context: context,
      barrierDismissible: false,
      builder: (_) => EditDialog(
        username: widget.username,
        word: '${record['words']}',
        reading: '${record['words_speak'] ?? ''}',
        comments: '${record['comments'] ?? ''}',
      ),
    );
    if (!mounted || saved != true) return;
    _showSnackbar(context, 'บันทึกคำอ่านแล้ว รอสมาชิกตรวจและยืนยัน');
    _handleAddData();
  }

  Future<void> _deleteRecord(dynamic record) async {
    bool? confirm = await _showConfirmDialog(context);
    if (confirm == true) {
      await _fetchDeleteSpeakConfirm(record['words']);
      _handleAddData();
    }
  }

  @override
  Widget build(BuildContext context) {
    return Container(
      color: adaptivePageColor(context),
      child: Column(
        children: [
          Padding(
            padding: const EdgeInsets.all(12.0),
            child: Row(
              children: [
                Expanded(
                  child: TextField(
                    controller: _controlSearchText,
                    decoration: InputDecoration(
                      isDense: true,
                      hintText: 'ค้นหาคำที่แจ้ง...',
                      prefixIcon: const Icon(Icons.search, size: 20),
                      border: OutlineInputBorder(
                        borderRadius: BorderRadius.circular(8),
                      ),
                      contentPadding: const EdgeInsets.symmetric(
                        vertical: 10,
                        horizontal: 12,
                      ),
                    ),
                    onChanged: (value) {
                      _searchText = value;
                      _handleAddData();
                    },
                  ),
                ),
                const SizedBox(width: 8),
                IconButton(
                  icon: Icon(
                    _isListView ? Icons.view_agenda_outlined : Icons.view_list,
                  ),
                  tooltip: _isListView ? 'แสดงแบบการ์ด' : 'แสดงแบบลิสต์',
                  onPressed: () {
                    setState(() => _isListView = !_isListView);
                  },
                ),
              ],
            ),
          ),
          Expanded(
            child: dataTitle.isEmpty
                ? Center(
                    child: Text(
                      loadingTitle ? 'กำลังโหลด...' : 'ไม่พบข้อมูล',
                      style: TextStyle(
                        color: adaptiveTextColor(
                          context,
                        ).withValues(alpha: 0.5),
                      ),
                    ),
                  )
                : ListView.builder(
                    controller: _scrollControllerTitle,
                    padding: const EdgeInsets.symmetric(horizontal: 12),
                    itemCount: loadedRecordsTitle + (loadingTitle ? 1 : 0),
                    itemBuilder: (context, index) {
                      if (index >= loadedRecordsTitle) {
                        return const Padding(
                          padding: EdgeInsets.symmetric(vertical: 16),
                          child: Center(
                            child: SizedBox(
                              width: 24,
                              height: 24,
                              child: CircularProgressIndicator(
                                strokeWidth: 2.5,
                              ),
                            ),
                          ),
                        );
                      }
                      final record = dataTitle[index];
                      return _isListView
                          ? _buildListRow(context, record, index)
                          : _buildCard(context, record, index);
                    },
                  ),
          ),
        ],
      ),
    );
  }

  Widget _buildCard(BuildContext context, dynamic record, int index) {
    return Container(
      margin: const EdgeInsets.only(bottom: 10),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: adaptiveSurfaceColor(context),
        borderRadius: BorderRadius.circular(14),
        boxShadow: [
          BoxShadow(
            color: Colors.black.withValues(alpha: 0.05),
            blurRadius: 8,
            offset: const Offset(0, 2),
          ),
        ],
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          IndexBadge(index: index + 1, radius: 15),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  'คำที่ระบบน่าจะอ่านผิด: ${record['words']}',
                  style: TextStyle(
                    fontFamily: 'THSarabunNew',
                    fontSize: 20,
                    fontWeight: FontWeight.w700,
                    color: adaptiveTextColor(context),
                  ),
                ),
                const SizedBox(height: 4),
                RichText(
                  text: TextSpan(
                    children: [
                      TextSpan(
                        text: 'คำอ่าน: ',
                        style: TextStyle(
                          fontFamily: 'THSarabunNew',
                          fontSize: 20,
                          color: adaptiveTextColor(
                            context,
                          ).withValues(alpha: 0.6),
                        ),
                      ),
                      TextSpan(
                        text: '${record['words_speak']}',
                        style: const TextStyle(
                          fontFamily: 'THSarabunNew',
                          fontSize: 20,
                          color: TColors.error,
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 6),
                Row(
                  children: [
                    CircularIconButton(
                      icon: Icons.volume_up,
                      color: Colors.blue[300]!,
                      onTap: () => _playRecordAudio(record),
                    ),
                    if (_canEdit(record))
                      CircularIconButton(
                        icon: Icons.edit,
                        color: Colors.blue[300]!,
                        onTap: () => _editRecord(record),
                      ),
                    CircularIconButton(
                      icon: Icons.delete,
                      color: Colors.blue[300]!,
                      onTap: () => _deleteRecord(record),
                    ),
                  ],
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  // แถวแบบย่อ (โหมดลิสต์): บรรทัดเดียวต่อรายการ เพื่อให้เห็นข้อมูลได้เยอะขึ้น
  // ส่วนปุ่มจัดการรวมไว้ในเมนู ⋮ แทนการกางไอคอนแยก
  Widget _buildListRow(BuildContext context, dynamic record, int index) {
    return Container(
      margin: const EdgeInsets.only(bottom: 6),
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
      decoration: BoxDecoration(
        color: adaptiveSurfaceColor(context),
        borderRadius: BorderRadius.circular(10),
        boxShadow: [
          BoxShadow(
            color: Colors.black.withValues(alpha: 0.04),
            blurRadius: 6,
            offset: const Offset(0, 1),
          ),
        ],
      ),
      child: Row(
        children: [
          IndexBadge(index: index + 1, radius: 13),
          const SizedBox(width: 10),
          Expanded(
            child: RichText(
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              text: TextSpan(
                children: [
                  TextSpan(
                    text: '${record['words']}',
                    style: TextStyle(
                      fontFamily: 'THSarabunNew',
                      fontSize: 22,
                      fontWeight: FontWeight.w700,
                      color: adaptiveTextColor(context),
                    ),
                  ),
                  TextSpan(
                    text: '  →  ',
                    style: TextStyle(
                      fontSize: 16,
                      color: adaptiveTextColor(context).withValues(alpha: 0.4),
                    ),
                  ),
                  TextSpan(
                    text: '${record['words_speak']}',
                    style: const TextStyle(
                      fontFamily: 'THSarabunNew',
                      fontSize: 22,
                      color: TColors.error,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                ],
              ),
            ),
          ),
          const SizedBox(width: 6),
          CircularIconButton(
            icon: Icons.volume_up,
            size: 18,
            color: Colors.blue[300]!,
            onTap: () => _playRecordAudio(record),
          ),
          if (_canEdit(record))
            CircularIconButton(
              icon: Icons.edit,
              size: 18,
              color: Colors.blue[300]!,
              onTap: () => _editRecord(record),
            ),
          CircularIconButton(
            icon: Icons.delete,
            size: 18,
            color: Colors.blue[300]!,
            onTap: () => _deleteRecord(record),
          ),
        ],
      ),
    );
  }
}

class EditDialog extends StatefulWidget {
  const EditDialog({
    super.key,
    required this.username,
    required this.word,
    required this.reading,
    required this.comments,
  });

  final String username;
  final String word;
  final String reading;
  final String comments;

  @override
  State<EditDialog> createState() => _EditDialogState();
}

class _EditDialogState extends State<EditDialog> {
  late final _reading = TextEditingController(text: widget.reading);
  late final _comments = TextEditingController(
    text: widget.comments == '-' ? '' : widget.comments,
  );
  final _audio = AudioPlayerManager();
  bool _saving = false;
  bool _previewing = false;
  String? _error;

  @override
  void dispose() {
    _reading.dispose();
    _comments.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    final reading = _reading.text.trim();
    if (reading.isEmpty) {
      setState(() => _error = 'กรุณากรอกคำอ่าน');
      return;
    }

    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      final response = await http.post(
        Uri.parse(tURLeditSpeakConfirm),
        body: {
          'token': tSecretAPIKey,
          'username': widget.username,
          'words': widget.word,
          'words_speak': reading,
          'comments': _comments.text.trim(),
          'expected_reading': widget.reading,
          'expected_comments': widget.comments,
        },
      );
      if (!mounted) return;
      final result = jsonDecode(utf8.decode(response.bodyBytes));
      if (response.statusCode == 200 && result['success'] == true) {
        Navigator.of(context).pop(true);
        return;
      }
      setState(
        () => _error = '${result['message'] ?? 'บันทึกคำอ่านไม่สำเร็จ'}',
      );
    } catch (_) {
      if (mounted) {
        setState(() => _error = 'บันทึกคำอ่านไม่สำเร็จ กรุณาลองอีกครั้ง');
      }
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  Future<void> _preview() async {
    final reading = _reading.text.trim();
    if (reading.isEmpty) {
      setState(() => _error = 'กรุณากรอกคำอ่านที่จะฟัง');
      return;
    }
    setState(() {
      _previewing = true;
      _error = null;
    });
    try {
      final name = 'tmp-${widget.word.hashCode}-${reading.hashCode}';
      await _audio.playAudio('4', name, reading);
    } catch (_) {
      if (mounted) setState(() => _error = 'เล่นเสียงตัวอย่างไม่สำเร็จ');
    } finally {
      if (mounted) setState(() => _previewing = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final busy = _saving || _previewing;
    return AlertDialog(
      scrollable: true,
      title: const Text('แก้คำอ่านที่ฉันแจ้ง'),
      content: SizedBox(
        width: 420,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          mainAxisSize: MainAxisSize.min,
          children: [
            Text('คำต้นฉบับ: ${widget.word}'),
            const SizedBox(height: 12),
            TextField(
              controller: _reading,
              enabled: !busy,
              maxLength: 255,
              decoration: const InputDecoration(labelText: 'คำอ่านที่เสนอ'),
            ),
            TextField(
              controller: _comments,
              enabled: !busy,
              maxLines: 2,
              maxLength: 250,
              decoration: const InputDecoration(labelText: 'หมายเหตุ'),
            ),
            const Text('บันทึกแล้วจะกลับไปที่รายการรอตรวจและยืนยัน'),
            if (_error != null)
              Semantics(
                liveRegion: true,
                child: Text(
                  _error!,
                  style: TextStyle(color: Theme.of(context).colorScheme.error),
                ),
              ),
          ],
        ),
      ),
      actions: [
        TextButton.icon(
          onPressed: busy ? null : _preview,
          icon: const Icon(Icons.volume_up_outlined),
          label: Text(_previewing ? 'กำลังเตรียมเสียง...' : 'ลองฟัง'),
        ),
        TextButton(
          onPressed: busy ? null : () => Navigator.of(context).pop(),
          child: const Text('ยกเลิก'),
        ),
        FilledButton(
          onPressed: busy ? null : _save,
          child: Text(_saving ? 'กำลังบันทึก...' : 'บันทึก'),
        ),
      ],
    );
  }
}

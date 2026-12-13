import 'dart:convert';
import 'package:http/http.dart' as http;
import 'package:flutter/material.dart';
import 'package:tripitaka91/utils/constants/api_constants.dart';
import 'package:tripitaka91/utils/models/users.dart';
import 'package:tripitaka91/utils/play_audio/audio_manager.dart';
import 'package:tripitaka91/utils/shared_preferences/shared_user.dart';
import 'report_ui.dart';
import 'package:tripitaka91/widget/login/loading_dialog.dart';

class LogSpeechScreen extends StatefulWidget {
  final String username;
  final String initialStatus;
  const LogSpeechScreen({
    this.initialStatus = "all",
    super.key,
    required this.username,
  });

  @override
  State<LogSpeechScreen> createState() => _LogSpeechScreenState();
}

class _LogSpeechScreenState extends State<LogSpeechScreen> {
  List<dynamic> dataTitle = [];
  bool loadingTitle = false;
  int pageTitle = 1;
  late String _status = widget.initialStatus;
  int _generation = 0;
  bool _failed = false;
  bool _hasMore = true;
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
    _controlSearchText.dispose();
    audioPlayerManager.dispose();
    super.dispose();
  }

  void _scrollListener() {
    if (_scrollControllerTitle.offset >=
            _scrollControllerTitle.position.maxScrollExtent &&
        !loadingTitle &&
        !_failed &&
        _hasMore) {
      _fetchDataSpeech();
    }
  }

  // รีเฟรชข้อมูลทั้งหมดใหม่ตั้งแต่หน้า 1 (ใช้หลังแก้ไข/ลบ หรือเปลี่ยนคำค้นหา)
  void _handleAddData() {
    setState(() {
      dataTitle = [];
      pageTitle = 1;
      _generation++;
      loadingTitle = false;
      _hasMore = true;
    });
    _fetchDataSpeech();
  }

  Future<void> _fetchDataSpeech() async {
    if (loadingTitle || !_hasMore) return;
    final generation = _generation;
    setState(() {
      loadingTitle = true;
      _failed = false;
    });
    try {
      final users = await getUsersList();
      if (!mounted || generation != _generation) return;
      final response = await http.post(
        Uri.parse(tURLshowlogSpeechWithUser),
        body: {
          'token': tSecretAPIKey,
          'username': users?.username ?? 'guest',
          'page': pageTitle.toString(),
          'status': _status,
          'searchText': _searchText,
        },
      );
      if (!mounted || generation != _generation) return;
      final result = jsonDecode(utf8.decode(response.bodyBytes));
      if (response.statusCode != 200 ||
          result['success'] != true ||
          result['message'] is! List) {
        throw const FormatException();
      }
      final rows = result['message'] as List;
      setState(() {
        dataTitle.addAll(rows);
        pageTitle++;
        loadingTitle = false;
        _hasMore = rows.length == 50;
      });
    } catch (_) {
      if (!mounted || generation != _generation) return;
      setState(() {
        loadingTitle = false;
        _failed = true;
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

  Future<bool?> _showConfirmDialog(BuildContext context, String word) {
    return showDialog<bool>(
      context: context,
      builder: (BuildContext context) {
        return AlertDialog(
          scrollable: true,
          icon: Icon(
            Icons.delete_outline,
            color: Theme.of(context).colorScheme.error,
          ),
          title: const Text('ลบคำแจ้งนี้หรือไม่'),
          content: Text('คำต้นฉบับ “$word”'),
          actions: <Widget>[
            TextButton(
              onPressed: () {
                Navigator.of(
                  context,
                ).pop(false); // ปิดหน้าต่างและส่งค่า false กลับ
              },
              child: const Text('ยกเลิก'),
            ),
            FilledButton(
              style: FilledButton.styleFrom(
                backgroundColor: Theme.of(context).colorScheme.error,
              ),
              onPressed: () {
                Navigator.of(
                  context,
                ).pop(true); // ปิดหน้าต่างและส่งค่า true กลับ
              },
              child: const Text('ลบคำแจ้ง'),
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
    bool? confirm = await _showConfirmDialog(
      context,
      record['words'].toString(),
    );
    if (confirm == true) {
      await _fetchDeleteSpeakConfirm(record['words']);
      _handleAddData();
    }
  }

  @override
  Widget build(BuildContext context) {
    return ReportFeed(
      controller: _scrollControllerTitle,
      count: dataTitle.length,
      loading: loadingTitle,
      retry: _failed ? _fetchDataSpeech : null,
      extra: Padding(
        padding: const EdgeInsets.only(top: 8),
        child: ReportFilter(
          values: const {
            'all': 'ทั้งหมด',
            'pending': 'รอดำเนินการ',
            'confirmed': 'แก้ไขแล้ว',
          },
          selected: _status,
          onChange: (value) {
            _status = value;
            _handleAddData();
          },
        ),
      ),
      compact: _isListView,
      onToggle: () => setState(() => _isListView = !_isListView),
      filter: TextField(
        controller: _controlSearchText,
        decoration: InputDecoration(
          hintText: 'ค้นหาคำที่แจ้ง',
          prefixIcon: const Icon(Icons.search_rounded),
          suffixIcon: _searchText.isEmpty
              ? null
              : IconButton(
                  tooltip: 'ล้างคำค้น',
                  icon: const Icon(Icons.close),
                  onPressed: () {
                    _controlSearchText.clear();
                    _searchText = '';
                    _handleAddData();
                  },
                ),
        ),
        onChanged: (value) {
          _searchText = value;
          _handleAddData();
        },
      ),
      empty: _status != 'all'
          ? 'ไม่พบรายการตามสถานะที่เลือก'
          : _searchText.isEmpty
          ? 'ยังไม่มีคำอ่านที่คุณแจ้ง'
          : 'ไม่พบคำอ่านที่ค้นหา',
      itemBuilder: (context, index) {
        final r = dataTitle[index];
        return ReportEntry(
          key: ValueKey(r['words']),
          number: index + 1,
          compact: _isListView,
          speech: true,
          original: r['words'].toString(),
          proposed: r['words_speak'].toString(),
          note: r['comments']?.toString(),
          status: reportStatus(context, r['speak_suscess'], r['words_comfirm']),
          actions: [
            ReportAction(
              'ฟังเสียง',
              Icons.volume_up_outlined,
              primary: true,
              onPressed: () => _playRecordAudio(r),
            ),
            if (_canEdit(r))
              ReportAction(
                'แก้ไข',
                Icons.edit_outlined,
                onPressed: () => _editRecord(r),
              ),
            ReportAction(
              'ลบ',
              Icons.delete_outline,
              color: Theme.of(context).colorScheme.error,
              onPressed: () => _deleteRecord(r),
            ),
          ],
        );
      },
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
      icon: const Icon(Icons.record_voice_over_outlined),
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

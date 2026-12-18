import 'dart:convert';
import 'package:flutter/material.dart';
import 'package:tripitaka91/utils/constants/api_constants.dart';
import 'package:tripitaka91/utils/launch_url/launch_url.dart';
import 'package:tripitaka91/utils/models/users.dart';
import 'package:tripitaka91/utils/play_audio/audio_manager.dart';
import 'package:tripitaka91/utils/shared_preferences/shared_user.dart';
import 'package:tripitaka91/utils/text_title_replace/text_title_replace.dart';
import 'package:http/http.dart' as http;
import 'report_ui.dart';
import 'vote_permission.dart';
import 'package:tripitaka91/widget/login/loading_dialog.dart';
import 'package:tripitaka91/widget/login/report_sort_control.dart';

class ShowSpeechSave extends StatefulWidget {
  const ShowSpeechSave({super.key});

  @override
  State<ShowSpeechSave> createState() => _ShowSpeechSaveState();
}

class _ShowSpeechSaveState extends State<ShowSpeechSave> {
  List<dynamic> dataTitle = [];
  bool loadingTitle = false;
  int pageTitle = 1;
  int _loadGeneration = 0;
  bool _hasMore = true;
  bool _loadFailed = false;
  String? _filterError;
  Map<String, String> _filters = {};
  String? _sort;
  bool _ascending = true;
  static const _filterFields = {
    'book': (label: 'เล่มที่พบคำ', maxLength: 3, hint: '1–91'),
    'book_page': (
      label: 'หน้าที่พบคำ',
      maxLength: 10,
      hint: 'เช่น 177 หรือ 177ข',
    ),
    'line': (label: 'บรรทัดที่พบคำ', maxLength: 9, hint: ''),
    'reporter': (label: 'ชื่อผู้แจ้ง', maxLength: 150, hint: ''),
    'query': (
      label: 'คำหรือข้อความ',
      maxLength: 150,
      hint: 'ค้นคำต้นฉบับ คำอ่าน หรือหมายเหตุ',
    ),
  };
  bool _isListView = false;
  late TextTitleReplace textTitleReplace;
  late String opt = '0';
  AudioPlayerManager audioPlayerManager = AudioPlayerManager();
  final ScrollController _scrollControllerTitle = ScrollController();

  @override
  void initState() {
    super.initState();
    textTitleReplace = TextTitleReplace();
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

  // เปลี่ยนตัวกรอง (ยังไม่ยืนยัน/ยืนยันแล้ว/แก้ไขแล้ว) แล้วโหลดชุดข้อมูลใหม่ตั้งแต่หน้า 1
  // เพราะเปลี่ยนตัวกรองคือเปลี่ยนชุดข้อมูลทั้งหมด
  void _changeFilter(String newOpt, {Map<String, String>? filters}) {
    setState(() {
      _loadGeneration++;
      opt = newOpt;
      if (filters != null) _filters = filters;
      dataTitle = [];
      pageTitle = 1;
      loadingTitle = false;
      _hasMore = true;
      _loadFailed = false;
      _filterError = null;
    });
    _fetchDataSpeech();
  }

  Future<void> _fetchDataSpeech() async {
    if (loadingTitle || !_hasMore) return;
    final generation = _loadGeneration;
    final page = pageTitle;
    final mode = opt;
    final filters = _filters;
    setState(() {
      loadingTitle = true;
      _loadFailed = false;
    });

    try {
      final users = await getUsersList();
      if (!mounted || generation != _loadGeneration) return;
      final response = await http.post(
        Uri.parse(tURLshowlogSpeechWithAll),
        body: {
          'token': tSecretAPIKey,
          'username': users?.username ?? 'guest',
          'page': page.toString(),
          'opt': mode,
          'paged': '1',
          ...filters,
          if (_sort != null) ...{
            'sort': _sort!,
            'direction': _ascending ? 'asc' : 'desc',
          },
        },
      );
      if (!mounted || generation != _loadGeneration) return;
      final result = jsonDecode(response.body);
      if (result['error'] == 'invalid_filters') {
        setState(() {
          _filterError = result['message'] as String;
          _hasMore = false;
          loadingTitle = false;
        });
        return;
      }
      final records = result['message'];
      if (response.statusCode != 200 ||
          result['success'] != true ||
          records is! List) {
        throw const FormatException();
      }
      setState(() {
        dataTitle.addAll(records);
        pageTitle++;
        loadingTitle = false;
        _hasMore = records.isNotEmpty && result['has_more'] != false;
      });
    } catch (_) {
      if (!mounted || generation != _loadGeneration) return;
      setState(() {
        loadingTitle = false;
        _loadFailed = true;
      });
    }
  }

  Future<void> _fetchUpdateInsertDataSpeakConfirm(
    String words,
    String reading,
  ) async {
    Users? users = await getUsersList();
    String tmpUser = 'guest';
    if (users != null) {
      tmpUser = users.username;
    }
    final response = await http.post(
      Uri.parse(tURLupdateSpeakConfirm),
      body: {
        'token': tSecretAPIKey,
        'username': tmpUser,
        'words': words,
        'expected_reading': reading,
      },
    );

    if (response.statusCode == 200) {
      var json = response.body;
      var jsonResponse = jsonDecode(json);

      if (jsonResponse['success'] == true) {
        _changeFilter('1');
        // ignore: use_build_context_synchronously
        _showSnackbar(context, 'บันทึกข้อมูลเรียบร้อยแล้ว');
      } else {
        // ignore: use_build_context_synchronously
        _showSnackbar(context, '${jsonResponse['message']}');
      }
    } else {
      // ignore: avoid_print
      print('HTTP Error: ${response.statusCode}');
    }
  }

  Future<void> _fetchSpeakConfirmSuscess(String words, String wordspeak) async {
    await openLinkInNewTab(
      '${tURLmain}console.php?workflow=speech#panel-speech',
    );
  }

  Future<List<dynamic>> _fetchDataUser(String words) async {
    final response = await http.post(
      Uri.parse(tURLtitleUserInPageSpeak),
      body: {'token': tSecretAPIKey, 'words': words},
    );

    if (response.statusCode == 200) {
      var json = response.body;
      var jsonResponse = jsonDecode(json);

      if (jsonResponse['success'] == true) {
        List<dynamic> newData = jsonResponse['message'];
        return newData;
      }
      return [];
    }
    throw const FormatException();
  }

  void _showDialogUser(BuildContext context, String title, String words) {
    showReportPeople(context, title, _fetchDataUser(words), reporters: false);
  }

  Future<List<dynamic>> _fetchDataUserCorrect(String words) async {
    final response = await http.post(
      Uri.parse(tURLtitleUserInPageCorrectSpeak),
      body: {'token': tSecretAPIKey, 'words': words},
    );

    if (response.statusCode == 200) {
      var json = response.body;
      var jsonResponse = jsonDecode(json);

      if (jsonResponse['success'] == true) {
        List<dynamic> newData = jsonResponse['message'];
        return newData;
      }
      return [];
    }
    throw const FormatException();
  }

  void _showDialogUserCorrect(
    BuildContext context,
    String title,
    String words,
  ) {
    showReportPeople(
      context,
      title,
      _fetchDataUserCorrect(words),
      reporters: true,
    );
  }

  void _showSnackbar(BuildContext context, String info) {
    final snackBar = SnackBar(
      content: Text(info),
      duration: const Duration(seconds: 1),
    );

    ScaffoldMessenger.of(context).showSnackBar(snackBar);
  }

  void showPermissionDialog(BuildContext context) {
    showDialog(
      context: context,
      builder: (BuildContext context) {
        return AlertDialog(
          title: const Text("แจ้งเตือน"),
          content: const Text(
            "คุณยังไม่ได้รับสิทธิ์ยืนยันคำอ่าน กรุณาติดต่อผู้ดูแลระบบ",
          ),
          actions: <Widget>[
            TextButton(
              child: const Text("ตกลง"),
              onPressed: () {
                Navigator.of(context).pop();
              },
            ),
          ],
        );
      },
    );
  }

  Future<bool> _confirmReading(
    BuildContext context,
    dynamic record,
    String title, {
    required Color accent,
  }) => confirmMemberReport(
    context,
    title,
    ReportComparison(
      original: record['words'].toString(),
      proposed: record['words_speak'].toString(),
      speech: true,
    ),
    accent: accent,
  );

  Color _audioAccent(BuildContext context) =>
      Theme.of(context).brightness == Brightness.dark
      ? const Color(0xffd0bfff)
      : const Color(0xff624398);

  Color _approvalAccent(BuildContext context) =>
      Theme.of(context).brightness == Brightness.dark
      ? const Color(0xffffca80)
      : const Color(0xff92510c);

  Future<void> _playAudioRecord(dynamic record) async {
    LoadingDialog.show(context);
    String txtTitle = '${record['words_speak']}';
    String namesave = '${record['words']}'.trim().replaceAll(
      RegExp(r'\s+'),
      '',
    );

    String filename = 'tmp-$namesave';
    await audioPlayerManager.playAudio('4', filename, txtTitle);
    // ignore: use_build_context_synchronously
    LoadingDialog.hide(context);
  }

  Future<void> _confirmInsertTap(BuildContext context, dynamic record) async {
    Users? users = await getUsersList();
    final allowed = await hasVotePermission(users, VotePermission.voice);
    if (!context.mounted) return;
    if (!allowed) {
      showPermissionDialog(context);
      return;
    }
    final confirm = await _confirmReading(
      context,
      record,
      'ยืนยันคำอ่านนี้หรือไม่',
      accent: reportGreen(context),
    );
    if (confirm) {
      await _fetchUpdateInsertDataSpeakConfirm(
        '${record['words']}',
        '${record['words_speak']}',
      );
    }
  }

  Future<void> _confirmEditSuccessTap(
    BuildContext context,
    dynamic record,
  ) async {
    Users? users = await getUsersList();
    if (!context.mounted) return;
    String tmpLevel = users?.levelAccess ?? '2';
    if (tmpLevel != '1') {
      _showSnackbar(context, 'คุณยังไม่ได้รับสิทธิ์ยืนยันการแก้ไขข้อมูล');
      return;
    }
    final confirm = await _confirmReading(
      context,
      record,
      'ยืนยันการแก้ไขคำอ่าน',
      accent: _approvalAccent(context),
    );
    if (!context.mounted) return;
    if (confirm) {
      LoadingDialog.show(context);
      await _fetchSpeakConfirmSuscess(
        '${record['words']}',
        '${record['words_speak']}',
      );
      if (!context.mounted) return;
      LoadingDialog.hide(context);
    }
  }

  @override
  Widget build(BuildContext context) {
    return ReportFeed(
      controller: _scrollControllerTitle,
      compact: _isListView,
      onToggle: () => setState(() => _isListView = !_isListView),
      count: dataTitle.length,
      loading: loadingTitle,
      retry: _loadFailed ? _fetchDataSpeech : null,
      empty: _filterError ?? 'ไม่พบรายการตามตัวกรอง',
      filter: ReportFilter(
        selected: opt,
        onChange: _changeFilter,
        values: const {
          '0': 'ยังไม่ยืนยัน',
          '1': 'ยืนยันแล้ว',
          '2': 'รายการที่ฉันยืนยัน',
          '3': 'นำไปใช้แล้วของทุกคน',
        },
      ),
      extra: _buildReportFilters(),
      itemBuilder: (context, index) {
        final r = dataTitle[index];
        final colors = Theme.of(context).colorScheme;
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
              color: _audioAccent(context),
              onPressed: () => _playAudioRecord(r),
            ),
            if (opt == '0')
              ReportAction(
                'ยืนยันข้อมูล',
                Icons.check_circle_outline_rounded,
                color: reportGreen(context),
                primary: true,
                onPressed: () => _confirmInsertTap(context, r),
              ),
            if ((opt == '2' || opt == '3') && r['speak_suscess'] != 1)
              if (r['words_comfirm'] >= tSpeakNum)
                ReportAction(
                  'ยืนยันการแก้ไขข้อมูล',
                  Icons.verified_outlined,
                  color: _approvalAccent(context),
                  primary: true,
                  onPressed: () => _confirmEditSuccessTap(context, r),
                )
              else
                ReportAction(
                  'รอสมาชิกยืนยันครบ $tSpeakNum ท่าน',
                  Icons.schedule,
                  color: _approvalAccent(context),
                ),
            ReportAction(
              'ผู้ยืนยัน ${r['words_comfirm']} ท่าน',
              Icons.people_outline,
              outlined: true,
              onPressed: () => _showDialogUser(
                context,
                'รายชื่อสมาชิกที่ยืนยันแล้ว',
                r['words'].toString(),
              ),
            ),
            ReportAction(
              'แจ้งโดย ${r['username']}',
              Icons.person_outline,
              color: colors.onSurfaceVariant,
              outlined: true,
              onPressed: () => _showDialogUserCorrect(
                context,
                'รายชื่อผู้แจ้งคำอ่าน',
                r['words'].toString(),
              ),
            ),
          ],
        );
      },
    );
  }

  Widget _buildReportFilters() {
    final colors = Theme.of(context).colorScheme;
    return Padding(
      padding: const EdgeInsets.only(top: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Wrap(
            spacing: 8,
            runSpacing: 6,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              OutlinedButton.icon(
                onPressed: _showReportFilters,
                style: OutlinedButton.styleFrom(
                  foregroundColor: colors.primary,
                  backgroundColor: _filters.isEmpty
                      ? colors.surface
                      : colors.primary.withValues(alpha: .12),
                  side: BorderSide(color: colors.primary.withValues(alpha: .4)),
                ),
                icon: const Icon(Icons.tune_rounded, size: 18),
                label: const Text('ตัวกรอง'),
              ),
              ReportSortControl(
                columns: const {
                  'word': 'คำต้นฉบับ',
                  'reading': 'คำอ่าน',
                  'reporter': 'ผู้แจ้ง',
                  'confirmations': 'จำนวนยืนยัน',
                  'date': 'วันที่แจ้ง',
                  'status': 'สถานะ',
                },
                sort: _sort,
                ascending: _ascending,
                onSort: (sort) {
                  _sort = sort;
                  _ascending = sort != 'date';
                  _changeFilter(opt);
                },
                onReverse: () {
                  _ascending = !_ascending;
                  _changeFilter(opt);
                },
              ),
              TextButton.icon(
                onPressed: () => openLinkInNewTab(
                  '${tURLmain}member.php?section=speech#member-speech',
                ),
                icon: const Icon(Icons.open_in_new, size: 17),
                label: const Text('ตรวจและโต้แย้งคำอ่านบนเว็บ'),
              ),
              if (_filters.isNotEmpty)
                TextButton(
                  onPressed: () => _changeFilter(opt, filters: {}),
                  style: TextButton.styleFrom(
                    foregroundColor: colors.onSurfaceVariant,
                  ),
                  child: const Text('ล้างตัวกรอง'),
                ),
            ],
          ),
          if (_filters.isNotEmpty)
            SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              child: Row(
                spacing: 6,
                children: [
                  for (final entry in _filters.entries)
                    Chip(
                      label: Text(
                        '${_filterFields[entry.key]!.label} ${entry.value}',
                      ),
                    ),
                ],
              ),
            ),
        ],
      ),
    );
  }

  Future<void> _showReportFilters() async {
    final form = GlobalKey<FormState>();
    final draft = <String, String>{};
    final submitted = await showDialog<Map<String, String>>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        icon: const Icon(Icons.tune_rounded),
        title: const Text('กรองรายการแจ้งคำอ่าน'),
        scrollable: true,
        content: SizedBox(
          width: 400,
          child: Form(
            key: form,
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                for (final entry in _filterFields.entries)
                  TextFormField(
                    initialValue: _filters[entry.key],
                    maxLength: entry.value.maxLength,
                    keyboardType: entry.key == 'book' || entry.key == 'line'
                        ? TextInputType.number
                        : TextInputType.text,
                    decoration: InputDecoration(
                      labelText: entry.value.label,
                      hintText: entry.value.hint,
                      counterText: '',
                    ),
                    onSaved: (value) {
                      final text = value?.trim() ?? '';
                      if (text.isNotEmpty) draft[entry.key] = text;
                    },
                  ),
              ],
            ),
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialogContext),
            child: const Text('ยกเลิก'),
          ),
          FilledButton(
            onPressed: () {
              form.currentState!.save();
              Navigator.pop(dialogContext, draft);
            },
            child: const Text('กรองรายการ'),
          ),
        ],
      ),
    );
    if (mounted && submitted != null) _changeFilter(opt, filters: submitted);
  }
}

import 'dart:convert';
import 'package:flutter/material.dart';
import 'package:tripitaka91/utils/constants/api_constants.dart';
import 'package:tripitaka91/utils/launch_url/launch_url.dart';
import 'package:tripitaka91/utils/constants/colors.dart';
import 'package:tripitaka91/utils/models/users.dart';
import 'package:tripitaka91/utils/play_audio/audio_manager.dart';
import 'package:tripitaka91/utils/shared_preferences/shared_user.dart';
import 'package:tripitaka91/utils/text_title_replace/text_title_replace.dart';
import 'package:http/http.dart' as http;
import 'package:tripitaka91/utils/theme/theme_helpers.dart';
import 'package:tripitaka91/widget/auto_text/auto_text.dart';
import 'package:tripitaka91/widget/common/circular_icon_button.dart';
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
  int loadedRecordsTitle = 0;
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
  List<dynamic> dataUser = [];
  List<dynamic> dataUserCurrect = [];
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
      loadedRecordsTitle = 0;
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
        loadedRecordsTitle = dataTitle.length;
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

  Future<void> _fetchDataUser(String words) async {
    final response = await http.post(
      Uri.parse(tURLtitleUserInPageSpeak),
      body: {'token': tSecretAPIKey, 'words': words},
    );

    if (response.statusCode == 200) {
      var json = response.body;
      var jsonResponse = jsonDecode(json);

      if (jsonResponse['success'] == true) {
        List<dynamic> newData = jsonResponse['message'];
        dataUser.clear();
        dataUser.addAll(newData);
      } else {
        // ignore: use_build_context_synchronously
        _showSnackbar(context, '${jsonResponse['message']}');
      }
    } else {
      // ignore: avoid_print
      print('HTTP Error: ${response.statusCode}');
    }
  }

  void _showDialogUser(BuildContext context, String title, String words) {
    showDialog(
      context: context,
      builder: (BuildContext context) {
        return FutureBuilder(
          future: _fetchDataUser(words),
          builder: (BuildContext context, AsyncSnapshot<void> snapshot) {
            if (snapshot.connectionState == ConnectionState.done) {
              // Data has been fetched, show the dialog
              return AlertDialog(
                title: Text(title),
                content: SizedBox(
                  width: double.maxFinite,
                  child: ListView.builder(
                    shrinkWrap: true,
                    itemCount: dataUser.length,
                    itemBuilder: (BuildContext context, int index) {
                      return Column(
                        children: [
                          ListTile(
                            leading: CircleAvatar(
                              backgroundColor: TColors.buttonPrimary,
                              foregroundColor: Colors.white,
                              child: Text('${index + 1}'),
                            ),
                            title: ATextTitleMedium(
                              text:
                                  '${dataUser[index]['first_nameid']}${dataUser[index]['firstName']}  ${dataUser[index]['lastName']}',
                            ),
                            subtitle: ATextLabelMedium(
                              text:
                                  'วันที่ยืนยัน ${dataUser[index]['tripitaka91_dateconfirm_local']}',
                            ),
                          ),
                        ],
                      );
                    },
                  ),
                ),
                actions: [
                  TextButton(
                    onPressed: () {
                      Navigator.of(context).pop();
                    },
                    child: const Text('Close'),
                  ),
                ],
              );
            } else {
              // Data is still being fetched, show loading indicator or whatever you want
              return const Center(child: CircularProgressIndicator());
            }
          },
        );
      },
    );
  }

  Future<void> _fetchDataUserCorrect(String words) async {
    final response = await http.post(
      Uri.parse(tURLtitleUserInPageCorrectSpeak),
      body: {'token': tSecretAPIKey, 'words': words},
    );

    if (response.statusCode == 200) {
      var json = response.body;
      var jsonResponse = jsonDecode(json);

      if (jsonResponse['success'] == true) {
        List<dynamic> newData = jsonResponse['message'];
        dataUserCurrect.clear();
        dataUserCurrect.addAll(newData);
      } else {
        // ignore: use_build_context_synchronously
        _showSnackbar(context, '${jsonResponse['message']}');
      }
    } else {
      // ignore: avoid_print
      print('HTTP Error: ${response.statusCode}');
    }
  }

  void _showDialogUserCorrect(
    BuildContext context,
    String title,
    String words,
  ) {
    showDialog(
      context: context,
      builder: (BuildContext context) {
        return FutureBuilder(
          future: _fetchDataUserCorrect(words),
          builder: (BuildContext context, AsyncSnapshot<void> snapshot) {
            if (snapshot.connectionState == ConnectionState.done) {
              // Data has been fetched, show the dialog
              return AlertDialog(
                title: Text(title),
                content: SizedBox(
                  width: double.maxFinite,
                  child: ListView.builder(
                    shrinkWrap: true,
                    itemCount: dataUserCurrect.length,
                    itemBuilder: (BuildContext context, int index) {
                      return Column(
                        children: [
                          ListTile(
                            leading: CircleAvatar(
                              backgroundColor: TColors.buttonPrimary,
                              foregroundColor: Colors.white,
                              child: Text('${index + 1}'),
                            ),
                            title: ATextTitleMedium(
                              text:
                                  '${dataUserCurrect[index]['first_nameid']}${dataUserCurrect[index]['firstName']}  ${dataUserCurrect[index]['lastName']}',
                            ),
                            subtitle: ATextLabelMedium(
                              text:
                                  'วันที่เพิ่มข้อมูล ${dataUserCurrect[index]['tripitaka91_dateadd_local']}',
                            ),
                          ),
                        ],
                      );
                    },
                  ),
                ),
                actions: [
                  TextButton(
                    onPressed: () {
                      Navigator.of(context).pop();
                    },
                    child: const Text('Close'),
                  ),
                ],
              );
            } else {
              // Data is still being fetched, show loading indicator or whatever you want
              return const Center(child: CircularProgressIndicator());
            }
          },
        );
      },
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
          content: const Text("คุณยังไม่ได้รับสิทธิ์การยืนยันการอ่านออกเสียง"),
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

  Future<bool?> _showConfirmationDialog(BuildContext context) {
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
    if (!context.mounted) return;
    if (users?.permissionVoice == '0') {
      showPermissionDialog(context);
      return;
    }
    bool? confirm = await _showConfirmationDialog(context);
    if (confirm == true) {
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
    bool? confirm = await _showConfirmationDialog(context);
    if (!context.mounted) return;
    if (confirm == true) {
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
    return Container(
      color: adaptivePageColor(context),
      child: Column(
        children: [
          Align(
            alignment: Alignment.centerLeft,
            child: TextButton.icon(
              onPressed: () => openLinkInNewTab(
                '${tURLmain}member.php?section=speech#member-speech',
              ),
              icon: const Icon(Icons.open_in_new),
              label: const Text('ตรวจและโต้แย้งคำอ่านบนเว็บ'),
            ),
          ),
          Padding(
            padding: const EdgeInsets.fromLTRB(12, 12, 12, 0),
            child: Row(
              children: [
                Expanded(child: _buildFilterToggle(context)),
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
          _buildReportFilters(),
          Expanded(
            child: dataTitle.isEmpty
                ? Center(
                    child: _loadFailed
                        ? TextButton(
                            onPressed: _fetchDataSpeech,
                            child: const Text(
                              'โหลดข้อมูลไม่สำเร็จ ลองอีกครั้ง',
                            ),
                          )
                        : Text(
                            loadingTitle
                                ? 'กำลังโหลด...'
                                : _filterError ?? 'ไม่พบรายการตามตัวกรอง',
                          ),
                  )
                : ListView.builder(
                    controller: _scrollControllerTitle,
                    padding: const EdgeInsets.all(12),
                    itemCount:
                        loadedRecordsTitle +
                        (loadingTitle || _loadFailed ? 1 : 0),
                    itemBuilder: (context, index) {
                      if (index >= loadedRecordsTitle) {
                        if (_loadFailed) {
                          return Center(
                            child: TextButton(
                              onPressed: _fetchDataSpeech,
                              child: const Text(
                                'โหลดข้อมูลไม่สำเร็จ ลองอีกครั้ง',
                              ),
                            ),
                          );
                        }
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
                      final userTmp = record['username'];
                      return _isListView
                          ? _buildListRow(context, record, index, userTmp)
                          : _buildCard(context, record, index, userTmp);
                    },
                  ),
          ),
        ],
      ),
    );
  }

  Widget _buildReportFilters() {
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Wrap(
            spacing: 8,
            children: [
              OutlinedButton.icon(
                onPressed: _showReportFilters,
                icon: const Icon(Icons.filter_list),
                label: const Text('กรองรายการคำอ่าน'),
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
              if (_filters.isNotEmpty)
                TextButton(
                  onPressed: () => _changeFilter(opt, filters: {}),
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

  // แถบปุ่มเลือกตัวกรอง (ยังไม่ยืนยัน/ยืนยันแล้ว/แก้ไขแล้ว) — เดิมมีโค้ดซ้ำกัน
  // สองจุด (แสดงเฉพาะตอนรายการแรกหรือตอนไม่มีข้อมูล) รวมเป็นแถบเดียวที่
  // แสดงตลอดเวลาแทน
  Widget _buildFilterToggle(BuildContext context) {
    Widget buildButton(String value, String label) {
      final selected = opt == value;
      return Padding(
        padding: const EdgeInsets.only(right: 8),
        child: ElevatedButton(
          onPressed: () => _changeFilter(value),
          style: ButtonStyle(
            backgroundColor: WidgetStateProperty.all<Color>(
              selected ? TColors.buttonPrimary : adaptiveSurfaceColor(context),
            ),
            foregroundColor: WidgetStateProperty.all<Color>(
              selected ? Colors.white : adaptiveTextColor(context),
            ),
            shape: WidgetStateProperty.all<RoundedRectangleBorder>(
              RoundedRectangleBorder(
                borderRadius: BorderRadius.circular(18.0),
                side: BorderSide(color: adaptiveBorderColor(context)),
              ),
            ),
          ),
          child: Text(label, style: const TextStyle(fontSize: 13)),
        ),
      );
    }

    return SingleChildScrollView(
      scrollDirection: Axis.horizontal,
      child: Row(
        children: [
          buildButton('0', 'ยังไม่ยืนยัน'),
          buildButton('1', 'ยืนยันแล้ว'),
          buildButton('2', 'รายการที่ฉันยืนยัน'),
          buildButton('3', 'นำไปใช้แล้วของทุกคน'),
        ],
      ),
    );
  }

  Widget _buildIndexBadge(dynamic record, int index) {
    final color = record['speak_suscess'] == 1
        ? TColors.success
        : opt == '0'
        ? Colors.grey
        : TColors.buttonPrimary;
    return CircleAvatar(
      radius: 15,
      backgroundColor: color,
      foregroundColor: Colors.white,
      child: Text(
        '${index + 1}',
        style: const TextStyle(fontWeight: FontWeight.bold),
      ),
    );
  }

  // ชิปสถานะ/การกระทำแบบย่อ ใช้แทน ClipPath สามเหลี่ยมคู่แบบเดิม
  Widget _buildTag(String text, Color color, {VoidCallback? onTap}) {
    final chip = Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.12),
        borderRadius: BorderRadius.circular(999),
      ),
      child: Text(
        text,
        style: TextStyle(
          fontSize: 12,
          fontWeight: FontWeight.w600,
          color: color,
        ),
      ),
    );
    if (onTap == null) return chip;
    return InkWell(
      borderRadius: BorderRadius.circular(999),
      onTap: onTap,
      child: chip,
    );
  }

  // รายการชิปสถานะ/การกระทำ ขึ้นกับตัวกรองปัจจุบัน (opt) และสถานะของรายการ
  List<Widget> _buildStatusTags(BuildContext context, dynamic record) {
    if (opt == '0') {
      return [
        _buildTag(
          'ยืนยันข้อมูล',
          TColors.buttonPrimary,
          onTap: () => _confirmInsertTap(context, record),
        ),
        _buildTag(
          'สมาชิกยืนยันแล้ว ${record['words_comfirm']} ท่าน',
          TColors.success,
          onTap: () => _showDialogUser(
            context,
            'รายชื่อสมาชิกที่ยืนยันแล้ว',
            '${record['words']}',
          ),
        ),
      ];
    } else if (opt == '1') {
      return [
        _buildTag(
          'สมาชิกที่ยืนยันแล้ว ${record['words_comfirm']} ท่าน',
          TColors.success,
          onTap: () => _showDialogUser(
            context,
            'รายชื่อสมาชิกที่ยืนยันแล้ว',
            '${record['words']}',
          ),
        ),
      ];
    }
    // รายการที่ฉันยืนยันและคำอ่านที่นำไปใช้แล้วของทุกคน
    final Widget primaryTag;
    if (record['speak_suscess'] == 1) {
      primaryTag = _buildTag('ข้อมูลถูกแก้ไขเรียบร้อยแล้ว', TColors.success);
    } else if (record['words_comfirm'] >= tSpeakNum) {
      primaryTag = _buildTag(
        'ยืนยันการแก้ไขข้อมูล',
        TColors.buttonPrimary,
        onTap: () => _confirmEditSuccessTap(context, record),
      );
    } else {
      primaryTag = _buildTag(
        'รอสมาชิกยืนยันครบ $tSpeakNum ท่าน',
        TColors.warning,
      );
    }
    return [
      primaryTag,
      _buildTag(
        'สมาชิกที่ยืนยัน ${record['words_comfirm']} ท่าน',
        TColors.success,
        onTap: () => _showDialogUser(
          context,
          'รายชื่อสมาชิกที่ยืนยันแล้ว',
          '${record['words']}',
        ),
      ),
    ];
  }

  Widget _buildCard(
    BuildContext context,
    dynamic record,
    int index,
    String userTmp,
  ) {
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
          _buildIndexBadge(record, index),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                RichText(
                  text: TextSpan(
                    children: [
                      TextSpan(
                        text: 'คำที่ระบบน่าจะอ่านผิด: ',
                        style: TextStyle(
                          fontFamily: 'THSarabunNew',
                          fontSize: 20,
                          color: adaptiveTextColor(
                            context,
                          ).withValues(alpha: 0.6),
                        ),
                      ),
                      TextSpan(
                        text: '${record['words']}\n',
                        style: const TextStyle(
                          fontFamily: 'THSarabunNew',
                          fontSize: 20,
                          color: TColors.error,
                          fontWeight: FontWeight.w600,
                        ),
                      ),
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
                const SizedBox(height: 8),
                Wrap(
                  spacing: 8,
                  runSpacing: 6,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  children: [
                    CircularIconButton(
                      icon: Icons.volume_up,
                      color: Colors.blue[300]!,
                      onTap: () => _playAudioRecord(record),
                    ),
                    ..._buildStatusTags(context, record),
                  ],
                ),
                if ('${record['comments'] ?? ''}'.isNotEmpty) ...[
                  const SizedBox(height: 8),
                  const Divider(height: 1),
                  const SizedBox(height: 6),
                  Text(
                    'หมายเหตุ ${record['comments']}',
                    style: TextStyle(
                      fontFamily: 'THSarabunNew',
                      fontSize: 18,
                      color: adaptiveTextColor(context).withValues(alpha: 0.6),
                    ),
                  ),
                ],
                const SizedBox(height: 8),
                _buildTag(
                  'แจ้งโดย: $userTmp',
                  TColors.primary1,
                  onTap: () => _showDialogUserCorrect(
                    context,
                    'รายชื่อสมาชิกที่แจ้งคำที่น่าจะอ่านผิด/คำที่น่าจะอ่านถูก',
                    '${record['words']}',
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  // แถวแบบย่อ (โหมดลิสต์): บรรทัดเดียวต่อรายการ + ชิปสรุปสถานะ + เมนู ⋮
  // รวมการกระทำทั้งหมดไว้ (ต่างจากการ์ดที่กางชิปทุกตัวให้เห็น)
  Widget _buildListRow(
    BuildContext context,
    dynamic record,
    int index,
    String userTmp,
  ) {
    // ชิปแรกของ _buildStatusTags คือชิปหลักของสถานะนี้เสมอ (ยืนยันข้อมูล /
    // ยืนยันการแก้ไขข้อมูล / หรือสถานะอ่านอย่างเดียวถ้ากดไม่ได้) ใช้ตัวเดียวกับ
    // การ์ด เพื่อให้ปุ่มยืนยันข้อมูลโผล่มาในแถวเลย ไม่ต้องซ่อนในเมนู ⋮
    final primaryTag = _buildStatusTags(context, record).first;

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
          _buildIndexBadge(record, index),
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
                      fontSize: 20,
                      fontWeight: FontWeight.w700,
                      color: adaptiveTextColor(context),
                    ),
                  ),
                  TextSpan(
                    text: '  →  ',
                    style: TextStyle(
                      fontSize: 14,
                      color: adaptiveTextColor(context).withValues(alpha: 0.4),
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
          ),
          const SizedBox(width: 6),
          primaryTag,
          PopupMenuButton<String>(
            icon: Icon(
              Icons.more_vert,
              color: adaptiveTextColor(context).withValues(alpha: 0.6),
            ),
            itemBuilder: (context) => [
              const PopupMenuItem(
                value: 'listen',
                child: ListTile(
                  leading: Icon(Icons.volume_up),
                  title: Text('ฟังเสียง'),
                ),
              ),
              const PopupMenuItem(
                value: 'confirmedUsers',
                child: ListTile(
                  leading: Icon(Icons.group_outlined),
                  title: Text('ดูรายชื่อผู้ยืนยัน'),
                ),
              ),
              const PopupMenuItem(
                value: 'reporter',
                child: ListTile(
                  leading: Icon(Icons.person_outline),
                  title: Text('ดูรายชื่อผู้แจ้ง'),
                ),
              ),
            ],
            onSelected: (value) {
              switch (value) {
                case 'listen':
                  _playAudioRecord(record);
                  break;
                case 'confirmedUsers':
                  _showDialogUser(
                    context,
                    'รายชื่อสมาชิกที่ยืนยันแล้ว',
                    '${record['words']}',
                  );
                  break;
                case 'reporter':
                  _showDialogUserCorrect(
                    context,
                    'รายชื่อสมาชิกที่แจ้งคำที่น่าจะอ่านผิด/คำที่น่าจะอ่านถูก',
                    '${record['words']}',
                  );
                  break;
              }
            },
          ),
        ],
      ),
    );
  }
}

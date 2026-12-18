import 'dart:convert';
import 'package:tripitaka91/widget/login/review_community.dart';
import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;
import 'package:provider/provider.dart';
import 'package:tripitaka91/utils/constants/api_constants.dart';
import 'package:tripitaka91/utils/launch_url/launch_url.dart';
import 'package:tripitaka91/utils/models/users.dart';
import 'package:tripitaka91/utils/providers/user_provider.dart';
import 'package:tripitaka91/utils/shared_preferences/shared_user.dart';
import 'member_api.dart';
import 'member_paged_list.dart' show showMemberResult;
import 'report_ui.dart';
import 'vote_permission.dart';
import 'package:tripitaka91/widget/login/correction_proposal_queue.dart';
import 'package:tripitaka91/widget/login/loading_dialog.dart';
import 'package:tripitaka91/widget/login/report_sort_control.dart';
import 'package:tripitaka91/widget/login/correction_proposal_editor.dart';

export 'correction_proposal_editor.dart' show CorrectionPosition;

class ShowCorrectSave extends StatefulWidget {
  final String initialFilter;
  const ShowCorrectSave({
    this.initialFilter = "0",
    super.key,
    this.initialDispute,
    this.initialProposal,
  });

  final CorrectionPosition? initialDispute;
  final CorrectionPosition? initialProposal;

  @override
  State<ShowCorrectSave> createState() => _ShowCorrectSaveState();
}

class _ShowCorrectSaveState extends State<ShowCorrectSave> {
  late CorrectionPosition? _activeProposal = widget.initialProposal;
  List<dynamic> dataTitle = [];
  bool loadingTitle = false;
  int pageTitle = 1;
  int _loadGeneration = 0;
  bool _hasMore = true;
  bool _loadFailed = false;
  String? _appliedFilterError;
  Map<String, String> _appliedFilters = {};
  String? _appliedSort;
  bool _appliedAscending = true;
  static const _appliedFilterFields = {
    'book': (label: 'เล่ม', maxLength: 3),
    'book_page': (label: 'หน้า', maxLength: 10),
    'line': (label: 'บรรทัด', maxLength: 9),
    'reporter': (label: 'ชื่อผู้แจ้ง', maxLength: 150),
    'query': (label: 'คำหรือข้อความ', maxLength: 150),
  };
  bool _isListView = false;
  bool _isAdmin = false;
  late String opt = widget.initialFilter;
  final ScrollController _scrollControllerTitle = ScrollController();

  @override
  void initState() {
    super.initState();
    final position = widget.initialDispute;
    if (position != null) {
      opt = '3';
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (!mounted) return;
        _showDisputeDialog(
          context,
          position.book,
          position.page,
          position.line,
          position.pageSub,
        );
      });
    }
    if (_activeProposal == null && opt != '4') _fetchDataCorrect();
    _scrollControllerTitle.addListener(_scrollListener);
    getUsersList().then((users) {
      if (mounted && users?.levelAccess == '1') {
        setState(() => _isAdmin = true);
      }
    });
  }

  @override
  void dispose() {
    _scrollControllerTitle.removeListener(_scrollListener);
    _scrollControllerTitle.dispose();
    super.dispose();
  }

  void _scrollListener() {
    if (opt != '4' &&
        _scrollControllerTitle.hasClients &&
        _scrollControllerTitle.offset >=
            _scrollControllerTitle.position.maxScrollExtent &&
        !loadingTitle) {
      _fetchDataCorrect();
    }
  }

  // เปลี่ยนตัวกรอง (ยังไม่ยืนยัน/ยืนยันแล้ว/แก้ไขแล้ว) แล้วโหลดชุดข้อมูลใหม่ตั้งแต่หน้า 1
  void _changeFilter(String newOpt, {Map<String, String>? appliedFilters}) {
    setState(() {
      _loadGeneration++;
      opt = newOpt;
      if (appliedFilters != null) _appliedFilters = appliedFilters;
      dataTitle = [];
      pageTitle = 1;
      loadingTitle = false;
      _hasMore = true;
      _loadFailed = false;
      _appliedFilterError = null;
    });
    if (newOpt != '4') _fetchDataCorrect();
  }

  // รีเฟรชชุดข้อมูลปัจจุบันใหม่ตั้งแต่หน้า 1 (ใช้หลังเพิ่ม/ยืนยัน/แก้ไขข้อมูล)
  void _handleAddData() {
    _changeFilter(opt);
  }

  Future<void> _fetchDataCorrect() async {
    if (loadingTitle || !_hasMore) return;
    final generation = _loadGeneration;
    final filter = opt;
    final page = pageTitle;
    setState(() {
      loadingTitle = true;
      _loadFailed = false;
    });

    try {
      Users? users = await getUsersList();
      if (!mounted || generation != _loadGeneration) return;
      String tmpUser = 'guest';
      if (users != null) {
        tmpUser = users.username;
      }
      final response = await http.post(
        Uri.parse(tURLshowlogEditWithAll),
        body: {
          'token': tSecretAPIKey,
          'username': tmpUser,
          'page': page.toString(),
          'opt': filter,
          if (filter == '3') ..._appliedFilters,
          if (filter == '3' && _appliedSort != null) ...{
            'sort': _appliedSort!,
            'direction': _appliedAscending ? 'asc' : 'desc',
          },
        },
      );

      if (!mounted || generation != _loadGeneration) return;
      final result = jsonDecode(response.body);
      if (filter == '3' && result['error'] == 'invalid_filters') {
        setState(() {
          loadingTitle = false;
          _hasMore = false;
          _appliedFilterError = result['message'] as String;
        });
        return;
      }
      if (response.statusCode != 200) throw const FormatException();
      final records = result['message'];
      if (result['success'] != true || records is! List) {
        if (filter == '3') throw const FormatException();
        _showSnackbar(context, '$records');
        setState(() => loadingTitle = false);
        return;
      }
      if (filter == '3' && result['has_more'] is! bool) {
        throw const FormatException();
      }

      setState(() {
        dataTitle.addAll(records);
        pageTitle++;
        loadingTitle = false;
        _hasMore = result['has_more'] != false && records.isNotEmpty;
      });
    } catch (_) {
      if (!mounted || generation != _loadGeneration) return;
      setState(() {
        loadingTitle = false;
        _loadFailed = true;
      });
      if (dataTitle.isNotEmpty) _showSnackbar(context, 'โหลดข้อมูลไม่สำเร็จ');
    }
  }

  void _showSnackbar(BuildContext context, String info) {
    final snackBar = SnackBar(
      content: Text(info),
      duration: const Duration(seconds: 1),
    );

    ScaffoldMessenger.of(context).showSnackBar(snackBar);
  }

  Future<void> _fetchUpdateInsertDataCorrect(
    String initialText,
    String bookid,
    String bookpage,
    String bookline,
    String pagesub,
  ) async {
    Users? users = await getUsersList();
    String tmpUser = 'guest';
    if (users != null) {
      tmpUser = users.username;
    }
    final response = await http.post(
      Uri.parse(tURLupdateLogEdit),
      body: {
        'token': tSecretAPIKey,
        'username': tmpUser,
        'bookid': bookid,
        'bookpage': bookpage,
        'pagesub': pagesub,
        'bookline': bookline,
        'bookdetail': initialText,
      },
    );

    if (response.statusCode == 200) {
      var json = response.body;
      var jsonResponse = jsonDecode(json);

      if (jsonResponse['success'] == true) {
        opt = '1';
        _handleAddData();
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

  Future<void> _fetchUpdateInsertDataCorrectConfirm(
    String bookid,
    String bookpage,
    String bookline,
    String pagesub,
    String proposal,
  ) async {
    Users? users = await getUsersList();
    String tmpUser = 'guest';
    if (users != null) {
      tmpUser = users.username;
    }
    final response = await http.post(
      Uri.parse(tURLupdateLogEditConfirm),
      body: {
        'token': tSecretAPIKey,
        'username': tmpUser,
        'bookid': bookid,
        'bookpage': bookpage,
        'pagesub': pagesub,
        'bookline': bookline,
        'expected_proposal': proposal,
      },
    );

    if (response.statusCode == 200) {
      var json = response.body;
      var jsonResponse = jsonDecode(json);

      if (jsonResponse['success'] == true) {
        opt = '1';
        _handleAddData();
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

  Future<List<dynamic>> _fetchDataUser(
    String bookid,
    String bookpage,
    String bookline,
    String pagesub,
  ) async {
    final response = await http.post(
      Uri.parse(tURLtitleUserInPage),
      body: {
        'token': tSecretAPIKey,
        'bookid': bookid,
        'bookpage': bookpage,
        'pagesub': pagesub,
        'bookline': bookline,
      },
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

  void _showDialogUser(
    BuildContext context,
    String title,
    String bookid,
    String bookpage,
    String bookline,
    String pagesub,
  ) {
    showReportPeople(
      context,
      title,
      _fetchDataUser(bookid, bookpage, bookline, pagesub),
      reporters: false,
    );
  }

  Future<List<dynamic>> _fetchDataUserCorrect(
    String bookid,
    String bookpage,
    String bookline,
    String pagesub,
  ) async {
    final response = await http.post(
      Uri.parse(tURLtitleUserInPageCorrect),
      body: {
        'token': tSecretAPIKey,
        'bookid': bookid,
        'bookpage': bookpage,
        'pagesub': pagesub,
        'bookline': bookline,
      },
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
    String bookid,
    String bookpage,
    String bookline,
    String pagesub,
  ) {
    showReportPeople(
      context,
      title,
      _fetchDataUserCorrect(bookid, bookpage, bookline, pagesub),
      reporters: true,
    );
  }

  Future<void> _fetchConfirmSuscess(
    String bookid,
    String bookpage,
    String bookline,
    String pagesub,
  ) async {
    await openLinkInNewTab(
      Uri.parse('${tURLmain}console.php')
          .replace(
            queryParameters: {
              'workflow': 'editorial',
              'book': bookid,
              'page': bookpage,
              'page_sub': pagesub,
              'line': bookline,
            },
            fragment: 'panel-editorial',
          )
          .toString(),
    );
  }

  // แจ้งว่าการแก้ไขที่ถูกนำไปใช้แล้ว (booksuscess==1) ไม่ถูกต้อง
  // ใช้ context.read<UserProvider>() แทน getUsersList() เดิม ตาม pattern ใหม่
  // ที่ใช้ใน lib/features/book/pageviews_html.dart
  Future<void> _fetchSubmitDispute(
    String bookid,
    String bookpage,
    String bookline,
    String pagesub,
    String comment,
  ) async {
    final username = context.read<UserProvider>().user?.username ?? 'guest';
    final response = await http.post(
      Uri.parse(tURLsaveLogEditDispute),
      body: {
        'token': tSecretAPIKey,
        'username': username,
        'bookid': bookid,
        'bookpage': bookpage,
        'pagesub': pagesub,
        'bookline': bookline,
        'comment': comment,
      },
    );

    if (!mounted) return;

    if (response.statusCode == 200) {
      var json = response.body;
      var jsonResponse = jsonDecode(json);

      if (jsonResponse['success'] == true) {
        _showSnackbar(context, '${jsonResponse['message']}');
      } else {
        _showSnackbar(context, '${jsonResponse['message']}');
      }
    } else {
      // ignore: avoid_print
      print('HTTP Error: ${response.statusCode}');
    }
  }

  void _showDisputeDialog(
    BuildContext context,
    String bookid,
    String bookpage,
    String bookline,
    String pagesub,
  ) {
    final TextEditingController commentController = TextEditingController();

    showDialog(
      context: context,
      builder: (BuildContext context) {
        return AlertDialog(
          scrollable: true,
          title: const Text('แจ้งว่าการแก้ไขนี้ไม่ถูกต้อง'),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text('เล่ม $bookid หน้า $bookpage$pagesub บรรทัด $bookline'),
              const SizedBox(height: 14),
              TextFormField(
                controller: commentController,
                maxLines: 3,
                decoration: const InputDecoration(
                  hintText: 'ระบุเหตุผลที่คิดว่าการแก้ไขนี้ไม่ถูกต้อง',
                ),
              ),
            ],
          ),
          actions: <Widget>[
            TextButton(
              onPressed: () {
                Navigator.of(context).pop();
              },
              child: const Text('ยกเลิก'),
            ),
            ElevatedButton(
              onPressed: () async {
                final comment = commentController.text.trim();
                if (comment.isEmpty) {
                  _showSnackbar(context, 'กรุณาระบุเหตุผล');
                  return;
                }
                await _fetchSubmitDispute(
                  bookid,
                  bookpage,
                  bookline,
                  pagesub,
                  comment,
                );
                if (!context.mounted) return;
                Navigator.of(context).pop();
              },
              child: const Text(' ส่งข้อโต้แย้ง '),
            ),
          ],
        );
      },
    );
  }

  void _showInputDialog(
    BuildContext context,
    String correctWord,
    String initialText,
    String bookid,
    String bookpage,
    String bookline,
    String pagesub,
  ) {
    final TextEditingController textController = TextEditingController(
      text: initialText,
    );

    showDialog(
      context: context,
      builder: (BuildContext context) {
        return AlertDialog(
          scrollable: true,
          title: Text('เสนอคำแก้ “$correctWord”'),
          content: TextFormField(
            minLines: 2,
            maxLines: 5,
            controller: textController,
            decoration: const InputDecoration(hintText: 'กรอกข้อมูลที่นี่'),
          ),
          actions: <Widget>[
            TextButton(
              onPressed: () {
                Navigator.of(context).pop();
              },
              child: const Text('ยกเลิก'),
            ),
            ElevatedButton(
              onPressed: () async {
                String inputData = textController.text;
                if (inputData == initialText) {
                  _showSnackbar(context, 'กรุณาระบุข้อความที่น่าจะถูก');
                } else {
                  final confirm = await confirmMemberReport(
                    context,
                    'บันทึกข้อความที่เสนอหรือไม่',
                    Text(inputData),
                  );
                  if (confirm) {
                    await _fetchUpdateInsertDataCorrect(
                      inputData,
                      bookid,
                      bookpage,
                      bookline,
                      pagesub,
                    );
                    // ignore: use_build_context_synchronously
                    Navigator.of(context).pop();
                  }
                }
              },
              child: const Text(' บันทึกข้อมูล '),
            ),
          ],
        );
      },
    );
  }

  void showPermissionDialog(BuildContext context) {
    showDialog(
      context: context,
      builder: (BuildContext context) {
        return AlertDialog(
          title: const Text("แจ้งเตือน"),
          content: const Text(
            "คุณยังไม่ได้รับสิทธิ์ยืนยันคำผิด-คำถูก กรุณาติดต่อผู้ดูแลระบบ",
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

  Future<void> _confirmInsertTap(
    BuildContext context,
    String bookid,
    String bookpage,
    String bookline,
    String pagesub,
    String proposal,
  ) async {
    Users? users = await getUsersList();
    final allowed = await hasVotePermission(users, VotePermission.logEdit);
    if (!context.mounted) return;
    if (!allowed) {
      showPermissionDialog(context);
      return;
    }
    final confirm = await confirmMemberReport(
      context,
      'ยืนยันคำแก้นี้หรือไม่',
      Text(
        'เล่ม $bookid  ·  หน้า $bookpage$pagesub  ·  บรรทัด $bookline\n\n$proposal',
      ),
    );
    if (confirm) {
      await _fetchUpdateInsertDataCorrectConfirm(
        bookid,
        bookpage,
        bookline,
        pagesub,
        proposal,
      );
    }
  }

  Future<void> _confirmEditSuccessTap(
    BuildContext context,
    String bookid,
    String bookpage,
    String bookline,
    String pagesub,
  ) async {
    Users? users = await getUsersList();
    if (!context.mounted) return;
    String tmpLevel = users?.levelAccess ?? '2';
    if (tmpLevel != '1') {
      _showSnackbar(context, 'คุณยังไม่ได้รับสิทธิ์ยืนยันการแก้ไขข้อมูล');
      return;
    }
    final confirm = await confirmMemberReport(
      context,
      'ยืนยันการแก้ไขข้อความ',
      Text('เล่ม $bookid  ·  หน้า $bookpage$pagesub  ·  บรรทัด $bookline'),
    );
    if (!context.mounted) return;
    if (confirm) {
      LoadingDialog.show(context);
      await _fetchConfirmSuscess(bookid, bookpage, bookline, pagesub);
      if (!context.mounted) return;
      LoadingDialog.hide(context);
    }
  }

  /// ผู้ดูแลส่งคำแก้ที่รอยืนยันกลับไปให้เสนอใหม่ และเริ่มนับการยืนยันใหม่
  /// (ตรรกะเดียวกับปุ่ม "ส่งกลับแก้ไข" ใน member.php)
  Future<void> _returnForRevision(
    BuildContext context,
    String bookid,
    String bookpage,
    String bookline,
    String pagesub,
  ) async {
    final confirm = await confirmMemberReport(
      context,
      'ส่งกลับแก้ไขหรือไม่',
      Text(
        'เล่ม $bookid  ·  หน้า $bookpage$pagesub  ·  บรรทัด $bookline\n\n'
        'รายการจะกลับไปที่ "คำแจ้งรอเสนอคำแก้" และเริ่มนับการยืนยันใหม่',
      ),
    );
    if (!confirm || !context.mounted) return;
    try {
      final result = await MemberApi.call('pending_confirm_return', {
        'book': bookid,
        'page': bookpage,
        'page_sub': pagesub,
        'line': bookline,
      });
      if (!context.mounted) return;
      final ok = result['success'] == true;
      showMemberResult(
        context,
        ok,
        '${result['message'] ?? (ok ? 'ส่งกลับแก้ไขแล้ว' : 'ส่งกลับไม่สำเร็จ')}',
      );
      if (ok) _handleAddData();
    } on MemberApiException catch (e) {
      if (context.mounted) showMemberResult(context, false, e.message);
    }
  }

  @override
  Widget build(BuildContext context) {
    final isAdmin = _isAdmin;
    final proposal = _activeProposal;
    if (proposal != null) {
      return CorrectionProposalEditor(
        position: proposal,
        onClose: () {
          setState(() => _activeProposal = null);
          _fetchDataCorrect();
        },
      );
    }
    return ReportFeed(
      controller: _scrollControllerTitle,
      compact: _isListView,
      onToggle: () => setState(() => _isListView = !_isListView),
      count: dataTitle.length,
      loading: loadingTitle,
      queue: opt == '4' ? const CorrectionProposalQueue() : null,
      filter: ReportFilter(
        selected: opt,
        onChange: _changeFilter,
        values: const {
          '4': 'คำแจ้งรอเสนอคำแก้',
          '0': 'ยังไม่ยืนยัน',
          '1': 'ยืนยันแล้ว',
          '2': 'การแก้ไขที่ฉันยืนยัน',
          '3': 'แก้ไขแล้วของทุกคน',
        },
      ),
      extra: opt == '3' ? _buildAppliedFilters() : null,
      retry: _loadFailed ? _fetchDataCorrect : null,
      empty: _appliedFilterError ?? 'ไม่พบรายการตามตัวกรอง',
      itemBuilder: (context, index) {
        final r = dataTitle[index];
        final original = r['wordincorrect'].toString();
        final proposed = r['wordcorrect'].toString();
        final book = r['tripitaka91_book'].toString(),
            page = r['tripitaka91_page'].toString(),
            line = r['tripitaka91_line'].toString(),
            sub = r['tripitaka91_page_sub']?.toString() ?? '';
        return ReportEntry(
          key: ValueKey(reportLocation(r)),
          number: index + 1,
          compact: _isListView,
          location: reportLocation(r),
          original: original,
          proposed: proposed,
          note: r['wordcorrectcomment']?.toString(),
          status: reportStatus(context, r['booksuscess'], r['bookconfirm']),
          details: [
            ReportPassage(
              'ข้อความเดิม',
              r['detail_old']?.toString() ?? 'ไม่มีประวัติข้อความก่อนแก้',
              original,
            ),
            if (r['detail_new'] != null)
              ReportPassage(
                opt == '3' && r['applied_at'] == null
                    ? 'ตัวบทปัจจุบัน'
                    : 'ข้อความที่แก้ไข',
                r['detail_new'].toString(),
                proposed,
                revised: true,
              ),
            if (opt == '3')
              Text(
                'วันที่นำคำแก้ขึ้นใช้ ${r['applied_at'] ?? 'ไม่มีบันทึกวันที่'}',
              ),
          ],
          actions: [
            ReportAction(
              'ประวัติและอภิปราย',
              Icons.history,
              onPressed: () =>
                  openReviewCommunity(context, book, page, sub, line),
            ),
            if (r['detail_new'] == null)
              ReportAction(
                'เพิ่มข้อความที่น่าจะถูก',
                Icons.edit_outlined,
                primary: true,
                onPressed: () => _showInputDialog(
                  context,
                  proposed,
                  r['detail_old'].toString(),
                  book,
                  page,
                  line,
                  sub,
                ),
              )
            else if (opt == '0')
              ReportAction(
                'ยืนยันข้อมูล',
                Icons.check_rounded,
                primary: true,
                onPressed: () => _confirmInsertTap(
                  context,
                  book,
                  page,
                  line,
                  sub,
                  r['detail_new'].toString(),
                ),
              )
            else if ((opt == '2' || opt == '3') && r['booksuscess'] != 1)
              if (r['bookconfirm'] >= tCorrectNum)
                ReportAction(
                  'ยืนยันการแก้ไขข้อมูล',
                  Icons.done_all,
                  primary: true,
                  onPressed: () =>
                      _confirmEditSuccessTap(context, book, page, line, sub),
                )
              else
                ReportAction(
                  'รอสมาชิกยืนยันครบ $tCorrectNum ท่าน',
                  Icons.schedule,
                  color: Theme.of(context).colorScheme.onSurfaceVariant,
                ),
            if (isAdmin &&
                (opt == '0' || opt == '1') &&
                r['detail_new'] != null &&
                '${r['booksuscess']}' != '1')
              ReportAction(
                'ส่งกลับแก้ไข',
                Icons.undo_rounded,
                onPressed: () =>
                    _returnForRevision(context, book, page, line, sub),
              ),
            ReportAction(
              'ผู้ยืนยัน ${r['bookconfirm']} ท่าน',
              Icons.people_outline,
              onPressed: () => _showDialogUser(
                context,
                'รายชื่อสมาชิกที่ยืนยันแล้ว',
                book,
                page,
                line,
                sub,
              ),
            ),
            ReportAction(
              'แจ้งโดย ${r['users'].toString().replaceAll(',', ', ')}',
              Icons.person_outline,
              onPressed: () => _showDialogUserCorrect(
                context,
                'รายชื่อผู้แจ้งคำผิดคำถูก',
                book,
                page,
                line,
                sub,
              ),
            ),
            if (r['booksuscess'] == 1)
              ReportAction(
                'แจ้งว่าการแก้ไขนี้ไม่ถูกต้อง',
                Icons.flag_outlined,
                color: Theme.of(context).colorScheme.error,
                onPressed: () =>
                    _showDisputeDialog(context, book, page, line, sub),
              ),
          ],
        );
      },
    );
  }

  Widget _buildAppliedFilters() {
    return Padding(
      padding: const EdgeInsets.only(top: 8),
      child: Wrap(
        spacing: 8,
        runSpacing: 4,
        crossAxisAlignment: WrapCrossAlignment.center,
        children: [
          OutlinedButton.icon(
            onPressed: _showAppliedFilters,
            icon: const Icon(Icons.filter_list),
            label: const Text('กรองรายการ'),
          ),
          ReportSortControl(
            columns: const {
              'position': 'เล่ม/หน้า/บรรทัด',
              'before': 'ข้อความก่อนแก้',
              'after': 'ข้อความหลังแก้',
              'reporter': 'ผู้แจ้ง',
              'date': 'วันที่นำคำแก้ขึ้นใช้',
            },
            sort: _appliedSort,
            ascending: _appliedAscending,
            onSort: (sort) {
              _appliedSort = sort;
              _appliedAscending = sort != 'date';
              _changeFilter('3');
            },
            onReverse: () {
              _appliedAscending = !_appliedAscending;
              _changeFilter('3');
            },
          ),
          for (final entry in _appliedFilters.entries)
            Chip(
              label: Text(
                '${_appliedFilterFields[entry.key]!.label} ${entry.value}',
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
              ),
            ),
          if (_appliedFilters.isNotEmpty)
            TextButton(
              onPressed: () => _changeFilter('3', appliedFilters: {}),
              child: const Text('ล้างตัวกรอง'),
            ),
        ],
      ),
    );
  }

  Future<void> _showAppliedFilters() async {
    final form = GlobalKey<FormState>();
    final filters = <String, String>{};
    final submitted = await showDialog<Map<String, String>>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        icon: const Icon(Icons.tune_rounded),
        title: const Text('กรองรายการแก้ไขแล้ว'),
        scrollable: true,
        content: SizedBox(
          width: 400,
          child: Form(
            key: form,
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                for (final entry in _appliedFilterFields.entries)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 8),
                    child: TextFormField(
                      initialValue: _appliedFilters[entry.key],
                      maxLength: entry.value.maxLength,
                      keyboardType: entry.key == 'book' || entry.key == 'line'
                          ? TextInputType.number
                          : TextInputType.text,
                      decoration: InputDecoration(
                        labelText: entry.value.label,
                        hintText: switch (entry.key) {
                          'book_page' => 'เช่น 177 หรือ 177ข',
                          'query' => 'ค้นในตัวบทหรือคำแจ้ง',
                          _ => null,
                        },
                        counterText: '',
                      ),
                      onSaved: (value) {
                        final text = value?.trim() ?? '';
                        if (text.isNotEmpty) filters[entry.key] = text;
                      },
                    ),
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
              Navigator.pop(dialogContext, filters);
            },
            child: const Text('กรองรายการ'),
          ),
        ],
      ),
    );
    if (mounted && submitted != null) {
      _changeFilter('3', appliedFilters: submitted);
    }
  }

  // แถบปุ่มเลือกตัวกรอง (ยังไม่ยืนยัน/ยืนยันแล้ว/แก้ไขแล้ว)
}

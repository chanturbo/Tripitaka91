import 'package:flutter/material.dart';
import 'dart:convert';
import 'package:http/http.dart' as http;
import 'package:tripitaka91/utils/constants/api_constants.dart';
import 'package:tripitaka91/utils/shared_preferences/shared_user.dart';
import 'report_ui.dart';

class LogEditScreen extends StatefulWidget {
  final String initialStatus;
  const LogEditScreen({this.initialStatus = "all", super.key});

  @override
  State<LogEditScreen> createState() => _LogEditScreenState();
}

class _LogEditScreenState extends State<LogEditScreen> {
  List<dynamic> dataTitle = [];
  bool loadingTitle = false;
  int pageTitle = 1;
  late String _status = widget.initialStatus;
  int _generation = 0;
  bool _failed = false;
  bool _hasMore = true;
  bool _isListView = false;
  final ScrollController _scrollControllerTitle = ScrollController();
  int? _selectedBook; // ประกาศตัวแปรเพื่อเก็บเลขเล่มที่ถูกเลือก

  @override
  void initState() {
    super.initState();
    _scrollControllerTitle.addListener(_scrollListener);
    _fetchDataLogedit();
  }

  @override
  void dispose() {
    _scrollControllerTitle.removeListener(_scrollListener);
    _scrollControllerTitle.dispose();
    super.dispose();
  }

  void _scrollListener() {
    if (_scrollControllerTitle.offset >=
            _scrollControllerTitle.position.maxScrollExtent &&
        !loadingTitle &&
        !_failed &&
        _hasMore) {
      _fetchDataLogedit();
    }
  }

  // รีเฟรชข้อมูลทั้งหมดใหม่ตั้งแต่หน้า 1 (ใช้หลังเปลี่ยนเล่มที่กรอง)
  void _handleAddData() {
    setState(() {
      dataTitle = [];
      pageTitle = 1;
      _generation++;
      loadingTitle = false;
      _hasMore = true;
    });
    _fetchDataLogedit();
  }

  Future<void> _fetchDataLogedit() async {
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
        Uri.parse(tURLshowlogEditWithUser),
        body: {
          'token': tSecretAPIKey,
          'username': users?.username ?? 'guest',
          'page': pageTitle.toString(),
          'status': _status,
          'book': (_selectedBook ?? 0).toString(),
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

  @override
  Widget build(BuildContext context) {
    return ReportFeed(
      controller: _scrollControllerTitle,
      count: dataTitle.length,
      loading: loadingTitle,
      retry: _failed ? _fetchDataLogedit : null,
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
      filter: DropdownButtonFormField<int>(
        initialValue: _selectedBook ?? 0,
        isExpanded: true,
        menuMaxHeight: 360,
        decoration: const InputDecoration(
          prefixIcon: Icon(Icons.menu_book_outlined, size: 20),
        ),
        items: [
          for (var i = 0; i <= 91; i++)
            DropdownMenuItem(
              value: i,
              child: Text(
                i == 0 ? 'เล่มทั้งหมด' : 'เล่มที่ $i',
                overflow: TextOverflow.ellipsis,
              ),
            ),
        ],
        onChanged: (value) {
          _selectedBook = value;
          _handleAddData();
        },
      ),
      empty: _status != 'all'
          ? 'ไม่พบรายการตามสถานะที่เลือก'
          : 'ไม่พบคำแจ้งในเล่มที่เลือก',
      itemBuilder: (context, index) {
        final r = dataTitle[index];
        final original = r['tripitaka91_wordincorrect'].toString();
        return ReportEntry(
          number: index + 1,
          compact: _isListView,
          location: reportLocation(r),
          original: original,
          proposed: r['tripitaka91_wordcorrect'].toString(),
          note: r['tripitaka91_wordcorrectcomment']?.toString(),
          status: reportStatus(context, r['book_suscess'], r['book_confirm']),
          details: [
            ReportPassage(
              'ข้อความเดิม',
              r['book_detail_old']?.toString() ?? '–',
              original,
            ),
          ],
          actions: const [],
        );
      },
    );
  }
}

import 'dart:async';
import 'package:tripitaka91/widget/login/review_community.dart';
import 'dart:convert';
import 'package:flutter/gestures.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_inappwebview/flutter_inappwebview.dart';
import 'package:hexcolor/hexcolor.dart';
import 'package:http/http.dart' as http;
import 'package:provider/provider.dart';
import 'package:share_plus/share_plus.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:simple_html_css/simple_html_css.dart';
import 'package:substring_highlight/substring_highlight.dart';
import 'package:tripitaka91/features/book/reader_page_text.dart';
import 'package:tripitaka91/features/book/reader_paragraphs.dart';
import 'package:tripitaka91/features/book/reader_toolbar.dart';
import 'package:tripitaka91/features/book/toc_widgets.dart';
import 'package:tripitaka91/utils/api_connect/remote_service.dart';
import 'package:tripitaka91/utils/constants/api_constants.dart';
import 'package:tripitaka91/utils/constants/colors.dart';
import 'package:tripitaka91/utils/db_helper/db_helper.dart';
import 'package:tripitaka91/utils/db_helper/json_book_0.dart';
import 'package:tripitaka91/utils/img_service/shared_image_generator.dart';
import 'package:tripitaka91/utils/launch_url/launch_url.dart';
import 'package:tripitaka91/utils/models/book_tri91.dart';
import 'package:tripitaka91/utils/models/log_edit.dart';
import 'package:tripitaka91/utils/models/tri91_bookall.dart';
import 'package:tripitaka91/utils/models/users.dart';
import 'package:tripitaka91/utils/play_audio/audio_manager.dart';
import 'package:tripitaka91/utils/providers/user_provider.dart';
import 'package:tripitaka91/utils/shared_preferences/shared_user.dart';
import 'package:tripitaka91/utils/text_title_replace/text_title_replace.dart';
import 'package:tripitaka91/widget/audio/edit_speak.dart';
import 'package:tripitaka91/widget/auto_text/auto_text.dart';
import 'package:tripitaka91/utils/models/rand_title.dart';
import 'package:tripitaka91/widget/last_read/save_last.dart';
import 'package:tripitaka91/widget/dialogs/edit_dhamma_topic_dialog.dart';
import 'package:tripitaka91/widget/dialogs/online_speech_consent_dialog.dart';
import 'package:tripitaka91/widget/login/loading_dialog.dart';
import 'package:tripitaka91/widget/login/login.dart';
import 'package:tripitaka91/widget/login/login_dialog.dart';
import 'package:tripitaka91/widget/login/member_tab_show.dart';
import 'package:tripitaka91/widget/login/show_logedit_save.dart';
import 'package:tripitaka91/widget/login/show_logedit_save_with_page.dart';
import 'package:tripitaka91/features/book/pageviews_edit.dart';
import 'package:tripitaka91/utils/theme/theme_helpers.dart';
import 'package:tripitaka91/widget/screen/respond_screen.dart';
import 'package:tripitaka91/widget/volume_helper/volume_helper.dart';

enum _WordReportStatus { pending, inProgress, fixed }

class _WordReportEntry {
  final String wordIncorrect;
  final String wordCorrect;
  final String reporterName;
  final String comment;

  const _WordReportEntry({
    required this.wordIncorrect,
    required this.wordCorrect,
    required this.reporterName,
    this.comment = '',
  });
}

class _WordReportInfo {
  final _WordReportStatus status;
  final List<_WordReportEntry> entries;
  final String? oldText;
  final String? newText;

  const _WordReportInfo({
    required this.status,
    required this.entries,
    this.oldText,
    this.newText,
  });
}

class Tri91PageViewHtml extends StatefulWidget {
  final String triBookid;
  final int triPageid;
  final String triBookline;
  // ตัวอักษรหน้าย่อย (ถ้ามี) ของบรรทัดที่ navigate เข้ามา — ว่างเปล่าสำหรับ
  // หน้าปกติทั่วไป ใช้เฉพาะหน้าที่มีหน้าย่อยซ้อนกัน (เช่น เล่ม 82 หน้า 18)
  // เพื่อให้ไฮไลต์บรรทัด/ลิงก์แชร์ตรงกับบรรทัดจริงที่ตั้งใจเปิด
  final String triBookPageSub;
  final String chkSearch;
  final bool isMobile;
  final bool online;
  // บนมือถือ ใช้สำหรับเน้นหัวข้อเมื่อเปิดมาจากสารบัญของเล่มโดยตรง
  // ส่วนแผงสารบัญบนจอกว้างจะเน้นหัวข้อตามหน้าที่อ่านเสมอ
  final bool highlightCurrentTopic;

  const Tri91PageViewHtml({
    super.key,
    required this.triBookid,
    required this.triPageid,
    required this.triBookline,
    this.triBookPageSub = '',
    required this.chkSearch,
    required this.isMobile,
    required this.online,
    this.highlightCurrentTopic = false,
  });

  @override
  State<Tri91PageViewHtml> createState() => _Tri91PageViewHtmlState();
}

class _Tri91PageViewHtmlState extends State<Tri91PageViewHtml> {
  late List<RandTitle> randTitle = [];
  late List<BookTri91> bookTri91 = [];
  late List<Tri91BookAll> tri91BookAll = [];
  late List<Logedit> logEdit = [];
  double _currentSliderValue = 0;
  int pageChanged = 0;
  late PageController pageController;

  late String triCatage = 'โหลดข้อมูล...';
  late String triTitle = 'โหลดข้อมูล...';
  late String bookBlue = 'โหลดข้อมูล...';
  late String bookRed = 'โหลดข้อมูล...';
  late int numRecord = 0;
  late int numPageAll = 1;
  late int bookid = int.parse(widget.triBookid);
  late int pageids = widget.triPageid;
  late bool online = widget.online;
  late int bookLine = 1;
  late String bookTitleTri91 = '';
  // เดิมเริ่มที่ 0 แล้วค่อยได้ค่าจริงทีหลังตอน getBookTri91All() (async) เสร็จ
  // ทำให้ชนกับ getDataTitle() (async แยกกันคนละตัว) — ถ้า getDataTitle() เสร็จ
  // ก่อน การคำนวณการ์ดที่ต้องเน้น/เลื่อนจอจะใช้ tribookline=0 ที่ยังไม่ใช่ค่า
  // จริง ทำให้บางครั้งเลื่อนไปผิดตำแหน่ง จึง parse จาก widget.triBookline ตรงๆ
  // ให้ถูกต้องตั้งแต่เริ่มแรกเลย ไม่ต้องรอ async ใดๆ
  late int tribookline = int.tryParse(widget.triBookline) ?? 0;
  late String tribookpagesub = widget.triBookPageSub;
  late String txtShowEmpty = 'โหลดข้อมูล...';
  final ScrollController _scrollControllerListTitle = ScrollController();
  final ScrollController _scrollController = ScrollController();
  // ติดไว้กับการ์ดหัวข้อที่ถูกเลือก/เน้นเพียงใบเดียว (ใบแรกที่ตรงเงื่อนไข)
  // เพื่อเลื่อนแผงสารบัญไปหาโดยอัตโนมัติถ้าการ์ดนั้นยังไม่อยู่ในจอ
  final GlobalKey _highlightedCardKey = GlobalKey();

  List<String> currentPlaylist = [];
  AudioPlayerManager audioPlayerManager = AudioPlayerManager();
  AudioPlayerManager audioPlayerManagerTitle = AudioPlayerManager();
  double _playbackSpeed = 1.0;

  List<List<TextEditingController>> controllersList = [];

  final TextTitleReplace textReplacer = TextTitleReplace();
  // bool isDrawerOpen = false;
  late List<String> uniqueItems;
  List<String> dataDict = [];
  late TextTitleReplace textTitleReplace;
  bool loadFirst = true;
  late Timer _timer;
  int triBookLineRead = 1;
  bool chkTimer = false;
  bool chkTimer2 = false;
  late InAppWebViewController webViewController;
  final List<GestureRecognizer> _lineRecognizers = [];

  final SharedImageGenerator sharedImageGenerator = SharedImageGenerator();
  final SharedImageLocal sharedImageLocal = SharedImageLocal();

  final dbHelper = DatabaseHelper();
  final volumeHelper = VolumeHelper();
  double _fontSize = 24;
  final _flowPreferences = <ReaderScreen, bool>{};
  bool _showLineNumbers = false;

  ReaderScreen get _readerScreen =>
      ReaderScreen.forWidth(MediaQuery.sizeOf(context).width);

  bool get _flow {
    final screen = _readerScreen;
    return _flowPreferences[screen] ?? screen == ReaderScreen.mobile;
  }

  Future<void> _setReadingMode(bool flow) async {
    final screen = _readerScreen;
    setState(() => _flowPreferences[screen] = flow);
    final prefs = await SharedPreferences.getInstance();
    await prefs.setBool(screen.preferenceKey, flow);
  }

  bool _showLeftPanel = true;
  // ความกว้างแผงสารบัญ ปรับได้โดยลากที่แถบปุ่ม toggle (ยังไม่ปล่อยเมาส์ก็ลาก
  // ย่อ/ขยายได้ทันที) แยกค่าจอแท็บเล็ต/จอกว้าง เพราะค่าเริ่มต้นต่างกัน
  static const double _minLeftPanelWidth = 150.0;
  static const double _maxLeftPanelWidth = 600.0;
  double? _leftPanelWidthTablet;
  double? _leftPanelWidthDesktop;
  ReaderScreen? _previousReaderScreen;
  double scrollBookSearchIndexs1 = -1;
  static const String _defaultReadingBackground = '#ffffff';
  String bgColor = _defaultReadingBackground;
  String fontColor = '#475859';

  Color get _readingBackground => hexToColor(bgColor);
  Color get _readingForeground => hexToColor(fontColor);

  @override
  void initState() {
    super.initState();
    _loadFontSize();
    _loadPlaybackSpeed();
    // _currentSliderValue = widget.triPageid as double;
    getDataTitle();
    _getLogEdit();
    getBookTri91All();
    _loadShowLeftPanel();
    _loadColour();
    // ซิงค์คำแก้ไข (typo correction) ของเล่มนี้เบื้องหลัง แบบ fire-and-forget
    // ไม่ await เพราะไม่ต้องการให้หน้านี้รอ/แสดง loading — ผลจะโผล่ตอนเปิด
    // เล่ม/หน้านี้ครั้งถัดไป (ดู DatabaseHelper.syncBookCorrectionsIfNeeded —
    // รวม logic เช็คเว็บ/connectivity/dedupe ไว้ที่เดียว ใช้ร่วมกับ
    // BookShowTitle.initState)
    dbHelper.syncBookCorrectionsIfNeeded(
      widget.triBookid,
      widget.online,
      tSecretAPIKey,
    );

    pageController = PageController(
      initialPage: widget.triPageid,
      viewportFraction: 1.0,
    );
    textTitleReplace = TextTitleReplace();
    uniqueItems = [];
    chkTimer = true;
  }

  Future<void> _loadColour() async {
    final prefs = await SharedPreferences.getInstance();
    if (!mounted) return;
    final savedBgColor = prefs.getString('color_bg');
    setState(() {
      bgColor = savedBgColor == null || savedBgColor == '#f5f5f5'
          ? _defaultReadingBackground
          : savedBgColor;
      fontColor = prefs.getString('color_font') ?? '#475859';
    });
  }

  Future<void> _loadShowLeftPanel() async {
    final prefs = await SharedPreferences.getInstance();
    if (!mounted) return;
    setState(() {
      for (final screen in ReaderScreen.values) {
        final saved = prefs.getBool(screen.preferenceKey);
        if (saved != null) _flowPreferences[screen] ??= saved;
      }
      _showLeftPanel = prefs.getBool('showLeftPanel') ?? true;
      _leftPanelWidthTablet = prefs.getDouble('leftPanelWidthTablet');
      _leftPanelWidthDesktop = prefs.getDouble('leftPanelWidthDesktop');
    });
  }

  Future<void> _saveShowLeftPanel() async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setBool('showLeftPanel', _showLeftPanel);
  }

  Future<void> _saveLeftPanelWidth(bool isTablet) async {
    final width = isTablet ? _leftPanelWidthTablet : _leftPanelWidthDesktop;
    if (width == null) return;
    final prefs = await SharedPreferences.getInstance();
    await prefs.setDouble(
      isTablet ? 'leftPanelWidthTablet' : 'leftPanelWidthDesktop',
      width,
    );
  }

  void _scrollToSelectedIndex1() {
    Future.delayed(const Duration(milliseconds: 200), () {
      if (_scrollControllerListTitle.hasClients &&
          scrollBookSearchIndexs1 != -1) {
        _scrollControllerListTitle.animateTo(
          scrollBookSearchIndexs1,
          duration: const Duration(milliseconds: 300),
          curve: Curves.easeInOut,
        );
      }
    });
  }

  // เก็บหัวข้อที่กำลังอ่านไว้หนึ่งรายการ คำนวณใหม่เมื่อเปลี่ยนหน้าหรือข้อมูล
  int _highlightedIndexCache = -1;

  void _updateHighlightedIndexCache() {
    _highlightedIndexCache = _computeHighlightedTitleIndex();
  }

  int _computeHighlightedTitleIndex() {
    final wide = _readerScreen != ReaderScreen.mobile;
    if ((!wide && !widget.highlightCurrentTopic) || randTitle.isEmpty) {
      return -1;
    }
    final currentPage = wide && tri91BookAll.isNotEmpty ? pageChanged : pageids;

    // บรรทัดและหน้าย่อยมีความหมายเฉพาะหน้าที่เปิดผ่านหัวข้อ/ผลค้นหา
    if (currentPage == pageids) {
      int nearestIndex = -1;
      int nearestLine = -1;
      for (int i = 0; i < randTitle.length; i++) {
        final t = randTitle[i];
        if (t.tripitaka91Page != currentPage ||
            t.tripitaka91Line > tribookline ||
            (!wide && t.tripitaka91Line != tribookline)) {
          continue;
        }
        final titlePageSub = textTitleReplace.getPageSubFromTitle(
          t.tripitaka91Title,
          t.tripitaka91Book.toString(),
          t.tripitaka91Page.toString(),
        );
        if (titlePageSub != tribookpagesub) continue;
        if (t.tripitaka91Line == tribookline) return i;
        if (wide && t.tripitaka91Line > nearestLine) {
          nearestIndex = i;
          nearestLine = t.tripitaka91Line;
        }
      }
      if (nearestIndex != -1) return nearestIndex;
    }

    final int samePageIndex = randTitle.indexWhere(
      (t) => t.tripitaka91Page == currentPage,
    );
    if (samePageIndex != -1) return samePageIndex;

    int bestIndex = -1;
    int bestPage = -1;
    int bestLine = -1;
    for (int i = 0; i < randTitle.length; i++) {
      final title = randTitle[i];
      final page = title.tripitaka91Page;
      if (page <= currentPage &&
          (page > bestPage ||
              (wide &&
                  page == bestPage &&
                  title.tripitaka91Line >= bestLine))) {
        bestPage = page;
        bestLine = title.tripitaka91Line;
        bestIndex = i;
      }
    }
    return bestIndex;
  }

  /// เลื่อนแผงสารบัญไปหาการ์ดที่ถูกเน้นโดยอัตโนมัติ ถ้ายังไม่อยู่ในจอ เรียกหลัง
  /// เฟรมแรกที่วาดเสร็จ (ต้องรอ layout ของ ListView ก่อนถึงจะหาตำแหน่งได้)
  /// เรียก _updateHighlightedIndexCache() เองก่อนเสมอ
  void _scrollToHighlightedCardIfNeeded() {
    // แผงซ้ายบนจอกว้างใช้ ReaderTocList เลื่อนตามหัวข้อเอง
    if (_readerScreen != ReaderScreen.mobile || !widget.highlightCurrentTopic) {
      return;
    }
    final int index = _highlightedIndexCache;
    if (index == -1) return;

    WidgetsBinding.instance.addPostFrameCallback((_) {
      final ctx = _highlightedCardKey.currentContext;
      if (ctx != null) {
        // การ์ดเป้าหมายถูกสร้างแล้ว (อยู่ในจอหรือใกล้พอ) เลื่อนไปหาตรงๆ ได้เลย
        Scrollable.ensureVisible(
          ctx,
          duration: const Duration(milliseconds: 300),
          curve: Curves.easeInOut,
          alignment: 0.3,
        );
        return;
      }

      // ListView.builder ยังไม่สร้างการ์ดเป้าหมาย (index อยู่ไกลเกินจอ+cache
      // จึงยังไม่ถูก build เลย ensureVisible หา context ไม่เจอ) จึงประมาณ
      // ตำแหน่งเลื่อนคร่าวๆ จาก index ก่อน แล้วค่อยปรับให้พอดีอีกทีในเฟรมถัดไป
      // ที่การ์ดเป้าหมายถูกสร้างขึ้นมาจริงแล้วจากการเลื่อนครั้งแรก
      if (!_scrollControllerListTitle.hasClients) return;
      const double estimatedItemHeight = 110.0;
      final double estimatedOffset = (index * estimatedItemHeight).clamp(
        0.0,
        _scrollControllerListTitle.position.maxScrollExtent,
      );
      _scrollControllerListTitle.jumpTo(estimatedOffset);

      WidgetsBinding.instance.addPostFrameCallback((_) {
        final ctx2 = _highlightedCardKey.currentContext;
        if (ctx2 != null) {
          Scrollable.ensureVisible(
            ctx2,
            duration: const Duration(milliseconds: 200),
            curve: Curves.easeInOut,
            alignment: 0.3,
          );
        }
      });
    });
  }

  void _saveFontSize() async {
    final prefs = await SharedPreferences.getInstance();
    prefs.setDouble('fontSize', _fontSize);
  }

  void _savePlaybackSpeed() async {
    final prefs = await SharedPreferences.getInstance();
    prefs.setDouble('playbackSpeed', _playbackSpeed);
  }

  void _loadPlaybackSpeed() async {
    final prefs = await SharedPreferences.getInstance();
    final savedSpeed = prefs.getDouble('playbackSpeed') ?? 1.0;
    setState(() {
      _playbackSpeed = savedSpeed;
    });
    // ตั้งค่าความเร็วไว้ก่อนล่วงหน้า เพราะ AudioPlayerManager เพิ่งถูกสร้างใหม่
    // (ค่าเริ่มต้น 1.0 เสมอ) ทุกครั้งที่กลับเข้าหน้านี้ ไม่งั้นแม้บันทึกค่าไว้
    // การเล่นเสียงครั้งแรกในหน้าก็จะยังเล่นที่ 1.0x อยู่ดีจนกว่าจะเปิดเมนูเลือกใหม่
    audioPlayerManager.setSpeed(savedSpeed);
  }

  void _loadFontSize() async {
    final prefs = await SharedPreferences.getInstance();
    widget.isMobile
        ? setState(() {
            _fontSize = prefs.getDouble('fontSize') ?? 26;
          })
        : setState(() {
            _fontSize = prefs.getDouble('fontSize') ?? 24;
          });
  }

  void _onTimerFinished() {
    if (mounted && _scrollController.hasClients) {
      double midpoint = _scrollController.position.maxScrollExtent / 2;
      double onepoint = _scrollController.position.maxScrollExtent / 4;
      double position1 = _scrollController.position.minScrollExtent;
      double position2 = _scrollController.position.minScrollExtent + onepoint;
      double position3 =
          _scrollController.position.minScrollExtent + (onepoint * 2);
      double position4 = _scrollController.position.maxScrollExtent;

      int line = int.parse(widget.triBookline);
      if (widget.isMobile) {
        if (line < 6) {
          midpoint = position1;
          if (line > 3) {
            midpoint = position1 + (onepoint / 2);
          }
        } else if (line < 12) {
          midpoint = position2;
          if (line > 9) {
            midpoint = position2 + (onepoint / 2);
          }
        } else if (line < 18) {
          midpoint = position3;
          if (line > 15) {
            midpoint = position3 + (onepoint / 2);
          }
        } else {
          midpoint = position4;
        }
      } else {
        if (line < 5) {
          midpoint = position1;
        } else if (line < 9) {
          midpoint = position2;
        } else if (line < 17) {
          midpoint = position3;
        } else {
          midpoint = position4;
        }
      }

      _scrollController.animateTo(
        midpoint,
        duration: const Duration(milliseconds: 500), // หรือค่าอื่น ๆ ตามต้องการ
        curve: Curves.easeOut, // หรือค่าอื่น ๆ ตามต้องการ
      );
    }
  }

  void _onTimerFinished2() {
    if (mounted && _scrollController.hasClients) {
      double midpoint = _scrollController.position.maxScrollExtent / 2;
      double onepoint = _scrollController.position.maxScrollExtent / 4;
      double position1 = _scrollController.position.minScrollExtent;
      double position2 = _scrollController.position.minScrollExtent + onepoint;
      double position3 =
          _scrollController.position.minScrollExtent + (onepoint * 2);
      double position4 = _scrollController.position.maxScrollExtent;

      int line = triBookLineRead;
      if (widget.isMobile) {
        if (line < 6) {
          midpoint = position1;
          if (line > 3) {
            midpoint = position1 + (onepoint / 2);
          }
        } else if (line < 12) {
          midpoint = position2;
          if (line > 9) {
            midpoint = position2 + (onepoint / 2);
          }
        } else if (line < 18) {
          midpoint = position3;
          if (line > 15) {
            midpoint = position3 + (onepoint / 2);
          }
        } else {
          midpoint = position4;
        }
      } else {
        if (line < 5) {
          midpoint = position1;
        } else if (line < 9) {
          midpoint = position2;
        } else if (line < 17) {
          midpoint = position3;
        } else {
          midpoint = position4;
        }
      }

      _scrollController.animateTo(
        midpoint,
        duration: const Duration(milliseconds: 500), // หรือค่าอื่น ๆ ตามต้องการ
        curve: Curves.easeOut, // หรือค่าอื่น ๆ ตามต้องการ
      );
    }
  }

  @override
  void dispose() {
    _timer.cancel();
    saveLastRead();
    audioPlayerManager.dispose();
    audioPlayerManagerTitle.dispose();
    for (final r in _lineRecognizers) {
      r.dispose();
    }
    super.dispose();
  }

  void saveLastRead() async {
    online
        ? await saveBookAccessList(int.parse(widget.triBookid), pageChanged)
        : await dbHelper.saveBookOpenLast(
            int.parse(widget.triBookid),
            pageChanged,
          );
  }

  Future<void> _getLogEdit() async {
    try {
      logEdit = widget.online
          ? await RemoteServiceLogEdit().getLogEdit(
                  widget.triBookid,
                  tSecretAPIKey,
                ) ??
                []
          : [];
    } catch (e) {
      // ignore: avoid_print
      print('Error occurred: $e');
    }
  }

  void getBookTri91All() async {
    try {
      tri91BookAll = (widget.online
          ? await RemoteServiceBookTri91All().getBookTri91All(
                  widget.triBookid,
                  tSecretAPIKey,
                ) ??
                []
          : await dbHelper.getBookTri91All(widget.triBookid))!;
      if (tri91BookAll.isNotEmpty) {
        setState(() {
          numPageAll = tri91BookAll[0].bookPagesTotal;
          bookTitleTri91 = tri91BookAll[0].bookTitleTri;
          _currentSliderValue = widget.triPageid.toDouble();
          pageChanged = widget.triPageid;
          tribookline = int.parse(widget.triBookline);
          _updateHighlightedIndexCache();
        });
        // getDataTitle() กับ getBookTri91All() เป็น async แยกกันคนละตัว ไม่รู้
        // ว่าใครเสร็จก่อน — ถ้า getDataTitle() เสร็จก่อน ตอนนั้น tribookline
        // ยังเป็นค่าเริ่มต้น (0) อยู่ ทำให้เลื่อนไปผิดที่/ไม่เลื่อนเลย จึงต้อง
        // เรียกซ้ำอีกครั้งที่นี่ หลัง tribookline ได้ค่าจริงแล้ว
        _scrollToHighlightedCardIfNeeded();
      }
    } catch (e) {
      // ignore: avoid_print
      print('getBookTri91All : Error occurred: $e');
      // Show a user-friendly error message if needed
    }
  }

  void getDataTitle() async {
    try {
      randTitle = (widget.online
          ? await RemoteServiceTitle().getTitle(
                  widget.triBookid,
                  tSecretAPIKey,
                ) ??
                []
          : await dbHelper.getTitle(widget.triBookid))!;

      if (randTitle.isNotEmpty) {
        setState(() {
          bookid = randTitle[0].tripitaka91Book;
          numRecord = randTitle.length;
          _updateHighlightedIndexCache();
        });
        _scrollToHighlightedCardIfNeeded();
      } else {
        setState(() {
          bookid = int.parse(widget.triBookid);
          triCatage = 'โหลดข้อมูล...';
          triTitle = 'โหลดข้อมูล...';
          bookBlue = 'โหลดข้อมูล...';
          bookRed = 'โหลดข้อมูล...';
          txtShowEmpty = 'ไม่มีหัวข้อธรรมสำหรับแสดงผล';
        });
      }
    } catch (e) {
      // ignore: avoid_print
      print('getDataTitle : Error occurred: $e');
      // Show a user-friendly error message if needed
    }
  }

  // void toggleDrawer() {
  //   setState(() {
  //     isDrawerOpen = !isDrawerOpen;
  //   });
  // }

  List<String> removeDuplicatesAndDash(String dictTmp) {
    List<String> items = dictTmp.split(',');
    Set<String> uniqueSet = <String>{};

    for (String item in items) {
      String trimmedItem = item.trim();
      if (trimmedItem.isNotEmpty && trimmedItem != '-') {
        uniqueSet.add(trimmedItem);
      }
    }

    return uniqueSet.toList();
  }

  Color hexToColor(String code) {
    return Color(int.parse(code.substring(1, 7), radix: 16) + 0xFF000000);
  }

  Future<void> _setColour(int index) async {
    String newBgColor = _defaultReadingBackground;
    String newFontColor = '#475859';
    if (index == 1) {
      newBgColor = '#f8f1e4';
    } else if (index == 2) {
      newBgColor = '#6b6b6e';
      newFontColor = '#ffffff';
    } else if (index == 3) {
      newBgColor = '#121212';
      newFontColor = '#ffffff';
    }

    SharedPreferences prefs = await SharedPreferences.getInstance();
    await prefs.setString('color_bg', newBgColor);
    await prefs.setString('color_font', newFontColor);

    if (!mounted) return;
    setState(() {
      bgColor = newBgColor;
      fontColor = newFontColor;
    });
  }

  Future<int?> showAlertDialog(BuildContext context) {
    final listItems = List.generate(4, (i) => "คลิกเลือก");

    return showDialog<int>(
      context: context,
      builder: (BuildContext context) {
        return AlertDialog(
          shape: const RoundedRectangleBorder(
            borderRadius: BorderRadius.all(Radius.circular(32.0)),
          ),
          contentPadding: const EdgeInsets.only(top: 10.0),
          content: SizedBox(
            width: 300.0,
            child: ListView.builder(
              itemCount: listItems.length,
              itemBuilder: (_, index) {
                return GestureDetector(
                  onTap: () {
                    Navigator.of(context).pop(index); // ส่ง index กลับ
                  },
                  child: Card(
                    margin: const EdgeInsets.symmetric(
                      vertical: 15,
                      horizontal: 20,
                    ),
                    color: index == 0
                        ? hexToColor(_defaultReadingBackground)
                        : index == 1
                        ? HexColor('#f8f1e4')
                        : index == 2
                        ? HexColor('#6b6b6e')
                        : HexColor('#121212'),
                    child: Container(
                      padding: const EdgeInsets.all(30),
                      alignment: Alignment.bottomCenter,
                      child: Text(
                        listItems[index],
                        style: TextStyle(
                          fontSize: 24,
                          color: index == 0 || index == 1
                              ? HexColor('#6b6a6a')
                              : HexColor('#ffffff'),
                        ),
                      ),
                    ),
                  ),
                );
              },
            ),
          ),
        );
      },
    );
  }

  void _showDialogDict(BuildContext context, String result, bool isM) {
    showDialog(
      context: context,
      builder: (BuildContext context) {
        return FutureBuilder(
          future: widget.online
              ? _fetchDataDict(result)
              : _fetchDataDictDB(result),
          builder: (BuildContext context, AsyncSnapshot<void> snapshot) {
            if (snapshot.connectionState == ConnectionState.done) {
              // Data has been fetched, show the dialog
              return AlertDialog(
                contentPadding: const EdgeInsets.all(5),
                title: const Text('คำศัพท์ที่ตรวจพบในหน้านี้'),
                content: SizedBox(
                  width: double.maxFinite,
                  child: ListView.builder(
                    shrinkWrap: true,
                    itemCount: dataDict.length,
                    itemBuilder: (BuildContext context, int index) {
                      return ClipRRect(
                        borderRadius: BorderRadius.circular(10.0),
                        child: Card(
                          margin: const EdgeInsets.all(5),
                          color: adaptiveSurfaceColor(context),
                          child: Column(
                            children: [
                              ListTile(
                                // leading: CircleAvatar(
                                //   backgroundColor: Colors.blue[900],
                                //   foregroundColor: Colors.white,
                                //   child: ATextDiskplayMedium(text: '${index + 1}'),
                                // ),
                                title: isM
                                    ? ATextTitleMedium18(
                                        text:
                                            '${textTitleReplace.getWordDict(dataDict[index])}\n- ${textTitleReplace.getWordDictDetail(dataDict[index])}',
                                      )
                                    : ATextTitleMedium(
                                        text:
                                            '${textTitleReplace.getWordDict(dataDict[index])}\n- ${textTitleReplace.getWordDictDetail(dataDict[index])}',
                                      ),
                                subtitle: Row(
                                  children: [
                                    widget.online || volumeHelper.showVolume
                                        ? InkWell(
                                            onTap: () async {
                                              if (!await ensureOnlineSpeechConsent(
                                                context,
                                              )) {
                                                return;
                                              }
                                              // ignore: use_build_context_synchronously
                                              LoadingDialog.show(context);
                                              String txtTitle =
                                                  '${textTitleReplace.getWordDict(dataDict[index])} - ${textTitleReplace.getWordDictDetail(dataDict[index])}';
                                              String namesave = textTitleReplace
                                                  .getWordDict(dataDict[index])
                                                  .trim()
                                                  .replaceAll(
                                                    RegExp(r'\s+'),
                                                    '',
                                                  );

                                              String filename =
                                                  'dict-$namesave';
                                              await audioPlayerManager
                                                  .playAudio(
                                                    '3',
                                                    filename,
                                                    txtTitle,
                                                  );
                                              // ignore: use_build_context_synchronously
                                              LoadingDialog.hide(context);
                                            },
                                            child: Icon(
                                              Icons.volume_up,
                                              size: isM ? 25 : 20,
                                              color: Colors.blue[300],
                                            ),
                                          )
                                        : const Text(''),
                                    widget.online || volumeHelper.showVolume
                                        ? const SizedBox(width: 10)
                                        : const SizedBox.shrink(),
                                    InkWell(
                                      onTap: () async {
                                        String txtTitle =
                                            '${textTitleReplace.getWordDict(dataDict[index])}\n- ${textTitleReplace.getWordDictDetail(dataDict[index])}';
                                        txtTitle +=
                                            ' ข้อความจากพจนานุกรม ฉบับประมวลศัพท์';
                                        await SharePlus.instance.share(
                                          ShareParams(
                                            text: txtTitle,
                                            subject:
                                                'พจนานุกรม ฉบับประมวลศัพท์',
                                          ),
                                        );
                                      },
                                      child: Icon(
                                        Icons.share,
                                        size: isM ? 21 : 16,
                                        color: Colors.blue[300],
                                      ),
                                    ),
                                    const SizedBox(width: 10),
                                    InkWell(
                                      onTap: () async {
                                        String txtTitle =
                                            '${textTitleReplace.getWordDict(dataDict[index])}\n${textTitleReplace.getWordDictDetail(dataDict[index])}';
                                        txtTitle +=
                                            ' ข้อความจากพจนานุกรม ฉบับประมวลศัพท์ รวบรวมโดย พระพรหมคุณาภรณ์ (ป.อ. ปยุตฺโต)';
                                        Clipboard.setData(
                                          ClipboardData(text: txtTitle),
                                        );
                                        _showSnackbar(
                                          context,
                                          'คัดลอกข้อมูลเรียบร้อยแล้ว',
                                        );
                                      },
                                      child: Icon(
                                        Icons.copy,
                                        size: isM ? 21 : 16,
                                        color: Colors.blue[300],
                                      ),
                                    ),
                                    const Expanded(
                                      child: SizedBox(child: Text('')),
                                    ),
                                  ],
                                ),
                                onTap: () {},
                              ),
                            ],
                          ),
                        ),
                      );
                    },
                  ),
                ),
                actions: [
                  TextButton(
                    onPressed: () {
                      Navigator.of(context).pop();
                    },
                    child: const Text('ปิด'),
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

  void _showDialogTitle(BuildContext context, bool isM) {
    showDialog(
      context: context,
      builder: (BuildContext context) {
        final textTheme = Theme.of(context).textTheme;
        return AlertDialog(
          backgroundColor: _readingBackground,
          surfaceTintColor: Colors.transparent,
          titleTextStyle: textTheme.headlineSmall?.copyWith(
            color: _readingForeground,
          ),
          contentTextStyle: textTheme.bodyMedium?.copyWith(
            color: _readingForeground,
          ),
          contentPadding: const EdgeInsets.all(5),
          title: const Text('สารบัญหัวข้อธรรม'),
          content: (numRecord == 0)
              ? SizedBox(width: double.maxFinite, child: Text(txtShowEmpty))
              : SizedBox(
                  width: double.maxFinite,
                  child: ListView.builder(
                    controller: _scrollControllerListTitle,
                    itemCount: numRecord,
                    itemBuilder: (context, index) {
                      return titleCardSub(
                        randTitle.isEmpty
                            ? triTitle
                            : randTitle[index].tripitaka91Title,
                        randTitle.isEmpty
                            ? bookBlue
                            : randTitle[index].tripitaka91BookBlue,
                        randTitle.isEmpty
                            ? bookRed
                            : randTitle[index].tripitaka91BookRed,
                        randTitle.isEmpty
                            ? bookid.toString()
                            : randTitle[index].tripitaka91Book.toString(),
                        randTitle.isEmpty
                            ? pageids
                            : randTitle[index].tripitaka91Page,
                        randTitle.isEmpty
                            ? bookLine.toString()
                            : randTitle[index].tripitaka91Line.toString(),
                        randTitle.isEmpty
                            ? "FALSE"
                            : randTitle[index].tripitaka91Mark,
                        randTitle.isEmpty
                            ? 0
                            : randTitle[index].tripitaka91Code,
                        randTitle.isEmpty ? 0 : randTitle[index].tripitaka91No,
                        isM,
                        index == _highlightedIndexCache,
                        index,
                      );
                    },
                  ),
                ),
          actions: [
            TextButton(
              style: TextButton.styleFrom(foregroundColor: _readingForeground),
              onPressed: () {
                Navigator.of(context).pop();
              },
              child: const Text('ปิด'),
            ),
          ],
        );
      },
    );
  }

  Future<void> _fetchDataDictDB(String result) async {
    // ดึงข้อมูลผู้ใช้

    // ดึงข้อมูลจาก SQLite
    List<String> newData = await dbHelper.fetchDataDict(result);

    if (newData.isNotEmpty && newData[0] != 'ไม่พบข้อมูล') {
      dataDict.clear();
      dataDict.addAll(newData);
    } else {
      // ถ้าไม่พบข้อมูล ให้แสดง Snackbar แจ้งเตือน
      // ignore: use_build_context_synchronously
      _showSnackbar(context, 'ไม่พบข้อมูลสำหรับคำค้นหา: $result');
    }
  }

  Future<void> _fetchDataDict(String result) async {
    Users? users = await getUsersList();
    String tmpUser = 'guest';
    if (users != null) {
      tmpUser = users.username;
    }

    final response = await http.post(
      Uri.parse(tURLtitleDictInPage),
      body: {'wordsearch': result, 'token': tSecretAPIKey, 'username': tmpUser},
    );

    if (response.statusCode == 200) {
      var json = response.body;
      var jsonResponse = jsonDecode(json);

      if (jsonResponse['success'] == true) {
        List<String> newData = List<String>.from(jsonResponse['message']);
        dataDict.clear();
        dataDict.addAll(newData);
      } else {
        // ignore: use_build_context_synchronously
        _showSnackbar(context, '${jsonResponse['message']}');
      }
    } else {
      // ignore: avoid_print
      print('HTTP Error: ${response.statusCode}');
    }
  }

  void _showInputDialog(
    BuildContext context,
    String initialText,
    String tripitaka91No,
    String tripitaka91Code,
  ) {
    showEditDhammaTopicDialog(
      context: context,
      initialText: initialText,
      tripitaka91No: tripitaka91No,
      tripitaka91Code: tripitaka91Code,
      onSaved: getDataTitle,
    );
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final foreground = _readingForeground;
    final background = _readingBackground;
    final sliderColor = foreground.withValues(alpha: 0.88);
    return Scaffold(
      appBar: buildAppBar(),
      body: Theme(
        data: theme.copyWith(
          scaffoldBackgroundColor: background,
          textTheme: theme.textTheme.copyWith(
            bodyMedium: theme.textTheme.bodyMedium?.copyWith(color: foreground),
            titleMedium: theme.textTheme.titleMedium?.copyWith(
              color: foreground,
            ),
            labelMedium: theme.textTheme.labelMedium?.copyWith(
              color: foreground,
            ),
          ),
          iconButtonTheme: IconButtonThemeData(
            style: IconButton.styleFrom(foregroundColor: foreground),
          ),
          sliderTheme: theme.sliderTheme.copyWith(
            activeTrackColor: sliderColor,
            inactiveTrackColor: foreground.withValues(alpha: 0.67),
            thumbColor: sliderColor,
            overlayColor: foreground.withValues(alpha: 0.12),
            valueIndicatorColor: foreground,
            valueIndicatorTextStyle: theme.textTheme.labelLarge?.copyWith(
              color: background,
            ),
          ),
        ),
        child: ResponsiveLayoutClass(
          mobileView: buildBodyMobile(),
          tabletView: buildBodyTablet(),
          desktopView: buildBody(),
        ),
      ),
    );
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final screen = _readerScreen;
    if (_previousReaderScreen != screen) {
      _previousReaderScreen = screen;
      _updateHighlightedIndexCache();
    }
  }

  AppBar buildAppBar() {
    return AppBar(
      title: ATextDiskplayMedium(text: '(เล่ม $bookid) $bookTitleTri91'),
      actions: [
        InkWell(
          onTap: () async {
            String tmpLine = '1';
            String tmpPageSub = '';
            if (pageChanged == pageids) {
              tmpLine = tribookline.toString();
              tmpPageSub = tribookpagesub;
            }
            await Clipboard.setData(
              ClipboardData(
                text:
                    '$tURLmain${widget.triBookid}-$pageChanged$tmpPageSub-$tmpLine.htm',
              ),
            );
            // ignore: use_build_context_synchronously
            _showSnackbar(context, 'คัดลอกข้อมูลเรียบร้อยแล้ว');
          },
          child: Icon(
            Icons.copy,
            size: widget.isMobile ? 25 : 18,
            color: Colors.white, // Change color as needed
          ),
        ),
        const Text('   '),
        InkWell(
          onTap: () async {
            String tmpLine = '1';
            String tmpPageSub = '';
            if (pageChanged == pageids) {
              tmpLine = tribookline.toString();
              tmpPageSub = tribookpagesub;
            }
            await SharePlus.instance.share(
              ShareParams(
                text:
                    '$tURLmain${widget.triBookid}-$pageChanged$tmpPageSub-$tmpLine.htm',
                subject: 'พระไตรปิฎก',
              ),
            );
          },
          child: Icon(
            Icons.share,
            size: widget.isMobile ? 25 : 18,
            color: Colors.white, // Change color as needed
          ),
        ),
        const Text('   '),
        Tooltip(
          message: 'เปิดในหน้าเว็บ',
          child: InkWell(
            onTap: () async {
              String tmpLine = '1';
              String tmpPageSub = '';
              if (pageChanged == pageids) {
                tmpLine = tribookline.toString();
                tmpPageSub = tribookpagesub;
              }
              await openLinkInNewTab(
                '$tURLmain${widget.triBookid}-$pageChanged$tmpPageSub-$tmpLine.htm',
              );
            },
            child: Icon(
              Icons.language,
              size: widget.isMobile ? 25 : 18,
              color: Colors.white, // Change color as needed
            ),
          ),
        ),
        const Text('   '),
        widget.online
            ? PopupMenuButton(
                icon: const Icon(color: TColors.white, Icons.edit),
                onSelected: (value) {
                  // อ่านสดจาก UserProvider แทน field users เดิม กันค่าเก่าค้าง
                  // หลัง login/logout โดยไม่ได้สร้าง widget นี้ใหม่
                  final users = context.read<UserProvider>().user;
                  if (value == 'item1') {
                    if (users != null) {
                      Navigator.push(
                        context,
                        MaterialPageRoute(
                          builder: (context) => PageViewEdit(
                            bookId: widget.triBookid,
                            pageId: pageChanged.toString(),
                            username: users.username,
                            logEdit: logEdit,
                          ),
                        ),
                      ).then((value) {
                        if (value != null && value == true) {
                          // หลังจากกลับมาจาก NextPage และค่าที่ส่งกลับมาคือ true
                          // ทำสิ่งที่คุณต้องการทำต่อได้ที่นี่
                          // print('Returned with true');
                          setState(() {
                            _getLogEdit();
                          });
                        }
                      });
                    } else {
                      // String mgr = 'กรุณาเข้าสู่ระบบก่อน';
                      chkLoginStatus(context);
                    }
                  } else if (value == 'item3') {
                    if (users != null) {
                      showDialog(
                        context: context,
                        builder: (BuildContext context) {
                          return AlertDialog(
                            contentPadding: const EdgeInsets.all(5),
                            title: const Text(
                              'ยืนยันคำที่น่าจะผิดคำที่น่าจะถูก',
                            ),
                            content: SizedBox(
                              width: double.maxFinite,
                              child: ShowCorrectSaveWithPage(
                                bookid: widget.triBookid,
                                pageid: pageChanged.toString(),
                                pagesub: tribookpagesub,
                              ),
                            ),
                            actions: [
                              TextButton(
                                onPressed: () {
                                  _getLogEdit();
                                  Navigator.of(context).pop();
                                },
                                child: const Text('ปิด'),
                              ),
                            ],
                          );
                        },
                      );
                    } else {
                      // String mgr = 'กรุณาเข้าสู่ระบบก่อน';
                      chkLoginStatus(context);
                    }
                  } else if (value == 'item2') {
                    if (users != null) {
                      showDialog(
                        context: context,
                        builder: (BuildContext context) {
                          return AlertDialog(
                            contentPadding: const EdgeInsets.all(5),
                            title: const Text('แจ้งการอ่านออกเสียง'),
                            content: EditSpeakScreen(
                              comments: 'เล่ม $bookid หน้า $pageChanged',
                            ),
                            actions: <Widget>[
                              TextButton(
                                onPressed: () {
                                  Navigator.of(context).pop();
                                },
                                child: const Text('ปิดหน้าจอ'),
                              ),
                            ],
                          );
                        },
                      );
                    } else {
                      // String mgr = 'กรุณาเข้าสู่ระบบก่อน';
                      chkLoginStatus(context);
                    }
                  }
                },
                itemBuilder: (BuildContext context) => <PopupMenuEntry>[
                  const PopupMenuItem(
                    value: 'item1',
                    child: Text('แจ้งคำผิดคำถูก'),
                  ),
                  // const PopupMenuItem(
                  //   value: 'item3',
                  //   child: Text('ยืนยันการแก้ไขคำผิดคำถูก'),
                  // ),
                  const PopupMenuItem(
                    value: 'item2',
                    child: Text('แจ้งการอ่านออกเสียง'),
                  ),
                ],
              )
            : const SizedBox.shrink(),
      ],
    );
  }

  Widget buildBodyMobile() {
    return Row(children: [pageview(true, false)]);
  }

  // ปุ่ม toggle ซ่อน/แสดงสารบัญ ระหว่างแผงสารบัญกับเนื้อหา ใช้ร่วมกันทั้ง
  // buildBodyTablet() และ buildBody() (เดิมโค้ดซ้ำกันทั้งสองที่)
  // ลากที่แถบนี้ (ระหว่างที่ยังไม่ปล่อยเมาส์) เพื่อย่อ/ขยายความกว้างแผงสารบัญได้ด้วย
  Widget _buildPanelToggle({required bool isTablet}) {
    final lineColor = _readingForeground.withValues(alpha: 0.32);
    return MouseRegion(
      cursor: _showLeftPanel
          ? SystemMouseCursors.resizeColumn
          : MouseCursor.defer,
      child: GestureDetector(
        behavior: HitTestBehavior.translucent,
        onHorizontalDragUpdate: !_showLeftPanel
            ? null
            : (details) {
                setState(() {
                  final width = _clampPanelWidth(
                    _effectivePanelWidth(isTablet) + details.delta.dx,
                  );
                  if (isTablet) {
                    _leftPanelWidthTablet = width;
                  } else {
                    _leftPanelWidthDesktop = width;
                  }
                });
              },
        onHorizontalDragEnd: !_showLeftPanel
            ? null
            : (_) => _saveLeftPanelWidth(isTablet),
        child: Container(
          width: 25,
          color: _readingBackground,
          child: Center(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                Container(width: 1, height: 100, color: lineColor),
                const SizedBox(height: 6),
                Tooltip(
                  message: _showLeftPanel ? 'ซ่อนสารบัญ' : 'แสดงสารบัญ',
                  child: Material(
                    color: TColors.primary1,
                    shape: const CircleBorder(),
                    elevation: 3,
                    child: InkWell(
                      customBorder: const CircleBorder(),
                      onTap: () async {
                        setState(() {
                          _showLeftPanel = !_showLeftPanel;
                        });
                        await _saveShowLeftPanel();
                        if (_highlightedIndexCache == -1) {
                          _scrollToSelectedIndex1();
                        }
                      },
                      child: Padding(
                        padding: const EdgeInsets.all(6),
                        child: Icon(
                          _showLeftPanel
                              ? Icons.arrow_back_ios_new
                              : Icons.arrow_forward_ios,
                          size: 14,
                          color: TColors.white,
                        ),
                      ),
                    ),
                  ),
                ),
                const SizedBox(height: 6),
                Container(width: 1, height: 100, color: lineColor),
              ],
            ),
          ),
        ),
      ),
    );
  }

  // แผงสารบัญด้านซ้าย (หัวข้อธรรมของเล่มนี้/ผลค้นหา) ใช้ชุด widget เดียวกับ
  // หน้าสารบัญเต็มจอ (show_title_list.dart) — TocSectionHeader + TocRow —
  // ให้หน้าตาเป็นมาตรฐานเดียวกันทั้งแอป ใช้ร่วมกันทั้ง buildBodyTablet()
  // และ buildBody() (เดิมโค้ดซ้ำกันทั้งสองที่ ต่างกันแค่ความกว้าง)
  Widget _buildLeftTocPanel(double width) {
    return SizedBox(
      width: width,
      child: Column(
        children: [
          const TocSectionHeader(actions: [], showRefLegend: false),
          Expanded(
            child: Container(
              color: adaptiveSurfaceColor(context),
              child: (numRecord == 0)
                  ? Center(
                      child: Padding(
                        padding: const EdgeInsets.all(24),
                        child: Column(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Icon(
                              Icons.menu_book_outlined,
                              size: 48,
                              color: tocMutedColor(context),
                            ),
                            const SizedBox(height: 12),
                            Text(
                              txtShowEmpty,
                              textAlign: TextAlign.center,
                              style: TextStyle(color: tocMutedColor(context)),
                            ),
                          ],
                        ),
                      ),
                    )
                  : ReaderTocList(
                      controller: _scrollControllerListTitle,
                      itemCount: numRecord,
                      selectedIndex: _highlightedIndexCache,
                      currentPage: pageChanged,
                      itemBuilder: (context, index) {
                        return titleCardSub(
                          randTitle.isEmpty
                              ? triTitle
                              : randTitle[index].tripitaka91Title,
                          randTitle.isEmpty
                              ? bookBlue
                              : randTitle[index].tripitaka91BookBlue,
                          randTitle.isEmpty
                              ? bookRed
                              : randTitle[index].tripitaka91BookRed,
                          randTitle.isEmpty
                              ? bookid.toString()
                              : randTitle[index].tripitaka91Book.toString(),
                          randTitle.isEmpty
                              ? pageids
                              : randTitle[index].tripitaka91Page,
                          randTitle.isEmpty
                              ? bookLine.toString()
                              : randTitle[index].tripitaka91Line.toString(),
                          randTitle.isEmpty
                              ? "FALSE"
                              : randTitle[index].tripitaka91Mark,
                          randTitle.isEmpty
                              ? 0
                              : randTitle[index].tripitaka91Code,
                          randTitle.isEmpty
                              ? 0
                              : randTitle[index].tripitaka91No,
                          false,
                          index == _highlightedIndexCache,
                          index,
                        );
                      },
                    ),
            ),
          ),
        ],
      ),
    );
  }

  Widget buildBodyTablet() {
    return Row(
      children: [
        if (_showLeftPanel) _buildLeftTocPanel(_effectivePanelWidth(true)),
        _buildPanelToggle(isTablet: true),
        pageview(false, true),
      ],
    );
  }

  double _clampPanelWidth(double width) {
    final available = MediaQuery.sizeOf(context).width - 25 - 320;
    final maximum = available.clamp(_minLeftPanelWidth, _maxLeftPanelWidth);
    return width.clamp(_minLeftPanelWidth, maximum);
  }

  // ใช้ค่าเดิมที่ผู้ใช้ลากปรับไว้ และปรับค่าเริ่มต้นตามแนวจอ/ความกว้าง
  double _effectivePanelWidth(bool isTablet) {
    final size = MediaQuery.sizeOf(context);
    final saved = isTablet ? _leftPanelWidthTablet : _leftPanelWidthDesktop;
    final double defaultWidth;
    if (isTablet) {
      defaultWidth = size.height > size.width
          ? (size.width * 0.30).clamp(200.0, 230.0)
          : (size.width * 0.30).clamp(250.0, 280.0);
    } else {
      defaultWidth = (size.width * 0.27).clamp(280.0, 340.0);
    }
    return _clampPanelWidth(saved ?? defaultWidth);
  }

  Widget buildBody() {
    // แท็บเล็ตแนวนอนบางรุ่นกว้างเกิน breakpoint ของ layout จอกว้าง
    final platform = Theme.of(context).platform;
    final tabletPanel =
        MediaQuery.sizeOf(context).shortestSide >
            ResponsiveLayoutClass.mobileMaxWidth &&
        (platform == TargetPlatform.android || platform == TargetPlatform.iOS);
    return Row(
      children: [
        if (_showLeftPanel)
          _buildLeftTocPanel(_effectivePanelWidth(tabletPanel)),
        _buildPanelToggle(isTablet: tabletPanel),
        pageview(false, false),
      ],
    );
  }

  void _showSnackbar(BuildContext context, String info) {
    final snackBar = SnackBar(
      content: Text(info),
      duration: const Duration(seconds: 1),
    );

    ScaffoldMessenger.of(context).showSnackBar(snackBar);
  }

  String arabicToThaiNumbers(String input) {
    const Map<String, String> arabicToThai = {
      '0': '๐',
      '1': '๑',
      '2': '๒',
      '3': '๓',
      '4': '๔',
      '5': '๕',
      '6': '๖',
      '7': '๗',
      '8': '๘',
      '9': '๙',
    };
    return input.split('').map((char) => arabicToThai[char] ?? char).join();
  }

  /// A line from `book_detail` should render bold (like the printed PDF's
  /// title/heading lines) if it still carries a legacy `<B>`/`<H1>`..`<H4>`
  /// tag, possibly garbled with stray characters from the old data import.
  /// `<SUP>`/`<I>` tags don't count.
  bool _isHeaderTaggedLine(String raw) {
    for (final match in RegExp(r'<[^>]*>').allMatches(raw)) {
      final core = match
          .group(0)!
          .replaceAll(RegExp(r'[^A-Za-z0-9]'), '')
          .toUpperCase();
      if (core == 'B' ||
          core == 'H1' ||
          core == 'H2' ||
          core == 'H3' ||
          core == 'H4') {
        return true;
      }
    }
    return false;
  }

  /// A line from `book_detail` should render italic if it still carries a
  /// legacy `<I>`/`<EM>` tag. Same whole-line simplification as
  /// [_isHeaderTaggedLine]: the original markup is span-level, but the tags
  /// that survive import no longer reliably bracket just the intended words,
  /// so the whole line is italicized instead of trying to re-derive a span.
  bool _isItalicTaggedLine(String raw) {
    for (final match in RegExp(r'<[^>]*>').allMatches(raw)) {
      final core = match
          .group(0)!
          .replaceAll(RegExp(r'[^A-Za-z0-9]'), '')
          .toUpperCase();
      if (core == 'I' || core == 'EM') {
        return true;
      }
    }
    return false;
  }

  Widget _reportInfoRow(String label, String value) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 2),
      child: Text.rich(
        TextSpan(
          children: [
            TextSpan(
              text: '$label: ',
              style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13),
            ),
            TextSpan(text: value),
          ],
        ),
      ),
    );
  }

  Widget _reportInfoRowPair(
    String label1,
    String value1,
    String label2,
    String value2,
  ) {
    const TextStyle labelStyle = TextStyle(
      fontWeight: FontWeight.bold,
      fontSize: 13,
    );
    return Padding(
      padding: const EdgeInsets.only(bottom: 2),
      child: Text.rich(
        TextSpan(
          children: [
            TextSpan(text: '$label1: ', style: labelStyle),
            TextSpan(
              text: '$value1    ',
              style: const TextStyle(
                color: Colors.red,
                fontWeight: FontWeight.w600,
              ),
            ),
            TextSpan(text: '$label2: ', style: labelStyle),
            TextSpan(
              text: value2,
              style: const TextStyle(
                color: Colors.green,
                fontWeight: FontWeight.w600,
              ),
            ),
          ],
        ),
      ),
    );
  }

  // ใช้ glyph fa-edit จาก Font Awesome 4.2 ตัวเดียวกับ tripitaka91.php
  Widget _typoMarkerIcon(double size, Color color) {
    return Icon(
      const IconData(0xf044, fontFamily: 'FontAwesome'),
      size: size,
      color: color,
      semanticLabel: 'ดูรายงานคำที่น่าจะผิด',
    );
  }

  Future<void> _showAnnotationDialog(
    BuildContext context,
    _WordReportInfo info,
    CorrectionPosition position,
  ) async {
    final Color statusColor;
    final String statusLabel;
    switch (info.status) {
      case _WordReportStatus.fixed:
        statusColor = Colors.green;
        statusLabel = 'แก้ไขข้อมูลเรียบร้อยแล้ว';
        break;
      case _WordReportStatus.inProgress:
        statusColor = Colors.orange;
        statusLabel = 'อยู่ในกระบวนการแก้ไขข้อมูล';
        break;
      case _WordReportStatus.pending:
        statusColor = Colors.red;
        statusLabel = 'ยังไม่มีการแก้ไข';
        break;
    }

    final isFixed = info.status == _WordReportStatus.fixed;
    final openMember = await showDialog<bool>(
      context: context,
      builder: (BuildContext context) {
        final screenSize = MediaQuery.of(context).size;
        return AlertDialog(
          backgroundColor: adaptiveSurfaceColor(context),
          titlePadding: const EdgeInsets.fromLTRB(20, 16, 20, 4),
          title: const Text(
            'รายงานคำที่น่าจะผิด',
            style: TextStyle(fontSize: 17, fontWeight: FontWeight.w600),
          ),
          content: SizedBox(
            width: (screenSize.width * 0.85).clamp(0, 450),
            child: DefaultTextStyle.merge(
              style: const TextStyle(fontSize: 13.5),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Container(
                    padding: const EdgeInsets.symmetric(
                      horizontal: 8,
                      vertical: 3,
                    ),
                    decoration: BoxDecoration(
                      color: statusColor.withValues(alpha: 0.15),
                      borderRadius: BorderRadius.circular(14),
                      border: Border.all(color: statusColor),
                    ),
                    child: Text(
                      statusLabel,
                      style: TextStyle(
                        color: statusColor,
                        fontWeight: FontWeight.bold,
                        fontSize: 12.5,
                      ),
                    ),
                  ),
                  const SizedBox(height: 10),
                  for (int i = 0; i < info.entries.length; i++) ...[
                    if (i > 0) const Divider(height: 14),
                    _reportInfoRowPair(
                      'คำที่น่าจะผิด',
                      info.entries[i].wordIncorrect,
                      'คำที่น่าจะถูก',
                      info.entries[i].wordCorrect,
                    ),
                    _reportInfoRow('แจ้งโดย', info.entries[i].reporterName),
                    // บางรายงาน (โดยเฉพาะที่คำที่น่าจะผิด/ถูกเว้นว่างหรือใส่แค่
                    // เครื่องหมาย) ผู้แจ้งเขียนคำอธิบายจริงไว้ในหมายเหตุแทน
                    // ถ้าไม่โชว์ส่วนนี้ด้วย กล่องจะดูเหมือนไม่มีข้อมูลเลย
                    if (info.entries[i].comment.trim().isNotEmpty)
                      Padding(
                        padding: const EdgeInsets.only(top: 2, bottom: 2),
                        child: Text(
                          'หมายเหตุ: ${info.entries[i].comment.trim()}',
                          style: const TextStyle(
                            fontSize: 12.5,
                            fontStyle: FontStyle.italic,
                          ),
                        ),
                      ),
                  ],
                  if (info.oldText != null && info.newText != null) ...[
                    const SizedBox(height: 10),
                    const Text(
                      'ข้อความเดิม',
                      style: TextStyle(
                        fontWeight: FontWeight.bold,
                        fontSize: 13,
                      ),
                    ),
                    SelectableText(
                      info.oldText!,
                      style: const TextStyle(
                        decoration: TextDecoration.lineThrough,
                        color: Colors.red,
                      ),
                    ),
                    const SizedBox(height: 4),
                    const Text(
                      'ข้อความที่แก้ไข',
                      style: TextStyle(
                        fontWeight: FontWeight.bold,
                        fontSize: 13,
                      ),
                    ),
                    SelectableText(
                      info.newText!,
                      style: const TextStyle(
                        color: Colors.green,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                  ],
                ],
              ),
            ),
          ),
          actions: [
            if (position.line != '0')
              TextButton(
                onPressed: () => openReviewCommunity(
                  context,
                  position.book,
                  position.page,
                  position.pageSub,
                  position.line,
                ),
                child: const Text('ประวัติและอภิปราย'),
              ),
            if (position.line != '0')
              TextButton(
                onPressed: () => Navigator.pop(context, true),
                child: Text(
                  isFixed ? 'แจ้งข้อโต้แย้งการแก้ไข' : 'ตรวจและเสนอคำแก้',
                ),
              ),
            TextButton(
              onPressed: () {
                Navigator.pop(context);
              },
              child: const Text('ปิด'),
            ),
          ],
        );
      },
    );
    if (openMember != true || !context.mounted) return;

    final member = MemberTabShow(
      indexShow: 4,
      initialDispute: isFixed ? position : null,
      initialProposal: isFixed ? null : position,
    );
    final signedIn = context.read<UserProvider>().isLoggedIn;
    await Navigator.of(context).push<void>(
      MaterialPageRoute(
        builder: (_) =>
            signedIn ? member : LoginPage(memberDestination: member),
      ),
    );
  }

  Widget titleCardSub(
    String triTitle,
    String bookBlue,
    String bookRed,
    String bookIds,
    int pageId,
    String bookLine,
    String mark,
    double noTitleCate,
    int noTitle,
    bool isMobile,
    bool isScrollTarget,
    int index,
  ) {
    String wordHilight = widget.chkSearch;
    RegExp regex = RegExp(r'\s+');
    List<String> finalList = wordHilight.split(regex);

    // เพิ่มเลขไทยเข้าไป ถ้าพบเลขอารบิกในคำ
    List<String> outputList = finalList.expand((word) {
      String thaiNumber = arabicToThaiNumbers(word);
      return (thaiNumber != word) ? [word, thaiNumber] : [word];
    }).toList();

    // ใช้ UserProvider แทน field users เดิม เพื่อให้ปุ่มแก้ไขอัปเดตทันทีหลัง login
    final users = context.watch<UserProvider>().user;

    final foreground =
        !isMobile && Theme.of(context).brightness == Brightness.dark
        ? adaptiveTextColor(context)
        : _readingForeground;
    final titleStyle = TextStyle(
      fontSize: isMobile ? 18.0 : 16.0,
      fontWeight: !isMobile && isScrollTarget ? FontWeight.w600 : null,
      color: mark == 'FALSE'
          ? foreground
          : (isMobile ? Colors.red : tocMarkedColor(context)),
    );
    final Widget titleText = SubstringHighlight(
      text: triTitle,
      terms: outputList,
      textStyle: titleStyle,
      textStyleHighlight: isMobile
          ? TextStyle(color: mark == 'FALSE' ? Colors.red : foreground)
          : titleStyle.copyWith(
              color: mark == 'FALSE' ? Colors.red : foreground,
            ),
    );
    final pageSub = textTitleReplace.getPageSubFromTitle(
      triTitle,
      bookIds,
      pageId.toString(),
    );

    final Widget title = Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Padding(
          padding: const EdgeInsets.only(top: 1),
          child: TocIndexBadge(
            number: index + 1,
            highlighted: isScrollTarget,
            compact: !isMobile,
          ),
        ),
        SizedBox(width: isMobile ? 10 : 6),
        Expanded(
          child: isMobile
              ? titleText
              : Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    titleText,
                    const SizedBox(height: 3),
                    Text(
                      'หน้า $pageId$pageSub',
                      style: TextStyle(
                        fontSize: 12,
                        color: tocMutedColor(context),
                      ),
                    ),
                  ],
                ),
        ),
      ],
    );

    final actionSize = isMobile ? 20.0 : 18.0;
    final topicUrl = '$tURLmain$bookIds-$pageId-$bookLine.htm';

    List<Widget> buildActions(Color iconColor) => [
      if (widget.online || volumeHelper.showVolume)
        TocRowAction(
          icon: Icons.volume_up_rounded,
          tooltip: 'ฟังเสียงอ่าน',
          size: actionSize + 1,
          color: iconColor,
          onTap: () async {
            if (!await ensureOnlineSpeechConsent(context)) {
              return;
            }
            // ignore: use_build_context_synchronously
            LoadingDialog.show(context);
            String txtTitle = textReplacer.replaceText(triTitle, bookBlue);
            String filename = noTitleCate.toString().replaceAll('.', '');
            filename = '$filename-$noTitle-$bookIds-$pageId-$bookLine';
            await audioPlayerManager.playAudio('1', filename, txtTitle);
            // ignore: use_build_context_synchronously
            LoadingDialog.hide(context);
          },
        ),
      TocRowAction(
        icon: Icons.copy_rounded,
        tooltip: 'คัดลอก',
        size: actionSize,
        color: iconColor,
        onTap: () {
          String txtTitle = textReplacer.replaceText(triTitle, bookBlue);
          txtTitle +=
              'สรุปเนื้อความจากพระไตรปิฎก ฉบับ มมร. เล่ม $bookIds หน้า $pageId บรรทัด $bookLine';
          Clipboard.setData(
            ClipboardData(text: '$txtTitle อ่านรายละเอียด -> $topicUrl'),
          );
          _showSnackbar(context, 'คัดลอกข้อมูลเรียบร้อยแล้ว');
        },
      ),
      TocRowAction(
        icon: Icons.share_rounded,
        tooltip: 'แชร์เป็นรูปภาพ',
        size: actionSize,
        color: iconColor,
        onTap: () {
          String txtTitle = textReplacer.replaceText(triTitle, bookBlue);
          sharedImageGenerator.generateAndShare(
            context: context,
            bookTitle: txtTitle,
            bookid: bookIds,
            pageid: pageId.toString(),
            lineid: bookLine,
            bookBlue: bookBlue,
            bookRed: bookRed,
          );
        },
      ),
      TocRowAction(
        icon: Icons.language_rounded,
        tooltip: 'เปิดในโหมดเว็บ',
        size: actionSize,
        color: iconColor,
        onTap: () => openLinkInNewTab(topicUrl),
      ),
      if (users != null)
        SizedBox(
          width: 32,
          height: 32,
          child: PopupMenuButton<String>(
            tooltip: 'เพิ่มเติม',
            padding: EdgeInsets.zero,
            iconSize: actionSize,
            icon: Icon(Icons.more_vert, color: iconColor),
            onSelected: (value) {
              switch (value) {
                case 'edit':
                  _showInputDialog(
                    context,
                    triTitle,
                    noTitle.toString(),
                    noTitleCate.toString(),
                  );
                  break;
                case 'speak':
                  showDialog(
                    context: context,
                    builder: (BuildContext context) {
                      return AlertDialog(
                        contentPadding: const EdgeInsets.all(5),
                        title: const Text('แจ้งการอ่านออกเสียง'),
                        content: EditSpeakScreen(
                          comments:
                              'เล่ม $bookIds หน้า $pageId บรรทัด $bookLine',
                        ),
                        actions: <Widget>[
                          TextButton(
                            onPressed: () => Navigator.of(context).pop(),
                            child: const Text('ปิดหน้าจอ'),
                          ),
                        ],
                      );
                    },
                  );
                  break;
              }
            },
            itemBuilder: (context) => [
              if (users.levelAccess == '1')
                const PopupMenuItem(
                  value: 'edit',
                  child: Row(
                    children: [
                      Icon(Icons.edit, size: 18),
                      SizedBox(width: 8),
                      Text('แก้ไขหัวข้อ'),
                    ],
                  ),
                ),
              const PopupMenuItem(
                value: 'speak',
                child: Row(
                  children: [
                    Icon(Icons.record_voice_over, size: 18),
                    SizedBox(width: 8),
                    Text('แจ้งการอ่านออกเสียง'),
                  ],
                ),
              ),
            ],
          ),
        ),
    ];

    final row = TocRow(
      number: index + 1,
      highlighted: isScrollTarget,
      stacked: true,
      compact: !isMobile,
      showNumber: false,
      title: title,
      actionsBuilder: buildActions,
      onTap: () {
        if (isMobile) Navigator.of(context).pop();
        setState(() {
          audioPlayerManager.stop();
          audioPlayerManagerTitle.stop();
          currentPlaylist.clear();
          tribookline = int.parse(bookLine);
          // แผงซ้ายใช้หน้าย่อยที่อ่านได้จากชื่อหัวข้อ ส่วนมือถือคงการนำทางเดิม
          tribookpagesub = isMobile ? '' : pageSub;
          pageids = pageId;
          pageChanged = pageId.toInt();
          pageController.animateToPage(
            pageChanged,
            duration: const Duration(milliseconds: 250),
            curve: Curves.bounceInOut,
          );
          _currentSliderValue = pageId.toDouble();
          triBookLineRead = tribookline;
          chkTimer2 = true;
          scrollBookSearchIndexs1 = _scrollControllerListTitle.offset;
          if (isMobile) {
            _updateHighlightedIndexCache();
          } else {
            _highlightedIndexCache = index;
          }
        });
      },
    );

    return isMobile && isScrollTarget
        ? KeyedSubtree(key: _highlightedCardKey, child: row)
        : row;
  }

  void chkLoginStatus(BuildContext context) {
    showDialog(
      context: context,
      builder: (BuildContext context) {
        final screenSize = MediaQuery.of(context).size;
        return AlertDialog(
          shape: const RoundedRectangleBorder(
            borderRadius: BorderRadius.all(Radius.circular(32.0)),
          ),
          contentPadding: const EdgeInsets.only(top: 10.0),
          backgroundColor: adaptiveSurfaceColor(context),
          title: const Text('เข้าสู่ระบบ'),
          content: SizedBox(
            width: (screenSize.width * 0.85).clamp(280, 400),
            height: (screenSize.height * 0.5).clamp(300, 380),
            child: const LoginPageDialog(),
          ),
          actions: <Widget>[
            TextButton(
              onPressed: () {
                Navigator.of(context).pop();
              },
              child: const Text('ปิดหน้าจอ'),
            ),
          ],
        );
      },
    );
    // ไม่ต้อง refresh users เองแล้ว เพราะ UserProvider ที่ login.dart อัปเดต
    // จะไหลมาอัปเดต UI ที่ watch ไว้ (buildAppBar/titleCardSub) ให้เองทันที
  }

  Widget pageview(bool isMobile, bool isTablet) {
    return Expanded(
      child: Column(
        children: [
          Container(
            // width: MediaQuery.of(context).size.width - 20.0,
            margin: const EdgeInsets.all(1.0),
            padding: const EdgeInsets.all(1.0),
            decoration: BoxDecoration(
              color: _readingBackground,
              borderRadius: BorderRadius.circular(10.0),
            ),
            child: ReaderToolbar(
              flow: _flow,
              onModeChanged: _setReadingMode,
              showLineNumbers: _showLineNumbers,
              onToggleLines: pageChanged == 0
                  ? null
                  : () => setState(() => _showLineNumbers = !_showLineNumbers),
              audio: [
                widget.online || volumeHelper.showVolume
                    ? pageChanged == 0
                          ? const Text('')
                          : IconButton(
                              tooltip: 'อ่านออกเสียง',
                              icon: const Icon(Icons.volume_up),
                              onPressed: () async {
                                if (!await ensureOnlineSpeechConsent(context)) {
                                  return;
                                }
                                if (!mounted) return;
                                if (currentPlaylist.isNotEmpty) {
                                  LoadingDialog.show(context);
                                  currentPlaylist.clear();
                                  String txtDetail = '';
                                  triBookLineRead = 1;
                                  String filename =
                                      '${widget.triBookid}-$pageids-1';
                                  if (bookTri91.isNotEmpty) {
                                    if (bookTri91[0].bookPages != pageChanged) {
                                      LoadingDialog.hide(context);
                                      _showSnackbar(
                                        context,
                                        'กรุณากดปุ่มอ่านออกเสียงอีกครั้ง',
                                      );
                                      setState(() {
                                        chkTimer2 = true;
                                      });
                                      return;
                                    }
                                    triBookLineRead = 1;
                                    filename =
                                        '${bookTri91[0].bookId}-${bookTri91[0].bookPages}$tribookpagesub-1';

                                    for (var book in bookTri91) {
                                      if (book.bookLines != 0) {
                                        if (book.bookPages == pageids) {
                                          if (book.bookLines >= tribookline) {
                                            String modifiedBookDetail = book
                                                .bookDetail
                                                .trimRight()
                                                .replaceAll('.', '');
                                            txtDetail += modifiedBookDetail;
                                            filename =
                                                '${bookTri91[0].bookId}-${bookTri91[0].bookPages}$tribookpagesub-$tribookline';
                                          }
                                        } else {
                                          String modifiedBookDetail = book
                                              .bookDetail
                                              .trimRight()
                                              .replaceAll('.', '');
                                          txtDetail += modifiedBookDetail;
                                        }
                                      }
                                    }

                                    currentPlaylist.add(txtDetail);
                                    await audioPlayerManager.playAudio(
                                      '0',
                                      filename,
                                      txtDetail,
                                    );
                                  }
                                  // ignore: use_build_context_synchronously
                                  LoadingDialog.hide(context);
                                } else {
                                  LoadingDialog.show(context);
                                  currentPlaylist.clear();
                                  String txtDetail = '';
                                  triBookLineRead = 1;
                                  String filename =
                                      '${widget.triBookid}-$pageids-1';
                                  if (bookTri91.isNotEmpty) {
                                    if (bookTri91[0].bookPages != pageChanged) {
                                      LoadingDialog.hide(context);
                                      _showSnackbar(
                                        context,
                                        'กรุณากดปุ่มอ่านออกเสียงอีกครั้ง',
                                      );
                                      setState(() {
                                        chkTimer2 = true;
                                      });
                                      return;
                                    }
                                    triBookLineRead = 1;
                                    filename =
                                        '${bookTri91[0].bookId}-${bookTri91[0].bookPages}$tribookpagesub-1';

                                    for (var book in bookTri91) {
                                      if (book.bookLines != 0) {
                                        if (book.bookPages == pageids) {
                                          if (book.bookLines >= tribookline) {
                                            String modifiedBookDetail = book
                                                .bookDetail
                                                .trimRight()
                                                .replaceAll('.', '');
                                            txtDetail += modifiedBookDetail;
                                            triBookLineRead = tribookline;
                                            filename =
                                                '${bookTri91[0].bookId}-${bookTri91[0].bookPages}$tribookpagesub-$tribookline';
                                          }
                                        } else {
                                          String modifiedBookDetail = book
                                              .bookDetail
                                              .trimRight()
                                              .replaceAll('.', '');
                                          txtDetail += modifiedBookDetail;
                                        }
                                      }
                                    }
                                    currentPlaylist.add(txtDetail);
                                    setState(() {
                                      chkTimer2 = true;
                                    });
                                    await audioPlayerManager.playAudio(
                                      '0',
                                      filename,
                                      txtDetail,
                                    );
                                  }
                                  // ignore: use_build_context_synchronously
                                  LoadingDialog.hide(context);
                                }
                              },
                            )
                    : const Text(''),
                widget.online || volumeHelper.showVolume
                    ? pageChanged == 0
                          ? const ATextLabelMedium(text: '   หน้า')
                          : const Text('')
                    : const Text(''),
                widget.online || volumeHelper.showVolume
                    ? pageChanged == 0
                          ? Stack(
                              alignment: Alignment.center,
                              children: [
                                const Positioned(
                                  bottom: 13, // ระยะห่างจากด้านล่าง
                                  child: Text(
                                    '1',
                                    style: TextStyle(fontSize: 10),
                                  ),
                                ),
                                IconButton(
                                  icon: const Icon(Icons.circle_outlined),
                                  onPressed: () async {
                                    if (!await ensureOnlineSpeechConsent(
                                      context,
                                    )) {
                                      return;
                                    }
                                    if (!mounted) return;
                                    audioPlayerManager.pause();
                                    setState(() {
                                      if (audioPlayerManager.chkStatePlay()) {
                                        audioPlayerManager.stop();
                                      }
                                    });
                                    String filename = '0-1-1';
                                    String txtDetail = 'คำนำ1';
                                    await audioPlayerManager.playAudio(
                                      '0',
                                      filename,
                                      txtDetail,
                                    );
                                  },
                                ),
                              ],
                            )
                          : const Text('')
                    : const Text(''),
                widget.online || volumeHelper.showVolume
                    ? pageChanged == 0
                          ? Stack(
                              alignment: Alignment.center,
                              children: [
                                const Positioned(
                                  bottom: 13, // ระยะห่างจากด้านล่าง
                                  child: Text(
                                    '2',
                                    style: TextStyle(fontSize: 10),
                                  ),
                                ),
                                IconButton(
                                  icon: const Icon(Icons.circle_outlined),
                                  onPressed: () async {
                                    if (!await ensureOnlineSpeechConsent(
                                      context,
                                    )) {
                                      return;
                                    }
                                    if (!mounted) return;
                                    audioPlayerManager.pause();
                                    setState(() {
                                      if (audioPlayerManager.chkStatePlay()) {
                                        audioPlayerManager.stop();
                                      }
                                    });
                                    String filename = '0-1-2';
                                    String txtDetail = 'คำนำ2';
                                    await audioPlayerManager.playAudio(
                                      '0',
                                      filename,
                                      txtDetail,
                                    );
                                  },
                                ),
                              ],
                            )
                          : const Text('')
                    : const Text(''),
                widget.online || volumeHelper.showVolume
                    ? pageChanged == 0
                          ? Stack(
                              alignment: Alignment.center,
                              children: [
                                const Positioned(
                                  bottom: 13, // ระยะห่างจากด้านล่าง
                                  child: Text(
                                    '3',
                                    style: TextStyle(fontSize: 10),
                                  ),
                                ),
                                IconButton(
                                  icon: const Icon(Icons.circle_outlined),
                                  onPressed: () async {
                                    if (!await ensureOnlineSpeechConsent(
                                      context,
                                    )) {
                                      return;
                                    }
                                    if (!mounted) return;
                                    audioPlayerManager.pause();
                                    setState(() {
                                      if (audioPlayerManager.chkStatePlay()) {
                                        audioPlayerManager.stop();
                                      }
                                    });
                                    String filename = '0-1-3';
                                    String txtDetail = 'คำนำ3';
                                    await audioPlayerManager.playAudio(
                                      '0',
                                      filename,
                                      txtDetail,
                                    );
                                  },
                                ),
                              ],
                            )
                          : const Text('')
                    : const Text(''),
                widget.online || volumeHelper.showVolume
                    ? pageChanged == 0
                          ? Stack(
                              alignment: Alignment.center,
                              children: [
                                const Positioned(
                                  bottom: 13, // ระยะห่างจากด้านล่าง
                                  child: Text(
                                    '4',
                                    style: TextStyle(fontSize: 10),
                                  ),
                                ),
                                IconButton(
                                  icon: const Icon(Icons.circle_outlined),
                                  onPressed: () async {
                                    if (!await ensureOnlineSpeechConsent(
                                      context,
                                    )) {
                                      return;
                                    }
                                    if (!mounted) return;
                                    audioPlayerManager.pause();
                                    setState(() {
                                      if (audioPlayerManager.chkStatePlay()) {
                                        audioPlayerManager.stop();
                                      }
                                    });
                                    String filename = '0-1-4';
                                    String txtDetail = 'คำนำ4';
                                    await audioPlayerManager.playAudio(
                                      '0',
                                      filename,
                                      txtDetail,
                                    );
                                  },
                                ),
                              ],
                            )
                          : const Text('')
                    : const Text(''),
                widget.online || volumeHelper.showVolume
                    ? pageChanged == 0
                          ? Stack(
                              alignment: Alignment.center,
                              children: [
                                const Positioned(
                                  bottom: 13, // ระยะห่างจากด้านล่าง
                                  child: Text(
                                    '5',
                                    style: TextStyle(fontSize: 10),
                                  ),
                                ),
                                IconButton(
                                  icon: const Icon(Icons.circle_outlined),
                                  onPressed: () async {
                                    if (!await ensureOnlineSpeechConsent(
                                      context,
                                    )) {
                                      return;
                                    }
                                    if (!mounted) return;
                                    audioPlayerManager.pause();
                                    setState(() {
                                      if (audioPlayerManager.chkStatePlay()) {
                                        audioPlayerManager.stop();
                                      }
                                    });
                                    String filename = '0-1-5';
                                    String txtDetail = 'คำนำ5';
                                    await audioPlayerManager.playAudio(
                                      '0',
                                      filename,
                                      txtDetail,
                                    );
                                  },
                                ),
                              ],
                            )
                          : const Text('')
                    : const Text(''),
                widget.online || volumeHelper.showVolume
                    ? pageChanged == 0
                          ? IconButton(
                              tooltip: 'หยุดชั่วคราว',
                              icon: const Icon(Icons.pause),
                              onPressed: () {
                                audioPlayerManager.pause();
                              },
                            )
                          : currentPlaylist.isEmpty
                          ? const Icon(Icons.stop, color: Colors.grey)
                          : IconButton(
                              tooltip: 'หยุดชั่วคราว',
                              icon: const Icon(Icons.pause),
                              onPressed: () {
                                audioPlayerManager.pause();
                              },
                            )
                    : const Text(''),
                widget.online || volumeHelper.showVolume
                    ? PopupMenuButton<double>(
                        tooltip: 'ความเร็วเสียงอ่าน',
                        initialValue: _playbackSpeed,
                        onSelected: (value) {
                          setState(() {
                            _playbackSpeed = value;
                          });
                          audioPlayerManager.setSpeed(value);
                          _savePlaybackSpeed();
                        },
                        itemBuilder: (context) => const [
                          PopupMenuItem(value: 0.5, child: Text('0.5x')),
                          PopupMenuItem(value: 0.6, child: Text('0.6x')),
                          PopupMenuItem(value: 0.75, child: Text('0.75x')),
                          PopupMenuItem(value: 0.85, child: Text('0.85x')),
                          PopupMenuItem(value: 0.9, child: Text('0.9x')),
                          PopupMenuItem(value: 1.0, child: Text('1.0x')),
                          PopupMenuItem(value: 1.25, child: Text('1.25x')),
                          PopupMenuItem(value: 1.5, child: Text('1.5x')),
                          PopupMenuItem(value: 1.75, child: Text('1.75x')),
                          PopupMenuItem(value: 2.0, child: Text('2.0x')),
                        ],
                        child: SizedBox(
                          width: isMobile ? 52 : null,
                          height: 44,
                          child: FittedBox(
                            fit: BoxFit.scaleDown,
                            child: Padding(
                              padding: const EdgeInsets.symmetric(
                                horizontal: 6.0,
                              ),
                              child: Text(
                                '${_playbackSpeed.toStringAsFixed(2).replaceFirst(RegExp(r'0$'), '')}x',
                                style: TextStyle(
                                  color: _readingForeground,
                                  fontWeight: FontWeight.bold,
                                ),
                              ),
                            ),
                          ),
                        ),
                      )
                    : const Text(''),
              ],
              actions: [
                IconButton(
                  icon: const Icon(Icons.visibility),
                  tooltip: 'เปลี่ยนสีพื้น',
                  onPressed: () async {
                    final selectedIndex = await showAlertDialog(context);
                    if (selectedIndex != null) {
                      await _setColour(selectedIndex);
                      // showAlertDialog already pops itself (via its own
                      // Navigator.pop(index) when an option is tapped), so
                      // popping again here was closing this reading page
                      // instead of the dialog — then the SnackBar call
                      // below crashed with "deactivated widget" on the
                      // now-popped page.
                      if (!mounted) return;
                      ScaffoldMessenger.of(context).showSnackBar(
                        const SnackBar(content: Text('เปลี่ยนสีพื้นหลังแล้ว')),
                      );
                    }
                  },
                ),
                if (pageChanged != 0 && isMobile)
                  IconButton(
                    icon: const Icon(Icons.toc_rounded),
                    tooltip: 'สารบัญหัวข้อธรรม',
                    onPressed: () {
                      _showDialogTitle(context, true);
                      _scrollToSelectedIndex1();
                    },
                  ),
                if (pageChanged != 0)
                  ReaderDictionaryButton(
                    compact: isMobile,
                    onPressed: () async {
                      if (bookTri91.isNotEmpty) {
                        // print(
                        //     'bookPageds ${bookTri91[0].bookPages} pageChanged : $pageChanged');
                        if (bookTri91[0].bookPages != pageChanged) {
                          // LoadingDialog.hide(context);
                          _showSnackbar(
                            context,
                            'กรุณากดปุ่มพจนานุกรมอีกครั้ง',
                          );
                          setState(() {});
                          return;
                        }

                        String dictTmp = '';
                        for (var book in bookTri91) {
                          dictTmp += '${book.bookDict!},';
                        }

                        if (dictTmp.isNotEmpty) {
                          dictTmp = dictTmp.substring(0, dictTmp.length - 1);
                          uniqueItems = removeDuplicatesAndDash(dictTmp);
                          uniqueItems.sort(
                            (a, b) => a.length.compareTo(b.length),
                          );

                          String result = uniqueItems.join(',');

                          _showDialogDict(context, result, isMobile);
                        } else {
                          _showSnackbar(context, 'ไม่พบข้อมูลคำศัพท์');
                        }
                      }
                    },
                  ),
              ],
            ),
          ),
          Expanded(
            child: Container(
              width: MediaQuery.of(context).size.width - 20.0,
              margin: const EdgeInsets.all(1.0),
              padding: const EdgeInsets.all(1.0),
              decoration: BoxDecoration(
                color: _readingBackground,
                border: Border.all(
                  color: _readingForeground.withValues(alpha: 0.42),
                ),
                borderRadius: BorderRadius.circular(10.0),
              ),
              // child: showPageView(bookid.toString()),
              child: numPageAll == 1
                  ? const Center(child: CircularProgressIndicator())
                  : PageView.builder(
                      // scrollDirection: Axis.vertical,
                      pageSnapping: true,
                      clipBehavior: Clip.none,
                      physics: const BouncingScrollPhysics(),
                      controller: pageController,
                      itemCount: numPageAll + 1,
                      onPageChanged: (index) {
                        setState(() {
                          audioPlayerManagerTitle.stop();
                          audioPlayerManager.stop();
                          currentPlaylist.clear();
                          pageChanged = index;
                          _currentSliderValue = index + 1;
                          if (!isMobile) _updateHighlightedIndexCache();
                        });
                      },
                      itemBuilder: (context, index) {
                        return Container(
                          child: showPage(
                            index.toString(),
                            tribookline,
                            isMobile,
                            isTablet,
                          ),
                        );
                      },
                    ),
            ),
          ),
          Row(
            children: [
              IconButton(
                icon: const Icon(Icons.arrow_back),
                onPressed: () {
                  if (pageChanged > 0) {
                    audioPlayerManager.stop();
                    audioPlayerManagerTitle.stop();
                    currentPlaylist.clear();
                    pageController.animateToPage(
                      --pageChanged,
                      duration: const Duration(milliseconds: 250),
                      curve: Curves.bounceInOut,
                    );
                  }
                },
              ),
              Expanded(
                child: Slider(
                  value: _currentSliderValue,
                  min: 0,
                  max: numPageAll + 1,
                  divisions: numPageAll + 1,
                  label: _currentSliderValue.round() == 0
                      ? 'คำนำ'
                      : _currentSliderValue
                            .round()
                            .toString(), // แสดง 'คำนำ' ถ้าเป็นหน้า 0
                  onChanged: (double value) {
                    setState(() {
                      audioPlayerManager.stop();
                      audioPlayerManagerTitle.stop();
                      currentPlaylist.clear();
                      if (value > numPageAll) {
                        value--;
                      }
                      pageChanged = value.toInt();
                      pageController.animateToPage(
                        value.toInt(),
                        duration: const Duration(milliseconds: 250),
                        curve: Curves.bounceInOut,
                      );
                      _currentSliderValue = value;
                    });
                  },
                ),
              ),
              IconButton(
                icon: const Icon(Icons.arrow_forward),
                onPressed: () {
                  //print('pageChanged:$pageChanged numPageAll$numPageAll');
                  if (pageChanged < (numPageAll)) {
                    audioPlayerManager.stop();
                    audioPlayerManagerTitle.stop();
                    currentPlaylist.clear();
                    pageController.animateToPage(
                      ++pageChanged,
                      duration: const Duration(milliseconds: 250),
                      curve: Curves.bounceInOut,
                    );
                  }
                },
              ),
              IconButton(
                onPressed: () {
                  setState(() {
                    _fontSize < 15 ? _fontSize = 15 : _fontSize -= 2;
                    _saveFontSize();
                  });
                },
                icon: const Icon(Icons.zoom_out), // หรือ Icons.remove
                tooltip: 'ลดขนาดตัวอักษร',
              ),
              IconButton(
                onPressed: () {
                  setState(() {
                    _fontSize > 60 ? _fontSize = 60 : _fontSize += 2;
                    _saveFontSize();
                  });
                },
                icon: const Icon(Icons.zoom_in), // หรือ Icons.add
                tooltip: 'ขยายตัวอักษร',
              ),
              Container(
                padding: const EdgeInsets.all(8.0),
                child: ATextTitleMedium(
                  text: 'หน้า ${pageChanged.toString()}/$numPageAll',
                ),
              ),
            ],
          ),
          SizedBox(height: 10),
        ],
      ),
    );
  }

  Widget showPage(String pageShow, int triLine, bool isMobile, bool isTablet) {
    if (loadFirst) {
      _getLogEdit();
      loadFirst = false;
    }

    return ReaderPageLoader<List<BookTri91>?>(
      key: ValueKey((widget.triBookid, pageShow, widget.online)),
      load: () => widget.online
          ? RemoteServiceBookTri91().getBookTri91(
              widget.triBookid.toString(),
              pageShow,
              tSecretAPIKey,
            )
          : dbHelper.getBookTri91(widget.triBookid, pageShow),
      builder: (context, snapshot) {
        if (snapshot.connectionState == ConnectionState.waiting) {
          return const Center(child: CircularProgressIndicator());
        } else if (snapshot.hasError) {
          return Center(
            child: ATextTitleMedium(text: 'Error: ${snapshot.error}'),
          );
        } else if (!snapshot.hasData || snapshot.data!.isEmpty) {
          if (int.parse(pageShow) == 0) {
            List<dynamic> bookList = json.decode(jsonBookString);
            if (_flow) {
              final intro = ReaderParagraphs();
              final style = TextStyle(
                fontFamily: 'THSarabunNew',
                fontSize: _fontSize,
                color: _readingForeground,
                height: 1.45,
              );
              for (final row in bookList) {
                final raw = normalizeReaderFootnotes(
                  normalizeReaderTabs(row['book_detail'].toString()),
                );
                final line = raw == 'LineNull'
                    ? ''
                    : raw.replaceAll(RegExp(r'<[^>]*>'), '');
                final sourceLine = line.replaceAll('\t', readerTabSpaces);
                final heading =
                    _isHeaderTaggedLine(raw) ||
                    ReaderParagraphs.isHeading(sourceLine);
                final spans = <InlineSpan>[];
                appendReaderText(
                  spans,
                  readerDisplayText(line, flow: true, isSmallScreen: isMobile),
                  heading ? style.copyWith(fontWeight: FontWeight.bold) : style,
                  null,
                  null,
                );
                intro.add(sourceLine, spans, heading: heading);
              }
              return SingleChildScrollView(
                controller: _scrollController,
                padding: const EdgeInsets.symmetric(horizontal: 16),
                child: Center(
                  child: ConstrainedBox(
                    constraints: const BoxConstraints(maxWidth: 700),
                    child: intro.build(style),
                  ),
                ),
              );
            }
            String htmlContent, snapText;
            htmlContent = """
<body>
<span style='font-weight:800;'></span>
""";

            for (int i = 0; i < bookList.length; i++) {
              snapText = normalizeReaderTabs(
                bookList[i]['book_detail'].toString().replaceAll(
                  'LineNull',
                  '&nbsp;',
                ),
              );
              snapText = snapText.replaceAll('     ', '&nbsp;');
              snapText = snapText.replaceAll('    ', '&nbsp;');
              snapText = snapText.replaceAll('   ', '&nbsp;');
              snapText = snapText.replaceAll('  ', '&nbsp;');
              snapText = snapText.replaceAll(' ', '&nbsp;');
              snapText = snapText.replaceAll(
                '\t',
                '&nbsp;' * readerTabSpaces.length,
              );
              snapText = snapText.replaceAll('<  /B>', '');
              snapText = snapText.replaceAll('<  /SUP>', '');
              snapText = snapText.replaceAll('<  /SUP>', '');
              snapText = snapText.replaceAll('<  /H1>', '');
              snapText = snapText.replaceAll('<  /H2>', '');
              snapText = snapText.replaceAll('< /B>', '');
              snapText = snapText.replaceAll('< /H1>', '');
              snapText = snapText.replaceAll('< /H2>', '');
              snapText = snapText.replaceAll('<ฺฺB>', '');
              snapText = snapText.replaceAll('<ฺฺ/B>', '');
              snapText = snapText.replaceAll('</็H2>', '');
              snapText = snapText.replaceAll('<H/1>', '');
              snapText = snapText.replaceAll('</H2 >', '');
              snapText = snapText.replaceAll('</3 1>', '');
              snapText = snapText.replaceAll('</SUP', '');
              snapText = snapText.replaceAll('/SUP>', '');
              snapText = snapText.replaceAll('SUP>', '');
              snapText = snapText.replaceAll('</H >', '');
              snapText = snapText.replaceAll('/B>', '');
              snapText = snapText.replaceAll('</H4', '');
              snapText = snapText.replaceAll('</H3', '');
              snapText = snapText.replaceAll('</H2', '');
              snapText = snapText.replaceAll('</H1', '');
              snapText = snapText.replaceAll('</I', '');
              snapText = snapText.replaceAll('</B', '');
              snapText = snapText.replaceAll('H1>', '');
              snapText = snapText.replaceAll('B>', '');
              snapText = snapText.replaceAll('</', '');
              snapText = snapText.replaceAll('<', '');
              snapText = snapText.replaceAll('>', '');

              htmlContent = """$htmlContent<p>$snapText</p>
""";
            }

            htmlContent = """$htmlContent</body>
""";

            // or use HTML.toRichText()
            final TextSpan textSpan = HTML.toTextSpan(
              context,
              htmlContent,
              linksCallback: (dynamic link) {},
              // as name suggests, optionally set the default text style
              defaultTextStyle: TextStyle(
                letterSpacing: 0.4,
                color: _readingForeground,
                decoration: TextDecoration.none,
                fontFamily: "THSarabunNew",
                fontSize: 28,
              ),
              overrideStyle: <String, TextStyle>{
                'span': isMobile
                    ? const TextStyle(fontSize: 28)
                    : const TextStyle(fontSize: 26),
                'p': isMobile
                    ? const TextStyle(fontSize: 28)
                    : const TextStyle(fontSize: 26),
                'b': TextStyle(fontWeight: FontWeight.w500),
                'strong': TextStyle(fontWeight: FontWeight.w500),
                'a': const TextStyle(
                  fontSize: 26,
                  color: Color(0XFFd58512),
                  letterSpacing: 0,
                  decoration: TextDecoration.none,
                ),
                // specify any tag not just the supported ones,
                // and apply TextStyles to them and/override them
              },
            );

            return SizedBox(
              width: double.infinity,
              child: SingleChildScrollView(
                controller: _scrollController,
                child: SelectableText.rich(
                  textSpan,
                  textAlign: TextAlign.center,
                  style: const TextStyle(height: 0.1),
                ),
              ),
            );
          } else {
            return const Center(
              child: ATextTitleMedium(
                text: 'No data found',
              ), // เพิ่มข้อความเมื่อไม่มีข้อมูล
            );
          }
        } else {
          // ใช้ snapshot.data! ที่ไม่เป็น null ได้อย่างปลอดภัย
          bookTri91 = snapshot.data!; // ใช้ ! เพราะมีการตรวจสอบแล้ว
          int targetPage = int.parse(pageShow);

          List<Logedit> result = logEdit
              .where((log) => log.tripitaka91Page == targetPage)
              .toList();

          String title = bookTitleTri91;
          String page = pageShow;
          int triPage = int.parse(pageShow);

          final TextStyle baseStyle = TextStyle(
            letterSpacing: 0.4,
            color: _readingForeground,
            fontFamily: "THSarabunNew",
            fontSize: _fontSize,
            // ให้ระยะห่างบรรทัดชิดเท่ากับฝั่งเว็บ (tri91_process_test.php ใช้
            // line-height:1.35) เพราะค่า default (ไม่กำหนด height) ของฟอนต์นี้ใน
            // Flutter ห่างกว่าที่เบราว์เซอร์แสดงผลด้วยฟอนต์เดียวกันค่อนข้างมาก
            height: _flow ? 1.45 : 1.35,
          );

          for (final r in _lineRecognizers) {
            r.dispose();
          }
          _lineRecognizers.clear();

          final List<InlineSpan> pageSpans = [];
          final paragraphs = ReaderParagraphs();

          // จอเล็ก (มือถือ) เท่านั้นที่ย่อช่องว่างซ้ำให้แคบลง จอใหญ่ (แท็บเล็ต/
          // เดสก์ท็อป) แสดงช่องว่างตามต้นฉบับเหมือนเดิม เพราะไม่ต้องตัดขึ้น
          // บรรทัดใหม่บ่อยอยู่แล้ว
          final bool isSmallScreen = isMobile;

          if (triPage != 0) {
            // ขยับหัวข้อไปทางขวาเพิ่มตามหมวด ตามที่ผู้ใช้ขอ เพราะหัวข้อบางหมวด
            // สั้นกว่าหมวดอื่นจนดูเยื้องซ้าย: พระวินัยปิฎก (เล่ม 1-10) และ
            // พระอภิธรรมปิฎก (เล่ม 75-91) ขยับ 10 เคาะ, พระสุตตันตปิฎก
            // (เล่ม 11-74) ขยับ 8 เคาะ
            final bool isVinayaPitaka = bookid >= 1 && bookid <= 10;
            final bool isSuttantaPitaka = bookid >= 11 && bookid <= 74;
            final bool isAbhidhammaPitaka = bookid >= 75 && bookid <= 91;
            // ใช้เฉพาะจอ Tablet/Desktop เท่านั้น ตัดออกบนมือถือ
            final int headerIndent = isSmallScreen
                ? 0
                : (isVinayaPitaka || isAbhidhammaPitaka)
                ? 10
                : isSuttantaPitaka
                ? 8
                : 0;
            // ใช้ WidgetSpan ความกว้างคงที่แทนการเคาะช่องว่างซ้ำ เพราะฟอนต์ตัวนี้
            // เป็น proportional font ความกว้างของอักขระเว้นวรรคไม่คงที่ตาม
            // fontSize/text scale ของอุปกรณ์ ทำให้การเยื้องคลาดเคลื่อนได้
            if (!_flow && headerIndent > 0) {
              pageSpans.add(
                WidgetSpan(
                  child: SizedBox(width: headerIndent * _fontSize * 0.25),
                ),
              );
            }
            pageSpans.add(
              TextSpan(
                text: _flow
                    ? '$title หน้าที่ $page'
                    : ' $title หน้าที่ $page\n',
                style: baseStyle.copyWith(fontWeight: FontWeight.w800),
              ),
            );
            if (_flow) {
              paragraphs.add(title, pageSpans, heading: true);
              pageSpans.clear();
            }
          }

          for (int i = 0; i < snapshot.data!.length; i++) {
            final String rawLine = snapshot.data![i].bookDetail.toString();
            final bool headerLine = _isHeaderTaggedLine(rawLine);
            final bool italicLine = _isItalicTaggedLine(rawLine);

            // ลบแท็กเก่า/ที่เพี้ยนออก แต่ไม่แตะช่องว่าง
            // (Text ของ Flutter ไม่ยุบช่องว่างซ้ำแบบ HTML อยู่แล้ว จึงคงการเคาะวรรค/ย่อหน้าตามต้นฉบับได้)
            String snapText = cleanReaderText(rawLine);

            // ต้นฉบับเว้นวรรคคั่นคำ/ย่อหน้าด้วยช่องว่างหลายตัว (3-8 ตัว) ซึ่งกว้าง
            // เกินไปเมื่อแสดงด้วยฟอนต์สัดส่วนบนจอแคบ ย่อให้เหลือ 2 ตัวเสมอ
            // (ยังเว้นกว้างกว่าช่องว่างปกติ พอสังเกตเห็นย่อหน้า/จุดคั่นได้)
            // จอใหญ่ไม่ต้องย่อ เพราะแสดงผลปกติดีอยู่แล้ว
            final sourceLine = snapText.replaceAll('\t', readerTabSpaces);
            snapText = readerDisplayText(
              snapText,
              flow: _flow,
              isSmallScreen: isSmallScreen,
            );

            // หมายเหตุ: โทเค็นเชิงอรรถ supNNNsup ยังคงอยู่ใน snapText เพื่อให้
            // appendReaderText ด้านล่างแปลงเป็นตัวเลขยกขึ้นจริงทีหลัง

            final bool isTriLineMatch =
                snapshot.data?[i].bookLines == (triLine) &&
                snapshot.data?[i].bookPagesSub == tribookpagesub;
            final bool isSavedPageView = int.parse(pageShow) == pageids;
            final bool applyCurrentLineBg = isSavedPageView && isTriLineMatch;

            String wordHilight = widget.chkSearch;
            RegExp regex = RegExp(r'\s+');
            List<String> finalList = wordHilight.split(regex);

            // เพิ่มเลขไทยเข้าไป ถ้าพบเลขอารบิกในคำ
            List<String> findWord = finalList
                .expand((word) {
                  String thaiNumber = arabicToThaiNumbers(word);
                  return (thaiNumber != word) ? [word, thaiNumber] : [word];
                })
                .where((w) => w.isNotEmpty)
                .toList();

            Color? highlightColor;
            if (findWord.isNotEmpty && triLine > 0) {
              if (isTriLineMatch) {
                highlightColor = isSavedPageView ? Colors.black : Colors.red;
              } else {
                highlightColor = Colors.red;
              }
            }

            // ตำแหน่งตัวหนา/เอียงจริงจากต้นฉบับ Docx (เทียบทั้ง 91 เล่มไว้แล้ว)
            // มีความแม่นยำกว่า heuristic เดิมมาก (จับได้ทั้งคำเน้นกลางประโยค ไม่
            // ใช่แค่บรรทัดหัวข้อ) — ใช้แทน heuristic เดิมเฉพาะบรรทัดที่มีข้อมูล
            // นี้จริง บรรทัดที่ยังไม่มี (DB เก่า/ยังไม่ sync) ตกไปใช้ heuristic
            // เดิมตามปกติ ไม่กระทบอะไร
            final lineRow = bookTri91[i];
            final boldPairs = _parseRangeTextPairs(
              lineRow.bookBoldRanges,
              lineRow.bookBoldText,
            );
            final italicPairs = _parseRangeTextPairs(
              lineRow.bookItalicRanges,
              lineRow.bookItalicText,
            );
            final hasBoldRangeData = boldPairs.isNotEmpty;
            final hasItalicRangeData = italicPairs.isNotEmpty;

            TextStyle lineStyle = baseStyle;
            if (!hasBoldRangeData) {
              if (_flow &&
                  (headerLine || ReaderParagraphs.isHeading(sourceLine))) {
                lineStyle = lineStyle.copyWith(fontWeight: FontWeight.bold);
              } else if (headerLine) {
                lineStyle = lineStyle.copyWith(fontWeight: FontWeight.w500);
              }
            }
            if (!hasItalicRangeData && italicLine) {
              lineStyle = lineStyle.copyWith(fontStyle: FontStyle.italic);
            }
            if (applyCurrentLineBg) {
              lineStyle = lineStyle.copyWith(
                backgroundColor: const Color(0xFFd58512),
                color: Colors.white,
              );
            }

            final List<_WordReportEntry> reportEntries = [];
            int chkComfirm = 2;
            int chkSuscess = 2;
            bool chkLogShow = false;
            String lineOld = '';
            String lineNew = '';
            for (Logedit log in result) {
              if (log.tripitaka91Line == snapshot.data?[i].bookLines &&
                  log.tripitaka91PageSub == snapshot.data?[i].bookPagesSub) {
                String nameid = log.firstNameid;
                if (chkSuscess != 1) {
                  lineOld = log.bookDetailOld;
                  lineNew = log.bookDetailNew;
                  chkSuscess = log.bookSuscess;
                }

                DateTime dateAdd = log.tripitaka91Dateadd;
                DateTime targetDate1 = DateTime(2023, 11, 13); // วันที่เริ่มบวช
                // บวชถึงวันที่ 29 ส.ค. 2026 (รวมวันนั้นด้วย) จึงใช้ 30 ส.ค. เป็น
                // ขอบเขตบน (isBefore แบบ exclusive) — ตรงกับ tri91_process.php
                // บนเว็บไซต์หลังแก้ไขให้ตรงกัน
                DateTime targetDate2 = DateTime(2026, 8, 30);
                if (log.tripitaka91User == 'Rotor206') {
                  if (dateAdd.isBefore(targetDate1)) {
                    nameid = 'นาย';
                  } else if (dateAdd.isBefore(targetDate2)) {
                    nameid = 'พระ';
                  } else {
                    nameid = 'นาย';
                  }
                }

                reportEntries.add(
                  _WordReportEntry(
                    wordIncorrect: log.tripitaka91Wordincorrect,
                    wordCorrect: log.tripitaka91Wordcorrect,
                    reporterName: '$nameid${log.firstName} ${log.lastName}',
                    comment: log.tripitaka91Wordcorrectcomment,
                  ),
                );
                chkComfirm = log.bookConfirm;
                chkLogShow = true;
              }
            }

            _WordReportInfo? reportInfo;
            if (chkLogShow) {
              if (chkSuscess == 1) {
                reportInfo = _WordReportInfo(
                  status: _WordReportStatus.fixed,
                  entries: reportEntries,
                  oldText: lineOld,
                  newText: lineNew,
                );
              } else if (chkComfirm == 0) {
                reportInfo = _WordReportInfo(
                  status: _WordReportStatus.pending,
                  entries: reportEntries,
                );
              } else {
                reportInfo = _WordReportInfo(
                  status: _WordReportStatus.inProgress,
                  entries: reportEntries,
                  oldText: lineOld.replaceAll('"', ''),
                  newText: lineNew.replaceAll('"', ''),
                );
              }
            }

            if (reportInfo != null) {
              final info = reportInfo;
              final row = bookTri91[i];
              final position = (
                book: row.bookId.toString(),
                page: row.bookPages.toString(),
                pageSub: row.bookPagesSub,
                line: row.bookLines.toString(),
              );
              // สีไอคอนดินสอตามสถานะ: ยังไม่แก้ไข = น้ำเงิน,
              // กำลังดำเนินการแก้ไข = ส้ม, แก้ไขแล้ว = เขียว
              // (ไอคอนดินสอแทนข้อความ "[*]" เดิม ให้ตรงกับไอคอน fa-edit
              // ที่ใช้ความหมายเดียวกันบนหน้าเว็บ)
              final Color markerColor;
              switch (info.status) {
                case _WordReportStatus.fixed:
                  markerColor = const Color(0xFF008000);
                  break;
                case _WordReportStatus.inProgress:
                  markerColor = const Color(0xFFFFA500);
                  break;
                case _WordReportStatus.pending:
                  markerColor = const Color(0xFF0D47A1);
                  break;
              }
              pageSpans.add(
                WidgetSpan(
                  alignment: PlaceholderAlignment.middle,
                  child: SelectionContainer.disabled(
                    child: GestureDetector(
                      behavior: HitTestBehavior.opaque,
                      onTap: () => _showAnnotationDialog(context, info, position),
                      child: _typoMarkerIcon(_fontSize, markerColor),
                    ),
                  ),
                ),
              );
              pageSpans.add(TextSpan(text: ' ', style: lineStyle));
            } else if (!isMobile) {
              // จองพื้นที่ไว้เท่ากับไอคอนดินสอ (สีโปร่งใส) ในบรรทัดที่ไม่มี
              // รายงานคำผิด เพื่อให้ข้อความทุกบรรทัดเริ่มต้นที่ตำแหน่งเดียวกัน
              // เสมอ ไม่ขยับไปมาตามว่าบรรทัดนั้นมีไอคอนแสดงจริงหรือไม่ — เฉพาะ
              // จอกว้าง (แท็บเล็ต/เดสก์ท็อป) ที่แต่ละบรรทัดฐานข้อมูลคือบรรทัด
              // แสดงผลจริง 1 บรรทัด การจองพื้นที่คงที่จึงมีประโยชน์ บนมือถือ
              // (โหมดอ่านสบายไหลต่อกันเป็นย่อหน้า) การจองพื้นที่ทุกบรรทัดฐาน
              // ข้อมูลจะกลายเป็นช่องว่างแปลกๆ กลางย่อหน้า จึงตัดออกไปเลย
              pageSpans.add(
                WidgetSpan(
                  alignment: PlaceholderAlignment.middle,
                  child: SizedBox(width: _fontSize, height: _fontSize),
                ),
              );
              pageSpans.add(TextSpan(text: ' ', style: lineStyle));
            }

            if (_showLineNumbers && snapText.isNotEmpty) {
              final row = bookTri91[i];
              final historyTap = TapGestureRecognizer()
                ..onTap = () => openReviewCommunity(
                  context,
                  row.bookId.toString(),
                  row.bookPages.toString(),
                  row.bookPagesSub,
                  row.bookLines.toString(),
                );
              _lineRecognizers.add(historyTap);
              pageSpans.add(
                TextSpan(
                  recognizer: historyTap,
                  text: '${bookTri91[i].bookLines} ',
                  style: baseStyle.copyWith(
                    fontSize: _fontSize * .65,
                    fontWeight: FontWeight.bold,
                  ),
                ),
              );
            }
            final search = highlightColor == null
                ? null
                : RegExp(findWord.map(RegExp.escape).join('|'));
            if (_flow) {
              final number = ReaderParagraphs.number.stringMatch(snapText);
              if (number != null) {
                appendReaderText(
                  pageSpans,
                  number,
                  lineStyle.copyWith(fontWeight: FontWeight.bold),
                  search,
                  highlightColor,
                );
                snapText = snapText.substring(number.length);
              }
            }
            if (hasBoldRangeData || hasItalicRangeData) {
              final ordered = <ReaderStyleRange>[
                    for (final p in boldPairs)
                      (start: p.start, text: p.text, bold: true, italic: false),
                    for (final p in italicPairs)
                      (start: p.start, text: p.text, bold: false, italic: true),
                  ]..sort((a, b) => a.start.compareTo(b.start));

              appendStyledReaderText(
                pageSpans,
                rawLine: rawLine,
                text: snapText,
                ordered: ordered,
                style: lineStyle,
                search: search,
                highlight: highlightColor,
                flow: _flow,
                isSmallScreen: isSmallScreen,
              );
            } else {
              appendReaderText(
                pageSpans,
                snapText,
                lineStyle,
                search,
                highlightColor,
              );
            }

            if (_flow) {
              paragraphs.add(
                sourceLine,
                pageSpans,
                heading: headerLine,
                forceLeftAlign: reportInfo != null,
              );
              pageSpans.clear();
            } else {
              pageSpans.add(TextSpan(text: '\n', style: lineStyle));
            }
          }

          if (chkTimer) {
            _timer = Timer(const Duration(seconds: 1), _onTimerFinished);
            chkTimer = false;
          } else if (chkTimer2) {
            _timer = Timer(const Duration(seconds: 1), _onTimerFinished2);
            chkTimer2 = false;
          }
          return LayoutBuilder(
            builder: (context, constraints) {
              // จำกัดความกว้างเพื่อให้บรรทัดยาวและเชิงอรรถตัดตามพื้นที่อ่าน
              final double contentWidth = constraints.maxWidth > 700
                  ? 700
                  : constraints.maxWidth;
              final double horizontalPadding = _flow
                  ? 16
                  : isTablet
                  ? (contentWidth * 0.05).clamp(12.0, 28.0)
                  : 12.0;
              return SingleChildScrollView(
                controller: _scrollController,
                child: Center(
                  child: SizedBox(
                    width: contentWidth,
                    child: Padding(
                      padding: EdgeInsets.symmetric(
                        horizontal: horizontalPadding,
                      ),
                      child: _flow
                          ? paragraphs.build(baseStyle)
                          : ReaderPageText(
                              spans: pageSpans,
                              isSmallScreen: isSmallScreen,
                            ),
                    ),
                  ),
                ),
              );
            },
          );
        }
      },
    );
  }
}

/// Parses a `[[start,end], ...]` JSON column alongside its parallel
/// `["text", ...]` column into an ordered `(start, text)` list. Either column
/// being null/malformed (older synced rows, legacy DB not yet migrated)
/// yields an empty list rather than throwing.
List<({int start, String text})> _parseRangeTextPairs(
  String? rangesJson,
  String? textsJson,
) {
  if (rangesJson == null || textsJson == null) return const [];
  try {
    final ranges = jsonDecode(rangesJson) as List;
    final texts = jsonDecode(textsJson) as List;
    final out = <({int start, String text})>[];
    for (var k = 0; k < ranges.length && k < texts.length; k++) {
      final range = ranges[k] as List;
      out.add((start: range[0] as int, text: texts[k] as String));
    }
    return out;
  } catch (_) {
    return const [];
  }
}

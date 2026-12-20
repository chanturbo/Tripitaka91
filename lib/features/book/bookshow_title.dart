import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter/scheduler.dart';
import 'package:flutter/services.dart';
import 'package:http/http.dart' as http;

import 'package:share_plus/share_plus.dart';
import 'package:tripitaka91/utils/api_connect/remote_service.dart';
import 'package:tripitaka91/utils/constants/api_constants.dart';
import 'package:tripitaka91/utils/constants/colors.dart';
import 'package:tripitaka91/utils/db_helper/db_helper.dart';
import 'package:tripitaka91/utils/img_service/shared_image_generator.dart';
import 'package:tripitaka91/utils/launch_url/launch_url.dart';
import 'package:tripitaka91/utils/models/last_book_access.dart';
import 'package:tripitaka91/utils/models/rand_title.dart';
import 'package:tripitaka91/utils/models/tri91_bookall.dart';
import 'package:tripitaka91/utils/models/users.dart';
import 'package:tripitaka91/utils/pdf_export/export_title_list_pdf.dart';
import 'package:tripitaka91/utils/pdf_export/fetch_all_paginated.dart';
import 'package:tripitaka91/utils/play_audio/audio_manager.dart';
import 'package:tripitaka91/utils/shared_preferences/shared_user.dart';
import 'package:tripitaka91/utils/text_title_replace/text_title_replace.dart';
import 'package:tripitaka91/widget/audio/edit_speak.dart';
import 'package:tripitaka91/widget/auto_text/auto_text.dart';
import 'package:tripitaka91/features/book/show_title_list.dart';
import 'package:tripitaka91/features/book/toc_widgets.dart';
import 'package:tripitaka91/widget/dialogs/edit_dhamma_topic_dialog.dart';
import 'package:tripitaka91/widget/dialogs/online_speech_consent_dialog.dart';
import 'package:tripitaka91/widget/login/loading_dialog.dart';
import 'package:tripitaka91/features/book/pageviews_html.dart';
import 'package:tripitaka91/utils/theme/theme_helpers.dart';
import 'package:tripitaka91/widget/volume_helper/volume_helper.dart';

// Pulsing grey placeholder block shown while the header/title data is
// still loading, instead of the literal 'โหลดข้อมูล...' text.
class _SkeletonBox extends StatefulWidget {
  final double width;
  final double height;

  const _SkeletonBox({this.width = double.infinity, this.height = 16});

  @override
  State<_SkeletonBox> createState() => _SkeletonBoxState();
}

class _SkeletonBoxState extends State<_SkeletonBox>
    with SingleTickerProviderStateMixin {
  late final AnimationController _controller = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 900),
  )..repeat(reverse: true);

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final baseColor = adaptiveTextColor(context).withValues(alpha: 0.08);
    final highColor = adaptiveTextColor(context).withValues(alpha: 0.16);
    return AnimatedBuilder(
      animation: _controller,
      builder: (context, child) {
        return Container(
          width: widget.width,
          height: widget.height,
          decoration: BoxDecoration(
            color: Color.lerp(baseColor, highColor, _controller.value),
            borderRadius: const BorderRadius.all(Radius.circular(4)),
          ),
        );
      },
    );
  }
}

class BookShowTitle extends StatefulWidget {
  final String triBookid;
  final String chkSearch;
  final bool isMobile;
  final bool online;
  const BookShowTitle({
    super.key,
    required this.triBookid,
    required this.chkSearch,
    required this.isMobile,
    required this.online,
  });

  @override
  State<BookShowTitle> createState() => _BookShowTitleState();
}

class _BookShowTitleState extends State<BookShowTitle> {
  late List<RandTitle> randTitle = [];
  late List<Tri91BookAll> tri91BookAll = [];
  late List<LastBookAccess> lastBookAccess = [];
  late String bookTitleTri91 = 'โหลดข้อมูล...';
  late int numPageAll = 0;
  late String triCatage = 'โหลดข้อมูล...';
  late int bookReadall = 0;
  late String bookLastAccess = 'โหลดข้อมูล...';
  late int bookLastPages = 0;
  late int bookLastLine = 0;
  late String bookid = widget.triBookid;
  Users? users;
  List<String> dataTitle = [];
  int loadedRecordsTitle = 0;
  int? totalRecordsTitle; // จำนวนหัวข้อทั้งเล่ม (null = ยังไม่ทราบ)
  bool loadingTitle = false;
  int pageTitle = 1;
  bool hasMoreData = true; // ตัวแปรใหม่เพื่อตรวจสอบว่ามีข้อมูลเพิ่มเติมหรือไม่

  final dbHelper = DatabaseHelper();
  late TextTitleReplace textTitleReplace;
  AudioPlayerManager audioPlayerManager = AudioPlayerManager();
  final SharedImageGenerator sharedImageGenerator = SharedImageGenerator();
  Users? usersChk;
  final SharedImageLocal sharedImageLocal = SharedImageLocal();
  final volumeHelper = VolumeHelper();
  final TextEditingController _filterController = TextEditingController();
  final String _filterQuery = '';
  bool _headerLoaded = false;

  @override
  void initState() {
    super.initState();
    textTitleReplace = TextTitleReplace();
    _getUser();
    _getLastBook();
    getDataTri91();
    widget.online ? _fetchDataTitle() : _fetchDataTitleInBook();
    // ซิงค์คำแก้ไข (typo correction) ของเล่มนี้เบื้องหลัง ตั้งแต่ตอนเปิดหน้า
    // สารบัญ/หัวข้อของเล่ม (ก่อนที่จะเข้าไปอ่านหน้าจริงใน Tri91PageViewHtml
    // ซึ่งก็เรียก wrapper เดียวกันนี้อีกที — DatabaseHelper.syncBookCorrections
    // มี session-dedupe กันเรียกซ้ำอยู่แล้ว) เพื่อให้มีเวลาซิงค์เสร็จก่อนผู้ใช้
    // ไปถึงหน้าอ่านจริง โดยเฉพาะ sync ครั้งแรกที่ต้องโหลดทั้งเล่ม
    dbHelper.syncBookCorrectionsIfNeeded(
      widget.triBookid,
      widget.online,
      tSecretAPIKey,
    );
  }

  @override
  void dispose() {
    _filterController.dispose();
    super.dispose();
  }

  List<String> _visibleTitles() {
    if (_filterQuery.trim().isEmpty) return dataTitle;
    final query = _filterQuery.trim();
    return dataTitle
        .where((t) => textTitleReplace.extractText(t).contains(query))
        .toList();
  }

  Future<void> _fetchDataTitleInBook() async {
    int recordsPerPage = 10;
    if (!loadingTitle && hasMoreData) {
      setState(() {
        loadingTitle = true;
      });

      try {
        List<String> newData = await DatabaseHelper().fetchTitlesInBook(
          widget.triBookid,
          (pageTitle - 1) * recordsPerPage,
          recordsPerPage,
        );
        final total = pageTitle == 1
            ? await DatabaseHelper().countTitlesInBook(widget.triBookid)
            : totalRecordsTitle;
        if (!mounted) return;

        if (newData.isEmpty) {
          // หากไม่มีข้อมูลเพิ่มเติมให้โหลด
          setState(() {
            totalRecordsTitle = total ?? loadedRecordsTitle;
            hasMoreData = false; // ตั้งค่าให้ไม่มีข้อมูลเพิ่มเติม
            loadingTitle = false;
          });
          return; // ออกจากฟังก์ชัน
        }

        setState(() {
          totalRecordsTitle = total;
          loadedRecordsTitle += newData.length;
          dataTitle.addAll(newData);
          loadingTitle = false;
          pageTitle++;
        });
      } catch (e) {
        // ignore: avoid_print
        print('Database Error: $e');
        setState(() {
          hasMoreData = false;
          loadingTitle = false;
        });
      }
    }
  }

  Future<void> _fetchDataTitle() async {
    if (!loadingTitle && hasMoreData) {
      setState(() {
        loadingTitle = true;
      });

      Users? users = await getUsersList();
      String tmpUser = 'guest';
      if (users != null) {
        tmpUser = users.username;
      }

      final response = await http.post(
        Uri.parse(tURLtitleShowInPage),
        body: {
          'bookid': widget.triBookid,
          'token': tSecretAPIKey,
          'username': tmpUser,
          'page': pageTitle.toString(),
        },
      );

      if (!mounted) return;

      if (response.statusCode == 200) {
        var json = response.body;
        var jsonResponse = jsonDecode(json);
        final total = int.tryParse(
          jsonResponse['total_records']?.toString() ?? '',
        );

        if (jsonResponse['success'] == true) {
          List<String> newData = List<String>.from(jsonResponse['message']);

          if (newData.isEmpty) {
            // หากไม่มีข้อมูลเพิ่มเติมให้โหลด
            setState(() {
              totalRecordsTitle =
                  total ?? totalRecordsTitle ?? loadedRecordsTitle;
              hasMoreData = false; // ตั้งค่าให้ไม่มีข้อมูลเพิ่มเติม
              loadingTitle = false;
            });
            return; // ออกจากฟังก์ชัน
          }
          setState(() {
            totalRecordsTitle = total ?? totalRecordsTitle;
            loadedRecordsTitle += newData.length;
            dataTitle.addAll(newData);
            loadingTitle = false;
            pageTitle++;
          });
        } else {
          // ignore: use_build_context_synchronously
          _showSnackbar(context, '${jsonResponse['message']}');
          setState(() {
            totalRecordsTitle = total ?? totalRecordsTitle;
            if (jsonResponse['message'] == 'ไม่พบข้อมูล/โหลดข้อมูลหมดแล้ว') {
              totalRecordsTitle ??= loadedRecordsTitle;
            }
            hasMoreData = false;
            loadingTitle = false;
          });
        }
      } else {
        // ignore: avoid_print
        print('HTTP Error: ${response.statusCode}');
      }
    }
  }

  Future<void> _getUser() async {
    users = await getUsersList();
    usersChk = users;
  }

  void _handleLastBookAccess(bool isMobile) async {
    // แสดง Dialog โหลดข้อมูล
    showDialog(
      context: context,
      barrierDismissible: false, // ไม่ให้กดปิดจนกว่าจะโหลดเสร็จ
      builder: (BuildContext context) {
        return const AlertDialog(
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              CircularProgressIndicator(),
              SizedBox(height: 10),
              Text("กำลังโหลดข้อมูล..."),
            ],
          ),
        );
      },
    );

    // ดึงข้อมูล
    await _getLastBook();

    // ปิด Dialog เมื่อโหลดเสร็จ
    // ignore: use_build_context_synchronously
    Navigator.pop(context);

    int lastInt = 1;

    // ถ้าไม่มีข้อมูลให้แจ้งเตือน
    if (lastBookAccess.isEmpty) {
      // ignore: use_build_context_synchronously
      final messenger = ScaffoldMessenger.of(context);
      messenger.showSnackBar(
        const SnackBar(content: Text("ไม่พบหน้าที่อ่านล่าสุด")),
      );
    } else {
      lastInt = int.parse(lastBookAccess[0].pageLastAccess.toString());
    }

    // แสดง Dialog ยืนยัน
    if (!mounted) return;
    bool? confirm = await showDialog<bool>(
      context: context,
      builder: (BuildContext context) {
        return AlertDialog(
          title: const Text("ยืนยันการเปิดหน้า"),
          content: Text("คุณต้องการเปิดหน้าที่ $lastInt ใช่หรือไม่?"),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(context, false), // ยกเลิก
              child: const Text("ยกเลิก"),
            ),
            TextButton(
              onPressed: () => Navigator.pop(context, true), // ยืนยัน
              child: const Text("ยืนยัน"),
            ),
          ],
        );
      },
    );

    // ถ้าผู้ใช้กดยืนยัน ให้นำทางไปยังหน้าใหม่
    if (confirm == true) {
      if (!mounted) return;
      Navigator.push(
        context,
        MaterialPageRoute(
          builder: (context) => Tri91PageViewHtml(
            triBookid: widget.triBookid,
            triPageid: lastInt,
            triBookline: '1',
            chkSearch: '',
            isMobile: isMobile,
            online: widget.online,
          ),
        ),
      );
    }
  }

  Future<void> _getLastBook() async {
    if (widget.online) {
      GetLastRead getLastRead = GetLastRead();
      List<LastBookAccess> result = await getLastRead.fetchLastBookAccessList();
      int targetBookAccess = int.parse(
        widget.triBookid,
      ); // เปลี่ยนตามที่คุณต้องการ
      List<LastBookAccess> filteredResult = result
          .where(
            (lastBookAccess) =>
                lastBookAccess.bookLastAccess == targetBookAccess,
          )
          .toList();

      lastBookAccess = filteredResult;
      // print(lastBookAccess[0].bookLastAccess);
      // print(lastBookAccess[0].pageLastAccess);
      // print(lastBookAccess[0].timeLastAccess);
      // print(lastBookAccess[0].username);
    } else {
      List<LastBookAccess> dbLastBookAccess = await dbHelper
          .getLastReadWithBook(widget.triBookid);
      lastBookAccess = dbLastBookAccess;
    }
  }

  Future<void> checkLoginStatus(BuildContext context) async {
    if (users != null) {
    } else {
      String mgr = 'กรุณาเข้าสู่ระบบก่อน';
      showCustomDialog(context, mgr);
    }
  }

  void showCustomDialog(BuildContext context, String msg) {
    showDialog(
      context: context,
      builder: (BuildContext context) {
        // สร้าง AlertDialog
        return AlertDialog(
          title: const Text('รายงาน'),
          content: Text(msg),
          actions: [
            TextButton(
              onPressed: () {
                // ปิด Dialog
                Navigator.of(context).pop();
              },
              child: const Text('ปิด'),
            ),
          ],
        );
      },
    );
  }

  void getDataTri91() async {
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
          triCatage = tri91BookAll[0].bookDetail;
          bookReadall = tri91BookAll[0].bookReadall;
          bookLastAccess = tri91BookAll[0].bookLastAccess;
          bookLastPages = tri91BookAll[0].bookLastPages;
          bookLastLine = tri91BookAll[0].bookLastLine;
          _headerLoaded = true;
        });
      } else {
        setState(() {
          triCatage = 'ไม่พบข้อมูลเล่มนี้';
          bookTitleTri91 = '';
          _headerLoaded = true;
        });
      }
    } catch (e) {
      // ignore: avoid_print
      print('Error occurred: $e');
      // Show a user-friendly error message if needed
      setState(() => _headerLoaded = true);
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
      onSaved: () {
        dataTitle = [];
        loadedRecordsTitle = 0;
        totalRecordsTitle = null;
        hasMoreData = true; // ไม่งั้นถ้าเคยโหลดครบแล้วจะไม่โหลดรายการใหม่
        loadingTitle = false;
        pageTitle = 1;
        widget.online ? _fetchDataTitle() : _fetchDataTitleInBook();
      },
    );
  }

  @override
  Widget build(BuildContext context) {
    final visibleItems = _visibleTitles();
    return widget.isMobile
        ? Scaffold(
            backgroundColor: adaptivePageColor(context),
            body: CustomScrollView(
              slivers: [
                SliverAppBar(
                  expandedHeight: 120.0,
                  floating: false,
                  pinned: true,
                  flexibleSpace: FlexibleSpaceBar(
                    titlePadding: const EdgeInsets.only(
                      left: 72.0,
                      bottom: 16.0,
                    ), // ปรับซ้ายให้พ้นลูกศร
                    title: !_headerLoaded
                        ? const SizedBox(
                            width: 160,
                            child: _SkeletonBox(height: 18),
                          )
                        : ATextTitleMediumColor(
                            text: 'เล่ม $bookid $bookTitleTri91',
                            color: TColors.white,
                          ),
                  ),
                ),
                SliverToBoxAdapter(child: _buildBookHeaderCard(compact: true)),
                // ตรึงแถบหัวสารบัญไว้ใต้ AppBar ขณะเลื่อนรายการ เหมือนจอ
                // แท็บเล็ต/เดสก์ท็อป (การ์ดข้อมูลเล่มด้านบนยังเลื่อนพ้นจอได้)
                // ไม่มีช่องค้นหาหัวข้อในหน้าจอมือถือ (ตัดออกตามคำขอ)
                PinnedHeaderSliver(child: _buildTocSectionHeader()),
                SliverList(
                  delegate: SliverChildBuilderDelegate(
                    (BuildContext context, int index) {
                      final items = visibleItems;
                      if (index < items.length) {
                        final title = items[index];
                        return _buildMobileTocRow(title, index);
                      } else if (_filterQuery.trim().isNotEmpty) {
                        // ค้นหาแล้วไม่พบหัวข้อที่ตรงกัน (เฉพาะในส่วนที่โหลดมาแล้ว)
                        return Padding(
                          padding: const EdgeInsets.symmetric(vertical: 32),
                          child: Column(
                            children: [
                              Icon(
                                Icons.search_off,
                                size: 48,
                                color: adaptiveTextColor(
                                  context,
                                ).withValues(alpha: 0.3),
                              ),
                              const SizedBox(height: 8),
                              const ATextBodyMedium(
                                text: 'ไม่พบหัวข้อที่ตรงกับคำค้นหา',
                              ),
                            ],
                          ),
                        );
                      } else {
                        // ตรวจสอบว่ามีข้อมูลเพิ่มเติมให้โหลดหรือไม่
                        if (hasMoreData) {
                          SchedulerBinding.instance.addPostFrameCallback((_) {
                            widget.online
                                ? _fetchDataTitle()
                                : _fetchDataTitleInBook();
                          });
                          return const Center(
                            child: CircularProgressIndicator(),
                          );
                        } else {
                          if (pageTitle == 1) {
                            // print('pageTitle == $pageTitle');
                            return SizedBox(
                              child: Column(
                                children: [
                                  Icon(
                                    Icons.menu_book_outlined,
                                    size: 56,
                                    color: adaptiveTextColor(
                                      context,
                                    ).withValues(alpha: 0.3),
                                  ),
                                  const SizedBox(height: 12),
                                  Center(
                                    child: ATextTitleLarge(
                                      text:
                                          'เล่ม ${widget.triBookid} ไม่พบหัวข้อธรรมสำหรับแสดงผล',
                                    ),
                                  ),
                                  const SizedBox(height: 15),
                                  const Center(
                                    child: ATextTitleLarge(
                                      text:
                                          'กรุณาคลิกที่ปุ่มเปิดหน้าที่อ่านล่าสุด',
                                    ),
                                  ),
                                ],
                              ),
                            );
                          }

                          return const SizedBox(); // ไม่แสดงอะไรเมื่อไม่มีข้อมูลเพิ่มเติม
                        }
                      }
                    },
                    childCount: _filterQuery.trim().isNotEmpty
                        ? (visibleItems.isEmpty ? 1 : visibleItems.length)
                        : dataTitle.length +
                              1, // เพิ่ม 1 เพื่อแสดง Loader ถ้ายังมีข้อมูลเหลือ
                  ),
                ),
              ],
            ),
          )
        : Scaffold(
            backgroundColor: adaptivePageColor(context),
            appBar: AppBar(
              title: ATextTitleMediumColor(
                text: 'เล่ม $bookid $bookTitleTri91',
                color: TColors.white,
              ),
            ),
            body: Center(
              child: ConstrainedBox(
                // จำกัดความกว้างบนจอใหญ่มาก ไม่ให้แถวสารบัญยืดจนสายตา
                // ต้องกวาดไกลระหว่างชื่อหัวข้อกับป้ายอ้างอิง
                constraints: const BoxConstraints(maxWidth: 1280),
                child: SearchShowPagesTitleList(
                  bookid: widget.triBookid,
                  isMobile: widget.isMobile,
                  online: widget.online,
                  bookTitle: bookTitleTri91,
                  bookHeader: _buildBookHeaderCard(compact: false),
                ),
              ),
            ),
          );
  }

  // การ์ดข้อมูลเล่มด้านบน (ปก + หมวด + จำนวนหน้า + ความคืบหน้า + ปุ่มเปิดหน้า)
  // ใช้ร่วมกันทั้งมือถือ (compact) และแท็บเล็ต/เดสก์ท็อป
  Widget _buildBookHeaderCard({required bool compact}) {
    final dark = Theme.of(context).brightness == Brightness.dark;
    final accent = dark
        ? Color.lerp(TColors.buttonPrimary, Colors.white, 0.45)!
        : TColors.buttonPrimary;
    final hasProgress = bookLastPages > 0 && numPageAll > 0;
    final progress = hasProgress
        ? (bookLastPages / numPageAll).clamp(0.0, 1.0)
        : 0.0;
    final buttonShape = RoundedRectangleBorder(
      borderRadius: BorderRadius.circular(10),
    );
    const buttonPadding = EdgeInsets.symmetric(horizontal: 16, vertical: 12);
    const buttonText = TextStyle(fontSize: 14.5, fontWeight: FontWeight.w600);

    return Container(
      margin: EdgeInsets.fromLTRB(
        compact ? 12 : 16,
        compact ? 12 : 16,
        compact ? 12 : 16,
        compact ? 12 : 14,
      ),
      padding: EdgeInsets.all(compact ? 14 : 18),
      decoration: BoxDecoration(
        color: adaptiveSurfaceColor(context),
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: tocDividerColor(context)),
        boxShadow: [
          BoxShadow(
            color: Colors.black.withValues(alpha: 0.04),
            blurRadius: 16,
            offset: const Offset(0, 4),
          ),
        ],
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          DecoratedBox(
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(10),
              boxShadow: [
                BoxShadow(
                  color: Colors.black.withValues(alpha: 0.22),
                  blurRadius: 12,
                  offset: const Offset(0, 5),
                ),
              ],
            ),
            child: ClipRRect(
              borderRadius: BorderRadius.circular(10),
              child: Image.asset(
                'assets/images/bookcover/tripitaka91_book${widget.triBookid}.png',
                width: compact ? 88 : 104,
              ),
            ),
          ),
          SizedBox(width: compact ? 14 : 22),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                if (!_headerLoaded) ...[
                  const _SkeletonBox(height: 20, width: 180),
                  const SizedBox(height: 10),
                  const _SkeletonBox(height: 14),
                  const SizedBox(height: 6),
                  const _SkeletonBox(height: 14, width: 220),
                ] else ...[
                  Wrap(
                    spacing: 6,
                    runSpacing: 6,
                    children: [
                      _metaPill(
                        Icons.auto_stories_rounded,
                        'เล่มที่ ${widget.triBookid}',
                        accent,
                      ),
                      _metaPill(
                        Icons.description_outlined,
                        'ทั้งหมด $numPageAll หน้า',
                        tocMutedColor(context),
                      ),
                    ],
                  ),
                  const SizedBox(height: 10),
                  Text(
                    triCatage,
                    maxLines: compact ? 5 : 3,
                    overflow: TextOverflow.ellipsis,
                    style: TextStyle(
                      fontSize: compact ? 15 : 16.5,
                      height: 1.45,
                      fontWeight: FontWeight.w600,
                      color: dark ? Colors.white : TColors.primary,
                    ),
                  ),
                  if (hasProgress) ...[
                    const SizedBox(height: 12),
                    ConstrainedBox(
                      constraints: const BoxConstraints(maxWidth: 420),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            children: [
                              Expanded(
                                child: Text(
                                  'อ่านแล้ว $bookLastPages จาก $numPageAll หน้า',
                                  style: TextStyle(
                                    fontSize: 12.5,
                                    color: tocMutedColor(context),
                                  ),
                                ),
                              ),
                              Text(
                                '${(progress * 100).toStringAsFixed(0)}%',
                                style: TextStyle(
                                  fontSize: 12.5,
                                  fontWeight: FontWeight.w700,
                                  color: accent,
                                ),
                              ),
                            ],
                          ),
                          const SizedBox(height: 6),
                          ClipRRect(
                            borderRadius: BorderRadius.circular(99),
                            child: LinearProgressIndicator(
                              value: progress,
                              minHeight: 6,
                              backgroundColor: accent.withValues(alpha: 0.15),
                              valueColor: AlwaysStoppedAnimation<Color>(accent),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ],
                ],
                SizedBox(height: compact ? 12 : 16),
                Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  children: [
                    if (lastBookAccess.isNotEmpty)
                      FilledButton.icon(
                        style: FilledButton.styleFrom(
                          backgroundColor: TColors.buttonPrimary,
                          foregroundColor: Colors.white,
                          shape: buttonShape,
                          padding: buttonPadding,
                          textStyle: buttonText,
                          elevation: 0,
                        ),
                        onPressed: () => _handleLastBookAccess(widget.isMobile),
                        icon: const Icon(Icons.history_rounded, size: 18),
                        label: const Text('เปิดหน้าที่อ่านล่าสุด'),
                      ),
                    OutlinedButton.icon(
                      style: OutlinedButton.styleFrom(
                        foregroundColor: accent,
                        side: BorderSide(color: accent.withValues(alpha: 0.45)),
                        shape: buttonShape,
                        padding: buttonPadding,
                        textStyle: buttonText,
                      ),
                      onPressed: _showGoToPageDialog,
                      icon: const Icon(Icons.dialpad_rounded, size: 18),
                      label: const Text('เปิดระบุหน้า'),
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

  Widget _metaPill(IconData icon, String text, Color color) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.1),
        borderRadius: BorderRadius.circular(99),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(icon, size: 14, color: color),
          const SizedBox(width: 5),
          Text(
            text,
            style: TextStyle(
              fontSize: 12.5,
              fontWeight: FontWeight.w600,
              color: color,
            ),
          ),
        ],
      ),
    );
  }

  // กล่องป้อนเลขหน้าแล้วเปิดหน้านั้นในเล่มเดิม (เดิมเขียนซ้ำไว้ 2 ชุดใน
  // layout มือถือกับจอกว้าง)
  void _showGoToPageDialog() {
    showDialog(
      context: context,
      builder: (BuildContext dialogContext) {
        final pageController = TextEditingController();
        String? errorMessage;

        return StatefulBuilder(
          builder: (context, setDialogState) {
            void submit() {
              if (pageController.text.isEmpty) return;
              final pageNumber = int.tryParse(pageController.text) ?? 1;
              if (pageNumber < 1 || pageNumber > numPageAll) {
                setDialogState(() {
                  errorMessage = 'กรุณาป้อนเลขหน้า 1 - $numPageAll';
                });
                return;
              }
              Navigator.pop(dialogContext);
              Navigator.push(
                this.context,
                MaterialPageRoute(
                  builder: (context) => Tri91PageViewHtml(
                    triBookid: widget.triBookid,
                    triPageid: pageNumber,
                    triBookline: '1',
                    chkSearch: '',
                    isMobile: widget.isMobile,
                    online: widget.online,
                  ),
                ),
              );
            }

            return AlertDialog(
              title: const Text('ป้อนเลขหน้า'),
              content: TextField(
                controller: pageController,
                autofocus: true,
                keyboardType: TextInputType.number,
                onSubmitted: (_) => submit(),
                decoration: InputDecoration(
                  hintText: 'เลขหน้าที่ต้องการ (1 - $numPageAll)',
                  errorText: errorMessage,
                ),
              ),
              actions: [
                TextButton(
                  onPressed: () => Navigator.pop(dialogContext),
                  child: const Text('ยกเลิก'),
                ),
                FilledButton(onPressed: submit, child: const Text('ยืนยัน')),
              ],
            );
          },
        );
      },
    );
  }

  // แถบหัวของส่วนสารบัญบนมือถือ (จอกว้างใช้ของ show_title_list.dart)
  Widget _buildTocSectionHeader() {
    final code = widget.triBookid;
    final bookUrl = '${tURLmain}tripitaka91_1.php?book_code=$code';
    return TocSectionHeader(
      title: tocTitleWithCount(totalRecordsTitle, loadedRecordsTitle),
      padding: const EdgeInsets.fromLTRB(12, 10, 4, 10),
      actions: [
        TocToolbarButton(
          icon: Icons.copy_rounded,
          tooltip: 'คัดลอกลิงก์สารบัญ',
          onPressed: () {
            Clipboard.setData(ClipboardData(text: bookUrl));
            _showSnackbar(context, 'คัดลอกข้อมูลเรียบร้อยแล้ว');
          },
        ),
        TocToolbarButton(
          icon: Icons.share_rounded,
          tooltip: 'แชร์',
          onPressed: () {
            SharePlus.instance.share(
              ShareParams(
                text: 'tripitaka91_1.php?book_code=$code',
                subject: 'สารบัญหัวข้อธรรม เล่ม $code',
              ),
            );
          },
        ),
        TocToolbarButton(
          icon: Icons.language_rounded,
          tooltip: 'เปิดในโหมดเว็บ',
          onPressed: () => openLinkInNewTab(bookUrl),
        ),
        TocToolbarButton(
          icon: Icons.picture_as_pdf_outlined,
          tooltip: 'ส่งออกเป็น PDF',
          onPressed: _exportPdf,
        ),
      ],
    );
  }

  // แถวสารบัญบนมือถือ: ชื่อหัวข้อเต็มบรรทัด แล้วป้ายอ้างอิง+ปุ่มอยู่แถวล่าง
  Widget _buildMobileTocRow(String title, int index) {
    final marked = textTitleReplace.getMark(title) == 'TRUE';
    final bookIds = textTitleReplace.getBookId(title);
    final pageId = textTitleReplace.getPageId(title);
    final bookLine = textTitleReplace.getLineId(title);
    final pageSub = textTitleReplace.getPageSubFromTitle(
      title,
      bookIds,
      pageId,
    );
    final bookBlue = textTitleReplace.getBookBlue(title);
    final titleWithoutReference =
        '${textTitleReplace.extractText(title).replaceAll(bookBlue, '')} ';
    final topicUrl = '$tURLmain$bookIds-$pageId$pageSub-$bookLine.htm';

    List<Widget> buildActions(Color iconColor) => [
      if (widget.online || volumeHelper.showVolume)
        TocRowAction(
          icon: Icons.volume_up_rounded,
          tooltip: 'ฟังเสียงอ่าน',
          size: 21,
          color: iconColor,
          onTap: () async {
            if (!await ensureOnlineSpeechConsent(context)) return;
            // ignore: use_build_context_synchronously
            LoadingDialog.show(context);
            final noTitleCate = textTitleReplace.getCate(title);
            final noTitle = textTitleReplace.getNo(title);
            final txtTitle = textTitleReplace.replaceText(
              textTitleReplace.extractText(title),
              bookBlue,
            );
            final filename =
                '${noTitleCate.replaceAll('.', '')}-$noTitle-$bookIds-$pageId$pageSub-$bookLine';
            await audioPlayerManager.playAudio('1', filename, txtTitle);
            // ignore: use_build_context_synchronously
            LoadingDialog.hide(context);
          },
        ),
      TocRowAction(
        icon: Icons.share_rounded,
        tooltip: 'แชร์เป็นรูปภาพ',
        size: 20,
        color: iconColor,
        onTap: () {
          sharedImageGenerator.generateAndShare(
            context: context,
            bookTitle: titleWithoutReference,
            bookid: bookIds,
            pageid: '$pageId$pageSub',
            lineid: bookLine,
            bookBlue: bookBlue,
            bookRed: textTitleReplace.getBookRed(title),
          );
        },
      ),
      SizedBox(
        width: 34,
        height: 34,
        child: PopupMenuButton<String>(
          tooltip: 'เพิ่มเติม',
          padding: EdgeInsets.zero,
          iconSize: 20,
          icon: Icon(Icons.more_vert, color: iconColor),
          onSelected: (value) async {
            switch (value) {
              case 'web':
                await openLinkInNewTab(topicUrl);
                break;
              case 'copy':
                Clipboard.setData(
                  ClipboardData(
                    text:
                        '$titleWithoutReferenceสรุปเนื้อความจากพระไตรปิฎก ฉบับ มมร. เล่ม $bookIds หน้า $pageId บรรทัด $bookLine อ่านรายละเอียด -> $topicUrl',
                  ),
                );
                // ignore: use_build_context_synchronously
                _showSnackbar(context, 'คัดลอกข้อมูลเรียบร้อยแล้ว');
                break;
              case 'edit':
                _showInputDialog(
                  context,
                  textTitleReplace.extractText(title),
                  textTitleReplace.getNo(title),
                  textTitleReplace.getCate(title),
                );
                break;
              case 'speak':
                showDialog(
                  context: context,
                  builder: (BuildContext context) {
                    return AlertDialog(
                      contentPadding: const EdgeInsets.all(5),
                      title: const Text('แจ้งการอ่านออกเสียง'),
                      content: const EditSpeakScreen(comments: '-'),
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
            const PopupMenuItem(
              value: 'web',
              child: Row(
                children: [
                  Icon(Icons.language, size: 18),
                  SizedBox(width: 8),
                  Text('เปิดในโหมดเว็บ'),
                ],
              ),
            ),
            const PopupMenuItem(
              value: 'copy',
              child: Row(
                children: [
                  Icon(Icons.copy, size: 18),
                  SizedBox(width: 8),
                  Text('คัดลอก'),
                ],
              ),
            ),
            if (usersChk != null && usersChk?.levelAccess == '1')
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
            if (usersChk != null)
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

    return TocRow(
      number: index + 1,
      highlighted: marked,
      stacked: true,
      // ฟอนต์เริ่มต้นของแอปขนาด 18 ให้ตรงกับการ์ดหัวข้อในกล่องค้นหา
      // "สารบัญหัวข้อธรรม" ของหน้าอ่าน (titleCardSub ใน pageviews_html.dart)
      title: Text(
        titleWithoutReference.trim(),
        style: TextStyle(
          fontSize: 18,
          height: 1.4,
          color: marked ? tocMarkedColor(context) : adaptiveTextColor(context),
          fontWeight: marked ? FontWeight.w600 : FontWeight.normal,
        ),
      ),
      blueRef: textTitleReplace.extractRemainingText(title),
      redRef: 'เล่มสีแดง ${textTitleReplace.getBookRed(title)}',
      actionsBuilder: buildActions,
      onTap: () {
        audioPlayerManager.stop();
        Navigator.push(
          context,
          MaterialPageRoute(
            builder: (context) => Tri91PageViewHtml(
              triBookid: bookIds,
              triPageid: int.parse(pageId),
              triBookline: bookLine,
              triBookPageSub: pageSub,
              chkSearch: '',
              isMobile: widget.isMobile,
              online: widget.online,
            ),
          ),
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

  // ดึงหัวข้อหน้าเดียว (ไม่แก้ state ของ list ที่เลื่อนอยู่บนจอ) ใช้เฉพาะตอน
  // ส่งออก PDF ที่ต้องมีข้อมูล "ทั้งเล่ม" ไม่ใช่แค่ส่วนที่โหลดมาแล้ว
  Future<List<String>> _fetchTitlePageForExport(int page) async {
    Users? users = await getUsersList();
    String tmpUser = users?.username ?? 'guest';
    final response = await http.post(
      Uri.parse(tURLtitleShowInPage),
      body: {
        'bookid': widget.triBookid,
        'token': tSecretAPIKey,
        'username': tmpUser,
        'page': page.toString(),
      },
    );
    if (response.statusCode != 200) return [];
    final jsonResponse = jsonDecode(response.body);
    if (jsonResponse['success'] != true) return [];
    return List<String>.from(jsonResponse['message']);
  }

  // ส่งออกสารบัญ "ทั้งเล่ม" (ไม่ใช่แค่ที่โหลดมาแล้วตามการเลื่อนจอ) ตามตัวกรอง
  // ค้นหาถ้ามี เป็น PDF — ใช้เฉพาะเวอร์ชันมือถือของหน้านี้ เพราะเวอร์ชันจอใหญ่
  // ใช้ SearchShowPagesTitleList (show_title_list.dart) ซึ่งมีปุ่มส่งออก PDF
  // ของตัวเองอยู่แล้ว
  Future<void> _exportPdf() async {
    LoadingDialog.show(context);
    final allTitles = widget.online
        ? await fetchAllPaginated(_fetchTitlePageForExport)
        : await DatabaseHelper().fetchAllTitlesInBook(widget.triBookid);
    // ignore: use_build_context_synchronously
    LoadingDialog.hide(context);

    final query = _filterQuery.trim();
    final filteredTitles = query.isEmpty
        ? allTitles
        : allTitles
              .where((t) => textTitleReplace.extractText(t).contains(query))
              .toList();

    final entries = filteredTitles.map((raw) {
      final detail =
          '${textTitleReplace.extractText(raw).replaceAll(textTitleReplace.getBookBlue(raw), '')} ';
      return TitleListPdfEntry(
        detail: detail,
        blueTag: textTitleReplace.getBookBlue(raw),
        redTag: textTitleReplace.getBookRed(raw),
        bookId: textTitleReplace.getBookId(raw),
        pageId: textTitleReplace.getPageId(raw),
        lineId: textTitleReplace.getLineId(raw),
      );
    }).toList();

    await exportTitleListAsPdf(
      title: 'สารบัญหัวข้อธรรม เล่ม ${widget.triBookid} $bookTitleTri91',
      entries: entries,
    );
  }
}

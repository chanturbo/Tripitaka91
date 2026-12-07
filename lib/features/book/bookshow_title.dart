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
import 'package:tripitaka91/widget/common/circular_icon_button.dart';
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

        if (newData.isEmpty) {
          // หากไม่มีข้อมูลเพิ่มเติมให้โหลด
          setState(() {
            hasMoreData = false; // ตั้งค่าให้ไม่มีข้อมูลเพิ่มเติม
            loadingTitle = false;
          });
          return; // ออกจากฟังก์ชัน
        }

        setState(() {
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

      if (response.statusCode == 200) {
        var json = response.body;
        var jsonResponse = jsonDecode(json);

        if (jsonResponse['success'] == true) {
          List<String> newData = List<String>.from(jsonResponse['message']);

          if (newData.isEmpty) {
            // หากไม่มีข้อมูลเพิ่มเติมให้โหลด
            setState(() {
              hasMoreData = false; // ตั้งค่าให้ไม่มีข้อมูลเพิ่มเติม
              loadingTitle = false;
            });
            return; // ออกจากฟังก์ชัน
          }
          setState(() {
            loadedRecordsTitle += newData.length;
            dataTitle.addAll(newData);
            loadingTitle = false;
            pageTitle++;
          });
        } else {
          // ignore: use_build_context_synchronously
          _showSnackbar(context, '${jsonResponse['message']}');
          setState(() {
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

  // ฟอนต์/ขนาดเดียวกับ show_title_list.dart (THSarabunNew 22, บีบ line height
  // ลงด้วย height ตรงๆ เพราะ THSarabunNew มี line height ตามธรรมชาติสูง)
  Widget _showText(String title, String mark) {
    // เรียกใช้เฉพาะจาก SliverList เวอร์ชันมือถือของหน้านี้ จึงใช้ฟอนต์เริ่มต้น
    // ของแอป (ไม่ใช่ THSarabunNew) ขนาด 18 ให้ตรงกับการ์ดหัวข้อในกล่องค้นหา
    // "สารบัญหัวข้อธรรม" ของหน้าอ่าน (titleCardSub ใน pageviews_html.dart) และ
    // กับ show_title_list.dart/show_title_sub.dart บนมือถือ
    const double titleFontSize = 18.0;
    return Text(
      title,
      style: TextStyle(
        fontSize: titleFontSize,
        color: mark == 'TRUE' ? Colors.red : null,
      ),
    );
  }

  // ป้ายเล่ม/หน้าแบบ chip มุมโค้ง แทนทรงริบบิ้นสามเหลี่ยมคู่เดิม
  // (DoubleTriangleRectangleClipper) ให้ดูสะอาดและเข้ากับโทนมุมโค้ง/การ์ด
  // ที่เหลือของแอปมากขึ้น (เหมือน show_title_list.dart)
  Widget _tagChip(String text, Color color) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
      decoration: BoxDecoration(
        color: color,
        borderRadius: BorderRadius.circular(6),
      ),
      child: ATextLabelSmall(text: text),
    );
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
                SliverToBoxAdapter(
                  child: SizedBox(
                    child: Column(
                      mainAxisAlignment: MainAxisAlignment.start,
                      children: <Widget>[
                        Padding(
                          padding: const EdgeInsets.fromLTRB(12, 8, 12, 8),
                          child: Container(
                            padding: const EdgeInsets.all(10),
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
                                ClipRRect(
                                  borderRadius: BorderRadius.circular(8.0),
                                  child: Image.asset(
                                    'assets/images/bookcover/tripitaka91_book${widget.triBookid}.png',
                                    width: 100,
                                  ),
                                ),
                                const SizedBox(width: 10.0),
                                Expanded(
                                  child: Column(
                                    crossAxisAlignment:
                                        CrossAxisAlignment.start,
                                    children: <Widget>[
                                      if (!_headerLoaded) ...[
                                        const _SkeletonBox(
                                          height: 14,
                                          width: 160,
                                        ),
                                        const SizedBox(height: 6),
                                        const _SkeletonBox(
                                          height: 14,
                                          width: 100,
                                        ),
                                        const SizedBox(height: 6),
                                      ] else ...[
                                        Text(
                                          '[ $triCatage ]',
                                          style: const TextStyle(
                                            fontSize: 17,
                                            fontWeight: FontWeight.bold,
                                            color: TColors.primary,
                                          ),
                                        ),
                                        ATextTitleMedium(
                                          text: 'มีทั้งหมด $numPageAll หน้า',
                                        ),
                                        if (bookLastPages > 0 &&
                                            numPageAll > 0) ...[
                                          const SizedBox(height: 6),
                                          ClipRRect(
                                            borderRadius: BorderRadius.circular(
                                              4,
                                            ),
                                            child: LinearProgressIndicator(
                                              value:
                                                  (bookLastPages / numPageAll)
                                                      .clamp(0.0, 1.0),
                                              minHeight: 6,
                                              backgroundColor:
                                                  adaptiveTextColor(
                                                    context,
                                                  ).withValues(alpha: 0.1),
                                              valueColor:
                                                  const AlwaysStoppedAnimation<
                                                    Color
                                                  >(TColors.buttonPrimary),
                                            ),
                                          ),
                                          const SizedBox(height: 4),
                                          ATextLabelSmall(
                                            text:
                                                'อ่านแล้ว $bookLastPages จาก $numPageAll หน้า (${((bookLastPages / numPageAll) * 100).clamp(0, 100).toStringAsFixed(0)}%)',
                                          ),
                                        ],
                                      ],
                                      const SizedBox(height: 5),
                                      if (lastBookAccess.isNotEmpty)
                                        TextButton.icon(
                                          style: ButtonStyle(
                                            backgroundColor:
                                                WidgetStateProperty.all<Color>(
                                                  TColors.buttonPrimary,
                                                ),
                                          ),
                                          onPressed: () {
                                            _handleLastBookAccess(
                                              widget.isMobile,
                                            );
                                          },
                                          icon: const Icon(
                                            Icons.history,
                                            size: 18,
                                            color: TColors.white,
                                          ),
                                          label: const ATextDiskplayMedium(
                                            text:
                                                'เปิดหน้าที่อ่านล่าสุด', // เล่ม ${lastBookAccess[0].bookLastAccess} หน้า ${lastBookAccess[0].pageLastAccess}',
                                          ),
                                        ),
                                      const SizedBox(height: 5),
                                      TextButton.icon(
                                        style: ButtonStyle(
                                          backgroundColor:
                                              WidgetStateProperty.all<Color>(
                                                TColors.buttonPrimary,
                                              ),
                                        ),
                                        icon: const Icon(
                                          Icons.dialpad,
                                          size: 18,
                                          color: TColors.white,
                                        ),
                                        onPressed: () {
                                          showDialog(
                                            context: context,
                                            builder: (BuildContext context) {
                                              TextEditingController
                                              pageController =
                                                  TextEditingController();
                                              String?
                                              errorMessage; // ข้อความแจ้งเตือน

                                              return StatefulBuilder(
                                                builder: (context, setState) {
                                                  return AlertDialog(
                                                    title: const Text(
                                                      'ป้อนเลขหน้า',
                                                    ),
                                                    content: Column(
                                                      mainAxisSize:
                                                          MainAxisSize.min,
                                                      children: [
                                                        TextField(
                                                          controller:
                                                              pageController,
                                                          keyboardType:
                                                              TextInputType
                                                                  .number,
                                                          decoration: InputDecoration(
                                                            hintText:
                                                                "เลขหน้าที่ต้องการ",
                                                            errorText:
                                                                errorMessage, // แสดงข้อความแจ้งเตือน
                                                          ),
                                                        ),
                                                      ],
                                                    ),
                                                    actions: [
                                                      TextButton(
                                                        onPressed: () =>
                                                            Navigator.pop(
                                                              context,
                                                            ), // ปิด dialog
                                                        child: const Text(
                                                          'ยกเลิก',
                                                        ),
                                                      ),
                                                      TextButton(
                                                        onPressed: () {
                                                          if (pageController
                                                              .text
                                                              .isNotEmpty) {
                                                            int pageNumber =
                                                                int.tryParse(
                                                                  pageController
                                                                      .text,
                                                                ) ??
                                                                1;

                                                            if (pageNumber <
                                                                    1 ||
                                                                pageNumber >
                                                                    numPageAll) {
                                                              // อัปเดตข้อความแจ้งเตือน
                                                              setState(() {
                                                                errorMessage =
                                                                    "กรุณาป้อนเลขหน้า 1 - $numPageAll";
                                                              });
                                                            } else {
                                                              Navigator.pop(
                                                                context,
                                                              ); // ปิด dialog

                                                              // เปิดหน้าใหม่โดยใช้ bookid เดิม และเปลี่ยนเฉพาะ pageid
                                                              //bool? returned = await
                                                              Navigator.push(
                                                                context,
                                                                MaterialPageRoute(
                                                                  builder: (context) => Tri91PageViewHtml(
                                                                    triBookid:
                                                                        widget
                                                                            .triBookid, // ใช้ค่าเดิม
                                                                    triPageid:
                                                                        pageNumber, // ใช้ค่าที่ป้อนมา
                                                                    triBookline:
                                                                        '1',
                                                                    chkSearch:
                                                                        '',
                                                                    isMobile: widget
                                                                        .isMobile,
                                                                    online: widget
                                                                        .online,
                                                                  ),
                                                                ),
                                                              );
                                                            }
                                                          }
                                                        },
                                                        child: const Text(
                                                          'ยืนยัน',
                                                        ),
                                                      ),
                                                    ],
                                                  );
                                                },
                                              );
                                            },
                                          );
                                        },
                                        label: const ATextDiskplayMedium(
                                          text: 'เปิดระบุหน้า',
                                        ),
                                      ),
                                    ],
                                  ),
                                ),
                              ],
                            ),
                          ),
                        ),
                        Row(
                          children: <Widget>[
                            const Icon(
                              Icons.book,
                              size: 20,
                              color: Colors.blue,
                            ),
                            const ATextBodyMedium(text: ' สารบัญหัวข้อธรรม'),
                            const SizedBox(width: 10),
                            IconButton(
                              color: adaptiveTextColor(context),
                              icon: const Icon(Icons.copy),
                              onPressed: () {
                                String code = widget.triBookid;
                                String linkPhp = 'tripitaka91_1.php';
                                Clipboard.setData(
                                  ClipboardData(
                                    text: '$tURLmain$linkPhp?book_code=$code',
                                  ),
                                );
                                _showSnackbar(
                                  context,
                                  'คัดลอกข้อมูลเรียบร้อยแล้ว',
                                );
                              },
                            ),
                            IconButton(
                              color: adaptiveTextColor(context),
                              icon: const Icon(Icons.share),
                              onPressed: () {
                                SharePlus.instance.share(
                                  ShareParams(
                                    text:
                                        'tripitaka91_1.php?book_code=${widget.triBookid}',
                                    subject:
                                        'สารบัญหัวข้อธรรม เล่ม ${widget.triBookid}',
                                  ),
                                );
                              },
                            ),
                            _buildOpenWebModeButton(context),
                            Tooltip(
                              message: 'ส่งออกเป็น PDF',
                              child: IconButton(
                                color: adaptiveTextColor(context),
                                icon: const Icon(Icons.picture_as_pdf),
                                onPressed: _exportPdf,
                              ),
                            ),
                          ],
                        ),
                        // ไม่มีช่องค้นหาหัวข้อในหน้าจอมือถือ (ตัดออกตามคำขอ) —
                        // desktop/tablet ยังมีช่องค้นหานี้อยู่ที่ส่วนของ
                        // _visibleTitles()/_filterController ด้านล่าง
                        const SizedBox(height: 10),
                      ],
                    ),
                  ),
                ),
                SliverList(
                  delegate: SliverChildBuilderDelegate(
                    (BuildContext context, int index) {
                      final items = visibleItems;
                      if (index < items.length) {
                        final title = items[index];
                        // จัดการข้อมูลที่จะแสดงใน ListTile
                        // สลับสีพื้นหลังระหว่างแถวคู่/คี่ เหมือนตารางบนหน้าเว็บ
                        // ใช้ Material แทน Container เพราะ ListTile ต้องวาด
                        // ink splash บน Material ที่ใกล้ที่สุด (เหมือน
                        // show_title_list.dart)
                        return Material(
                          color: index.isEven
                              ? adaptiveSurfaceColor(context)
                              : adaptivePageColor(context),
                          child: Column(
                            children: [
                              ListTile(
                                dense: true,
                                visualDensity: VisualDensity.compact,
                                minVerticalPadding: 0,
                                contentPadding: const EdgeInsets.fromLTRB(
                                  12,
                                  4,
                                  12,
                                  0,
                                ),
                                leading: SizedBox(
                                  width: 32,
                                  child: Align(
                                    alignment: Alignment.center,
                                    child: Text(
                                      '${index + 1}',
                                      textAlign: TextAlign.center,
                                      style: TextStyle(
                                        color: Colors.grey.shade700,
                                        fontSize: 14.0,
                                        fontWeight: FontWeight.w600,
                                      ),
                                    ),
                                  ),
                                ),
                                // แยกชื่อหัวข้อไว้บรรทัดของตัวเอง (เต็มความ
                                // กว้าง) กับไอคอน/ป้ายเล่มไว้อีกแถวด้านล่าง
                                // แทนที่จะอยู่ใน Row เดียวกัน — ถ้ารวมแถวเดียว
                                // กัน ความกว้างที่เหลือให้ข้อความจะถูกไอคอน/
                                // ป้ายที่มีความกว้างคงที่แย่งไปจนเหลือน้อยมาก
                                // ในจอมือถือ ทำให้ตัวหนังสือตัดบรรทัดถี่จนอ่าน
                                // ไม่ได้
                                title: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    _showText(
                                      '${textTitleReplace.extractText(title).replaceAll(textTitleReplace.getBookBlue(title), '')} ',
                                      textTitleReplace.getMark(title),
                                    ),
                                    const SizedBox(height: 4),
                                    Row(
                                      children: [
                                        if (widget.online ||
                                            volumeHelper.showVolume)
                                          CircularIconButton(
                                            icon: Icons.volume_up,
                                            size: widget.isMobile ? 22 : 18,
                                            color: Colors.blue[300]!,
                                            onTap: () async {
                                              if (!await ensureOnlineSpeechConsent(
                                                context,
                                              )) {
                                                return;
                                              }
                                              // ignore: use_build_context_synchronously
                                              LoadingDialog.show(context);
                                              String bookIds = textTitleReplace
                                                  .getBookId(title);
                                              String pageId = textTitleReplace
                                                  .getPageId(title);
                                              String bookLine = textTitleReplace
                                                  .getLineId(title);
                                              String noTitleCate =
                                                  textTitleReplace.getCate(
                                                    title,
                                                  );
                                              String noTitle = textTitleReplace
                                                  .getNo(title);
                                              String pageSub = textTitleReplace
                                                  .getPageSubFromTitle(
                                                    title,
                                                    bookIds,
                                                    pageId,
                                                  );

                                              String txtTitle = textTitleReplace
                                                  .replaceText(
                                                    textTitleReplace
                                                        .extractText(title),
                                                    textTitleReplace
                                                        .getBookBlue(title),
                                                  );

                                              String filename = noTitleCate
                                                  .replaceAll('.', '');
                                              filename =
                                                  '$filename-$noTitle-$bookIds-$pageId$pageSub-$bookLine';
                                              await audioPlayerManager
                                                  .playAudio(
                                                    '1',
                                                    filename,
                                                    txtTitle,
                                                  );

                                              // ignore: use_build_context_synchronously
                                              LoadingDialog.hide(context);
                                            },
                                          ),
                                        CircularIconButton(
                                          icon: Icons.share,
                                          size: widget.isMobile ? 21 : 16,
                                          color: Colors.blue[300]!,
                                          onTap: () {
                                            String bookIds = textTitleReplace
                                                .getBookId(title);
                                            String pageId = textTitleReplace
                                                .getPageId(title);
                                            String bookLine = textTitleReplace
                                                .getLineId(title);
                                            String pageSub = textTitleReplace
                                                .getPageSubFromTitle(
                                                  title,
                                                  bookIds,
                                                  pageId,
                                                );
                                            String txtTitle =
                                                '${textTitleReplace.extractText(title).replaceAll(textTitleReplace.getBookBlue(title), '')} ';
                                            sharedImageGenerator
                                                .generateAndShare(
                                                  context: context,
                                                  bookTitle: txtTitle
                                                      .replaceAll('', ''),
                                                  bookid: bookIds,
                                                  pageid: '$pageId$pageSub',
                                                  lineid: bookLine,
                                                  bookBlue: textTitleReplace
                                                      .getBookBlue(title),
                                                  bookRed: textTitleReplace
                                                      .getBookRed(title),
                                                );
                                          },
                                        ),
                                        const SizedBox(width: 10),
                                        PopupMenuButton<String>(
                                          padding: EdgeInsets.zero,
                                          icon: Icon(
                                            Icons.more_vert,
                                            size: widget.isMobile ? 21 : 16,
                                            color: Colors.blue[300],
                                          ),
                                          onSelected: (value) async {
                                            String bookIds = textTitleReplace
                                                .getBookId(title);
                                            String pageId = textTitleReplace
                                                .getPageId(title);
                                            String bookLine = textTitleReplace
                                                .getLineId(title);
                                            String pageSub = textTitleReplace
                                                .getPageSubFromTitle(
                                                  title,
                                                  bookIds,
                                                  pageId,
                                                );
                                            switch (value) {
                                              case 'web':
                                                await openLinkInNewTab(
                                                  '$tURLmain$bookIds-$pageId$pageSub-$bookLine.htm',
                                                );
                                                break;
                                              case 'copy':
                                                String txtTitle =
                                                    '${textTitleReplace.extractText(title).replaceAll(textTitleReplace.getBookBlue(title), '')} ';
                                                txtTitle +=
                                                    'สรุปเนื้อความจากพระไตรปิฎก ฉบับ มมร. เล่ม $bookIds หน้า $pageId บรรทัด $bookLine';
                                                Clipboard.setData(
                                                  ClipboardData(
                                                    text:
                                                        '$txtTitle อ่านรายละเอียด -> $tURLmain$bookIds-$pageId$pageSub-$bookLine.htm',
                                                  ),
                                                );
                                                // ignore: use_build_context_synchronously
                                                _showSnackbar(
                                                  context,
                                                  'คัดลอกข้อมูลเรียบร้อยแล้ว',
                                                );
                                                break;
                                              case 'edit':
                                                _showInputDialog(
                                                  context,
                                                  textTitleReplace.extractText(
                                                    title,
                                                  ),
                                                  textTitleReplace.getNo(title),
                                                  textTitleReplace.getCate(
                                                    title,
                                                  ),
                                                );
                                                break;
                                              case 'speak':
                                                showDialog(
                                                  context: context,
                                                  builder: (BuildContext context) {
                                                    return AlertDialog(
                                                      contentPadding:
                                                          const EdgeInsets.all(
                                                            5,
                                                          ),
                                                      title: const Text(
                                                        'แจ้งการอ่านออกเสียง',
                                                      ),
                                                      content:
                                                          const EditSpeakScreen(
                                                            comments: '-',
                                                          ),
                                                      actions: <Widget>[
                                                        TextButton(
                                                          onPressed: () {
                                                            Navigator.of(
                                                              context,
                                                            ).pop();
                                                          },
                                                          child: const Text(
                                                            'ปิดหน้าจอ',
                                                          ),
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
                                                  Icon(
                                                    Icons.language,
                                                    size: 18,
                                                  ),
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
                                            if (usersChk != null &&
                                                usersChk?.levelAccess == '1')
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
                                                    Icon(
                                                      Icons.record_voice_over,
                                                      size: 18,
                                                    ),
                                                    SizedBox(width: 8),
                                                    Text('แจ้งการอ่านออกเสียง'),
                                                  ],
                                                ),
                                              ),
                                          ],
                                        ),
                                        const SizedBox(width: 6),
                                        Expanded(
                                          child: SingleChildScrollView(
                                            scrollDirection: Axis.horizontal,
                                            child: Row(
                                              children: [
                                                _tagChip(
                                                  '${textTitleReplace.extractRemainingText(title)} ',
                                                  Colors.blue[900]!,
                                                ),
                                                const SizedBox(width: 10),
                                                _tagChip(
                                                  'เล่มสีแดง ${textTitleReplace.getBookRed(title)}',
                                                  Colors.red,
                                                ),
                                              ],
                                            ),
                                          ),
                                        ),
                                      ],
                                    ),
                                  ],
                                ),
                                onTap: () {
                                  audioPlayerManager.stop();
                                  Navigator.push(
                                    context,
                                    MaterialPageRoute(
                                      builder: (context) => Tri91PageViewHtml(
                                        triBookid: textTitleReplace.getBookId(
                                          title,
                                        ),
                                        triPageid: int.parse(
                                          textTitleReplace.getPageId(title),
                                        ),
                                        triBookline: textTitleReplace.getLineId(
                                          title,
                                        ),
                                        triBookPageSub: textTitleReplace
                                            .getPageSubFromTitle(
                                              title,
                                              textTitleReplace.getBookId(title),
                                              textTitleReplace.getPageId(title),
                                            ),
                                        chkSearch: '',
                                        isMobile: widget.isMobile,
                                        online: widget.online,
                                      ),
                                    ),
                                  );
                                },
                              ),
                              // ไม่มีเส้นคั่นระหว่างแถวแล้ว (ส่วนนี้เป็นมือถือ
                              // ล้วน) เพราะสีพื้นหลังสลับแถว (zebra striping)
                              // ทำหน้าที่แบ่งแถวให้อยู่แล้ว เส้นคั่นเดิมซ้อน
                              // เข้ามาแทรกกลางระหว่างชื่อหัวข้อกับแถวไอคอน/
                              // ป้ายเล่มของเลย์เอาต์ 2 แถวจนดูรก
                            ],
                          ),
                        );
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
            appBar: AppBar(
              title: ATextTitleMediumColor(
                text: 'เล่ม $bookid $bookTitleTri91',
                color: TColors.white,
              ),
            ),
            body: SizedBox(
              //color: Colors.grey[200],
              child: Column(
                mainAxisAlignment: MainAxisAlignment.start,
                children: <Widget>[
                  Expanded(
                    flex: widget.isMobile ? 2 : 1, //_size.width >= 750 ? 2 : 1,
                    child: Padding(
                      padding: const EdgeInsets.fromLTRB(12, 8, 12, 8),
                      child: Container(
                        padding: const EdgeInsets.all(10),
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
                          mainAxisAlignment: MainAxisAlignment.start,
                          children: [
                            ClipRRect(
                              borderRadius: BorderRadius.circular(8.0),
                              child: Image.asset(
                                'assets/images/bookcover/tripitaka91_book${widget.triBookid}.png',
                              ),
                            ),
                            const SizedBox(width: 10.0),
                            Expanded(
                              flex: 1,
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: <Widget>[
                                  if (!_headerLoaded) ...[
                                    const _SkeletonBox(height: 14, width: 160),
                                    const SizedBox(height: 6),
                                    const _SkeletonBox(height: 14, width: 100),
                                    const SizedBox(height: 6),
                                  ] else ...[
                                    Text(
                                      '[ $triCatage ]',
                                      style: const TextStyle(
                                        fontSize: 17,
                                        fontWeight: FontWeight.bold,
                                        color: TColors.primary,
                                      ),
                                    ),
                                    ATextTitleMedium(
                                      text: 'มีทั้งหมด $numPageAll หน้า',
                                    ),
                                    if (bookLastPages > 0 &&
                                        numPageAll > 0) ...[
                                      const SizedBox(height: 6),
                                      ClipRRect(
                                        borderRadius: BorderRadius.circular(4),
                                        child: LinearProgressIndicator(
                                          value: (bookLastPages / numPageAll)
                                              .clamp(0.0, 1.0),
                                          minHeight: 6,
                                          backgroundColor: adaptiveTextColor(
                                            context,
                                          ).withValues(alpha: 0.1),
                                          valueColor:
                                              const AlwaysStoppedAnimation<
                                                Color
                                              >(TColors.buttonPrimary),
                                        ),
                                      ),
                                      const SizedBox(height: 4),
                                      ATextLabelSmall(
                                        text:
                                            'อ่านแล้ว $bookLastPages จาก $numPageAll หน้า (${((bookLastPages / numPageAll) * 100).clamp(0, 100).toStringAsFixed(0)}%)',
                                      ),
                                    ],
                                  ],
                                  const SizedBox(height: 8),
                                  Row(
                                    children: <Widget>[
                                      lastBookAccess.isEmpty
                                          ? const SizedBox.shrink()
                                          : TextButton.icon(
                                              style: ButtonStyle(
                                                backgroundColor:
                                                    WidgetStateProperty.all<
                                                      Color
                                                    >(TColors.buttonPrimary),
                                              ),
                                              onPressed: () {
                                                _handleLastBookAccess(
                                                  widget.isMobile,
                                                );
                                              },
                                              icon: const Icon(
                                                Icons.history,
                                                size: 18,
                                                color: TColors.white,
                                              ),
                                              label: const ATextDiskplayMedium(
                                                text:
                                                    'เปิดหน้าที่อ่านล่าสุด', // เล่ม ${lastBookAccess[0].bookLastAccess} หน้า ${lastBookAccess[0].pageLastAccess}',
                                              ),
                                            ),
                                      const SizedBox(width: 5),
                                      TextButton.icon(
                                        style: ButtonStyle(
                                          backgroundColor:
                                              WidgetStateProperty.all<Color>(
                                                TColors.buttonPrimary,
                                              ),
                                        ),
                                        icon: const Icon(
                                          Icons.dialpad,
                                          size: 18,
                                          color: TColors.white,
                                        ),
                                        onPressed: () {
                                          showDialog(
                                            context: context,
                                            builder: (BuildContext context) {
                                              TextEditingController
                                              pageController =
                                                  TextEditingController();
                                              String?
                                              errorMessage; // ข้อความแจ้งเตือน

                                              return StatefulBuilder(
                                                builder: (context, setState) {
                                                  return AlertDialog(
                                                    title: const Text(
                                                      'ป้อนเลขหน้า',
                                                    ),
                                                    content: Column(
                                                      mainAxisSize:
                                                          MainAxisSize.min,
                                                      children: [
                                                        TextField(
                                                          controller:
                                                              pageController,
                                                          keyboardType:
                                                              TextInputType
                                                                  .number,
                                                          decoration: InputDecoration(
                                                            hintText:
                                                                "เลขหน้าที่ต้องการ",
                                                            errorText:
                                                                errorMessage, // แสดงข้อความแจ้งเตือน
                                                          ),
                                                        ),
                                                      ],
                                                    ),
                                                    actions: [
                                                      TextButton(
                                                        onPressed: () =>
                                                            Navigator.pop(
                                                              context,
                                                            ), // ปิด dialog
                                                        child: const Text(
                                                          'ยกเลิก',
                                                        ),
                                                      ),
                                                      TextButton(
                                                        onPressed: () {
                                                          if (pageController
                                                              .text
                                                              .isNotEmpty) {
                                                            int pageNumber =
                                                                int.tryParse(
                                                                  pageController
                                                                      .text,
                                                                ) ??
                                                                1;

                                                            if (pageNumber <
                                                                    1 ||
                                                                pageNumber >
                                                                    numPageAll) {
                                                              // อัปเดตข้อความแจ้งเตือน
                                                              setState(() {
                                                                errorMessage =
                                                                    "กรุณาป้อนเลขหน้า 1 - $numPageAll";
                                                              });
                                                            } else {
                                                              Navigator.pop(
                                                                context,
                                                              ); // ปิด dialog

                                                              // เปิดหน้าใหม่โดยใช้ bookid เดิม และเปลี่ยนเฉพาะ pageid
                                                              //bool? returned = await
                                                              Navigator.push(
                                                                context,
                                                                MaterialPageRoute(
                                                                  builder: (context) => Tri91PageViewHtml(
                                                                    triBookid:
                                                                        widget
                                                                            .triBookid, // ใช้ค่าเดิม
                                                                    triPageid:
                                                                        pageNumber, // ใช้ค่าที่ป้อนมา
                                                                    triBookline:
                                                                        '1',
                                                                    chkSearch:
                                                                        '',
                                                                    isMobile: widget
                                                                        .isMobile,
                                                                    online: widget
                                                                        .online,
                                                                  ),
                                                                ),
                                                              );
                                                            }
                                                          }
                                                        },
                                                        child: const Text(
                                                          'ยืนยัน',
                                                        ),
                                                      ),
                                                    ],
                                                  );
                                                },
                                              );
                                            },
                                          );
                                        },
                                        label: const ATextDiskplayMedium(
                                          text: 'เปิดระบุหน้า',
                                        ),
                                      ),
                                    ],
                                  ),
                                ],
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                  ),
                  Expanded(
                    flex: widget.isMobile ? 4 : 3,
                    child: SearchShowPagesTitleList(
                      bookid: widget.triBookid,
                      isMobile: widget.isMobile,
                      online: widget.online,
                      bookTitle: bookTitleTri91,
                    ),
                  ),
                ],
              ),
            ),
          );
  }

  void _showSnackbar(BuildContext context, String info) {
    final snackBar = SnackBar(
      content: Text(info),
      duration: const Duration(seconds: 1),
    );

    ScaffoldMessenger.of(context).showSnackBar(snackBar);
  }

  // ปุ่ม "เปิดในโหมดเว็บ" ใช้ร่วมกันระหว่าง layout มือถือกับ tablet/desktop
  // กันไม่ให้แก้ URL/ไอคอน/tooltip แล้วลืมแก้อีกจุดจนพฤติกรรมเพี้ยนไปคนละทาง
  Widget _buildOpenWebModeButton(BuildContext context) {
    return Tooltip(
      message: 'เปิดในโหมดเว็บ',
      child: IconButton(
        color: adaptiveTextColor(context),
        icon: const Icon(Icons.language),
        onPressed: () async {
          String code = widget.triBookid;
          String linkPhp = 'tripitaka91_1.php';
          await openLinkInNewTab('$tURLmain$linkPhp?book_code=$code');
        },
      ),
    );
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

import 'dart:convert';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:http/http.dart' as http;
import 'package:provider/provider.dart';
import 'package:share_plus/share_plus.dart';
import 'package:tripitaka91/utils/constants/api_constants.dart';
import 'package:tripitaka91/utils/db_helper/db_helper.dart';
import 'package:tripitaka91/utils/img_service/shared_image_generator.dart';
import 'package:tripitaka91/utils/launch_url/launch_url.dart';
import 'package:tripitaka91/utils/models/users.dart';
import 'package:tripitaka91/utils/pdf_export/export_title_list_pdf.dart';
import 'package:tripitaka91/utils/pdf_export/fetch_all_paginated.dart';
import 'package:tripitaka91/utils/pdf_viewer/open_asset_pdf.dart';
import 'package:tripitaka91/utils/play_audio/audio_manager.dart';
import 'package:tripitaka91/utils/providers/user_provider.dart';
import 'package:tripitaka91/utils/shared_preferences/shared_user.dart';
import 'package:tripitaka91/utils/text_title_replace/text_title_replace.dart';
import 'package:tripitaka91/utils/theme/theme_helpers.dart';
import 'package:tripitaka91/widget/audio/edit_speak.dart';
import 'package:tripitaka91/widget/auto_text/auto_text.dart';
import 'package:tripitaka91/widget/dialogs/edit_dhamma_topic_dialog.dart';
import 'package:tripitaka91/widget/dialogs/online_speech_consent_dialog.dart';
import 'package:tripitaka91/widget/login/loading_dialog.dart';
import 'package:tripitaka91/features/book/pageviews_html.dart';
import 'package:tripitaka91/features/book/toc_widgets.dart';
import 'package:tripitaka91/widget/screen/respond_screen.dart';
import 'package:tripitaka91/widget/volume_helper/volume_helper.dart';

class ShowTitlePages extends StatefulWidget {
  final String wordSearch;
  final bool isM;
  final String menuMain;
  final List<List<String>> menuList;
  final bool online;
  const ShowTitlePages({
    super.key,
    required this.wordSearch,
    required this.isM,
    required this.menuMain,
    required this.menuList,
    required this.online,
  });

  @override
  State<ShowTitlePages> createState() => _ShowTitlePagesState();
}

class _ShowTitlePagesState extends State<ShowTitlePages> {
  List<String> dataTitle = [];
  int loadedRecordsTitle = 0;
  int? totalRecordsTitle;
  bool loadingTitle = false;
  bool hasMoreData = true;
  int pageTitle = 1;
  late TextTitleReplace textTitleReplace;
  final ScrollController _scrollControllerTitle = ScrollController();

  AudioPlayerManager audioPlayerManager = AudioPlayerManager();
  final SharedImageGenerator sharedImageGenerator = SharedImageGenerator();
  final SharedImageLocal sharedImageLocal = SharedImageLocal();
  final volumeHelper = VolumeHelper();

  @override
  void initState() {
    super.initState();
    textTitleReplace = TextTitleReplace();
    _scrollControllerTitle.addListener(_scrollListener);
    widget.online ? _fetchDataTitle() : _fetchDataTitleDB();
  }

  @override
  void dispose() {
    audioPlayerManager.dispose();
    super.dispose();
  }

  void _scrollListener() {
    if (_scrollControllerTitle.offset >=
            _scrollControllerTitle.position.maxScrollExtent &&
        !_scrollControllerTitle.position.outOfRange) {
      widget.online ? _fetchDataTitle() : _fetchDataTitleDB();
    }
  }

  Future<void> _fetchDataTitleDB() async {
    int recordsPerPage = 10;
    if (!loadingTitle && hasMoreData) {
      setState(() {
        loadingTitle = true;
      });

      try {
        List<String> newData = await DatabaseHelper().fetchTitlesDetail(
          widget.wordSearch.replaceAll(' ', '%'),
          (pageTitle - 1) * recordsPerPage,
          recordsPerPage,
        );
        final total = pageTitle == 1
            ? await DatabaseHelper().countTitlesDetail(
                widget.wordSearch.replaceAll(' ', '%'),
              )
            : totalRecordsTitle;

        if (!mounted) return;
        setState(() {
          loadedRecordsTitle += newData.length;
          dataTitle.addAll(newData);
          totalRecordsTitle =
              total ?? (newData.isEmpty ? loadedRecordsTitle : null);
          hasMoreData = newData.isNotEmpty;
          loadingTitle = false;
          pageTitle++;
        });
      } catch (e) {
        // ignore: avoid_print
        print('Database Error: $e');
        if (!mounted) return;
        setState(() {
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
        Uri.parse(tURLtitleShow),
        body: {
          'wordsearch': widget.wordSearch.replaceAll(' ', '%'),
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
          setState(() {
            loadedRecordsTitle += newData.length;
            dataTitle.addAll(newData);
            totalRecordsTitle = total ?? totalRecordsTitle;
            if (newData.isEmpty) totalRecordsTitle ??= loadedRecordsTitle;
            hasMoreData = newData.isNotEmpty;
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
              hasMoreData = false;
            }
            loadingTitle = false;
          });
        }
      } else {
        // ignore: avoid_print
        print('HTTP Error: ${response.statusCode}');
        setState(() => loadingTitle = false);
      }
    }
  }

  void _showSnackbar(BuildContext context, String info) {
    final snackBar = SnackBar(
      content: Text(info),
      duration: const Duration(seconds: 1),
    );

    ScaffoldMessenger.of(context).showSnackBar(snackBar);
  }

  // แถบหัวของรายการ (ชื่อส่วน + คำอธิบายสีป้าย + ปุ่มส่งออก PDF) — ปุ่มคัดลอก/
  // แชร์/เว็บของหมวดนี้อยู่ใน AppBar อยู่แล้ว
  Widget _buildTableHeader() {
    final narrow =
        MediaQuery.sizeOf(context).width <=
        ResponsiveLayoutClass.mobileMaxWidth;
    return TocSectionHeader(
      title: tocTitleWithCount(totalRecordsTitle, loadedRecordsTitle),
      padding: narrow
          ? const EdgeInsets.fromLTRB(12, 10, 4, 10)
          : const EdgeInsets.fromLTRB(16, 10, 8, 10),
      actions: [
        TocToolbarButton(
          icon: Icons.picture_as_pdf_outlined,
          tooltip: 'ส่งออกเป็น PDF',
          onPressed: _exportPdf,
        ),
      ],
    );
  }

  // ดึงผลค้นหาหน้าเดียว (ไม่แก้ state ของ list ที่เลื่อนอยู่บนจอ) ใช้เฉพาะตอน
  // ส่งออก PDF ที่ต้องมีผลค้นหา "ทั้งหมด" ไม่ใช่แค่ส่วนที่โหลดมาแล้ว
  Future<List<String>> _fetchTitlePageForExport(int page) async {
    Users? users = await getUsersList();
    String tmpUser = users?.username ?? 'guest';
    final response = await http.post(
      Uri.parse(tURLtitleShow),
      body: {
        'wordsearch': widget.wordSearch.replaceAll(' ', '%'),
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

  // รวบรวมผลค้นหา "ทั้งหมด" (ไม่ใช่แค่ที่โหลดมาแล้วใน dataTitle ตามการเลื่อนจอ)
  // ให้เป็นข้อมูลสำหรับสร้าง PDF สารบัญแนวตั้ง
  Future<void> _exportPdf() async {
    LoadingDialog.show(context);
    final allTitles = widget.online
        ? await fetchAllPaginated(_fetchTitlePageForExport)
        : await DatabaseHelper().fetchAllTitlesDetail(
            widget.wordSearch.replaceAll(' ', '%'),
          );
    // ignore: use_build_context_synchronously
    LoadingDialog.hide(context);

    final entries = allTitles.map((raw) {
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

    await exportTitleListAsPdf(title: widget.wordSearch, entries: entries);
  }

  Widget _showText(String title, bool marked) {
    // บนมือถือใช้ฟอนต์เริ่มต้นของแอป (ไม่ใช่ THSarabunNew) ขนาด 18 ให้ตรงกับ
    // การ์ดหัวข้อในกล่องค้นหา "สารบัญหัวข้อธรรม" ของหน้าอ่าน (titleCardSub ใน
    // pageviews_html.dart) ส่วนจอกว้าง/เดสก์ท็อปใช้ THSarabunNew ขนาด 23
    // (มี height ชดเชย line height ตามธรรมชาติที่สูงของฟอนต์นี้) — เหมือน
    // show_title_list.dart
    final color = marked ? tocMarkedColor(context) : adaptiveTextColor(context);
    final weight = marked ? FontWeight.w600 : FontWeight.normal;
    final TextStyle style = widget.isM
        ? TextStyle(
            fontSize: 18.0,
            height: 1.4,
            color: color,
            fontWeight: weight,
          )
        : TextStyle(
            fontFamily: 'THSarabunNew',
            fontSize: 23.0,
            height: 1.5,
            color: color,
            fontWeight: weight,
          );
    return Text(title.trim(), style: style);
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
        hasMoreData = true;
        loadingTitle = false;
        pageTitle = 1;
        widget.online ? _fetchDataTitle() : _fetchDataTitleDB();
      },
    );
  }

  @override
  Widget build(BuildContext context) {
    // ใช้ UserProvider แทนการ getUsersList() ครั้งเดียวใน initState เดิม
    // เพื่อให้ปุ่มแก้ไข/แจ้งอ่านอัปเดตทันทีหลัง login
    final usersChk = context.watch<UserProvider>().user;
    final screenWidth = MediaQuery.sizeOf(context).width;
    // การ์ด/ขอบใช้ความกว้างจอจริง (เมนูฝั่งมือถือส่ง isM = true มาแม้บนจอกว้าง)
    final narrow = screenWidth <= ResponsiveLayoutClass.mobileMaxWidth;
    final showDetailsBelowTitle =
        widget.isM || screenWidth <= ResponsiveLayoutClass.tabletMaxWidth;
    return Scaffold(
      appBar: AppBar(
        title: ATextDiskplayMedium(text: widget.wordSearch),
        actions: [
          Tooltip(
            message: 'เปิดในโหมดเว็บ',
            child: IconButton(
              color: Colors.white,
              icon: const Icon(Icons.language),
              onPressed: () async {
                String searchText = widget.wordSearch;
                int index = widget.menuList.indexWhere(
                  (element) => element[0] == searchText,
                );
                if (index == -1) {
                  _showSnackbar(context, 'ไม่พบข้อมูลเมนูที่ตรงกัน');
                  return;
                }
                String bookcode = widget.menuList[index][0];
                String sub1 = '';
                if (widget.menuMain != '9.3') {
                  String text = bookcode;

                  // หาข้อความที่อยู่ในวงเล็บโดยใช้ Regex
                  RegExp regExp = RegExp(r"\((.*?)\)");
                  Iterable<Match> matches = regExp.allMatches(text);
                  List<String> extractedTexts = [];
                  for (Match match in matches) {
                    // เพิ่มข้อความที่อยู่ในวงเล็บลงใน List
                    extractedTexts.add(match.group(1)!);
                  }
                  if (extractedTexts.isNotEmpty) {
                    sub1 = "(${extractedTexts.join(", ")})";
                  }
                }

                String code = widget.menuMain;
                String sub = widget.menuList[index][1];
                String linkPhp = 'tripitaka91_1.php';
                if (sub1.isNotEmpty) {
                  await openLinkInNewTab(
                    '$tURLmain$linkPhp?book_code=$code&sub=$sub&sub1=$sub1',
                  );
                } else {
                  await openLinkInNewTab(
                    '$tURLmain$linkPhp?book_code=$code&sub=$sub',
                  );
                }
              },
            ),
          ),
          IconButton(
            color: Colors.white,
            icon: const Icon(Icons.copy),
            onPressed: () {
              String searchText = widget.wordSearch;
              int index = widget.menuList.indexWhere(
                (element) => element[0] == searchText,
              );
              String bookcode = widget.menuList[index][0];
              String sub1 = '';
              if (widget.menuMain != '9.3') {
                String text = bookcode;

                // หาข้อความที่อยู่ในวงเล็บโดยใช้ Regex
                RegExp regExp = RegExp(r"\((.*?)\)");
                Iterable<Match> matches = regExp.allMatches(text);
                List<String> extractedTexts = [];
                for (Match match in matches) {
                  // เพิ่มข้อความที่อยู่ในวงเล็บลงใน List
                  extractedTexts.add(match.group(1)!);
                }
                if (extractedTexts.isNotEmpty) {
                  sub1 = "(${extractedTexts.join(", ")})";
                }
              }

              String code = widget.menuMain;
              String sub = widget.menuList[index][1];
              String linkPhp = 'tripitaka91_1.php';
              if (sub1.isNotEmpty) {
                Clipboard.setData(
                  ClipboardData(
                    text:
                        '$tURLmain$linkPhp?book_code=$code&sub=$sub&sub1=$sub1',
                  ),
                );
              } else {
                Clipboard.setData(
                  ClipboardData(
                    text: '$tURLmain$linkPhp?book_code=$code&sub=$sub',
                  ),
                );
              }

              _showSnackbar(context, 'คัดลอกข้อมูลเรียบร้อยแล้ว');
            },
          ),
          IconButton(
            color: Colors.white,
            icon: const Icon(Icons.share),
            onPressed: () async {
              String searchText = widget.wordSearch;
              int index = widget.menuList.indexWhere(
                (element) => element[0] == searchText,
              );
              String bookcode = widget.menuList[index][0];
              String sub1 = '';
              if (widget.menuMain != '9.3') {
                String text = bookcode;

                // หาข้อความที่อยู่ในวงเล็บโดยใช้ Regex
                RegExp regExp = RegExp(r"\((.*?)\)");
                Iterable<Match> matches = regExp.allMatches(text);
                List<String> extractedTexts = [];
                for (Match match in matches) {
                  // เพิ่มข้อความที่อยู่ในวงเล็บลงใน List
                  extractedTexts.add(match.group(1)!);
                }
                if (extractedTexts.isNotEmpty) {
                  sub1 = "(${extractedTexts.join(", ")})";
                }
              }

              String code = widget.menuMain;
              String sub = widget.menuList[index][1];
              String linkPhp = 'tripitaka91_1.php';
              if (sub1.isNotEmpty) {
                await SharePlus.instance.share(
                  ShareParams(
                    text:
                        '$tURLmain$linkPhp?book_code=$code&sub=$sub&sub1=$sub1',
                    subject: bookcode,
                  ),
                );
              } else {
                await SharePlus.instance.share(
                  ShareParams(
                    text: '$tURLmain$linkPhp?book_code=$code&sub=$sub',
                    subject: bookcode,
                  ),
                );
              }
            },
          ),
        ],
      ),
      backgroundColor: adaptivePageColor(context),
      body: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 1280),
          child: Container(
            // จอกว้าง: รายการอยู่ในการ์ดมุมโค้งเหมือนหน้าสารบัญของเล่ม
            // มือถือ: เต็มความกว้าง ไม่เสียพื้นที่ให้ขอบการ์ด
            margin: narrow
                ? EdgeInsets.zero
                : const EdgeInsets.fromLTRB(16, 16, 16, 16),
            clipBehavior: Clip.antiAlias,
            decoration: BoxDecoration(
              color: adaptiveSurfaceColor(context),
              borderRadius: BorderRadius.circular(narrow ? 0 : 16),
              border: narrow
                  ? null
                  : Border.all(color: tocDividerColor(context)),
              boxShadow: narrow
                  ? null
                  : [
                      BoxShadow(
                        color: Colors.black.withValues(alpha: 0.04),
                        blurRadius: 16,
                        offset: const Offset(0, 4),
                      ),
                    ],
            ),
            child: Column(
              children: [
                _buildTableHeader(),
                Expanded(
                  child: NotificationListener(
                    onNotification: (ScrollNotification scrollInfo) {
                      if (scrollInfo is ScrollEndNotification &&
                          scrollInfo.metrics.pixels ==
                              scrollInfo.metrics.maxScrollExtent) {
                        widget.online ? _fetchDataTitle() : _fetchDataTitleDB();
                      }
                      return false;
                    },
                    child: ListView.builder(
                      controller: _scrollControllerTitle,
                      itemCount: loadedRecordsTitle + 1,
                      itemBuilder: (context, index) {
                        if (index == loadedRecordsTitle) {
                          return loadingTitle
                              ? const Padding(
                                  padding: EdgeInsets.symmetric(vertical: 24),
                                  child: Center(
                                    child: SizedBox(
                                      width: 28,
                                      height: 28,
                                      child: CircularProgressIndicator(
                                        strokeWidth: 2.5,
                                      ),
                                    ),
                                  ),
                                )
                              : const SizedBox.shrink();
                        }
                        final entry = dataTitle[index];
                        final titleText = textTitleReplace.extractText(entry);
                        final bookBlue = textTitleReplace.getBookBlue(entry);
                        final bookRed = textTitleReplace.getBookRed(entry);
                        final titleWithoutReference = titleText.replaceAll(
                          bookBlue,
                          '',
                        );
                        final bookIds = textTitleReplace.getBookId(entry);
                        final pageId = textTitleReplace.getPageId(entry);
                        final bookLine = textTitleReplace.getLineId(entry);
                        final pageSub = textTitleReplace.getPageSubFromTitle(
                          entry,
                          bookIds,
                          pageId,
                        );
                        final topicUrl =
                            '$tURLmain$bookIds-$pageId$pageSub-$bookLine.htm';
                        final marked =
                            textTitleReplace.getMark(entry) == 'TRUE';
                        final actionSize = widget.isM ? 20.0 : 18.0;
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
                                String noTitleCate = textTitleReplace.getCate(
                                  entry,
                                );
                                String noTitle = textTitleReplace.getNo(entry);

                                final txtTitle = textTitleReplace.replaceText(
                                  titleText,
                                  bookBlue,
                                );

                                String filename = noTitleCate.replaceAll(
                                  '.',
                                  '',
                                );
                                filename =
                                    '$filename-$noTitle-$bookIds-$pageId$pageSub-$bookLine';
                                await audioPlayerManager.playAudio(
                                  '1',
                                  filename,
                                  txtTitle,
                                );
                                // ignore: use_build_context_synchronously
                                LoadingDialog.hide(context);
                              },
                            ),
                          TocRowAction(
                            icon: Icons.copy_rounded,
                            tooltip: 'คัดลอก',
                            size: actionSize,
                            color: iconColor,
                            onTap: () async {
                              await Clipboard.setData(
                                ClipboardData(
                                  text:
                                      '$titleWithoutReference สรุปเนื้อความจากพระไตรปิฎก ฉบับ มมร. เล่ม $bookIds หน้า $pageId บรรทัด $bookLine อ่านรายละเอียด -> $topicUrl',
                                ),
                              );
                              if (!context.mounted) return;
                              _showSnackbar(
                                context,
                                'คัดลอกข้อมูลเรียบร้อยแล้ว',
                              );
                            },
                          ),
                          TocRowAction(
                            icon: Icons.share_rounded,
                            tooltip: 'แชร์เป็นรูปภาพ',
                            size: actionSize,
                            color: iconColor,
                            onTap: () async {
                              sharedImageGenerator.generateAndShare(
                                context: context,
                                bookTitle: '$titleWithoutReference ',
                                bookid: bookIds,
                                pageid: '$pageId$pageSub',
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
                          if (usersChk != null)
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
                                        titleText,
                                        textTitleReplace.getNo(entry),
                                        textTitleReplace.getCate(entry),
                                      );
                                      break;
                                    case 'speak':
                                      showDialog(
                                        context: context,
                                        builder: (BuildContext context) {
                                          return AlertDialog(
                                            contentPadding:
                                                const EdgeInsets.all(5),
                                            title: const Text(
                                              'แจ้งการอ่านออกเสียง',
                                            ),
                                            content: const EditSpeakScreen(
                                              comments: '-',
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
                                      break;
                                  }
                                },
                                itemBuilder: (context) => [
                                  if (usersChk.levelAccess == '1')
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
                        return TocRow(
                          number: index + 1,
                          highlighted: marked,
                          stacked: showDetailsBelowTitle,
                          title: _showText(titleWithoutReference, marked),
                          blueRef: textTitleReplace.extractRemainingText(entry),
                          redRef: bookRed.trim().isEmpty
                              ? ''
                              : 'เล่มสีแดง $bookRed',
                          actionsBuilder: buildActions,
                          onTap: () {
                            audioPlayerManager.stop();
                            if (dataTitle[index].contains(
                              'ประกาศวิธีปฏิบัติของผู้นำเงินและทองมาบำรุงวัด',
                            )) {
                              openAssetPdf('1592.pdf');
                              return;
                            }
                            if (dataTitle[index].contains(
                              'ประกาศวัดสามแยก ไม่รับเงินทองจากภิกษุ สามเณร ชี รวมทั้งเงินสงฆ์ของวัดอื่นๆ',
                            )) {
                              openAssetPdf('1383.pdf');
                              return;
                            }
                            if ((textTitleReplace.getBookId(dataTitle[index]) ==
                                    '0') ||
                                (dataTitle[index].contains("กฎหมายทั่วไป"))) {
                              Navigator.push(
                                context,
                                MaterialPageRoute(
                                  builder: (context) => Tri91PageViewHtml(
                                    triBookid: '1',
                                    triPageid: 0,
                                    triBookline: textTitleReplace.getLineId(
                                      dataTitle[index],
                                    ),
                                    chkSearch: widget.wordSearch,
                                    isMobile: widget.isM,
                                    online: widget.online,
                                  ),
                                ),
                              );
                            } else {
                              Navigator.push(
                                context,
                                MaterialPageRoute(
                                  builder: (context) => Tri91PageViewHtml(
                                    triBookid: textTitleReplace.getBookId(
                                      dataTitle[index],
                                    ),
                                    triPageid: int.parse(
                                      textTitleReplace.getPageId(
                                        dataTitle[index],
                                      ),
                                    ),
                                    triBookline: textTitleReplace.getLineId(
                                      dataTitle[index],
                                    ),
                                    triBookPageSub: textTitleReplace
                                        .getPageSubFromTitle(
                                          dataTitle[index],
                                          textTitleReplace.getBookId(
                                            dataTitle[index],
                                          ),
                                          textTitleReplace.getPageId(
                                            dataTitle[index],
                                          ),
                                        ),
                                    chkSearch: widget.wordSearch,
                                    isMobile: widget.isM,
                                    online: widget.online,
                                  ),
                                ),
                              );
                            }
                          },
                        );
                      },
                    ),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

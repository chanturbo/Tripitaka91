import 'dart:convert';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:http/http.dart' as http;
import 'package:provider/provider.dart';
import 'package:share_plus/share_plus.dart';
import 'package:substring_highlight/substring_highlight.dart';
import 'package:tripitaka91/utils/constants/api_constants.dart';
import 'package:tripitaka91/utils/db_helper/db_helper.dart';
import 'package:tripitaka91/utils/img_service/shared_image_generator.dart';
import 'package:tripitaka91/utils/launch_url/launch_url.dart';
import 'package:tripitaka91/utils/models/users.dart';
import 'package:tripitaka91/utils/pdf_export/export_title_list_pdf.dart';
import 'package:tripitaka91/utils/pdf_export/fetch_all_paginated.dart';
import 'package:tripitaka91/utils/play_audio/audio_manager.dart';
import 'package:tripitaka91/utils/providers/user_provider.dart';
import 'package:tripitaka91/utils/shared_preferences/shared_user.dart';
import 'package:tripitaka91/utils/text_title_replace/text_title_replace.dart';
import 'package:tripitaka91/utils/theme/theme_helpers.dart';
import 'package:tripitaka91/widget/audio/edit_speak.dart';
import 'package:tripitaka91/widget/auto_text/auto_text.dart';
import 'package:tripitaka91/widget/common/circular_icon_button.dart';
import 'package:tripitaka91/widget/dialogs/edit_dhamma_topic_dialog.dart';
import 'package:tripitaka91/widget/dialogs/online_speech_consent_dialog.dart';
import 'package:tripitaka91/widget/login/loading_dialog.dart';
import 'package:tripitaka91/features/book/pageviews_html.dart';
import 'package:tripitaka91/widget/volume_helper/volume_helper.dart';

class SearchShowPagesTitleList extends StatefulWidget {
  final String bookid;
  final bool isMobile;
  final bool online;
  // ชื่อหนังสือ (เช่น "มหาวิภังค์ เล่ม ๑ ภาค ๑") ต่อจาก "เล่ม X" ในหัวเรื่อง
  // PDF ที่ส่งออก — ว่างได้ถ้าผู้เรียกไม่มีให้ (ไม่กระทบการแสดงผลหน้าจอปกติ)
  final String bookTitle;
  const SearchShowPagesTitleList({
    super.key,
    required this.bookid,
    required this.isMobile,
    required this.online,
    this.bookTitle = '',
  });

  @override
  State<SearchShowPagesTitleList> createState() =>
      _SearchShowPagesTitleListState();
}

class _SearchShowPagesTitleListState extends State<SearchShowPagesTitleList> {
  List<String> dataTitle = [];
  int loadedRecordsTitle = 0;
  bool loadingTitle = false;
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
    widget.online ? _fetchDataTitle() : _fetchDataTitleInBook();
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
      widget.online ? _fetchDataTitle() : _fetchDataTitleInBook();
    }
  }

  Future<void> _fetchDataTitleInBook() async {
    int recordsPerPage = 10;
    if (!loadingTitle) {
      setState(() {
        loadingTitle = true;
      });

      try {
        List<String> newData = await DatabaseHelper().fetchTitlesInBook(
          widget.bookid,
          (pageTitle - 1) * recordsPerPage,
          recordsPerPage,
        );

        if (!mounted) return;
        setState(() {
          loadedRecordsTitle += newData.length;
          dataTitle.addAll(newData);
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
    if (!loadingTitle) {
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
          'bookid': widget.bookid,
          'token': tSecretAPIKey,
          'username': tmpUser,
          'page': pageTitle.toString(),
        },
      );

      if (!mounted) return;

      if (response.statusCode == 200) {
        var json = response.body;
        var jsonResponse = jsonDecode(json);

        if (jsonResponse['success'] == true) {
          List<String> newData = List<String>.from(jsonResponse['message']);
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
            loadingTitle = false;
          });
        }
      } else {
        // ignore: avoid_print
        print('HTTP Error: ${response.statusCode}');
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

  // ปุ่ม "เปิดในโหมดเว็บ" ของแถบหัวตาราง (เหมือนปุ่มเดียวกันใน bookshow_title.dart)
  Widget _buildOpenWebModeButton(BuildContext context) {
    return Tooltip(
      message: 'เปิดในโหมดเว็บ',
      child: IconButton(
        color: adaptiveTextColor(context),
        icon: const Icon(Icons.language),
        iconSize: 18,
        visualDensity: VisualDensity.compact,
        padding: EdgeInsets.zero,
        constraints: const BoxConstraints(),
        onPressed: () async {
          String code = widget.bookid;
          String linkPhp = 'tripitaka91_1.php';
          await openLinkInNewTab('$tURLmain$linkPhp?book_code=$code');
        },
      ),
    );
  }

  // แถบหัวตารางแบบหน้าเว็บ (#, รายละเอียด) ให้หน้าดูเป็นตารางเหมือนบนเว็บ
  Widget _buildTableHeader() {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
      decoration: BoxDecoration(
        color: Colors.grey.shade100,
        border: Border(bottom: BorderSide(color: Colors.grey.shade300)),
      ),
      child: Row(
        children: [
          SizedBox(
            width: 32,
            child: Text(
              '#',
              style: TextStyle(
                fontWeight: FontWeight.bold,
                color: Colors.grey.shade700,
              ),
            ),
          ),
          Expanded(
            child: SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              child: Row(
                children: [
                  const Icon(Icons.book, size: 20, color: Colors.blue),
                  const ATextBodyMedium(text: ' สารบัญหัวข้อธรรม'),
                  const SizedBox(width: 10),
                  IconButton(
                    color: adaptiveTextColor(context),
                    icon: const Icon(Icons.copy),
                    iconSize: 18,
                    visualDensity: VisualDensity.compact,
                    padding: EdgeInsets.zero,
                    constraints: const BoxConstraints(),
                    onPressed: () {
                      String code = widget.bookid;
                      String linkPhp = 'tripitaka91_1.php';
                      Clipboard.setData(
                        ClipboardData(
                          text: '$tURLmain$linkPhp?book_code=$code',
                        ),
                      );
                      _showSnackbar(context, 'คัดลอกข้อมูลเรียบร้อยแล้ว');
                    },
                  ),
                  const SizedBox(width: 10),
                  IconButton(
                    color: adaptiveTextColor(context),
                    icon: const Icon(Icons.share),
                    iconSize: 18,
                    visualDensity: VisualDensity.compact,
                    padding: EdgeInsets.zero,
                    constraints: const BoxConstraints(),
                    onPressed: () async {
                      String code = widget.bookid;
                      String linkPhp = 'tripitaka91_1.php';
                      await SharePlus.instance.share(
                        ShareParams(
                          text: '$tURLmain$linkPhp?book_code=$code',
                          subject: 'สารบัญหัวข้อธรรม เล่ม $code',
                        ),
                      );
                    },
                  ),
                  const SizedBox(width: 10),
                  _buildOpenWebModeButton(context),
                  const SizedBox(width: 10),
                  Tooltip(
                    message: 'ส่งออกเป็น PDF',
                    child: IconButton(
                      color: adaptiveTextColor(context),
                      icon: const Icon(Icons.picture_as_pdf),
                      iconSize: 18,
                      visualDensity: VisualDensity.compact,
                      padding: EdgeInsets.zero,
                      constraints: const BoxConstraints(),
                      onPressed: _exportPdf,
                    ),
                  ),
                ],
              ),
            ),
          ),
        ],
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
        'bookid': widget.bookid,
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

  // รวบรวมหัวข้อ "ทั้งเล่ม" (ไม่ใช่แค่ที่โหลดมาแล้วใน dataTitle ตามการเลื่อนจอ)
  // ให้เป็นข้อมูลสำหรับสร้าง PDF สารบัญแนวตั้ง
  Future<void> _exportPdf() async {
    LoadingDialog.show(context);
    final allTitles = widget.online
        ? await fetchAllPaginated(_fetchTitlePageForExport)
        : await DatabaseHelper().fetchAllTitlesInBook(widget.bookid);
    // ignore: use_build_context_synchronously
    LoadingDialog.hide(context);

    final entries = allTitles.map((raw) {
      final detail =
          '${textTitleReplace.extractText(raw).replaceAll(textTitleReplace.getBookBlue(raw), '')} ';
      return TitleListPdfEntry(
        detail: detail,
        blueTag: textTitleReplace.extractRemainingText(raw),
        redTag: 'เล่มสีแดง ${textTitleReplace.getBookRed(raw)}',
        bookId: textTitleReplace.getBookId(raw),
        pageId: textTitleReplace.getPageId(raw),
        lineId: textTitleReplace.getLineId(raw),
      );
    }).toList();

    await exportTitleListAsPdf(
      title: 'สารบัญหัวข้อธรรม เล่ม ${widget.bookid} ${widget.bookTitle}',
      entries: entries,
    );
  }

  // ป้ายเล่ม/หน้าแบบ chip มุมโค้ง แทนทรงริบบิ้นสามเหลี่ยมคู่เดิม
  // (DoubleTriangleRectangleClipper) ให้ดูสะอาดและเข้ากับโทนมุมโค้ง/การ์ด
  // ที่เหลือของแอปมากขึ้น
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

  Widget _showText(String title, String mark) {
    const double titleFontSize = 22.0;
    // THSarabunNew มี line height ตามธรรมชาติสูง กำหนด height ตรงๆ เพื่อบีบ
    // ความสูงแถวลง ปรับค่านี้ขึ้น/ลงได้ถ้ายังไม่พอดี
    const double titleLineHeight = 1.6;
    if (mark == 'TRUE') {
      return SubstringHighlight(
        text: title,
        term: title,
        textStyle: const TextStyle(
          fontFamily: 'THSarabunNew',
          fontSize: titleFontSize,
          height: titleLineHeight,
        ),
      );
    } else {
      return Text(
        title,
        style: const TextStyle(
          fontFamily: 'THSarabunNew',
          fontSize: titleFontSize,
          height: titleLineHeight,
        ),
      );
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
        loadingTitle = false;
        pageTitle = 1;
        widget.online ? _fetchDataTitle() : _fetchDataTitleInBook();
      },
    );
  }

  @override
  Widget build(BuildContext context) {
    // ใช้ UserProvider แทนการ getUsersList() ครั้งเดียวใน initState เดิม
    // เพื่อให้ปุ่มแก้ไข/แจ้งอ่านอัปเดตทันทีหลัง login
    final usersChk = context.watch<UserProvider>().user;
    return Scaffold(
      body: Column(
        children: [
          _buildTableHeader(),
          Expanded(
            child: NotificationListener(
              onNotification: (ScrollNotification scrollInfo) {
                if (scrollInfo is ScrollEndNotification &&
                    scrollInfo.metrics.pixels ==
                        scrollInfo.metrics.maxScrollExtent) {
                  widget.online ? _fetchDataTitle() : _fetchDataTitleInBook();
                }
                return false;
              },
              child: ListView.builder(
                controller: _scrollControllerTitle,
                itemCount: loadedRecordsTitle + 1,
                itemBuilder: (context, index) {
                  if (index == loadedRecordsTitle) {
                    return loadingTitle
                        ? const Center(child: CircularProgressIndicator())
                        : (loadedRecordsTitle == 0)
                        ? SizedBox(
                            child: Column(
                              children: [
                                Center(
                                  child: ATextTitleLarge(
                                    text:
                                        'เล่ม ${widget.bookid} ไม่พบหัวข้อธรรมสำหรับแสดงผล',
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
                          )
                        : const SizedBox.shrink();
                  }
                  return Material(
                    // สลับสีพื้นหลังระหว่างแถวคู่/คี่ เหมือนตารางบนหน้าเว็บ
                    // ใช้ Material แทน Container เพราะ ListTile ต้องวาด ink splash
                    // บน Material ที่ใกล้ที่สุด ถ้าใช้ Container/ColoredBox คั่นกลาง
                    // จะบังเงา ripple ตอนแตะ (Flutter เตือน "ink splashes may be
                    // invisible")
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
                                  fontSize: widget.isMobile ? 14.0 : 15.0,
                                  fontWeight: FontWeight.w600,
                                ),
                              ),
                            ),
                          ),
                          title: Row(
                            crossAxisAlignment: CrossAxisAlignment.center,
                            children: [
                              Expanded(
                                child: _showText(
                                  '${textTitleReplace.extractText(dataTitle[index]).replaceAll(textTitleReplace.getBookBlue(dataTitle[index]), '')} ',
                                  textTitleReplace.getMark(dataTitle[index]),
                                ),
                              ),
                              const SizedBox(width: 6),
                              if (widget.online || volumeHelper.showVolume)
                                CircularIconButton(
                                  icon: Icons.volume_up,
                                  size: widget.isMobile ? 25 : 20,
                                  color: Colors.blue[300]!,
                                  onTap: () async {
                                    if (!await ensureOnlineSpeechConsent(
                                      context,
                                    )) {
                                      return;
                                    }
                                    // ignore: use_build_context_synchronously
                                    LoadingDialog.show(context);
                                    String bookIds = textTitleReplace.getBookId(
                                      dataTitle[index],
                                    );
                                    String pageId = textTitleReplace.getPageId(
                                      dataTitle[index],
                                    );
                                    String bookLine = textTitleReplace
                                        .getLineId(dataTitle[index]);
                                    String noTitleCate = textTitleReplace
                                        .getCate(dataTitle[index]);
                                    String noTitle = textTitleReplace.getNo(
                                      dataTitle[index],
                                    );
                                    String pageSub = textTitleReplace
                                        .getPageSubFromTitle(
                                          dataTitle[index],
                                          bookIds,
                                          pageId,
                                        );

                                    String txtTitle = textTitleReplace
                                        .replaceText(
                                          textTitleReplace.extractText(
                                            dataTitle[index],
                                          ),
                                          textTitleReplace.getBookBlue(
                                            dataTitle[index],
                                          ),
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
                              CircularIconButton(
                                icon: Icons.share,
                                size: widget.isMobile ? 21 : 16,
                                color: Colors.blue[300]!,
                                onTap: () async {
                                  String bookIds = textTitleReplace.getBookId(
                                    dataTitle[index],
                                  );
                                  String pageId = textTitleReplace.getPageId(
                                    dataTitle[index],
                                  );
                                  String bookLine = textTitleReplace.getLineId(
                                    dataTitle[index],
                                  );
                                  String pageSub = textTitleReplace
                                      .getPageSubFromTitle(
                                        dataTitle[index],
                                        bookIds,
                                        pageId,
                                      );
                                  String txtTitle =
                                      '${textTitleReplace.extractText(dataTitle[index]).replaceAll(textTitleReplace.getBookBlue(dataTitle[index]), '')} ';
                                  sharedImageGenerator.generateAndShare(
                                    context: context,
                                    bookTitle: txtTitle.replaceAll('', ''),
                                    bookid: bookIds,
                                    pageid: '$pageId$pageSub',
                                    lineid: bookLine,
                                    bookBlue: textTitleReplace.getBookBlue(
                                      dataTitle[index],
                                    ),
                                    bookRed: textTitleReplace.getBookRed(
                                      dataTitle[index],
                                    ),
                                  );
                                },
                              ),
                              PopupMenuButton<String>(
                                padding: EdgeInsets.zero,
                                icon: Icon(
                                  Icons.more_vert,
                                  size: widget.isMobile ? 21 : 16,
                                  color: Colors.blue[300],
                                ),
                                onSelected: (value) async {
                                  String bookIds = textTitleReplace.getBookId(
                                    dataTitle[index],
                                  );
                                  String pageId = textTitleReplace.getPageId(
                                    dataTitle[index],
                                  );
                                  String bookLine = textTitleReplace.getLineId(
                                    dataTitle[index],
                                  );
                                  String pageSub = textTitleReplace
                                      .getPageSubFromTitle(
                                        dataTitle[index],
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
                                          '${textTitleReplace.extractText(dataTitle[index]).replaceAll(textTitleReplace.getBookBlue(dataTitle[index]), '')} ';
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
                                          dataTitle[index],
                                        ),
                                        textTitleReplace.getNo(
                                          dataTitle[index],
                                        ),
                                        textTitleReplace.getCate(
                                          dataTitle[index],
                                        ),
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
                                  if (usersChk != null &&
                                      usersChk.levelAccess == '1')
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
                              SingleChildScrollView(
                                scrollDirection: Axis.horizontal,
                                child: Row(
                                  children: [
                                    _tagChip(
                                      '${textTitleReplace.extractRemainingText(dataTitle[index])} ',
                                      Colors.blue[900]!,
                                    ),
                                    const SizedBox(width: 10),
                                    _tagChip(
                                      'เล่มสีแดง ${textTitleReplace.getBookRed(dataTitle[index])}',
                                      Colors.red,
                                    ),
                                  ],
                                ),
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
                                  chkSearch: '',
                                  isMobile: widget.isMobile,
                                  online: widget.online,
                                  highlightCurrentTopic: true,
                                ),
                              ),
                            );
                          },
                        ),
                        Divider(
                          height: 1,
                          thickness: 1,
                          color: Colors.grey.shade300,
                        ),
                      ],
                    ),
                  );
                },
              ),
            ),
          ),
        ],
      ),
    );
  }
}

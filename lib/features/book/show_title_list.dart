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

class SearchShowPagesTitleList extends StatefulWidget {
  final String bookid;
  final bool isMobile;
  final bool online;
  // ชื่อหนังสือ (เช่น "มหาวิภังค์ เล่ม ๑ ภาค ๑") ต่อจาก "เล่ม X" ในหัวเรื่อง
  // PDF ที่ส่งออก — ว่างได้ถ้าผู้เรียกไม่มีให้ (ไม่กระทบการแสดงผลหน้าจอปกติ)
  final String bookTitle;
  final Widget? bookHeader;
  const SearchShowPagesTitleList({
    super.key,
    required this.bookid,
    required this.isMobile,
    required this.online,
    this.bookTitle = '',
    this.bookHeader,
  });

  @override
  State<SearchShowPagesTitleList> createState() =>
      _SearchShowPagesTitleListState();
}

class _SearchShowPagesTitleListState extends State<SearchShowPagesTitleList> {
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
    widget.online ? _fetchDataTitle() : _fetchDataTitleInBook();
  }

  @override
  void dispose() {
    _scrollControllerTitle.dispose();
    audioPlayerManager.dispose();
    super.dispose();
  }

  void _scrollListener() {
    if (!_scrollControllerTitle.hasClients) return;
    final position = _scrollControllerTitle.position;
    if (position.hasContentDimensions &&
        position.extentAfter == 0 &&
        !position.outOfRange) {
      _loadNextPage();
    }
  }

  void _loadNextPage() {
    if (!loadingTitle && hasMoreData) {
      widget.online ? _fetchDataTitle() : _fetchDataTitleInBook();
    }
  }

  // จอใหญ่บางจอแสดงข้อมูลหน้าแรกได้ทั้งหมด จึงโหลดต่อเมื่อยังเลื่อนลงไม่ได้
  void _loadMoreIfViewportEmpty() {
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted || !_scrollControllerTitle.hasClients) return;
      if (_scrollControllerTitle.position.maxScrollExtent == 0) {
        _loadNextPage();
      }
    });
  }

  Future<void> _fetchDataTitleInBook() async {
    int recordsPerPage = 10;
    if (!loadingTitle && hasMoreData) {
      setState(() {
        loadingTitle = true;
      });

      try {
        List<String> newData = await DatabaseHelper().fetchTitlesInBook(
          widget.bookid,
          (pageTitle - 1) * recordsPerPage,
          recordsPerPage,
        );
        final total = pageTitle == 1
            ? await DatabaseHelper().countTitlesInBook(widget.bookid)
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
        if (newData.isNotEmpty) _loadMoreIfViewportEmpty();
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
          if (newData.isNotEmpty) _loadMoreIfViewportEmpty();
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

  // แถบหัวของส่วนสารบัญ (ชื่อส่วน + ปุ่มคัดลอก/แชร์/เว็บ/PDF ชิดขวา)
  Widget _buildTableHeader() {
    final code = widget.bookid;
    final bookUrl = '${tURLmain}tripitaka91_1.php?book_code=$code';
    return TocSectionHeader(
      title: tocTitleWithCount(totalRecordsTitle, loadedRecordsTitle),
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
          onPressed: () async {
            await SharePlus.instance.share(
              ShareParams(
                text: bookUrl,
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
        blueTag: textTitleReplace.getBookBlue(raw),
        redTag: textTitleReplace.getBookRed(raw),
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

  Widget _showText(String title, bool marked) {
    // บนมือถือใช้ฟอนต์เริ่มต้นของแอป (ไม่ใช่ THSarabunNew) ขนาด 18 ให้ตรงกับ
    // การ์ดหัวข้อในกล่องค้นหา "สารบัญหัวข้อธรรม" ของหน้าอ่าน (titleCardSub ใน
    // pageviews_html.dart) ส่วนจอกว้าง/เดสก์ท็อปใช้ THSarabunNew ขนาด 23
    // (มี height ชดเชย line height ตามธรรมชาติที่สูงของฟอนต์นี้)
    final color = marked ? tocMarkedColor(context) : adaptiveTextColor(context);
    final TextStyle style = widget.isMobile
        ? TextStyle(fontSize: 18.0, color: color)
        : TextStyle(
            fontFamily: 'THSarabunNew',
            fontSize: 23.0,
            height: 1.5,
            color: color,
            fontWeight: marked ? FontWeight.w600 : FontWeight.normal,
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
        loadingTitle = false;
        hasMoreData = true;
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
    final screenWidth = MediaQuery.sizeOf(context).width;
    final showDetailsBelowTitle =
        widget.isMobile || screenWidth <= ResponsiveLayoutClass.tabletMaxWidth;
    final rows = SliverList.builder(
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
                      child: CircularProgressIndicator(strokeWidth: 2.5),
                    ),
                  ),
                )
              : (loadedRecordsTitle == 0)
              ? Padding(
                  padding: const EdgeInsets.symmetric(vertical: 48),
                  child: Column(
                    children: [
                      Icon(
                        Icons.menu_book_outlined,
                        size: 56,
                        color: tocMutedColor(context),
                      ),
                      const SizedBox(height: 12),
                      Center(
                        child: ATextTitleLarge(
                          text:
                              'เล่ม ${widget.bookid} ไม่พบหัวข้อธรรมสำหรับแสดงผล',
                        ),
                      ),
                      const SizedBox(height: 8),
                      Center(
                        child: Text(
                          'กรุณาคลิกที่ปุ่มเปิดหน้าที่อ่านล่าสุด',
                          style: TextStyle(color: tocMutedColor(context)),
                        ),
                      ),
                    ],
                  ),
                )
              : const SizedBox.shrink();
        }
        final entry = dataTitle[index];
        final titleText = textTitleReplace.extractText(entry);
        final bookBlue = textTitleReplace.getBookBlue(entry);
        final bookRed = textTitleReplace.getBookRed(entry);
        final titleWithoutReference = titleText.replaceAll(bookBlue, '');
        final bookIds = textTitleReplace.getBookId(entry);
        final pageId = textTitleReplace.getPageId(entry);
        final bookLine = textTitleReplace.getLineId(entry);
        final pageSub = textTitleReplace.getPageSubFromTitle(
          entry,
          bookIds,
          pageId,
        );
        final topicUrl = '$tURLmain$bookIds-$pageId$pageSub-$bookLine.htm';
        final marked = textTitleReplace.getMark(entry) == 'TRUE';
        final actionSize = widget.isMobile ? 20.0 : 18.0;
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
                String noTitleCate = textTitleReplace.getCate(entry);
                String noTitle = textTitleReplace.getNo(entry);

                final txtTitle = textTitleReplace.replaceText(
                  titleText,
                  bookBlue,
                );

                String filename = noTitleCate.replaceAll('.', '');
                filename =
                    '$filename-$noTitle-$bookIds-$pageId$pageSub-$bookLine';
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
            onTap: () async {
              await Clipboard.setData(
                ClipboardData(
                  text:
                      '$titleWithoutReference สรุปเนื้อความจากพระไตรปิฎก ฉบับ มมร. เล่ม $bookIds หน้า $pageId บรรทัด $bookLine อ่านรายละเอียด -> $topicUrl',
                ),
              );
              if (!context.mounted) return;
              _showSnackbar(context, 'คัดลอกข้อมูลเรียบร้อยแล้ว');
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
                            contentPadding: const EdgeInsets.all(5),
                            title: const Text('แจ้งการอ่านออกเสียง'),
                            content: const EditSpeakScreen(comments: '-'),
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
          redRef: 'เล่มสีแดง $bookRed',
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
                  highlightCurrentTopic: true,
                ),
              ),
            );
          },
        );
      },
    );

    // ให้ข้อมูลหนังสือเลื่อนพ้นจอ แต่ตรึงหัวสารบัญไว้เหนือรายการ
    return CustomScrollView(
      controller: _scrollControllerTitle,
      slivers: [
        if (widget.bookHeader != null)
          SliverToBoxAdapter(child: widget.bookHeader),
        SliverPadding(
          padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
          sliver: DecoratedSliver(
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
            sliver: SliverPadding(
              padding: const EdgeInsets.fromLTRB(1, 1, 1, 6),
              sliver: SliverMainAxisGroup(
                slivers: [
                  PinnedHeaderSliver(
                    child: ColoredBox(
                      color: adaptivePageColor(context),
                      child: ClipRRect(
                        borderRadius: const BorderRadius.vertical(
                          top: Radius.circular(15),
                        ),
                        child: _buildTableHeader(),
                      ),
                    ),
                  ),
                  rows,
                ],
              ),
            ),
          ),
        ),
      ],
    );
  }
}

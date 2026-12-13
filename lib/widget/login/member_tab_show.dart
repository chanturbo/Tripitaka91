import 'package:flutter/material.dart';
import 'report_ui.dart';
import 'package:tripitaka91/widget/login/show_correct.dart';
import 'package:tripitaka91/widget/login/show_logedit_save.dart';
import 'package:tripitaka91/widget/login/show_member.dart';
import 'package:tripitaka91/widget/login/show_speech.dart';
import 'package:tripitaka91/widget/login/show_speech_save.dart';

class MemberTabShow extends StatefulWidget {
  final int indexShow;
  final CorrectionPosition? initialDispute;
  final CorrectionPosition? initialProposal;

  const MemberTabShow({
    super.key,
    required this.indexShow,
    this.initialDispute,
    this.initialProposal,
  });

  @override
  State<MemberTabShow> createState() => _MemberTabShowState();
}

class _MemberTabShowState extends State<MemberTabShow> {
  late final pages = [
    MyPageMemberTabDetail(indexLocal: 0, openReport: _openReport),
    const MyPageMemberTabDetail(indexLocal: 1),
    const MyPageMemberTabDetail(indexLocal: 2),
    const MyPageMemberTabDetail(indexLocal: 3),
    MyPageMemberTabDetail(
      indexLocal: 4,
      initialDispute: widget.initialDispute,
      initialProposal: widget.initialProposal,
    ),
  ];

  void _openReport(int tab, String status) {
    // Only a dashboard shortcut resets the target filters. Ordinary tab changes keep scroll state.
    setState(
      () => pages[tab] = MyPageMemberTabDetail(
        key: UniqueKey(),
        indexLocal: tab,
        status: status,
      ),
    );
  }

  @override
  Widget build(BuildContext context) =>
      MyTabMemberPage(indexShow: widget.indexShow, pages: List.of(pages));
}

class MyTabMemberPage extends StatelessWidget {
  final int indexShow;
  final List<MyPageMemberTabDetail> pages;

  const MyTabMemberPage({
    super.key,
    required this.indexShow,
    required this.pages,
  });

  @override
  Widget build(BuildContext context) {
    return DefaultTabController(
      initialIndex: indexShow,
      length: pages.length,
      child: Scaffold(
        appBar: AppBar(
          backgroundColor: const Color(0xff24364f),
          foregroundColor: Colors.white,
          surfaceTintColor: Colors.transparent,
          title: const Text(
            'รายละเอียดข้อมูลสมาชิก',
            style: TextStyle(
              fontFamily: 'Sarabun',
              color: Colors.white,
              fontWeight: FontWeight.w700,
              fontSize: 19,
            ),
          ),
          bottom: TabBar(
            tabAlignment: TabAlignment.center,
            isScrollable: true,
            dividerColor: Colors.transparent,
            indicatorSize: TabBarIndicatorSize.tab,
            indicatorPadding: const EdgeInsets.fromLTRB(3, 3, 3, 8),
            indicator: BoxDecoration(
              color: const Color(0xffecf1ff),
              borderRadius: BorderRadius.circular(12),
            ),
            labelColor: const Color(0xff2643a7),
            unselectedLabelColor: const Color(0xffe1e9f6),
            labelStyle: const TextStyle(
              fontFamily: 'Sarabun',
              fontWeight: FontWeight.w600,
              fontSize: 14,
            ),
            labelPadding: const EdgeInsets.symmetric(horizontal: 16),
            tabs: [
              for (final (icon, label) in const [
                (Icons.person_outline_rounded, 'ข้อมูลทั่วไป'),
                (Icons.record_voice_over_outlined, 'รายการแจ้งการอ่านออกเสียง'),
                (Icons.headphones_outlined, 'ยืนยันการแก้ไขการอ่านออกเสียง'),
                (Icons.edit_outlined, 'รายการแจ้งคำผิดคำถูก'),
                (Icons.fact_check_outlined, 'ยืนยันการแก้ไขคำผิดคำถูก'),
              ])
                Tab(
                  height: 54,
                  child: Padding(
                    padding: const EdgeInsets.only(bottom: 5),
                    child: Row(
                      mainAxisSize: MainAxisSize.min,
                      spacing: 8,
                      children: [Icon(icon, size: 19), Text(label)],
                    ),
                  ),
                ),
            ],
          ),
        ),
        body: TabBarView(children: pages.map((page) => page).toList()),
      ),
    );
  }
}

class MyPageMemberTabDetail extends StatefulWidget {
  final int indexLocal;
  final CorrectionPosition? initialDispute;
  final CorrectionPosition? initialProposal;

  final void Function(int, String)? openReport;
  final String? status;
  const MyPageMemberTabDetail({
    this.openReport,
    this.status,
    super.key,
    required this.indexLocal,
    this.initialDispute,
    this.initialProposal,
  });

  @override
  State<MyPageMemberTabDetail> createState() => _MyPageMemberTabDetailState();
}

class _MyPageMemberTabDetailState extends State<MyPageMemberTabDetail>
    with AutomaticKeepAliveClientMixin {
  @override
  bool get wantKeepAlive => true;

  @override
  Widget build(BuildContext context) {
    super.build(context);

    final theme = reportTheme(context);
    return Theme(
      data: theme,
      child: Material(
        color: theme.scaffoldBackgroundColor,
        child: SafeArea(
          top: false,
          child: Center(
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 1100),
              child: switch (widget.indexLocal) {
                0 => MemberDisplay(
                  onOpen: (tab, status) {
                    widget.openReport!(tab, status);
                    final tabs = DefaultTabController.of(context);
                    WidgetsBinding.instance.addPostFrameCallback((_) {
                      if (mounted) tabs.animateTo(tab);
                    });
                  },
                ),
                1 => ShowSpeech(initialStatus: widget.status ?? 'all'),
                2 => const ShowSpeechSave(),
                3 => ShowCorrect(initialStatus: widget.status ?? "all"),
                _ => ShowCorrectSave(
                  initialFilter: widget.status ?? "0",
                  initialDispute: widget.initialDispute,
                  initialProposal: widget.initialProposal,
                ),
              },
            ),
          ),
        ),
      ),
    );
  }
}

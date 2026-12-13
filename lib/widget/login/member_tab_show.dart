import 'package:flutter/material.dart';
import 'package:tripitaka91/utils/constants/colors.dart';
import 'package:tripitaka91/widget/auto_text/auto_text.dart';
import 'package:tripitaka91/widget/login/show_correct.dart';
import 'package:tripitaka91/widget/login/show_logedit_save.dart';
import 'package:tripitaka91/widget/login/show_member.dart';
import 'package:tripitaka91/widget/login/show_speech.dart';
import 'package:tripitaka91/widget/login/show_speech_save.dart';

class MemberTabShow extends StatelessWidget {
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
  Widget build(BuildContext context) {
    return Scaffold(
      body: MyTabMemberPage(
        indexShow: indexShow,
        pages: [
          const MyPageMemberTabDetail(indexLocal: 0),
          const MyPageMemberTabDetail(indexLocal: 1),
          const MyPageMemberTabDetail(indexLocal: 2),
          const MyPageMemberTabDetail(indexLocal: 3),
          MyPageMemberTabDetail(
            indexLocal: 4,
            initialDispute: initialDispute,
            initialProposal: initialProposal,
          ),
        ],
      ),
    );
  }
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
          title: const ATextDiskplayMedium(text: 'รายละเอียดข้อมูลสมาชิก'),
          bottom: const TabBar(
            indicatorColor: TColors.secondary,
            isScrollable: true,
            tabs: [
              Tab(child: ATextDiskplaySmall(text: 'ข้อมูลทั่วไป')),
              Tab(child: ATextDiskplaySmall(text: 'รายการแจ้งการอ่านออกเสียง')),
              Tab(
                  child: ATextDiskplaySmall(
                      text: 'ยืนยันการแก้ไขการอ่านออกเสียง')),
              Tab(child: ATextDiskplaySmall(text: 'รายการแจ้งคำผิดคำถูก')),
              Tab(child: ATextDiskplaySmall(text: 'ยืนยันการแก้ไขคำผิดคำถูก')),
            ],
          ),
        ),
        body: TabBarView(
          children: pages.map((page) => page).toList(),
        ),
      ),
    );
  }
}

class MyPageMemberTabDetail extends StatefulWidget {
  final int indexLocal;
  final CorrectionPosition? initialDispute;
  final CorrectionPosition? initialProposal;

  const MyPageMemberTabDetail({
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

    return widget.indexLocal == 0
        ? const MemberDisplay()
        : Padding(
            padding: const EdgeInsets.all(8.0),
            child: widget.indexLocal == 1
                ? const ShowSpeech()
                : widget.indexLocal == 2
                    ? const ShowSpeechSave()
                    : widget.indexLocal == 3
                        ? const ShowCorrect()
                        : ShowCorrectSave(
                            initialDispute: widget.initialDispute,
                            initialProposal: widget.initialProposal,
                          ),
          );
  }
}

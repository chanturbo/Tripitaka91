import 'package:flutter/material.dart';

import 'member_paged_list.dart';
import 'report_ui.dart';

/// "ข้อโต้แย้งของฉัน": the disputes this member raised against applied
/// corrections and what became of them (member.php's my_disputes).
class MyDisputesPage extends StatelessWidget {
  const MyDisputesPage({super.key});

  static Widget _status(BuildContext context, Object? status) {
    final c = Theme.of(context).colorScheme;
    return switch ('$status') {
      '1' => ReportAction(
        'แก้ไขกลับแล้ว',
        Icons.undo_rounded,
        color: reportGreen(context),
      ),
      '2' => ReportAction('ไม่อนุมัติ', Icons.block, color: c.error),
      _ => ReportAction('รอตรวจสอบ', Icons.schedule, color: c.onSurfaceVariant),
    };
  }

  @override
  Widget build(BuildContext context) {
    return MemberListPage(
      title: 'ข้อโต้แย้งของฉัน',
      body: MemberPagedList(
        action: 'my_disputes',
        filter: const ListTile(
          contentPadding: EdgeInsets.zero,
          leading: Icon(Icons.forum_outlined),
          title: Text('ข้อโต้แย้งที่ฉันแจ้งว่าการแก้ไขไม่ถูกต้อง'),
        ),
        empty: 'ยังไม่มีข้อโต้แย้งที่แจ้งไว้',
        itemBuilder: (context, row, index, compact, reload) {
          final comment = '${row['tripitaka91_comment'] ?? ''}'.trim();
          return MemberCard(
            number: index + 1,
            compact: compact,
            title: comment.isEmpty ? 'ไม่มีเหตุผลที่ระบุ' : comment,
            location: memberLocation(
              row['tripitaka91_book'],
              row['tripitaka91_page'],
              row['tripitaka91_page_sub'],
              row['tripitaka91_line'],
            ),
            status: _status(context, row['status']),
            children: [
              MemberText('วันที่แจ้ง', '${row['tripitaka91_dateadd'] ?? '–'}'),
              if (row['resolved_at'] != null)
                MemberText('วันที่ตรวจแล้ว', '${row['resolved_at']}'),
            ],
          );
        },
      ),
    );
  }
}

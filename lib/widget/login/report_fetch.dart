import 'dart:convert';

import 'package:http/http.dart' as http;

/// Page size of the `show_log*_withuser.php` endpoints.
const int reportPageSize = 50;

/// What older versions of the list endpoints answer when a page has no rows,
/// instead of `success: true` with an empty list.
const String _legacyNoMoreRows = 'โหลดข้อมูลหมดแล้ว/ไม่พบข้อมูล';

/// The rows of one list response, or `null` when the server reported an error.
///
/// Both server versions are accepted. The current PHP answers
/// `success: true, message: []` when there are no rows. The older PHP answers
/// `success: false` with [_legacyNoMoreRows], which is the end of the list
/// rather than a failure.
List<dynamic>? reportRows(dynamic result) {
  if (result is! Map) return null;
  final message = result['message'];
  if (result['success'] == true && message is List) return message;
  if (result['success'] == false && message == _legacyNoMoreRows) {
    return const [];
  }
  return null;
}

/// Whether a row with this "applied" flag belongs under [status].
bool reportStatusMatches(String status, dynamic applied) => switch (status) {
  'pending' => '$applied' == '0',
  'confirmed' => '$applied' == '1',
  _ => true,
};

/// One batch of rows for a member report list.
typedef ReportBatch = ({List<dynamic> rows, int nextPage, bool hasMore});

/// Loads rows for a member report list, starting at [page].
///
/// The status filter is applied here as well as on the server, because older
/// versions of the PHP ignore `status` and return every row. With such a
/// server one page can hold few or no matching rows, so further pages are
/// fetched until there are enough rows to scroll, the list ends, or
/// [maxPages] requests have been made. With the current server the first page
/// is already filtered, so this is one request.
Future<ReportBatch> fetchReportBatch({
  required String url,
  required Map<String, String> body,
  required int page,
  required String status,
  required String appliedKey,
  int minRows = 20,
  int maxPages = 20,
}) async {
  final rows = <dynamic>[];
  var hasMore = true;
  for (var i = 0; i < maxPages && hasMore && rows.length < minRows; i++) {
    final response = await http.post(
      Uri.parse(url),
      body: {...body, 'page': '$page', 'status': status},
    );
    if (response.statusCode != 200) throw const FormatException();
    final pageRows = reportRows(jsonDecode(utf8.decode(response.bodyBytes)));
    if (pageRows == null) throw const FormatException();
    rows.addAll(
      pageRows.where(
        (row) => row is Map && reportStatusMatches(status, row[appliedKey]),
      ),
    );
    hasMore = pageRows.length == reportPageSize;
    page++;
  }
  return (rows: rows, nextPage: page, hasMore: hasMore);
}

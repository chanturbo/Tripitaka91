// To parse this JSON data, do
//
//     final bookTri91 = bookTri91FromJson(jsonString);

import 'dart:convert';

List<BookTri91> bookTri91FromJson(String str) =>
    List<BookTri91>.from(json.decode(str).map((x) => BookTri91.fromJson(x)));

String bookTri91ToJson(List<BookTri91> data) =>
    json.encode(List<dynamic>.from(data.map((x) => x.toJson())));

class BookTri91 {
  int bookId;
  int bookPages;
  String bookPagesSub;
  int bookLine;
  String bookDetail;
  int bookLines;
  DateTime? bookEdit;
  String? bookDict;
  String? bookDetailOld;
  // ตำแหน่งตัวหนา/เอียง (JSON array ของ [start,end]) + ข้อความเดิมของแต่ละช่วง
  // ไว้ใช้ค้นหาใหม่ (indexOf) เวลา book_detail ถูกแก้คำผิดจน offset เพี้ยน —
  // ดู _buildStyledSegments ใน pageviews_html.dart เป็น null ได้เสมอ (DB
  // เก่าที่ยังไม่มีคอลัมน์นี้ หรือบรรทัดที่ไม่มีตัวหนา/เอียงเลย)
  String? bookBoldRanges;
  String? bookBoldText;
  String? bookItalicRanges;
  String? bookItalicText;

  BookTri91({
    required this.bookId,
    required this.bookPages,
    this.bookPagesSub = '',
    required this.bookLine,
    required this.bookDetail,
    required this.bookLines,
    required this.bookEdit,
    this.bookDict,
    this.bookDetailOld,
    this.bookBoldRanges,
    this.bookBoldText,
    this.bookItalicRanges,
    this.bookItalicText,
  });

  factory BookTri91.fromJson(Map<String, dynamic> json) => BookTri91(
        bookId: json["book_id"],
        bookPages: json["book_pages"],
        bookPagesSub: json["book_pages_sub"] ?? '',
        bookLine: json["book_line"],
        bookDetail: json["book_detail"],
        bookLines: json["book_lines"],
        bookEdit: json["book_edit"] != null
            ? DateTime.parse(json["book_edit"])
            : null,
        bookDict: json["book_dict"],
        bookDetailOld: json["book_detail_old"],
        bookBoldRanges: json["book_bold_ranges"],
        bookBoldText: json["book_bold_text"],
        bookItalicRanges: json["book_italic_ranges"],
        bookItalicText: json["book_italic_text"],
      );

  Map<String, dynamic> toJson() => {
        "book_id": bookId,
        "book_pages": bookPages,
        "book_pages_sub": bookPagesSub,
        "book_line": bookLine,
        "book_detail": bookDetail,
        "book_lines": bookLines,
        "book_edit": bookEdit,
        "book_dict": bookDict,
        "book_detail_old": bookDetailOld,
        "book_bold_ranges": bookBoldRanges,
        "book_bold_text": bookBoldText,
        "book_italic_ranges": bookItalicRanges,
        "book_italic_text": bookItalicText,
      };
}

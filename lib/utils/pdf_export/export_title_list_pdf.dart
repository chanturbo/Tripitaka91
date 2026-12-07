import 'dart:io';

import 'package:flutter/foundation.dart' show kIsWeb;
import 'package:flutter/services.dart' show rootBundle;
import 'package:open_filex/open_filex.dart';
import 'package:path_provider/path_provider.dart';
import 'package:pdf/pdf.dart';
import 'package:pdf/widgets.dart' as pw;
import 'package:tripitaka91/utils/constants/api_constants.dart';
import 'package:tripitaka91/utils/pdf_viewer/open_pdf_web.dart';

/// รายการหนึ่งแถวในสารบัญที่จะส่งออกเป็น PDF
class TitleListPdfEntry {
  final String detail;
  // ตัวเลข "เล่ม/หน้า/บรรทัด" ล้วน (ไม่มีคำนำหน้า) สำหรับคอลัมน์เล่มสีน้ำเงิน/
  // เล่มสีแดงท้ายตารางแยกจากคอลัมน์รายละเอียด
  final String blueTag;
  final String redTag;
  // เล่ม/หน้า/บรรทัด ของหัวข้อนี้ ใช้สร้างลิงก์ไปหน้าเว็บ tripitaka91.com
  final String bookId;
  final String pageId;
  final String lineId;

  const TitleListPdfEntry({
    required this.detail,
    required this.blueTag,
    required this.redTag,
    required this.bookId,
    required this.pageId,
    required this.lineId,
  });
}

// ขนาดฟอนต์หลักของเนื้อหาในตาราง (เลขลำดับ/รายละเอียด) ตามที่ขอ
const double _bodyFontSize = 16;

/// สร้างไฟล์ PDF แนวตั้ง (A4 portrait) ของสารบัญหัวข้อธรรม แล้วเปิดด้วยแอปดู PDF
/// ของเครื่อง — ต้องฝังฟอนต์ไทยเอง เพราะฟอนต์เริ่มต้นของ package:pdf ไม่มี glyph
/// ภาษาไทย ไม่งั้นจะได้ช่องว่าง/กล่องเปล่า ใช้ THSarabunNew แทน Sarabun เพราะ
/// Sarabun วางสระ/วรรณยุกต์ซ้อนกันผิดตำแหน่งในเอนจิน shape ของ package:pdf
/// (เช่น "ชั่ว" ไม้เอกทับสระ -ัว) ส่วน THSarabunNew ไม่มีปัญหานี้
Future<void> exportTitleListAsPdf({
  required String title,
  required List<TitleListPdfEntry> entries,
}) async {
  final regularFontData = await rootBundle.load(
    'assets/fonts/THSarabunNew.ttf',
  );
  final boldFontData = await rootBundle.load(
    'assets/fonts/THSarabunNewBold.ttf',
  );
  // ฟอนต์ของลิงก์โดยเฉพาะ (ข้อความเป็น URL ล้วน ไม่มีภาษาไทย จึงไม่เจอปัญหา
  // สระ/วรรณยุกต์ซ้อนกันแบบ THSarabunNew ที่ใช้แก้ไว้ด้านบน)
  final linkFontData = await rootBundle.load(
    'assets/fonts/Sarabun-Regular.ttf',
  );
  final regularFont = pw.Font.ttf(regularFontData);
  final boldFont = pw.Font.ttf(boldFontData);
  final linkFont = pw.Font.ttf(linkFontData);

  final doc = pw.Document();

  // ใช้คอลัมน์เดียวกันทั้งตารางหัวข้อ (ที่วนซ้ำทุกหน้าใน header: ด้านล่าง)
  // และตารางข้อมูลจริง เพื่อให้เส้นแบ่งคอลัมน์ตรงกันพอดีทุกหน้า
  const columnWidths = {
    0: pw.FixedColumnWidth(36),
    1: pw.FlexColumnWidth(),
    2: pw.FixedColumnWidth(72),
    3: pw.FixedColumnWidth(72),
  };

  doc.addPage(
    pw.MultiPage(
      pageFormat: PdfPageFormat.a4,
      theme: pw.ThemeData.withFont(base: regularFont, bold: boldFont),
      // header: ของ MultiPage รันซ้ำทุกหน้าอยู่แล้ว (ไม่ใช่แค่หน้าแรก) จึงใส่
      // หัวตาราง (#/รายละเอียด/เล่มสีน้ำเงิน/เล่มสีแดง) ไว้ที่นี่แทนแถวแรกของ
      // ตารางข้อมูลจริง — ตารางข้อมูลยาวที่ถูกตัดไปหน้าถัดไปจะไม่พาแถวหัวตาราง
      // ไปด้วยเอง จึงต้องให้ header: เป็นคนวาดหัวตารางซ้ำให้ทุกหน้าแทน
      header: (context) => pw.Column(
        crossAxisAlignment: pw.CrossAxisAlignment.start,
        children: [
          pw.Padding(
            padding: const pw.EdgeInsets.only(bottom: 12),
            child: pw.Text(
              title,
              style: pw.TextStyle(font: boldFont, fontSize: 20),
            ),
          ),
          pw.Table(
            border: pw.TableBorder.all(color: PdfColors.grey400, width: 0.5),
            columnWidths: columnWidths,
            children: [
              pw.TableRow(
                decoration: const pw.BoxDecoration(color: PdfColors.grey200),
                children: [
                  _cell('#', boldFont, fontSize: 14, isHeader: true),
                  _cell('รายละเอียด', boldFont, fontSize: 14, isHeader: true),
                  _cell(
                    'เล่มสีน้ำเงิน\n(เล่ม/หน้า/บรรทัด)',
                    boldFont,
                    fontSize: 11,
                    isHeader: true,
                  ),
                  _cell(
                    'เล่มสีแดง\n(เล่ม/หน้า/บรรทัด)',
                    boldFont,
                    fontSize: 11,
                    isHeader: true,
                  ),
                ],
              ),
            ],
          ),
        ],
      ),
      footer: (context) => pw.Container(
        alignment: pw.Alignment.centerRight,
        margin: const pw.EdgeInsets.only(top: 8),
        child: pw.Text(
          'หน้า ${context.pageNumber}/${context.pagesCount}',
          style: pw.TextStyle(font: boldFont, fontSize: 14),
        ),
      ),
      build: (context) => [
        pw.Table(
          border: pw.TableBorder.all(color: PdfColors.grey400, width: 0.5),
          columnWidths: columnWidths,
          children: [
            for (int i = 0; i < entries.length; i++)
              pw.TableRow(
                children: [
                  _cell('${i + 1}', regularFont, fontSize: _bodyFontSize),
                  pw.Padding(
                    padding: const pw.EdgeInsets.all(4),
                    child: pw.Column(
                      crossAxisAlignment: pw.CrossAxisAlignment.start,
                      children: [
                        pw.Text(
                          entries[i].detail,
                          style: pw.TextStyle(
                            font: regularFont,
                            fontSize: _bodyFontSize,
                          ),
                        ),
                        pw.UrlLink(
                          destination:
                              '$tURLmain${entries[i].bookId}-${entries[i].pageId}-${entries[i].lineId}.htm',
                          child: pw.Text(
                            '$tURLmain${entries[i].bookId}-${entries[i].pageId}-${entries[i].lineId}.htm',
                            style: pw.TextStyle(
                              font: linkFont,
                              fontSize: 10,
                              color: PdfColors.blue,
                              decoration: pw.TextDecoration.underline,
                            ),
                          ),
                        ),
                      ],
                    ),
                  ),
                  _cell(
                    entries[i].blueTag,
                    regularFont,
                    fontSize: _bodyFontSize,
                    color: PdfColors.blue900,
                  ),
                  _cell(
                    entries[i].redTag,
                    regularFont,
                    fontSize: _bodyFontSize,
                    color: PdfColors.red,
                  ),
                ],
              ),
          ],
        ),
      ],
    ),
  );

  final bytes = await doc.save();
  final String fileName =
      '${title.replaceAll(RegExp(r'[^a-zA-Z0-9ก-๙ ]'), '')}_${DateTime.now().millisecondsSinceEpoch}.pdf';

  if (kIsWeb) {
    // บนเว็บไม่มี path_provider (ไม่มี temp dir ให้เขียนไฟล์) จึงเปิดเป็นแท็บ
    // ใหม่แทน เหมือนที่ open_asset_pdf.dart ทำกับ PDF ที่ bundle มากับแอป
    openPdfBytesOnWeb(bytes, fileName);
    return;
  }

  final Directory tempDir = await getTemporaryDirectory();
  final File file = File('${tempDir.path}/$fileName');
  await file.writeAsBytes(bytes);

  await OpenFilex.open(file.path);
}

pw.Widget _cell(
  String text,
  pw.Font font, {
  required double fontSize,
  bool isHeader = false,
  PdfColor? color,
}) {
  return pw.Padding(
    padding: const pw.EdgeInsets.all(4),
    child: pw.Text(
      text,
      textAlign: pw.TextAlign.center,
      style: pw.TextStyle(font: font, fontSize: fontSize, color: color),
    ),
  );
}

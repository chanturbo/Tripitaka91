import 'package:flutter/gestures.dart';
import 'package:flutter/material.dart';
import 'package:flutter_phoenix/flutter_phoenix.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:url_launcher/url_launcher.dart';
import 'package:tripitaka91/utils/constants/online_label.dart';
import 'package:tripitaka91/widget/auto_text/auto_text.dart';
import 'package:tripitaka91/widget/right_clipper/center_clipper.dart';

final _urlRegExp = RegExp(r'https?://\S+');

Future<void> _launchExternalUrl(String url) async {
  final uri = Uri.parse(url);
  if (await canLaunchUrl(uri)) {
    await launchUrl(uri, mode: LaunchMode.externalApplication);
  }
}

// Renders ATextTitleMedium-styled text, turning any http(s) URL inside it
// into a tappable link that opens in the device's default browser/app.
class _LinkifiedTitleMedium extends StatelessWidget {
  final String text;

  const _LinkifiedTitleMedium({required this.text});

  @override
  Widget build(BuildContext context) {
    final baseStyle = Theme.of(context).textTheme.titleMedium;
    final matches = _urlRegExp.allMatches(text).toList();
    if (matches.isEmpty) {
      return Text(text, style: baseStyle);
    }

    final spans = <InlineSpan>[];
    var last = 0;
    for (final match in matches) {
      if (match.start > last) {
        spans.add(TextSpan(text: text.substring(last, match.start)));
      }
      final url = match.group(0)!;
      spans.add(
        TextSpan(
          text: url,
          style: const TextStyle(
            color: Colors.blue,
            decoration: TextDecoration.underline,
          ),
          recognizer: TapGestureRecognizer()
            ..onTap = () => _launchExternalUrl(url),
        ),
      );
      last = match.end;
    }
    if (last < text.length) {
      spans.add(TextSpan(text: text.substring(last)));
    }

    return RichText(text: TextSpan(style: baseStyle, children: spans));
  }
}

// Renders ATextTitleMedium-styled text, turning one given label substring
// (not a raw URL in the text, e.g. "Facebook Tripitaka91") into a tappable
// link that opens the given url.
class _LabelLinkTitleMedium extends StatelessWidget {
  final String text;
  final String label;
  final String url;

  const _LabelLinkTitleMedium({
    required this.text,
    required this.label,
    required this.url,
  });

  @override
  Widget build(BuildContext context) {
    final baseStyle = Theme.of(context).textTheme.titleMedium;
    final index = text.indexOf(label);
    if (index < 0) {
      return Text(text, style: baseStyle);
    }

    return RichText(
      text: TextSpan(
        style: baseStyle,
        children: [
          TextSpan(text: text.substring(0, index)),
          TextSpan(
            text: label,
            style: const TextStyle(
              color: Colors.blue,
              decoration: TextDecoration.underline,
            ),
            recognizer: TapGestureRecognizer()
              ..onTap = () => _launchExternalUrl(url),
          ),
          TextSpan(text: text.substring(index + label.length)),
        ],
      ),
    );
  }
}

class TripitakaInfoWidget extends StatelessWidget {
  const TripitakaInfoWidget({super.key});

  Future<void> _confirmResetAppData(BuildContext context) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('ยืนยันเคลียร์ข้อมูลทั้งหมด'),
        content: Text(
          'การดำเนินการนี้จะล้างข้อมูลการเข้าสู่ระบบ การตั้งค่าโหมดกลางคืน/ขาวดำ '
          'สถานะยอมรับ $kOnlineModeLabel และการตั้งค่าอื่น ๆ ที่บันทึกไว้ในเครื่องทั้งหมด '
          'แล้วรีสตาร์ทแอปเหมือนเปิดใช้งานครั้งแรก ไม่สามารถย้อนกลับได้ '
          'ต้องการดำเนินการต่อหรือไม่?',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('ยกเลิก'),
          ),
          ElevatedButton(
            onPressed: () => Navigator.pop(context, true),
            style: ElevatedButton.styleFrom(
              backgroundColor: Colors.red,
              foregroundColor: Colors.white,
            ),
            child: const Text('เคลียร์ข้อมูลทั้งหมด'),
          ),
        ],
      ),
    );
    if (confirmed != true) return;

    final prefs = await SharedPreferences.getInstance();
    await prefs.clear();

    // ignore: use_build_context_synchronously
    if (!context.mounted) return;
    Phoenix.rebirth(context);
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const ATextDiskplayLarge(
          text: 'เกี่ยวกับแอปพลิเคชัน TRIPITAKA91',
        ),
      ),
      body: SingleChildScrollView(
        child: Container(
          padding: const EdgeInsets.fromLTRB(5, 5, 5, 5),
          child: Padding(
            padding: const EdgeInsets.all(16.0),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const ATextTitleLarge(text: 'เกี่ยวกับแอปพลิเคชัน TRIPITAKA91'),
                const SizedBox(height: 8.0),
                const ATextTitleMedium(
                  text:
                      '          เมื่อประมาณ ปี พ.ศ. 2555 ทีมงาน tripitaka91.com ได้ดำเนินการขออนุญาตกับทางวัดสามแยก เพื่อนำหัวข้อธรรม ที่สรุปและรวบรวมโดยคณะวัดสามแยก นำโดยอดีตพระอาจารย์เกษม อาจิณฺณสีโล ที่เล็งเห็นถึงความสำคัญของการศึกษาพระไตรปิฎก โดยให้คณะลูกศิษย์ (พระสงฆ์และฆราวาสขณะนั้น) อ่านพระไตรปิฎก พร้อมทั้งย่อสาระสำคัญในแต่ละเล่ม เพื่อสรุปเป็นหัวข้อธรรมให้ง่ายต่อการศึกษา และตกลงกันว่าจะใช้พระไตรปิฎก ฉบับ มหามกุฏราชวิทยาลัย ชุด 91 เล่ม พร้อมอรรถกถาแปล เป็นฉบับอ้างอิงสำหรับการดำเนินการ ในช่วงแรกของการจัดทำหัวข้อธรรม ได้จัดทำในรูปแบบหนังสือเป็นเล่มเพื่อแจกจ่ายให้กับผู้ที่ต้องการศึกษา โดยมีการจัดเรียงหัวข้อธรรมเป็นหมวดหมู่ไว้อย่างชัดเจน และต่อมาทางทีมงาน tripitaka91.com จึงนำหัวข้อธรรมดังกล่าวมาจัดทำเพื่อแสดงผลในรูปแบบของ Application ต่าง ๆ ไม่ว่าจะเป็น App บน iOS, Android, Windows และเว็บไซต์',
                ),
                const SizedBox(height: 16.0),
                const ATextTitleMedium(
                  text:
                      '          สำหรับพระไตรปิฎกนั้น สรุปโดยย่อ คือ เป็นการจัดรวบรวมคำสอนของพระพุทธเจ้า ออกเป็นหมวดหมู่ และซักซ้อมทบทวนกันจนลงตัว ในระยะแรก พระไตรปิฎกถ่ายทอดต่อกันมาโดยการท่องจำปากเปล่า จนกระทั่งราว พ.ศ. 460 จึงมีการจารึกลงเป็นลายลักษณ์อักษร กล่าวได้ว่าพระพุทธศาสนาสืบทอดมาพร้อมกับพระไตรปิฎก จากสมัยพุทธกาลจนถึงวันนี้เป็นเวลากว่า 2,500 ปี พระไตรปิฎกบาลีของพระพุทธศาสนาฝ่ายเถรวาท เป็นที่ยอมรับกันว่า เป็นบันทึกคำสอนของพระพุทธเจ้าที่เก่าแก่ที่สุด ดั้งเดิมที่สุด สมบูรณ์ที่สุด และถูกต้องแม่นยำที่สุด ที่ยังคงมีอยู่ในปัจจุบัน',
                ),
                const SizedBox(height: 16.0),
                const ATextTitleLarge(text: 'ข้อมูลอ้างอิง'),
                const SizedBox(height: 8.0),
                const ATextTitleMedium(
                  text:
                      '          พระไตรปิฎก-> อ้างอิงจาก พระไตรปิฎกและอรรถกถาแปล ชุด 91 เล่ม ฉบับ มหามกุฏราชวิทยาลัย (เล่มสีน้ำเงิน)',
                ),
                const _LinkifiedTitleMedium(
                  text:
                      '          สำหรับฐานข้อมูลพระไตรปิฎกได้มาจากโปรแกรม E-Tipitaka เว็บไซต์ http://etipitaka.com/ ซึ่งอนุญาตแจกจ่ายได้ ฟรี ภายใต้สัญญา Apache License, Version 2.0',
                ),
                const _LinkifiedTitleMedium(
                  text:
                      '          หัวข้อธรรม -> เป็นหัวข้อธรรมที่รวบรวมโดยคณะวัดสามแยก http://www.samyaek.com',
                ),
                const _LinkifiedTitleMedium(
                  text:
                      '          พจนานุกรม ฉบับประมวลศัพท์ -> รวบรวมโดย พระพรหมคุณาภรณ์ (ป.อ. ปยุตฺโต) ฐานข้อมูลได้มาจาก เว็บไซต์ http://www.mahamodo.com/downloads/programsdetail.aspx?id=999995',
                ),
                const _LinkifiedTitleMedium(
                  text:
                      '          พจนานุกรม ไทย-บาลี -> ฐานข้อมูลได้มาจากโปรแกรม E-Tipitaka เว็บไซต์ http://etipitaka.com/ ซึ่งอนุญาตแจกจ่ายได้ ฟรี ภายใต้สัญญา Apache License, Version 2.0',
                ),
                const _LabelLinkTitleMedium(
                  text:
                      '          คำที่น่าจะพิมพ์ผิด (พิมพ์ตก, พิมพ์หล่น) -> ดำเนินการตรวจสอบและแจ้งโดยกลุ่ม ตรวจสอบคำที่น่าจะผิด (พิมพ์ตก, พิมพ์หล่น) และแจ้งคำที่ถูก เฉพาะคำที่เป็นภาษาไทย  Facebook Tripitaka91 และขณะนี้ยังไม่ได้มีการแก้ไขไฟล์ต้นฉบับแต่อย่างใด',
                  label: 'Facebook Tripitaka91',
                  url: 'https://www.facebook.com/groups/719264214834970/',
                ),
                const SizedBox(height: 16.0),
                const ATextTitleMedium(
                  text:
                      'หมายเหตุ : แอปพลิเคชันแห่งนี้จัดทำขึ้นมีวัตถุประสงค์เพื่อเปิดเผยพระธรรมวินัย ไม่ได้มุ่งหมายทำการค้าแต่อย่างใด โดยนำหัวข้อธรรมที่ทางคณะวัดสามแยกได้จัดทำขึ้นมาดำเนินการ และหากมีรูปภาพหรือข้อความส่วนใดที่ละเมิดลิขสิทธิ์ กรุณาแจ้งที่ อีเมล์ chanturbo@hotmail.com เพื่อจะดำเนินการลบข้อมูลออกจากแอปพลิเคชันต่อไป',
                ),
                const SizedBox(height: 16.0),
                const Divider(),
                const SizedBox(height: 16.0),
                Center(
                  child: OutlinedButton.icon(
                    onPressed: () => _confirmResetAppData(context),
                    style: OutlinedButton.styleFrom(
                      foregroundColor: Colors.red,
                      side: const BorderSide(color: Colors.red),
                    ),
                    icon: const Icon(Icons.restore),
                    label: const Text('เคลียร์ข้อมูลทั้งหมด (เริ่มต้นแอพใหม่)'),
                  ),
                ),
                const SizedBox(height: 16.0),
                SizedBox(
                  width: double
                      .infinity, // กำหนดให้ Container มีความกว้างเท่ากับหน้าจอ
                  child: Column(
                    mainAxisAlignment: MainAxisAlignment.center,
                    crossAxisAlignment: CrossAxisAlignment.center,
                    children: <Widget>[
                      SizedBox(
                        width: 85,
                        height: 30,
                        child: InkWell(
                          onTap: () async {
                            Navigator.of(context).pop();
                          },
                          child: ClipPath(
                            clipper: DoubleTriangleRectangleClipper(),
                            child: Container(
                              padding: const EdgeInsets.all(0.0),
                              color: Colors.red, // Change color as needed
                              child: const Center(
                                child: ATextDiskplayMedium(text: 'ย้อนกลับ'),
                              ),
                            ),
                          ),
                        ),
                      ),
                    ],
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

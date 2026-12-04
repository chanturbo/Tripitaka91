class TextTitleReplace {
  String replaceText(String originalText, String bookBlue) {
    // ทำการแทนที่ข้อความและส่งค่าออก    อีกคำ 
    String txtTitle = originalText.replaceAll(bookBlue, '');
    txtTitle = txtTitle.replaceAll('(อ.', '(อรรถกถา');
    txtTitle = txtTitle.replaceAll('.', ' ');
    return txtTitle;
  }

  String extractText(String fullText) {
    // แยกข้อความโดยใช้ตัวแบ่ง "|"
    List<String> parts = fullText.split('|');

    // เรียกใช้ค่าที่ต้องการ (ในที่นี้คือ index 0)
    String extractedText = parts.isNotEmpty ? parts[0] : '';

    return extractedText;
  }

  /// คอลัมน์ tripitaka91_page ของตารางหัวข้อธรรม (tripitaka91_91title) เป็น
  /// int ล้วน ไม่มีที่เก็บตัวอักษรหน้าย่อย (ต่างจาก tripitaka91_91book_line
  /// ที่มี book_pages_sub) หัวข้อที่ชี้ไปยังหน้าที่มีหน้าย่อยซ้อนกัน (เช่น
  /// เล่ม 82 หน้า 18) จึงถูกเข้าข้อมูลด้วยมือโดยแนบคำอ้างอิงตัวอักษรหน้าย่อย
  /// ไว้ท้ายข้อความชื่อเรื่องเองแทน เช่น "...82/18ข./3" — เมธอดนี้แยกตัวอักษร
  /// นั้นออกมา โดยต้องตรวจสอบว่าเล่ม/หน้าที่จับคู่ได้ตรงกับคอลัมน์ที่มีโครงสร้าง
  /// จริงด้วย (title เป็น prose อิสระ อาจมีรูปแบบตัวเลขคล้ายกันโดยไม่ได้ตั้งใจ)
  /// คืนค่าว่างถ้าไม่พบรูปแบบนี้ หรือเล่ม/หน้าไม่ตรงกัน
  String getPageSubFromTitle(
    String fullText,
    String expectedBook,
    String expectedPage,
  ) {
    String title = extractText(fullText);
    final match = RegExp(
      r'(\d+)/(\d+)([ก-ฮ])\./(\d+)\s*$',
      unicode: true,
    ).firstMatch(title);
    if (match == null) return '';
    if (match.group(1) != expectedBook || match.group(2) != expectedPage) {
      return '';
    }
    return match.group(3) ?? '';
  }

  String getWordDict(String fullText) {
    // แยกข้อความโดยใช้ตัวแบ่ง "|"
    List<String> parts = fullText.split('|');

    // เรียกใช้ค่าที่ต้องการ (ในที่นี้คือ index 0)
    String extractedText = parts.isNotEmpty ? parts[0] : '';

    return extractedText;
  }

  String getWordDictDetail(String fullText) {
    // แยกข้อความโดยใช้ตัวแบ่ง "|"
    List<String> parts = fullText.split('|');

    // เรียกใช้ค่าที่ต้องการ (ในที่นี้คือ index 1)
    String extractedText = parts.length > 1 ? parts[1] : '';

    return extractedText;
  }

  String extractRemainingText(String fullText) {
    // แยกข้อความโดยใช้ตัวแบ่ง "|"
    List<String> parts = fullText.split('|');

    // ตรวจสอบว่ามีส่วนหลังจากการแยกหรือไม่
    String remainingText = parts.length > 1 ? parts.sublist(1).join('|') : '';

    // เพิ่มข้อความ "เล่ม หน้า บรรทัด" ท้ายข้อความที่แยกได้
    if (remainingText.isNotEmpty) {
      remainingText = 'เล่ม ${parts[1]} หน้า ${parts[2]} บรรทัด ${parts[3]}';
    }

    return remainingText;
  }

  String getBookId(String fullText) {
    // แยกข้อความโดยใช้ตัวแบ่ง "|"
    List<String> parts = fullText.split('|');

    // ตรวจสอบว่ามีส่วนหลังจากการแยกหรือไม่
    String remainingText = parts.length > 1 ? parts.sublist(1).join('|') : '';

    // เพิ่มข้อความ "เล่ม หน้า บรรทัด" ท้ายข้อความที่แยกได้
    if (remainingText.isNotEmpty) {
      remainingText = parts[1];
    }

    return remainingText;
  }

  String getPageId(String fullText) {
    // แยกข้อความโดยใช้ตัวแบ่ง "|"
    List<String> parts = fullText.split('|');

    // ตรวจสอบว่ามีส่วนหลังจากการแยกหรือไม่
    String remainingText = parts.length > 1 ? parts.sublist(1).join('|') : '';

    // เพิ่มข้อความ "เล่ม หน้า บรรทัด" ท้ายข้อความที่แยกได้
    if (remainingText.isNotEmpty) {
      remainingText = parts[2];
    }

    return remainingText;
  }

  String getLineId(String fullText) {
    // แยกข้อความโดยใช้ตัวแบ่ง "|"
    List<String> parts = fullText.split('|');

    // ตรวจสอบว่ามีส่วนหลังจากการแยกหรือไม่
    String remainingText = parts.length > 1 ? parts.sublist(1).join('|') : '';

    // เพิ่มข้อความ "เล่ม หน้า บรรทัด" ท้ายข้อความที่แยกได้
    if (remainingText.isNotEmpty) {
      remainingText = parts[3];
    }

    return remainingText;
  }

  /// ใช้เฉพาะกับผลลัพธ์จาก fetchTri91 (text|book_id|book_pages|book_lines|
  /// book_pages_sub) ที่ตำแหน่ง parts[4] — รูปแบบอื่น (หัวข้อธรรม 11 ฟิลด์)
  /// ไม่มีฟิลด์นี้และไม่ควรเรียกเมธอดนี้
  String getPageSub(String fullText) {
    List<String> parts = fullText.split('|');
    return parts.length > 4 ? parts[4] : '';
  }

  String getBookBlue(String fullText) {
    // แยกข้อความโดยใช้ตัวแบ่ง "|"
    List<String> parts = fullText.split('|');

    // ตรวจสอบว่ามีส่วนหลังจากการแยกหรือไม่
    String remainingText = parts.length > 1 ? parts.sublist(1).join('|') : '';

    // เพิ่มข้อความ "เล่ม หน้า บรรทัด" ท้ายข้อความที่แยกได้
    if (remainingText.isNotEmpty) {
      // remainingText = 'เล่ม ${parts[1]} หน้า ${parts[2]} บรรทัด ${parts[3]}';
      remainingText = '${parts[1]}/${parts[2]}/${parts[3]}';
    }

    return remainingText;
  }

  String getBookRed(String fullText) {
    // แยกข้อความโดยใช้ตัวแบ่ง "|"
    List<String> parts = fullText.split('|');

    // ตรวจสอบว่ามีส่วนหลังจากการแยกหรือไม่
    String remainingText = parts.length > 1 ? parts.sublist(1).join('|') : '';

    // เพิ่มข้อความ "เล่ม หน้า บรรทัด" ท้ายข้อความที่แยกได้
    if (remainingText.isNotEmpty) {
      remainingText = parts[4];
    }

    return remainingText;
  }

  String getCate(String fullText) {
    // แยกข้อความโดยใช้ตัวแบ่ง "|"
    List<String> parts = fullText.split('|');

    // ตรวจสอบว่ามีส่วนหลังจากการแยกหรือไม่
    String remainingText = parts.length > 1 ? parts.sublist(1).join('|') : '';

    // เพิ่มข้อความ "เล่ม หน้า บรรทัด" ท้ายข้อความที่แยกได้
    if (remainingText.isNotEmpty) {
      remainingText = parts[5];
    }

    return remainingText;
  }

  String getNo(String fullText) {
    // แยกข้อความโดยใช้ตัวแบ่ง "|"
    List<String> parts = fullText.split('|');

    // ตรวจสอบว่ามีส่วนหลังจากการแยกหรือไม่
    String remainingText = parts.length > 1 ? parts.sublist(1).join('|') : '';

    // เพิ่มข้อความ "เล่ม หน้า บรรทัด" ท้ายข้อความที่แยกได้
    if (remainingText.isNotEmpty) {
      remainingText = parts[6];
    }

    return remainingText;
  }

  String getMark(String fullText) {
    // แยกข้อความโดยใช้ตัวแบ่ง "|"
    List<String> parts = fullText.split('|');

    // ตรวจสอบว่ามีส่วนหลังจากการแยกหรือไม่
    String remainingText = parts.length > 1 ? parts.sublist(1).join('|') : '';

    // เพิ่มข้อความ "เล่ม หน้า บรรทัด" ท้ายข้อความที่แยกได้
    if (remainingText.isNotEmpty) {
      remainingText = parts[7];
    }

    return remainingText;
  }

  String getGroup(String fullText) {
    // แยกข้อความโดยใช้ตัวแบ่ง "|"
    List<String> parts = fullText.split('|');

    // ตรวจสอบว่ามีส่วนหลังจากการแยกหรือไม่
    String remainingText = parts.length > 1 ? parts.sublist(1).join('|') : '';

    // เพิ่มข้อความ "เล่ม หน้า บรรทัด" ท้ายข้อความที่แยกได้
    if (remainingText.isNotEmpty) {
      remainingText = parts[8];
    }

    return remainingText;
  }

  String getCategory(String fullText) {
    // แยกข้อความโดยใช้ตัวแบ่ง "|"
    List<String> parts = fullText.split('|');

    // ตรวจสอบว่ามีส่วนหลังจากการแยกหรือไม่
    String remainingText = parts.length > 1 ? parts.sublist(1).join('|') : '';

    // เพิ่มข้อความ "เล่ม หน้า บรรทัด" ท้ายข้อความที่แยกได้
    if (remainingText.isNotEmpty) {
      remainingText = parts[9];
    }

    return remainingText;
  }

  String getDetail(String fullText) {
    // แยกข้อความโดยใช้ตัวแบ่ง "|"
    List<String> parts = fullText.split('|');

    // ตรวจสอบว่ามีส่วนหลังจากการแยกหรือไม่
    String remainingText = parts.length > 1 ? parts.sublist(1).join('|') : '';

    // เพิ่มข้อความ "เล่ม หน้า บรรทัด" ท้ายข้อความที่แยกได้
    if (remainingText.isNotEmpty) {
      remainingText = parts[10];
    }

    return remainingText;
  }
}

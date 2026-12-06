/// เรียก [fetchPage] ไล่ไปทีละหน้า (เริ่มที่หน้า 1) จนกว่าจะได้ข้อมูลว่าง
/// แล้วรวมผลทั้งหมด — ใช้สำหรับส่งออก PDF ที่ต้องมีข้อมูล "ทั้งหมด" ของเล่ม/
/// ผลค้นหา ไม่ใช่แค่ส่วนที่โหลดเข้าจอแบบ lazy ตามการเลื่อนจนถึงจุดนั้น
Future<List<String>> fetchAllPaginated(
  Future<List<String>> Function(int page) fetchPage,
) async {
  final List<String> all = [];
  int page = 1;
  while (true) {
    final newData = await fetchPage(page);
    if (newData.isEmpty) break;
    all.addAll(newData);
    page++;
  }
  return all;
}

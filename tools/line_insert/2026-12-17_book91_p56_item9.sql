-- เพิ่มบรรทัดที่หายไปทั้งข้อ: เล่ม 91 หน้า 56 ข้อ ๙ (ต่อท้ายข้อ ๘ บรรทัด 20)
-- https://www.tripitaka91.com/91-56-17.htm#middle
--
-- ต่อท้ายหน้าพอดี (บรรทัดสุดท้ายเดิมคือ book_lines 20) จึงไม่ต้องเลื่อนเลขบรรทัด
-- อื่น ลิงก์/เลขอ้างอิง/log_edit เดิมไม่กระทบ
--
-- บันทึก log_edit_history (source='line_insert', before='') ด้วย เพื่อให้
-- sync_book_lines.php แบบ incremental ส่งแถวใหม่ไปยังแอปที่ sync เล่มนี้ไปแล้ว
-- (ต้องใช้ sync_book_lines.php + แอปเวอร์ชันที่รองรับ INSERT แถวใหม่)
--
-- รันซ้ำไม่ได้: ถ้าแถวมีอยู่แล้ว INSERT จะชน PRIMARY KEY แล้ว ROLLBACK ทั้งชุด

SET NAMES utf8mb4;
START TRANSACTION;

-- กันพลาด: บรรทัด 20 ต้องเป็นบรรทัดสุดท้ายของหน้าและข้อความตรงตามที่คาด
SELECT COUNT(*) AS must_be_1
  FROM tripitaka91_91book_line
 WHERE book_id = 91 AND book_pages = 56 AND book_pages_sub = ''
   AND book_lines = 20 AND book_detail = 'เพราะเหตุปัจจัย.'
   AND NOT EXISTS (SELECT 1 FROM tripitaka91_91book_line
                    WHERE book_id = 91 AND book_pages = 56 AND book_line > 20);

INSERT INTO tripitaka91_91book_line
  (book_id, book_pages, book_pages_sub, book_line, book_lines, book_detail, book_edit)
VALUES
  (91, 56, '', 21, 21, '                   ๙. ธรรมที่ไม่ใช่อาสวธรรม  และไม่ใช่อนาสวธรรม,', NOW()),
  (91, 56, '', 22, 22, 'ธรรมที่ไม่ใช่อนาสวธรรม  และไม่ใช่ธรรมที่ไม่ใช่อาสวธรรม', NOW()),
  (91, 56, '', 23, 23, 'อาศัยธรรมที่ไม่ใช่อาสวธรรม  และไม่ใช่อนาสวธรรม  และธรรม', NOW()),
  (91, 56, '', 24, 24, 'ที่ไม่ใช่อนาสวธรรม  และไม่ใช่ธรรมที่ไม่ใช่อาสวธรรม  เกิดขึ้น', NOW()),
  (91, 56, '', 25, 25, 'เพราะเหตุปัจจัย.', NOW());

INSERT INTO log_edit_history
  (tripitaka91_book, tripitaka91_page, tripitaka91_page_sub, tripitaka91_line,
   book_detail_before, book_detail_old_before, book_detail_after, applied_by, source)
SELECT book_id, book_pages, book_pages_sub, book_lines,
       '', NULL, book_detail, 'admin', 'line_insert'
  FROM tripitaka91_91book_line
 WHERE book_id = 91 AND book_pages = 56 AND book_pages_sub = '' AND book_lines BETWEEN 21 AND 25;

SELECT book_line, book_lines, book_detail
  FROM tripitaka91_91book_line
 WHERE book_id = 91 AND book_pages = 56 AND book_lines >= 16
 ORDER BY book_line;

COMMIT;

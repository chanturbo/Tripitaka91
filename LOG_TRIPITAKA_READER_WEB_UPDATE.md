# บันทึกการอัปเดตตัวอ่านและเว็บไซต์ Tripitaka91

วันที่ 11 ธันวาคม 2026

รวมการเปลี่ยนแปลง 38 ไฟล์เป็น commit `24b476c` (`Refresh Tripitaka reader and public website`) และ push ขึ้น GitHub สาขา `iosx` แล้ว [ดู commit บน GitHub](https://github.com/chanturbo/Tripitaka91/commit/24b476ce2658d2663e06570268b5d8c92d156c4c)

## การเปลี่ยนแปลงใน commit

- แอป Flutter เพิ่มเมนูเลือกพระไตรปิฎกครบ 91 เล่มเพื่อเปิดสารบัญ และปรับหน้าตัวอ่าน สารบัญ และหัวข้อย่อย วิธีเปิดวงล้อปกสามมิติอยู่ใน [README ของโปรเจกต์](README.md#วงล้อปกพระไตรปิฎกในแอป)
- เว็บไซต์ปรับหน้าแรก แค็ตตาล็อก ตัวอ่าน ค้นหา และสมาชิก ย้าย CSS, JavaScript และข้อมูลค้นหาไว้ใน [`public_site/web_assets`](public_site/web_assets) และเพิ่มไฟล์ PHP ที่ใช้ร่วมกันสำหรับเมนูนำทางและแบบฟอร์มค้นหา
- เพิ่ม [Docker Compose สำหรับพอร์ต 8096](docker/localhost-8096/compose.yaml) เพื่อให้ Apache ให้บริการ Flutter Web และหน้า PHP ในเครื่องเดียวกัน
- อัปเดตบันทึก [ขั้นตอนนำเข้าข้อมูล](LOG_EDIT_IMPORT_WORKFLOW.md) และ [การตรวจทานเชิงความหมายด้วย LLM](LOG_EDIT_LLM_SEMANTIC_REVIEW.md)

## การตรวจสอบก่อนและหลัง push

`git diff --cached --check` ผ่านก่อนสร้าง commit และ `git status --short --branch` ยืนยันว่า `iosx` ตรงกับ `origin/iosx` โดยไม่มีไฟล์ค้างหลัง push การตรวจสอบครั้งนี้ครอบคลุมสถานะ Git ส่วนชุดทดสอบ Flutter และเว็บไซต์ยังไม่ได้รันในงานนี้

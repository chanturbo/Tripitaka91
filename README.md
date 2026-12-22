# tripitaka91

A new Flutter project.

## Getting Started

This project is a starting point for a Flutter application.

A few resources to get you started if this is your first Flutter project:

- [Lab: Write your first Flutter app](https://docs.flutter.dev/get-started/codelab)
- [Cookbook: Useful Flutter samples](https://docs.flutter.dev/cookbook)

For help getting started with Flutter development, view the
[online documentation](https://docs.flutter.dev/), which offers tutorials,
samples, guidance on mobile development, and a full API reference.

## วงล้อปกพระไตรปิฎกในแอป

หน้าแรกแสดงเมนู **เลือกเล่ม** ระหว่างป้ายพระวินัยปิฎกกับปุ่มเลื่อนหนังสือ เลือกได้ทั้ง 91 เล่มเพื่อเปิดสารบัญโดยตรง

เก็บโค้ดวงล้อปกสามมิติไว้ใน [ไฟล์วงล้อปกหนังสือ](lib/features/book/book_wheel.dart)

เมื่อต้องการเปิดวงล้ออีกครั้ง ให้รันคำสั่งนี้

```sh
flutter run --dart-define=TRIPITAKA_BOOK_WHEEL=true
```

เมื่อเปิดวงล้อ เมนูเลือกเล่มจะพาปกของเล่มนั้นมาอยู่ตรงกลาง และแตะปกเพื่อเปิดสารบัญ รัน `flutter run` ตามปกติเพื่อกลับไปใช้เมนูเลือกเล่มที่เปิดสารบัญโดยตรง

## การแสดงเมนูสรุปหัวข้อธรรมจาก YouTube

ค่าเริ่มต้นของ `TRI91_SHOW_YOUTUBE_SUMMARY` คือ `false` ทั้งในแอปและเว็บไซต์
เมื่อได้รับอนุมัติให้เปิดใช้งานแล้ว ให้กำหนดค่าดังนี้

- แอป Flutter ให้เพิ่ม `--dart-define=TRI91_SHOW_YOUTUBE_SUMMARY=true` ในคำสั่ง `flutter run` หรือ `flutter build` แล้วสร้างแอปใหม่
- เว็บไซต์ PHP ให้ตั้ง environment variable `TRI91_SHOW_YOUTUBE_SUMMARY=true` บนเซิร์ฟเวอร์ หรือกำหนด `$showYoutubeSummary = true;` ใน [webconfig.php](public_site/tri91_legacy/include_file/webconfig.php)

ลิงก์เว็บไซต์ Dhamma Youtube Timestamp ควบคุมการแสดงผลได้ด้วย `TRI91_SHOW_YOUTUBE_TIMESTAMP` ซึ่งมีค่าเริ่มต้นเป็น `false` เช่นกัน

- แอป Flutter ให้เพิ่ม `--dart-define=TRI91_SHOW_YOUTUBE_TIMESTAMP=true` เมื่อต้องการเปิดลิงก์
- เว็บไซต์ PHP ให้ตั้ง environment variable `TRI91_SHOW_YOUTUBE_TIMESTAMP=true` หรือกำหนด `$showYoutubeTimestamp = true;` ในไฟล์ `webconfig.php`

หากต้องการซ่อน ให้กำหนดค่าเป็น `false` หรือลบค่าดังกล่าวออก (ถ้าแก้ค่าในไฟล์ PHP โดยตรง ให้เปลี่ยนกลับเป็น `false`) ช่อง YouTube อื่น ๆ สำหรับศึกษาธรรมะยังแสดงตามปกติ

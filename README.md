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

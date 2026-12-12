import 'package:flutter/material.dart';
import 'package:tripitaka91/widget/search/search_page.dart';
import 'package:tripitaka91/widget/search/search_suggestions.dart';
import 'package:tripitaka91/widget/volume_helper/volume_helper.dart';

class DataSearch extends SearchDelegate<String> {
  final bool isM; // เพิ่มพารามิเตอร์ isM ใน constructor
  final bool online;

  DataSearch({required this.isM, required this.online});

  @override
  List<Widget> buildActions(BuildContext context) {
    return [
      IconButton(
        icon: const Icon(Icons.clear),
        onPressed: () {
          query = '';
        },
      ),
    ];
  }

  @override
  Widget buildLeading(BuildContext context) {
    return IconButton(
      icon: const Icon(Icons.arrow_back),
      onPressed: () {
        close(context, '');
      },
    );
  }

  @override
  Widget buildResults(BuildContext context) {
    // ตรวจสอบว่า query มีค่าหรือไม่
    if (query.isNotEmpty) {
      // ทำการค้นหาข้อมูลจาก API และแสดงผลลัพธ์ในหน้าใหม่ (TabBar)
      // โดยใช้ Navigator.push เพื่อเปิดหน้าใหม่
      Future.delayed(Duration.zero, () {
        if (!context.mounted) return;
        close(context, '');
        final volumeHelper = VolumeHelper();
        Navigator.push(
          context,
          MaterialPageRoute(
            builder: (context) => SearchPages(
              title: query,
              isM: isM,
              online: online,
              volumeHelper: volumeHelper.showVolume,
            ),
          ),
        );
      });
    }
    // ถ้า query ว่างเปล่า ให้ไม่ทำอะไร
    return Container();
  }

  @override
  Widget buildSuggestions(BuildContext context) {
    return SearchSuggestions(
      query: query,
      online: online,
      isM: isM,
      onSearch: (keyword) {
        query = keyword;
        showResults(context);
      },
      onEdit: (keyword) {
        query = keyword;
        showSuggestions(context);
      },
    );
  }
}

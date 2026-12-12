import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;
import 'package:tripitaka91/utils/constants/api_constants.dart';
import 'package:tripitaka91/utils/db_helper/db_helper.dart';
import 'package:tripitaka91/utils/models/showlog_search.dart';
import 'package:tripitaka91/utils/shared_preferences/shared_user.dart';
import 'package:tripitaka91/widget/auto_text/auto_text.dart';
import 'package:tripitaka91/widget/search/data_search.dart';

class SearchSuggestions extends StatefulWidget {
  const SearchSuggestions({
    super.key,
    required this.query,
    required this.online,
    required this.isM,
    required this.onSearch,
    required this.onEdit,
  });

  final String query;
  final bool online;
  final bool isM;
  final ValueChanged<String> onSearch;
  final ValueChanged<String> onEdit;

  @override
  State<SearchSuggestions> createState() => _SearchSuggestionsState();
}

class _SearchSuggestionsState extends State<SearchSuggestions> {
  final _db = DatabaseHelper();
  final _dismissedKeywords = <String>{};
  late final _history = widget.online
      ? _fetchOnlineHistory()
      : _db.fetchSearchHistoryFromDB();

  Future<List<LogSearch>> _fetchOnlineHistory() async {
    final user = await getUsersList();
    final response = await http.post(
      Uri.parse(tURLLogSearch),
      body: {
        'token': tSecretAPIKey,
        'action': 'read',
        'username': user?.username ?? 'guest',
        'json_data': '{}',
      },
    );
    if (response.statusCode != 200) {
      throw Exception('เกิดข้อผิดพลาดในการเชื่อมต่อกับ API');
    }

    final decoded = jsonDecode(response.body);
    if (decoded['success'] != true) return [];

    final history = <LogSearch>[];
    for (final item in decoded['data']) {
      try {
        history.add(LogSearch.fromJson(item));
      } catch (error) {
        debugPrint('Error processing search history: $error');
      }
    }
    return history;
  }

  Widget _buildKeywords(List<String> keywords, {bool history = false}) {
    if (keywords.isEmpty) {
      return const Center(child: Text('ไม่มีคำแนะนำ'));
    }

    return ListView.builder(
      key: ValueKey((widget.query, history)),
      keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.manual,
      itemCount: keywords.length,
      itemBuilder: (context, index) {
        final keyword = keywords[index];
        final tile = ListTile(
          leading: Icon(history ? Icons.history : Icons.search),
          title: widget.isM
              ? ATextTitleMedium18(text: keyword)
              : ATextTitleMedium(text: keyword),
          onTap: () => widget.onSearch(keyword),
          trailing: IconButton(
            tooltip: 'แก้ไขคำค้นหา',
            icon: const Icon(Icons.edit),
            onPressed: () => widget.onEdit(keyword),
          ),
        );
        if (!history || widget.online) return tile;

        return Dismissible(
          key: ValueKey(keyword),
          background: const ColoredBox(
            color: Colors.red,
            child: Align(
              alignment: Alignment.centerRight,
              child: Padding(
                padding: EdgeInsets.symmetric(horizontal: 20),
                child: Icon(Icons.delete, color: Colors.white),
              ),
            ),
          ),
          confirmDismiss: (_) async {
            try {
              await _db.deleteSearchHistory(keyword);
              return true;
            } catch (_) {
              if (context.mounted) {
                ScaffoldMessenger.of(context).showSnackBar(
                  const SnackBar(content: Text('ลบประวัติการค้นหาไม่สำเร็จ')),
                );
              }
              return false;
            }
          },
          onDismissed: (_) {
            setState(() => _dismissedKeywords.add(keyword));
            ScaffoldMessenger.of(context).showSnackBar(
              SnackBar(content: Text('$keyword ถูกลบจากประวัติการค้นหา!')),
            );
          },
          child: tile,
        );
      },
    );
  }

  @override
  Widget build(BuildContext context) {
    final query = widget.query.toLowerCase();
    if (query.isNotEmpty) {
      return _buildKeywords(
        wordsearch
            .where((word) => word.toLowerCase().startsWith(query))
            .toList(),
      );
    }

    return FutureBuilder<List<LogSearch>>(
      future: _history,
      builder: (context, snapshot) {
        if (snapshot.connectionState == ConnectionState.waiting) {
          return const Center(child: CircularProgressIndicator());
        }

        final keywords = snapshot.data
            ?.map((entry) => entry.keyword)
            .where((keyword) => !_dismissedKeywords.contains(keyword))
            .toSet()
            .toList();
        if (keywords == null || keywords.isEmpty) {
          return _buildKeywords(wordsearch);
        }
        return _buildKeywords(keywords, history: true);
      },
    );
  }
}

import 'dart:convert';
import 'report_ui.dart';

import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;
import 'package:tripitaka91/utils/constants/api_constants.dart';
import 'package:tripitaka91/utils/shared_preferences/shared_user.dart';
import 'package:tripitaka91/widget/login/correction_proposal_editor.dart';

class CorrectionProposalQueue extends StatefulWidget {
  const CorrectionProposalQueue({super.key});

  @override
  State<CorrectionProposalQueue> createState() =>
      _CorrectionProposalQueueState();
}

class _CorrectionProposalQueueState extends State<CorrectionProposalQueue> {
  static const _fields = {
    'book': (label: 'เล่ม', maxLength: 3, hint: '1–91'),
    'book_page': (label: 'หน้า', maxLength: 10, hint: 'เช่น 177 หรือ 177ข'),
    'line': (label: 'บรรทัด', maxLength: 9, hint: null),
    'reporter': (label: 'ชื่อผู้แจ้ง', maxLength: 150, hint: null),
    'query': (label: 'คำหรือหมายเหตุ', maxLength: 150, hint: null),
  };
  static const _sortLabels = {
    'position': 'เล่ม/หน้า/บรรทัด',
    'incorrect': 'คำที่แจ้งว่าผิด',
    'correct': 'คำที่เสนอว่าถูก',
    'reporters': 'ผู้แจ้ง',
    'reported_at': 'คำแจ้งล่าสุด',
    'has_proposal': 'ข้อเสนอเต็มบรรทัด',
  };
  final _inputs = {
    for (final key in _fields.keys) key: TextEditingController(),
  };
  final _scroll = ScrollController();
  Map<String, String> _filters = {};
  String _sort = 'reported_at';
  bool _ascending = false;
  List<Map<String, dynamic>> _rows = [];
  int _page = 1;
  int _requestedPage = 1;
  int _totalPages = 1;
  int? _total;
  int _request = 0;
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load(1);
  }

  @override
  void dispose() {
    for (final input in _inputs.values) {
      input.dispose();
    }
    _scroll.dispose();
    super.dispose();
  }

  Future<void> _load(int page) async {
    final request = ++_request;
    final filters = _filters;
    final sort = _sort;
    final ascending = _ascending;
    setState(() {
      _loading = true;
      _error = null;
      _requestedPage = page;
    });
    try {
      final user = await getUsersList();
      if (!mounted || request != _request) return;
      if (user == null) {
        setState(() => _error = 'กรุณาเข้าสู่ระบบก่อนดูคำแจ้ง');
        return;
      }
      final response = await http.post(
        Uri.parse(tURLshowlogEditWithAll),
        body: {
          'token': tSecretAPIKey,
          'username': user.username,
          'opt': '4',
          'page': page.toString(),
          'sort': sort,
          'direction': ascending ? 'asc' : 'desc',
          ...filters,
        },
      );
      if (!mounted || request != _request) return;
      final result = jsonDecode(utf8.decode(response.bodyBytes));
      if (result['error'] == 'invalid_filters' || response.statusCode == 403) {
        setState(() => _error = result['message'] as String);
        return;
      }
      if (response.statusCode != 200 || result['success'] != true) {
        throw const FormatException();
      }
      setState(() {
        _rows = (result['data'] as List).cast<Map<String, dynamic>>();
        _page = result['page'] as int;
        _total = result['total'] as int;
        _totalPages = result['total_pages'] as int;
      });
    } catch (_) {
      if (mounted && request == _request) {
        setState(() => _error = 'โหลดข้อมูลไม่สำเร็จ');
      }
    } finally {
      if (mounted && request == _request) {
        setState(() => _loading = false);
      }
    }
  }

  void _applyFilters() {
    _filters = {
      for (final entry in _inputs.entries)
        if (entry.value.text.trim().isNotEmpty)
          entry.key: entry.value.text.trim(),
    };
    _load(1);
  }

  void _clearFilters() {
    for (final input in _inputs.values) {
      input.clear();
    }
    _applyFilters();
  }

  void _selectPage(int page) {
    if (page == _page || _loading) return;
    if (_scroll.hasClients) _scroll.jumpTo(0);
    _load(page);
  }

  void _sortBy(String sort) {
    _ascending = sort == _sort ? !_ascending : sort != 'reported_at';
    _sort = sort;
    if (_scroll.hasClients) _scroll.jumpTo(0);
    _load(1);
  }

  Future<void> _openProposal(Map<String, dynamic> row) async {
    await Navigator.of(context).push<void>(
      MaterialPageRoute(
        builder: (editorContext) => Scaffold(
          appBar: AppBar(title: const Text('คำแจ้งรอเสนอคำแก้')),
          body: CorrectionProposalEditor(
            position: (
              book: '${row['book']}',
              page: '${row['book_page']}',
              pageSub: '${row['page_sub'] ?? ''}',
              line: '${row['line']}',
            ),
            onClose: () => Navigator.pop(editorContext),
          ),
        ),
      ),
    );
    if (mounted) _load(_page);
  }

  String _position(Map<String, dynamic> row) =>
      'เล่ม ${row['book']} / หน้า ${row['book_page']}${row['page_sub'] ?? ''} / บรรทัด ${row['line']}';

  Widget _proposalAction(Map<String, dynamic> row) {
    final hasProposal = '${row['has_proposal']}' == '1';
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          hasProposal ? 'มีข้อเสนอแล้ว' : 'รอข้อเสนอ',
          style: TextStyle(
            color: hasProposal
                ? reportGreen(context)
                : Theme.of(context).colorScheme.onSurfaceVariant,
            fontWeight: FontWeight.w600,
          ),
        ),
        const SizedBox(height: 6),
        OutlinedButton(
          onPressed: () => _openProposal(row),
          child: const Text('ตรวจและเสนอคำแก้'),
        ),
      ],
    );
  }

  Widget _filterFields(double width) {
    final columns = width >= 820 ? 5 : (width >= 320 ? 2 : 1);
    final fieldWidth = (width - (columns - 1) * 10) / columns;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Wrap(
          spacing: 10,
          runSpacing: 8,
          children: [
            for (final field in _fields.entries)
              SizedBox(
                width: fieldWidth,
                child: TextField(
                  controller: _inputs[field.key],
                  maxLength: field.value.maxLength,
                  keyboardType: field.key == 'book' || field.key == 'line'
                      ? TextInputType.number
                      : TextInputType.text,
                  decoration: InputDecoration(
                    labelText: field.value.label,
                    hintText: field.value.hint,
                    counterText: '',
                    border: const OutlineInputBorder(),
                  ),
                  onSubmitted: (_) => _applyFilters(),
                ),
              ),
          ],
        ),
        const SizedBox(height: 8),
        Wrap(
          spacing: 8,
          children: [
            FilledButton(
              onPressed: _applyFilters,
              child: const Text('กรองรายการ'),
            ),
            OutlinedButton(
              onPressed: _clearFilters,
              child: const Text('ล้างตัวกรอง'),
            ),
          ],
        ),
      ],
    );
  }

  Widget _tableRow(List<Widget> cells, Color background) {
    const widths = [19, 15, 15, 16, 16, 24];
    return Material(
      color: background,
      child: Row(
        children: [
          for (var index = 0; index < cells.length; index++)
            Expanded(
              flex: widths[index],
              child: Padding(
                padding: const EdgeInsets.symmetric(
                  horizontal: 8,
                  vertical: 10,
                ),
                child: cells[index],
              ),
            ),
        ],
      ),
    );
  }

  Widget _sortHeader(String sort) {
    final active = _sort == sort;
    return TextButton(
      style: TextButton.styleFrom(
        padding: EdgeInsets.zero,
        alignment: Alignment.centerLeft,
      ),
      onPressed: () => _sortBy(sort),
      child: Wrap(
        spacing: 3,
        crossAxisAlignment: WrapCrossAlignment.center,
        children: [
          Text(_sortLabels[sort]!),
          Icon(
            active
                ? (_ascending ? Icons.arrow_upward : Icons.arrow_downward)
                : Icons.swap_vert,
            size: 15,
          ),
        ],
      ),
    );
  }

  Widget _mobileSort() {
    return Row(
      children: [
        const Text('เรียงตาม'),
        const SizedBox(width: 12),
        Expanded(
          child: DropdownButton<String>(
            value: _sort,
            isExpanded: true,
            items: [
              for (final entry in _sortLabels.entries)
                DropdownMenuItem(value: entry.key, child: Text(entry.value)),
            ],
            onChanged: (value) {
              if (value != null && value != _sort) _sortBy(value);
            },
          ),
        ),
        IconButton(
          tooltip: _ascending ? 'สลับเป็นเรียงลง' : 'สลับเป็นเรียงขึ้น',
          icon: Icon(_ascending ? Icons.arrow_upward : Icons.arrow_downward),
          onPressed: () => _sortBy(_sort),
        ),
      ],
    );
  }

  Widget _reportRow(Map<String, dynamic> row, bool wide, int index) {
    final theme = Theme.of(context);
    final position = Text(
      _position(row),
      style: const TextStyle(fontWeight: FontWeight.w600),
    );
    if (wide) {
      return _tableRow(
        [
          position,
          Text(
            '${row['incorrect'] ?? '–'}',
            style: TextStyle(
              color: theme.colorScheme.error,
              fontWeight: FontWeight.w600,
            ),
          ),
          Text(
            '${row['correct'] ?? '–'}',
            style: TextStyle(
              color: reportGreen(context),
              fontWeight: FontWeight.w600,
            ),
          ),
          Text('${row['reporters'] ?? '–'}'),
          Text('${row['reported_at'] ?? '–'}'),
          _proposalAction(row),
        ],
        index.isEven
            ? theme.colorScheme.surfaceContainerLow
            : theme.colorScheme.surface,
      );
    }
    return Card(
      margin: const EdgeInsets.only(bottom: 8),
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            position,
            const SizedBox(height: 8),
            ReportComparison(
              original: row['incorrect']?.toString() ?? '–',
              proposed: row['correct']?.toString() ?? '–',
            ),
            const SizedBox(height: 12),
            Text('ผู้แจ้ง ${row['reporters'] ?? '–'}'),
            Text('คำแจ้งล่าสุด ${row['reported_at'] ?? '–'}'),
            const SizedBox(height: 8),
            _proposalAction(row),
          ],
        ),
      ),
    );
  }

  Future<void> _jumpToPage() async {
    final formKey = GlobalKey<FormState>();
    int? target;
    final page = await showDialog<int>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: const Text('ไปหน้า'),
        content: Form(
          key: formKey,
          child: TextFormField(
            keyboardType: TextInputType.number,
            decoration: InputDecoration(labelText: 'เลขหน้า 1–$_totalPages'),
            validator: (input) {
              target = int.tryParse(input?.trim() ?? '');
              return target == null || target! < 1 || target! > _totalPages
                  ? 'กรุณากรอกเลขหน้าระหว่าง 1 ถึง $_totalPages'
                  : null;
            },
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialogContext),
            child: const Text('ยกเลิก'),
          ),
          FilledButton(
            onPressed: () {
              if (formKey.currentState!.validate()) {
                Navigator.pop(dialogContext, target);
              }
            },
            child: const Text('ไป'),
          ),
        ],
      ),
    );
    if (mounted && page != null) _selectPage(page);
  }

  Widget _pager() {
    final pages = _totalPages <= 7
        ? List.generate(_totalPages, (index) => index + 1)
        : {
            1,
            _page - 1,
            _page,
            _page + 1,
            _totalPages,
          }.where((page) => page >= 1 && page <= _totalPages).toList();
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
      child: Column(
        children: [
          Semantics(
            liveRegion: true,
            child: Text('ทั้งหมด $_total รายการ · หน้า $_page / $_totalPages'),
          ),
          Wrap(
            alignment: WrapAlignment.center,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              IconButton(
                tooltip: 'ก่อนหน้า',
                onPressed: _loading || _page <= 1
                    ? null
                    : () => _selectPage(_page - 1),
                icon: const Icon(Icons.chevron_left),
              ),
              for (var index = 0; index < pages.length; index++) ...[
                if (index > 0 && pages[index] > pages[index - 1] + 1)
                  const Text('…'),
                ChoiceChip(
                  label: Text('${pages[index]}'),
                  selected: pages[index] == _page,
                  onSelected: _loading
                      ? null
                      : (_) => _selectPage(pages[index]),
                ),
              ],
              IconButton(
                tooltip: 'ถัดไป',
                onPressed: _loading || _page >= _totalPages
                    ? null
                    : () => _selectPage(_page + 1),
                icon: const Icon(Icons.chevron_right),
              ),
              if (_totalPages > 7)
                TextButton(
                  onPressed: _loading ? null : _jumpToPage,
                  child: const Text('ไปหน้า'),
                ),
            ],
          ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return LayoutBuilder(
      builder: (context, constraints) {
        final wide =
            constraints.maxWidth >= MediaQuery.textScalerOf(context).scale(900);
        final filterWidth = constraints.maxWidth - 24;
        return Column(
          children: [
            Expanded(
              child: CustomScrollView(
                controller: _scroll,
                slivers: [
                  SliverPadding(
                    padding: const EdgeInsets.all(12),
                    sliver: SliverToBoxAdapter(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            'คำแจ้งรอเสนอคำแก้',
                            style: theme.textTheme.titleLarge,
                          ),
                          const SizedBox(height: 12),
                          if (wide)
                            _filterFields(filterWidth)
                          else ...[
                            ExpansionTile(
                              tilePadding: EdgeInsets.zero,
                              title: const Text('กรองรายการ'),
                              subtitle: _filters.isEmpty
                                  ? null
                                  : Text('${_filters.length} เงื่อนไข'),
                              children: [_filterFields(filterWidth)],
                            ),
                            _mobileSort(),
                          ],
                        ],
                      ),
                    ),
                  ),
                  if (_loading || _error != null || _rows.isEmpty)
                    SliverToBoxAdapter(
                      child: Center(
                        child: _loading
                            ? const CircularProgressIndicator()
                            : _error != null
                            ? TextButton(
                                onPressed: () => _load(_requestedPage),
                                child: Text('$_error · ลองอีกครั้ง'),
                              )
                            : const Text('ไม่พบรายการตามตัวกรอง'),
                      ),
                    )
                  else
                    SliverPadding(
                      padding: const EdgeInsets.symmetric(horizontal: 12),
                      sliver: SliverList.builder(
                        itemCount: _rows.length + (wide ? 1 : 0),
                        itemBuilder: (context, index) {
                          if (wide && index == 0) {
                            return _tableRow([
                              for (final sort in _sortLabels.keys)
                                _sortHeader(sort),
                            ], theme.colorScheme.surfaceContainerHigh);
                          }
                          final rowIndex = wide ? index - 1 : index;
                          return _reportRow(_rows[rowIndex], wide, rowIndex);
                        },
                      ),
                    ),
                  if (_total != null) SliverToBoxAdapter(child: _pager()),
                ],
              ),
            ),
          ],
        );
      },
    );
  }
}

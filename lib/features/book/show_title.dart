import 'package:flutter/material.dart';
import 'package:tripitaka91/features/book/show_title_sub.dart';
import 'package:tripitaka91/features/book/toc_widgets.dart';
import 'package:tripitaka91/utils/constants/colors.dart';
import 'package:tripitaka91/utils/theme/theme_helpers.dart';
import 'package:tripitaka91/widget/auto_text/auto_text.dart';
import 'package:tripitaka91/widget/screen/respond_screen.dart';

/// รายการหมวดหัวข้อธรรม (เช่น "1.รวมชุดข้อมูลและหัวข้อพระไตรปิฎก") — กดหมวด
/// แล้วเปิดรายการหัวข้อของหมวดนั้น (ShowTitlePages ใน show_title_sub.dart)
///
/// ใช้โครงหน้าเดียวกับหน้าสารบัญ (toc_widgets.dart): พื้นเทาอ่อน + การ์ด
/// มุมโค้ง + เส้นคั่นบาง, เลขหมวดในกรอบมนแทนไอคอนหนังสือที่ซ้ำทุกแถว,
/// ช่องค้นหากรองหมวด และไฮไลต์หมวดที่เพิ่งเปิดล่าสุด
class SubShowTitle extends StatefulWidget {
  final String titleText;
  final String menuMain;
  final List<List<String>> menuList;
  final bool online;
  final bool isMobile;

  const SubShowTitle({
    super.key,
    required this.titleText,
    required this.menuList,
    required this.menuMain,
    required this.online,
    this.isMobile = true,
  });

  @override
  State<SubShowTitle> createState() => _SubShowTitleState();
}

// แยก "หมวด 1. ไตรสรณคมน์" เป็นเลข "1" กับชื่อ "ไตรสรณคมน์"
// (รูปแบบไม่ตรงก็ใช้ลำดับในรายการเป็นเลข และข้อความเต็มเป็นชื่อ)
class _Category {
  final int index; // ตำแหน่งใน menuList เดิม
  final String number;
  final String name;
  final String raw;

  _Category(this.index, this.raw)
    : number = _pattern.firstMatch(raw.trim())?.group(1) ?? '${index + 1}',
      name = _pattern.firstMatch(raw.trim())?.group(2)?.trim() ?? raw.trim();

  static final RegExp _pattern = RegExp(r'^หมวด\s*(\d+)\s*\.?\s*(.*)$');
}

class _SubShowTitleState extends State<SubShowTitle> {
  late final List<_Category> _categories = [
    for (var i = 0; i < widget.menuList.length; i++)
      _Category(i, widget.menuList[i][0]),
  ];
  final TextEditingController _searchController = TextEditingController();
  String _query = '';
  int? _lastOpenedIndex;

  @override
  void dispose() {
    _searchController.dispose();
    super.dispose();
  }

  bool _isNarrow(BuildContext context) =>
      MediaQuery.sizeOf(context).width <= ResponsiveLayoutClass.mobileMaxWidth;

  List<_Category> get _visible {
    final q = _query.trim();
    if (q.isEmpty) return _categories;
    return _categories
        .where((c) => c.name.contains(q) || c.number == q)
        .toList();
  }

  void _open(_Category c) {
    setState(() => _lastOpenedIndex = c.index);
    Navigator.push(
      context,
      MaterialPageRoute(
        builder: (context) => ShowTitlePages(
          wordSearch: c.raw,
          isM: widget.isMobile,
          menuList: widget.menuList,
          menuMain: widget.menuMain,
          online: widget.online,
        ),
      ),
    );
  }

  Widget _buildHeader() {
    final dark = Theme.of(context).brightness == Brightness.dark;
    final accent = dark
        ? Color.lerp(TColors.buttonPrimary, Colors.white, 0.5)!
        : TColors.buttonPrimary;
    return Container(
      padding: EdgeInsets.fromLTRB(
        _isNarrow(context) ? 12 : 16,
        12,
        _isNarrow(context) ? 12 : 16,
        12,
      ),
      decoration: BoxDecoration(
        color: adaptiveSurfaceColor(context),
        border: Border(bottom: BorderSide(color: tocDividerColor(context))),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                width: 34,
                height: 34,
                decoration: BoxDecoration(
                  color: TColors.buttonPrimary.withValues(
                    alpha: dark ? 0.25 : 0.1,
                  ),
                  borderRadius: BorderRadius.circular(10),
                ),
                child: Icon(Icons.menu_book_rounded, size: 19, color: accent),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Text(
                  'หมวดหัวข้อธรรม',
                  style: TextStyle(
                    fontSize: 16,
                    fontWeight: FontWeight.w700,
                    color: adaptiveTextColor(context),
                  ),
                ),
              ),
              Container(
                padding: const EdgeInsets.symmetric(
                  horizontal: 10,
                  vertical: 3,
                ),
                decoration: BoxDecoration(
                  color: accent.withValues(alpha: 0.1),
                  borderRadius: BorderRadius.circular(99),
                ),
                child: Text(
                  _query.trim().isEmpty
                      ? '${_categories.length} หมวด'
                      : 'พบ ${_visible.length} จาก ${_categories.length} หมวด',
                  style: TextStyle(
                    fontSize: 12.5,
                    fontWeight: FontWeight.w600,
                    color: accent,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 10),
          TextField(
            controller: _searchController,
            onChanged: (v) => setState(() => _query = v),
            textInputAction: TextInputAction.search,
            style: const TextStyle(fontSize: 15),
            decoration: InputDecoration(
              isDense: true,
              hintText: 'ค้นหาหมวด เช่น ศีล, กรรมฐาน',
              hintStyle: TextStyle(color: tocMutedColor(context)),
              prefixIcon: Icon(
                Icons.search_rounded,
                size: 20,
                color: tocMutedColor(context),
              ),
              suffixIcon: _query.isEmpty
                  ? null
                  : IconButton(
                      tooltip: 'ล้างคำค้นหา',
                      icon: const Icon(Icons.close_rounded, size: 18),
                      color: tocMutedColor(context),
                      onPressed: () {
                        _searchController.clear();
                        setState(() => _query = '');
                      },
                    ),
              filled: true,
              fillColor: adaptivePageColor(context),
              contentPadding: const EdgeInsets.symmetric(vertical: 10),
              border: OutlineInputBorder(
                borderRadius: BorderRadius.circular(10),
                borderSide: BorderSide.none,
              ),
              focusedBorder: OutlineInputBorder(
                borderRadius: BorderRadius.circular(10),
                borderSide: BorderSide(color: accent.withValues(alpha: 0.6)),
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildEmpty() {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 48, horizontal: 16),
      child: Column(
        children: [
          Icon(
            Icons.search_off_rounded,
            size: 48,
            color: tocMutedColor(context),
          ),
          const SizedBox(height: 8),
          Text(
            'ไม่พบหมวดที่ตรงกับ "${_query.trim()}"',
            textAlign: TextAlign.center,
            style: TextStyle(color: tocMutedColor(context)),
          ),
        ],
      ),
    );
  }

  // ความกว้างการ์ดขั้นต่ำที่จะแบ่งเป็น 2 คอลัมน์ (คอลัมน์ละ ~330px ขึ้นไป
  // พอให้ชื่อหมวดยาวๆ ขึ้นบรรทัดใหม่ไม่เกิน 2 บรรทัด)
  static const double _twoColumnMinWidth = 680;

  Widget _row(_Category c, {bool rightDivider = false}) => _CategoryRow(
    number: c.number,
    name: c.name,
    query: _query.trim(),
    lastOpened: c.index == _lastOpenedIndex,
    rightDivider: rightDivider,
    onTap: () => _open(c),
  );

  // เรียงซ้าย→ขวา แล้วลงบรรทัดถัดไป (1 2 / 3 4 / ...) ให้อ่านลำดับหมวด
  // ต่อเนื่องได้ขณะเลื่อนจอ; IntrinsicHeight ทำให้สองช่องในแถวเดียวกันสูง
  // เท่ากัน เส้นคั่นจึงต่อกันเป็นเส้นตรง
  Widget _buildList(List<_Category> items, {required int columns}) {
    if (columns == 1) {
      return ListView.builder(
        itemCount: items.length,
        itemBuilder: (context, i) => _row(items[i]),
      );
    }
    return ListView.builder(
      itemCount: (items.length / 2).ceil(),
      itemBuilder: (context, r) {
        final left = items[r * 2];
        final right = r * 2 + 1 < items.length ? items[r * 2 + 1] : null;
        return IntrinsicHeight(
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Expanded(child: _row(left, rightDivider: true)),
              Expanded(
                child: right == null
                    ? DecoratedBox(
                        decoration: BoxDecoration(
                          border: Border(
                            bottom: BorderSide(color: tocDividerColor(context)),
                          ),
                        ),
                      )
                    : _row(right),
              ),
            ],
          ),
        );
      },
    );
  }

  @override
  Widget build(BuildContext context) {
    final items = _visible;
    // ตัดสินจากความกว้างจอจริง ไม่ใช่ widget.isMobile — เมนูฝั่งมือถือ
    // (list_menu_mobile.dart) ส่งค่าเริ่มต้น true มาแม้เปิดบนจอกว้าง
    final mobile = _isNarrow(context);
    return Scaffold(
      backgroundColor: adaptivePageColor(context),
      appBar: AppBar(title: ATextDiskplayMedium(text: widget.titleText)),
      body: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 1200),
          child: Container(
            // จอกว้าง: การ์ดมุมโค้งเหมือนหน้าสารบัญ / มือถือ: เต็มความกว้าง
            margin: mobile ? EdgeInsets.zero : const EdgeInsets.all(16),
            clipBehavior: Clip.antiAlias,
            decoration: BoxDecoration(
              color: adaptiveSurfaceColor(context),
              borderRadius: BorderRadius.circular(mobile ? 0 : 16),
              border: mobile
                  ? null
                  : Border.all(color: tocDividerColor(context)),
              boxShadow: mobile
                  ? null
                  : [
                      BoxShadow(
                        color: Colors.black.withValues(alpha: 0.04),
                        blurRadius: 16,
                        offset: const Offset(0, 4),
                      ),
                    ],
            ),
            child: Column(
              children: [
                _buildHeader(),
                Expanded(
                  child: items.isEmpty
                      ? ListView(children: [_buildEmpty()])
                      : LayoutBuilder(
                          builder: (context, constraints) => _buildList(
                            items,
                            // การ์ดกว้างพอ (จอแท็บเล็ต/เดสก์ท็อป) แสดง 2 คอลัมน์
                            // ชื่อหมวดสั้น แถวเต็มความกว้างจึงเหลือที่ว่างมาก
                            columns: constraints.maxWidth >= _twoColumnMinWidth
                                ? 2
                                : 1,
                          ),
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

/// หนึ่งแถวหมวด: เลขในกรอบมน | ชื่อหมวด (ไฮไลต์คำค้นหา) | ลูกศรจาง
/// ที่เป็นสีน้ำเงินเมื่อเมาส์ชี้ — หมวดที่เพิ่งเปิดล่าสุดมีแถบสีซ้ายและป้าย
/// "เปิดล่าสุด" ให้รู้ว่าย้อนกลับมาจากหมวดไหน
class _CategoryRow extends StatefulWidget {
  final String number;
  final String name;
  final String query;
  final bool lastOpened;
  final bool rightDivider;
  final VoidCallback onTap;

  const _CategoryRow({
    required this.number,
    required this.name,
    required this.query,
    required this.lastOpened,
    required this.onTap,
    this.rightDivider = false,
  });

  @override
  State<_CategoryRow> createState() => _CategoryRowState();
}

class _CategoryRowState extends State<_CategoryRow> {
  bool _hovering = false;

  @override
  Widget build(BuildContext context) {
    final dark = Theme.of(context).brightness == Brightness.dark;
    final accent = dark
        ? Color.lerp(TColors.buttonPrimary, Colors.white, 0.45)!
        : TColors.buttonPrimary;
    final textColor = adaptiveTextColor(context);
    final baseStyle = TextStyle(
      fontSize: 16.5,
      height: 1.4,
      color: textColor,
      fontWeight: widget.lastOpened ? FontWeight.w600 : FontWeight.normal,
    );

    return MouseRegion(
      onEnter: (_) => setState(() => _hovering = true),
      onExit: (_) => setState(() => _hovering = false),
      child: Material(
        color: widget.lastOpened
            ? Color.alphaBlend(
                TColors.buttonPrimary.withValues(alpha: dark ? 0.14 : 0.05),
                adaptiveSurfaceColor(context),
              )
            : adaptiveSurfaceColor(context),
        child: InkWell(
          onTap: widget.onTap,
          hoverColor: TColors.buttonPrimary.withValues(
            alpha: dark ? 0.12 : 0.045,
          ),
          child: Container(
            padding: const EdgeInsets.fromLTRB(13, 12, 12, 12),
            decoration: BoxDecoration(
              border: Border(
                left: BorderSide(
                  width: 3,
                  color: widget.lastOpened ? accent : Colors.transparent,
                ),
                bottom: BorderSide(color: tocDividerColor(context)),
                right: widget.rightDivider
                    ? BorderSide(color: tocDividerColor(context))
                    : BorderSide.none,
              ),
            ),
            child: Row(
              children: [
                _NumberBadge(number: widget.number, color: accent),
                const SizedBox(width: 14),
                Expanded(
                  child: Text.rich(
                    _highlight(widget.name, widget.query, baseStyle, accent),
                  ),
                ),
                if (widget.lastOpened) ...[
                  const SizedBox(width: 8),
                  Container(
                    padding: const EdgeInsets.symmetric(
                      horizontal: 8,
                      vertical: 2,
                    ),
                    decoration: BoxDecoration(
                      color: accent.withValues(alpha: 0.12),
                      borderRadius: BorderRadius.circular(99),
                    ),
                    child: Text(
                      'เปิดล่าสุด',
                      style: TextStyle(
                        fontSize: 11.5,
                        fontWeight: FontWeight.w600,
                        color: accent,
                      ),
                    ),
                  ),
                ],
                const SizedBox(width: 6),
                Icon(
                  Icons.chevron_right_rounded,
                  size: 22,
                  color: _hovering ? accent : tocMutedColor(context),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  // ทำตัวหนา+สีเน้นเฉพาะส่วนที่ตรงกับคำค้นหา
  static TextSpan _highlight(
    String text,
    String query,
    TextStyle style,
    Color accent,
  ) {
    if (query.isEmpty) return TextSpan(text: text, style: style);
    final spans = <TextSpan>[];
    var start = 0;
    while (true) {
      final i = text.indexOf(query, start);
      if (i < 0) break;
      if (i > start) spans.add(TextSpan(text: text.substring(start, i)));
      spans.add(
        TextSpan(
          text: query,
          style: TextStyle(
            fontWeight: FontWeight.w700,
            color: accent,
            backgroundColor: accent.withValues(alpha: 0.12),
          ),
        ),
      );
      start = i + query.length;
    }
    if (start < text.length) spans.add(TextSpan(text: text.substring(start)));
    return TextSpan(style: style, children: spans);
  }
}

class _NumberBadge extends StatelessWidget {
  final String number;
  final Color color;

  const _NumberBadge({required this.number, required this.color});

  @override
  Widget build(BuildContext context) {
    final dark = Theme.of(context).brightness == Brightness.dark;
    return Container(
      constraints: const BoxConstraints(minWidth: 34),
      height: 30,
      padding: const EdgeInsets.symmetric(horizontal: 6),
      alignment: Alignment.center,
      decoration: BoxDecoration(
        color: TColors.buttonPrimary.withValues(alpha: dark ? 0.22 : 0.08),
        borderRadius: BorderRadius.circular(9),
      ),
      child: Text(
        number,
        style: TextStyle(
          fontSize: 13.5,
          fontWeight: FontWeight.w700,
          fontFeatures: const [FontFeature.tabularFigures()],
          color: color,
        ),
      ),
    );
  }
}

import 'package:flutter/material.dart';
import 'package:flutter/rendering.dart';
import 'package:intl/intl.dart';
import 'package:tripitaka91/utils/constants/colors.dart';
import 'package:tripitaka91/utils/theme/theme_helpers.dart';

// ชิ้นส่วน UI ร่วมของหน้า "สารบัญหัวข้อธรรม" — ใช้ทั้งเวอร์ชันมือถือ
// (SliverList ใน bookshow_title.dart) และจอกว้าง (show_title_list.dart)
// ให้หน้าตาเหมือนกันทุกขนาดจอ และแก้สไตล์ได้จากจุดเดียว

bool _isDark(BuildContext context) =>
    Theme.of(context).brightness == Brightness.dark;

/// สีข้อความรอง (เลขลำดับ, ไอคอนที่ยังไม่ hover ฯลฯ) ที่กลับสีตามธีม
Color tocMutedColor(BuildContext context) =>
    adaptiveTextColor(context).withValues(alpha: _isDark(context) ? 0.55 : 0.5);

/// สีชื่อหัวข้อที่ถูกทำเครื่องหมาย (mark == 'TRUE') — สว่างขึ้นในโหมดมืด
Color tocMarkedColor(BuildContext context) => _isDark(context)
    ? Color.lerp(TColors.error, Colors.white, 0.35)!
    : TColors.error;

/// สีเส้นคั่นบางๆ ระหว่างแถว/ส่วน
Color tocDividerColor(BuildContext context) => adaptiveTextColor(
  context,
).withValues(alpha: _isDark(context) ? 0.12 : 0.08);

/// ป้ายอ้างอิง (เล่ม/หน้า/บรรทัด, เล่มสีแดง) แบบพื้นสีอ่อน+ตัวอักษรสีเข้ม
/// แทนป้ายพื้นทึบสีจัดเดิม ให้อ่านง่ายและไม่แย่งสายตาจากชื่อหัวข้อ
class TocRefChip extends StatelessWidget {
  final String text;
  final Color color;
  final String? tooltip;

  const TocRefChip({
    super.key,
    required this.text,
    required this.color,
    this.tooltip,
  });

  @override
  Widget build(BuildContext context) {
    final dark = _isDark(context);
    final fg = dark ? Color.lerp(color, Colors.white, 0.55)! : color;
    final chip = Container(
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 2),
      decoration: BoxDecoration(
        color: color.withValues(alpha: dark ? 0.22 : 0.08),
        borderRadius: BorderRadius.circular(999),
        border: Border.all(color: color.withValues(alpha: dark ? 0.45 : 0.22)),
      ),
      child: Text(
        text.trim(),
        maxLines: 1,
        softWrap: false,
        style: TextStyle(
          fontSize: 12.5,
          height: 1.4,
          fontWeight: FontWeight.w600,
          fontFeatures: const [FontFeature.tabularFigures()],
          color: fg,
        ),
      ),
    );
    return tooltip == null ? chip : Tooltip(message: tooltip!, child: chip);
  }
}

const Color tocBlueRefColor = Color(0xFF1E40AF);
const Color tocRedRefColor = Color(0xFFC62828);

String tocTitleWithCount(int? totalCount, int loadedCount) {
  const title = 'สารบัญหัวข้อธรรม';
  if (totalCount == null && loadedCount == 0) return title;
  final count = NumberFormat.decimalPattern(
    'en_US',
  ).format(totalCount ?? loadedCount);
  return totalCount == null
      ? '$title (โหลดแล้ว $count รายการ)'
      : '$title ($count รายการ)';
}

/// ย่อ "เล่ม 3 หน้า 6 บรรทัด 5" เป็น "3/6/5" ให้รูปเดียวกับเล่มสีแดง
/// (ถ้ารูปแบบไม่ตรงก็คืนข้อความเดิม)
String tocShortBlueRef(String full) {
  final m = RegExp(
    r'เล่ม\s*(\S+)\s*หน้า\s*(\S+)\s*บรรทัด\s*(\S+)',
  ).firstMatch(full);
  return m == null ? full.trim() : '${m[1]}/${m[2]}/${m[3]}';
}

/// ตัดคำนำหน้า "เล่มสีแดง" ออกให้เหลือ "3/6/6"
String tocShortRedRef(String full) => full.replaceFirst('เล่มสีแดง', '').trim();

/// คำอธิบายสีป้ายอ้างอิง (แสดงครั้งเดียวที่แถบหัวสารบัญ แทนการเขียน
/// "เล่ม/หน้า/บรรทัด" "เล่มสีแดง" ซ้ำทุกแถว)
class TocRefLegend extends StatelessWidget {
  const TocRefLegend({super.key});

  Widget _item(BuildContext context, Color color, String label) {
    final dark = _isDark(context);
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Container(
          width: 9,
          height: 9,
          decoration: BoxDecoration(
            color: dark ? Color.lerp(color, Colors.white, 0.4) : color,
            shape: BoxShape.circle,
          ),
        ),
        const SizedBox(width: 4),
        Text(
          label,
          style: TextStyle(fontSize: 12, color: tocMutedColor(context)),
        ),
      ],
    );
  }

  @override
  Widget build(BuildContext context) {
    return Wrap(
      spacing: 12,
      runSpacing: 2,
      crossAxisAlignment: WrapCrossAlignment.center,
      children: [
        _item(context, tocBlueRefColor, 'เล่มสีน้ำเงิน'),
        _item(context, tocRedRefColor, 'เล่มสีแดง'),
        Text(
          '(เล่ม/หน้า/บรรทัด)',
          style: TextStyle(fontSize: 12, color: tocMutedColor(context)),
        ),
      ],
    );
  }
}

/// เลขลำดับหัวข้อในกรอบมุมโค้ง
class TocIndexBadge extends StatelessWidget {
  final int number;
  final bool highlighted;
  final bool compact;

  const TocIndexBadge({
    super.key,
    required this.number,
    this.highlighted = false,
    this.compact = false,
  });

  @override
  Widget build(BuildContext context) {
    final accent = compact && highlighted
        ? TColors.info
        : (highlighted ? TColors.error : TColors.buttonPrimary);
    return Container(
      constraints: BoxConstraints(minWidth: compact ? 22 : 30),
      height: compact ? 21 : 26,
      padding: EdgeInsets.symmetric(horizontal: compact ? 4 : 6),
      alignment: Alignment.center,
      decoration: BoxDecoration(
        color: accent.withValues(alpha: _isDark(context) ? 0.22 : 0.08),
        borderRadius: BorderRadius.circular(compact ? 5 : 8),
      ),
      child: Text(
        '$number',
        style: TextStyle(
          fontSize: compact ? 11 : 12.5,
          fontWeight: FontWeight.w700,
          color: highlighted && !compact
              ? accent
              : (_isDark(context)
                    ? Color.lerp(accent, Colors.white, 0.55)
                    : accent),
        ),
      ),
    );
  }
}

/// ปุ่มไอคอนขนาดเล็กสำหรับแถบหัวข้อของส่วนสารบัญ (คัดลอก/แชร์/เว็บ/PDF)
class TocToolbarButton extends StatelessWidget {
  final IconData icon;
  final String tooltip;
  final VoidCallback onPressed;

  const TocToolbarButton({
    super.key,
    required this.icon,
    required this.tooltip,
    required this.onPressed,
  });

  @override
  Widget build(BuildContext context) {
    return IconButton(
      tooltip: tooltip,
      onPressed: onPressed,
      icon: Icon(icon, size: 19),
      color: tocMutedColor(context),
      visualDensity: VisualDensity.compact,
      splashRadius: 18,
    );
  }
}

/// แถบหัวของส่วนสารบัญ: ไอคอน + ชื่อส่วน + คำอธิบายย่อ + ปุ่มเครื่องมือชิดขวา
class TocSectionHeader extends StatelessWidget {
  final List<Widget> actions;
  final EdgeInsetsGeometry padding;
  final String title;
  final bool showRefLegend;

  const TocSectionHeader({
    super.key,
    required this.actions,
    this.title = 'สารบัญหัวข้อธรรม',
    this.padding = const EdgeInsets.fromLTRB(16, 10, 8, 10),
    this.showRefLegend = true,
  });

  @override
  Widget build(BuildContext context) {
    final dark = _isDark(context);
    // จอมือถือ: ตัดกรอบไอคอนตกแต่งออก และย้ายคำอธิบายสีไปบรรทัดล่างเต็ม
    // ความกว้าง ให้จำนวนรายการไม่ถูกตัด และหัวที่ตรึงไว้ไม่สูงเกินไป
    final compact = showRefLegend && MediaQuery.sizeOf(context).width <= 480;
    final row = Row(
      children: [
        if (!compact) ...[
          Container(
            width: 34,
            height: 34,
            decoration: BoxDecoration(
              color: TColors.buttonPrimary.withValues(alpha: dark ? 0.25 : 0.1),
              borderRadius: BorderRadius.circular(10),
            ),
            child: Icon(
              Icons.menu_book_rounded,
              size: 19,
              color: dark
                  ? Color.lerp(TColors.buttonPrimary, Colors.white, 0.5)
                  : TColors.buttonPrimary,
            ),
          ),
          const SizedBox(width: 12),
        ],
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            mainAxisSize: MainAxisSize.min,
            children: [
              Text(
                title,
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                style: TextStyle(
                  fontSize: 16,
                  fontWeight: FontWeight.w700,
                  color: adaptiveTextColor(context),
                ),
              ),
              if (showRefLegend && !compact) ...[
                const SizedBox(height: 2),
                const TocRefLegend(),
              ],
            ],
          ),
        ),
        ...actions,
      ],
    );
    return Container(
      padding: padding,
      decoration: BoxDecoration(
        color: adaptiveSurfaceColor(context),
        border: Border(bottom: BorderSide(color: tocDividerColor(context))),
      ),
      child: compact
          ? Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              mainAxisSize: MainAxisSize.min,
              children: [row, const SizedBox(height: 2), const TocRefLegend()],
            )
          : row,
    );
  }
}

/// แผงสารบัญที่เลื่อนตามหน้าที่อ่าน แม้หัวข้อเป้าหมายยังอยู่นอกจอ
class ReaderTocList extends StatefulWidget {
  final ScrollController controller;
  final int itemCount;
  final int selectedIndex;
  final int currentPage;
  final IndexedWidgetBuilder itemBuilder;

  const ReaderTocList({
    super.key,
    required this.controller,
    required this.itemCount,
    required this.selectedIndex,
    required this.currentPage,
    required this.itemBuilder,
  });

  @override
  State<ReaderTocList> createState() => _ReaderTocListState();
}

class _ReaderTocListState extends State<ReaderTocList> {
  final GlobalKey _listKey = GlobalKey();
  int _revealRequest = 0;

  @override
  void initState() {
    super.initState();
    _scheduleReveal();
  }

  @override
  void didUpdateWidget(ReaderTocList oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.selectedIndex != widget.selectedIndex ||
        oldWidget.currentPage != widget.currentPage ||
        oldWidget.itemCount != widget.itemCount) {
      _scheduleReveal();
    }
  }

  void _scheduleReveal() {
    final request = ++_revealRequest;
    WidgetsBinding.instance.addPostFrameCallback((_) => _reveal(request));
  }

  Future<void> _reveal(int request) async {
    if (!mounted || request != _revealRequest) return;
    final index = widget.selectedIndex;
    if (index < 0 || index >= widget.itemCount) return;

    double lower = 0;
    double? upper;
    while (mounted &&
        request == _revealRequest &&
        widget.controller.hasClients) {
      final list = _listKey.currentContext?.findRenderObject();
      final position = widget.controller.position;
      if (list is! RenderSliverList || !position.hasContentDimensions) return;
      final first = list.firstChild;
      final last = list.lastChild;
      if (first == null || last == null) return;

      final firstIndex = list.indexOf(first);
      final lastIndex = list.indexOf(last);
      if (index >= firstIndex && index <= lastIndex) {
        RenderBox child = first;
        while (list.indexOf(child) < index) {
          child = list.childAfter(child)!;
        }
        final start = list.childScrollOffset(child)!;
        final end = start + child.size.height;
        if (start < position.pixels ||
            end > position.pixels + position.viewportDimension) {
          await position.ensureVisible(
            child,
            alignment: 0.3,
            duration: const Duration(milliseconds: 220),
            curve: Curves.easeOut,
          );
        }
        return;
      }

      // ประมาณตำแหน่งจากความสูงจริงของแถวที่ layout แล้ว และปรับช่วงค้นหา
      // หลังการเลื่อนทุกครั้ง เพราะชื่อหัวข้อมีความยาวต่างกัน
      final firstOffset = list.childScrollOffset(first)!;
      final lastEnd = list.childScrollOffset(last)! + last.size.height;
      final average = (lastEnd - firstOffset) / (lastIndex - firstIndex + 1);
      final pixels = position.pixels;
      if (index < firstIndex) {
        upper = pixels;
      } else {
        lower = pixels;
      }
      final maxOffset = (upper ?? position.maxScrollExtent).clamp(
        0.0,
        position.maxScrollExtent,
      );
      if (maxOffset <= lower) return;
      final estimate =
          firstOffset +
          (index - firstIndex) * average -
          position.viewportDimension * 0.3;
      final margin = (maxOffset - lower) * 0.1;
      final next = estimate.clamp(lower + margin, maxOffset - margin);
      if ((next - pixels).abs() < 0.5) return;
      position.jumpTo(next);
      await WidgetsBinding.instance.endOfFrame;
    }
  }

  @override
  Widget build(BuildContext context) {
    return CustomScrollView(
      controller: widget.controller,
      slivers: [
        SliverList(
          key: _listKey,
          delegate: SliverChildBuilderDelegate(
            widget.itemBuilder,
            childCount: widget.itemCount,
          ),
        ),
      ],
    );
  }
}

/// หนึ่งแถวของสารบัญ
///
/// [stacked] = false: แถวเดียว (จอกว้าง) — เลข | ชื่อหัวข้อ | ป้ายอ้างอิง
/// (คอลัมน์กว้างคงที่ ให้ป้ายเรียงตรงกันทุกแถว) | ปุ่มการทำงาน
/// [stacked] = true: ชื่อหัวข้อเต็มความกว้าง แล้วป้าย+ปุ่มอยู่แถวล่าง
/// (มือถือ/แท็บเล็ต ที่ความกว้างไม่พอวางทุกอย่างในแถวเดียว)
///
/// [blueRef]/[redRef] เว้นว่างได้ (ค่าเริ่มต้น) สำหรับหน้าที่ไม่ต้องการ
/// แสดงป้ายอ้างอิงเลย — เช่นแผงสารบัญในหน้าอ่าน (pageviews_html.dart)
///
/// ปุ่มการทำงานเป็นสีเทาจางตามปกติ และเป็นสีเด่นเมื่อเมาส์ชี้แถว
/// (บนจอสัมผัสไม่มี hover ปุ่มจึงคงเป็นสีเทาที่ยังมองเห็น/กดได้)
class TocRow extends StatefulWidget {
  final int number;
  final Widget title;
  final bool highlighted;
  final String blueRef;
  final String redRef;
  final List<Widget> Function(Color iconColor) actionsBuilder;
  final VoidCallback onTap;
  final bool stacked;
  final bool showNumber;
  final bool compact;
  final Widget? compactSubtitle;

  const TocRow({
    super.key,
    required this.number,
    required this.title,
    required this.actionsBuilder,
    required this.onTap,
    this.blueRef = '',
    this.redRef = '',
    this.highlighted = false,
    this.stacked = false,
    this.showNumber = true,
    this.compact = false,
    this.compactSubtitle,
  });

  // ความกว้างคอลัมน์ป้ายอ้างอิงในโหมดแถวเดียว
  static const double blueColumnWidth = 92;
  static const double redColumnWidth = 92;

  @override
  State<TocRow> createState() => _TocRowState();
}

class _TocRowState extends State<TocRow> {
  bool _hovering = false;

  @override
  Widget build(BuildContext context) {
    final dark = _isDark(context);
    final iconColor = _hovering
        ? (dark
              ? Color.lerp(TColors.buttonPrimary, Colors.white, 0.45)!
              : TColors.buttonPrimary)
        : tocMutedColor(context);
    final actionItems = widget.actionsBuilder(iconColor);
    final actions = widget.compact
        ? Wrap(alignment: WrapAlignment.end, children: actionItems)
        : Row(mainAxisSize: MainAxisSize.min, children: actionItems);
    final blueChip = TocRefChip(
      text: tocShortBlueRef(widget.blueRef),
      tooltip: widget.blueRef.trim(),
      color: tocBlueRefColor,
    );
    final redChip = TocRefChip(
      text: tocShortRedRef(widget.redRef),
      tooltip: tocShortRedRef(widget.redRef),
      color: tocRedRefColor,
    );

    // บางรายการ (เช่นประกาศที่เปิดเป็น PDF) ไม่มีเลขอ้างอิง — ไม่ต้องแสดงป้ายว่าง
    final hasBlue = tocShortBlueRef(widget.blueRef).isNotEmpty;
    final hasRed = tocShortRedRef(widget.redRef).isNotEmpty;

    final Widget content;
    if (widget.compact) {
      content = Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          widget.title,
          const SizedBox(height: 2),
          if (widget.compactSubtitle != null)
            Wrap(
              alignment: WrapAlignment.spaceBetween,
              crossAxisAlignment: WrapCrossAlignment.center,
              spacing: 4,
              children: [widget.compactSubtitle!, actions],
            )
          else
            Align(alignment: Alignment.centerRight, child: actions),
        ],
      );
    } else if (widget.stacked) {
      content = Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          widget.title,
          const SizedBox(height: 6),
          Row(
            children: [
              Expanded(
                child: Wrap(
                  spacing: 6,
                  runSpacing: 4,
                  children: [if (hasBlue) blueChip, if (hasRed) redChip],
                ),
              ),
              actions,
            ],
          ),
        ],
      );
    } else {
      content = Row(
        children: [
          Expanded(child: widget.title),
          const SizedBox(width: 12),
          SizedBox(
            width: TocRow.blueColumnWidth,
            child: Align(
              alignment: Alignment.centerLeft,
              child: hasBlue
                  ? FittedBox(fit: BoxFit.scaleDown, child: blueChip)
                  : null,
            ),
          ),
          SizedBox(
            width: TocRow.redColumnWidth,
            child: Align(
              alignment: Alignment.centerLeft,
              child: hasRed
                  ? FittedBox(fit: BoxFit.scaleDown, child: redChip)
                  : null,
            ),
          ),
          actions,
        ],
      );
    }

    final selectionColor = widget.compact ? TColors.info : TColors.error;
    final hoverColor = TColors.buttonPrimary.withValues(
      alpha: widget.compact ? (dark ? 0.17 : 0.07) : (dark ? 0.12 : 0.045),
    );
    final highlightBg = selectionColor.withValues(
      alpha: widget.compact ? (dark ? 0.23 : 0.09) : (dark ? 0.12 : 0.04),
    );

    return MouseRegion(
      cursor: widget.compact ? SystemMouseCursors.click : MouseCursor.defer,
      onEnter: (_) => setState(() => _hovering = true),
      onExit: (_) => setState(() => _hovering = false),
      child: Material(
        color: widget.highlighted
            ? Color.alphaBlend(highlightBg, adaptiveSurfaceColor(context))
            : adaptiveSurfaceColor(context),
        child: InkWell(
          onTap: widget.onTap,
          hoverColor: hoverColor,
          child: Container(
            decoration: BoxDecoration(
              border: Border(
                left: BorderSide(
                  width: 3,
                  color: widget.highlighted
                      ? selectionColor
                      : Colors.transparent,
                ),
                bottom: BorderSide(
                  color: tocDividerColor(context),
                  width: widget.compact ? 0.5 : 1,
                ),
              ),
            ),
            padding: EdgeInsets.fromLTRB(
              widget.compact ? 7 : 13,
              widget.compact ? 8 : (widget.stacked ? 10 : 4),
              widget.compact ? 6 : (widget.stacked ? 8 : 12),
              widget.compact ? 4 : (widget.stacked ? 8 : 4),
            ),
            child: Row(
              crossAxisAlignment: widget.stacked
                  ? CrossAxisAlignment.start
                  : CrossAxisAlignment.center,
              children: [
                if (widget.showNumber) ...[
                  Padding(
                    padding: EdgeInsets.only(
                      top: widget.compact ? 1 : (widget.stacked ? 2 : 0),
                    ),
                    child: TocIndexBadge(
                      number: widget.number,
                      highlighted: widget.highlighted,
                      compact: widget.compact,
                    ),
                  ),
                  SizedBox(width: widget.compact ? 6 : 14),
                ],
                Expanded(child: content),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// ปุ่มไอคอนในแถวสารบัญ (เสียง/คัดลอก/แชร์/เว็บ) ขนาดกดสบายแต่ดูเบา
class TocRowAction extends StatelessWidget {
  final IconData icon;
  final String tooltip;
  final Color color;
  final VoidCallback onTap;
  final double size;

  const TocRowAction({
    super.key,
    required this.icon,
    required this.tooltip,
    required this.color,
    required this.onTap,
    this.size = 18,
  });

  @override
  Widget build(BuildContext context) {
    return Tooltip(
      message: tooltip,
      child: Material(
        color: Colors.transparent,
        shape: const CircleBorder(),
        child: InkWell(
          customBorder: const CircleBorder(),
          onTap: onTap,
          child: Padding(
            padding: const EdgeInsets.all(7),
            child: Icon(icon, size: size, color: color),
          ),
        ),
      ),
    );
  }
}

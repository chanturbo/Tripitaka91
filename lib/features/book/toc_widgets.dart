import 'package:flutter/material.dart';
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

  const TocIndexBadge({
    super.key,
    required this.number,
    this.highlighted = false,
  });

  @override
  Widget build(BuildContext context) {
    final accent = highlighted ? TColors.error : TColors.buttonPrimary;
    return Container(
      constraints: const BoxConstraints(minWidth: 30),
      height: 26,
      padding: const EdgeInsets.symmetric(horizontal: 6),
      alignment: Alignment.center,
      decoration: BoxDecoration(
        color: accent.withValues(alpha: _isDark(context) ? 0.22 : 0.08),
        borderRadius: BorderRadius.circular(8),
      ),
      child: Text(
        '$number',
        style: TextStyle(
          fontSize: 12.5,
          fontWeight: FontWeight.w700,
          color: highlighted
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
    return Container(
      padding: padding,
      decoration: BoxDecoration(
        color: adaptiveSurfaceColor(context),
        border: Border(bottom: BorderSide(color: tocDividerColor(context))),
      ),
      child: Row(
        children: [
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
                if (showRefLegend) ...[
                  const SizedBox(height: 2),
                  const TocRefLegend(),
                ],
              ],
            ),
          ),
          ...actions,
        ],
      ),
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
    final actions = Row(
      mainAxisSize: MainAxisSize.min,
      children: widget.actionsBuilder(iconColor),
    );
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
    if (widget.stacked) {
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

    final hoverColor = TColors.buttonPrimary.withValues(
      alpha: dark ? 0.12 : 0.045,
    );
    final highlightBg = TColors.error.withValues(alpha: dark ? 0.12 : 0.04);

    return MouseRegion(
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
                      ? TColors.error
                      : Colors.transparent,
                ),
                bottom: BorderSide(color: tocDividerColor(context)),
              ),
            ),
            padding: EdgeInsets.fromLTRB(
              13,
              widget.stacked ? 10 : 4,
              widget.stacked ? 8 : 12,
              widget.stacked ? 8 : 4,
            ),
            child: Row(
              crossAxisAlignment: widget.stacked
                  ? CrossAxisAlignment.start
                  : CrossAxisAlignment.center,
              children: [
                if (widget.showNumber) ...[
                  Padding(
                    padding: EdgeInsets.only(top: widget.stacked ? 2 : 0),
                    child: TocIndexBadge(
                      number: widget.number,
                      highlighted: widget.highlighted,
                    ),
                  ),
                  const SizedBox(width: 14),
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

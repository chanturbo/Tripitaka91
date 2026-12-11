import 'package:flutter/material.dart';

class BookVolumePicker extends StatelessWidget {
  const BookVolumePicker({
    super.key,
    required this.onSelected,
    this.selectedVolume,
    this.onTap,
    this.compact = false,
  });

  static const volumeCount = 91;
  static final _items = [
    for (var volume = 1; volume <= volumeCount; volume++)
      DropdownMenuItem<int>(
        value: volume,
        child: Text(
          'เล่ม $volume / $volumeCount',
          maxLines: 1,
          overflow: TextOverflow.ellipsis,
        ),
      ),
  ];

  final ValueChanged<int> onSelected;
  final int? selectedVolume;
  final VoidCallback? onTap;
  final bool compact;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final colors = theme.colorScheme;
    return SizedBox(
      width: 148,
      child: DecoratedBox(
        decoration: BoxDecoration(
          color: colors.surfaceContainerLow,
          border: Border.all(color: colors.outlineVariant),
          borderRadius: BorderRadius.circular(10),
        ),
        child: DropdownButtonHideUnderline(
          child: DropdownButton<int>(
            hint: const Text(
              'เลือกเล่ม',
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
            ),
            value: selectedVolume,
            items: _items,
            isDense: compact,
            isExpanded: true,
            icon: const Icon(Icons.keyboard_arrow_down_rounded),
            iconSize: 20,
            iconEnabledColor: colors.onSurfaceVariant,
            padding: EdgeInsets.symmetric(
              horizontal: 10,
              vertical: compact ? 2 : 0,
            ),
            menuWidth: 176,
            menuMaxHeight: 340,
            borderRadius: BorderRadius.circular(10),
            style: theme.textTheme.labelLarge?.copyWith(
              color: colors.onSurface,
              fontWeight: FontWeight.w600,
            ),
            onTap: onTap,
            onChanged: (volume) {
              if (volume != null) onSelected(volume);
            },
          ),
        ),
      ),
    );
  }
}

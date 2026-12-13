import 'package:flutter/material.dart';

class ReportSortControl extends StatelessWidget {
  const ReportSortControl({
    super.key,
    required this.columns,
    required this.sort,
    required this.ascending,
    required this.onSort,
    required this.onReverse,
  });

  final Map<String, String> columns;
  final String? sort;
  final bool ascending;
  final ValueChanged<String> onSort;
  final VoidCallback onReverse;

  @override
  Widget build(BuildContext context) {
    return Wrap(
      crossAxisAlignment: WrapCrossAlignment.center,
      children: [
        PopupMenuButton<String>(
          tooltip: 'เรียงตาม',
          initialValue: sort,
          onSelected: onSort,
          itemBuilder: (context) => [
            for (final entry in columns.entries)
              PopupMenuItem(value: entry.key, child: Text(entry.value)),
          ],
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 12),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                Icon(
                  Icons.sort_rounded,
                  color: Theme.of(context).colorScheme.primary,
                  size: 19,
                ),
                const SizedBox(width: 6),
                Flexible(
                  child: Text(
                    sort == null ? 'เรียงตาม' : 'เรียงตาม ${columns[sort]}',
                    style: TextStyle(
                      fontFamily: 'Sarabun',
                      fontSize: 14,
                      color: Theme.of(context).colorScheme.primary,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                ),
                const Icon(Icons.expand_more, size: 18),
              ],
            ),
          ),
        ),
        if (sort != null)
          IconButton(
            tooltip: ascending ? 'สลับเป็นเรียงลง' : 'สลับเป็นเรียงขึ้น',
            icon: Icon(ascending ? Icons.arrow_upward : Icons.arrow_downward),
            onPressed: onReverse,
          ),
      ],
    );
  }
}

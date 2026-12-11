import 'dart:async';
import 'dart:math' as math;

import 'package:flutter/material.dart';
import 'package:tripitaka91/features/book/book_volume_picker.dart';

class BookWheel extends StatefulWidget {
  const BookWheel({super.key, required this.onOpenVolume});

  final ValueChanged<int> onOpenVolume;

  @override
  State<BookWheel> createState() => _BookWheelState();
}

class _BookWheelState extends State<BookWheel>
    with SingleTickerProviderStateMixin {
  static const _volumeCount = BookVolumePicker.volumeCount;
  static const _interval = Duration(seconds: 3);

  late final AnimationController _position = AnimationController.unbounded(
    vsync: this,
  );
  Timer? _timer;
  bool _playing = true;
  bool _reduceMotion = false;
  bool _tickerEnabled = true;
  int _target = 0;

  int _volumeAt(int index) => index % _volumeCount + 1;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _reduceMotion = MediaQuery.disableAnimationsOf(context);
    _tickerEnabled = TickerMode.valuesOf(context).enabled;
    _updateTimer();
  }

  void _updateTimer() {
    if (!_playing || _reduceMotion || !_tickerEnabled) {
      _timer?.cancel();
      _timer = null;
      return;
    }
    _timer ??= Timer.periodic(_interval, (_) => _moveTo(_target + 1));
  }

  void _setPlaying(bool value) {
    if (_playing == value) return;
    setState(() => _playing = value);
    _updateTimer();
  }

  void _moveTo(int index, {bool animate = true}) {
    _target = index;
    if (_reduceMotion || !animate) {
      _position.value = index.toDouble();
      return;
    }
    _position.animateTo(
      index.toDouble(),
      duration: const Duration(milliseconds: 320),
      curve: Curves.easeOutCubic,
    );
  }

  void _step(int direction) {
    _setPlaying(false);
    _moveTo(_target + direction);
  }

  void _pickVolume(int volume) {
    _moveTo(_target + volume - _volumeAt(_target), animate: false);
  }

  @override
  void dispose() {
    _timer?.cancel();
    _position.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Center(
      child: ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: 520),
        child: LayoutBuilder(
          builder: (context, constraints) {
            final width = constraints.maxWidth;
            final height = (width * .72).clamp(162.0, 286.0);
            final bookWidth = math.min(width * .49, height * .67);
            return AnimatedBuilder(
              animation: _position,
              builder: (context, _) {
                final center = _position.value.round();
                return Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    _buildStage(context, center, width, height, bookWidth),
                    _buildControls(_volumeAt(center)),
                  ],
                );
              },
            );
          },
        ),
      ),
    );
  }

  Widget _buildStage(
    BuildContext context,
    int center,
    double width,
    double height,
    double bookWidth,
  ) {
    final colors = Theme.of(context).colorScheme;
    final indexes =
        [for (var index = center - 2; index <= center + 2; index++) index]
          ..sort(
            (a, b) => (b - _position.value).abs().compareTo(
              (a - _position.value).abs(),
            ),
          );

    return MouseRegion(
      cursor: SystemMouseCursors.grab,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onHorizontalDragStart: (_) {
          _setPlaying(false);
          _position.stop();
        },
        onHorizontalDragUpdate: (details) {
          _position.value -= details.delta.dx / (bookWidth * .56);
        },
        onHorizontalDragEnd: (details) {
          final velocity = details.primaryVelocity ?? 0;
          final momentum = velocity.abs() > 350 ? -velocity.sign * .55 : 0;
          _moveTo((_position.value + momentum).round());
        },
        onHorizontalDragCancel: () => _moveTo(_position.value.round()),
        child: ClipRRect(
          borderRadius: BorderRadius.circular(14),
          child: SizedBox(
            width: width,
            height: height,
            child: Stack(
              alignment: Alignment.center,
              children: [
                Positioned.fill(
                  child: ColoredBox(
                    color: colors.primary.withValues(alpha: .065),
                  ),
                ),
                Positioned(
                  bottom: height * .055,
                  child: Container(
                    width: width * .83,
                    height: height * .26,
                    decoration: BoxDecoration(
                      color: colors.primary.withValues(alpha: .08),
                      borderRadius: BorderRadius.all(
                        Radius.elliptical(width, height),
                      ),
                      border: Border.all(
                        color: colors.primary.withValues(alpha: .16),
                      ),
                      boxShadow: [
                        BoxShadow(
                          color: colors.primary.withValues(alpha: .045),
                          spreadRadius: 10,
                        ),
                      ],
                    ),
                  ),
                ),
                for (final index in indexes) _buildCover(index, bookWidth),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Widget _buildCover(int index, double width) {
    final volume = _volumeAt(index);
    final offset = index - _position.value;
    final orbit = offset * math.pi / 5;
    final distance = 1 - math.cos(orbit);
    return Transform.translate(
      key: ValueKey(volume),
      offset: Offset(math.sin(orbit) * width * .92, distance * 16 - 2),
      child: Transform.scale(
        scale: 1 - distance * .32,
        child: Semantics(
          label: 'เปิดสารบัญเล่ม $volume',
          button: true,
          child: InkWell(
            onTap: () {
              _setPlaying(false);
              widget.onOpenVolume(volume);
            },
            child: _BookCover(
              volume: volume,
              width: width,
              angle: .34 + offset * .38,
            ),
          ),
        ),
      ),
    );
  }

  Widget _buildControls(int volume) {
    final running = _playing && !_reduceMotion;
    return Wrap(
      alignment: WrapAlignment.center,
      crossAxisAlignment: WrapCrossAlignment.center,
      children: [
        IconButton(
          tooltip: 'เล่มก่อนหน้า',
          onPressed: () => _step(-1),
          icon: const Icon(Icons.chevron_left),
        ),
        BookVolumePicker(
          selectedVolume: volume,
          onTap: () => _setPlaying(false),
          onSelected: _pickVolume,
        ),
        IconButton(
          tooltip: 'เล่มถัดไป',
          onPressed: () => _step(1),
          icon: const Icon(Icons.chevron_right),
        ),
        IconButton(
          tooltip: running ? 'หยุดหมุน' : 'หมุนอัตโนมัติ',
          onPressed: _reduceMotion ? null : () => _setPlaying(!_playing),
          icon: Icon(running ? Icons.pause : Icons.play_arrow),
        ),
      ],
    );
  }
}

class _BookCover extends StatelessWidget {
  const _BookCover({
    required this.volume,
    required this.width,
    required this.angle,
  });

  final int volume;
  final double width;
  final double angle;

  @override
  Widget build(BuildContext context) {
    final height = width * 319 / 240;
    final depth = width * .14;
    final showPages = angle > 0;
    final view = Matrix4.identity()
      ..setEntry(3, 2, 1 / (height * 4.2))
      ..rotateX(.055)
      ..rotateY(angle);

    Widget face(Size size, Matrix4 placement, Widget child) => Transform(
      alignment: Alignment.center,
      transform: view.clone()..multiply(placement),
      transformHitTests: false,
      child: SizedBox(width: size.width, height: size.height, child: child),
    );

    return SizedBox(
      width: width,
      height: height,
      child: Stack(
        alignment: Alignment.center,
        clipBehavior: Clip.none,
        children: [
          face(
            Size(width, depth),
            Matrix4.translationValues(0, -height / 2, 0)..rotateX(math.pi / 2),
            const ColoredBox(color: Color(0xFFD4C7A8)),
          ),
          face(
            Size(depth, height),
            Matrix4.translationValues(showPages ? width / 2 : -width / 2, 0, 0)
              ..rotateY(math.pi / 2),
            showPages
                ? const CustomPaint(painter: _PageEdge())
                : const ColoredBox(color: Color(0xFF151947)),
          ),
          face(
            Size(width, height),
            Matrix4.translationValues(0, 0, -depth / 2),
            DecoratedBox(
              decoration: const BoxDecoration(
                borderRadius: BorderRadius.horizontal(
                  right: Radius.circular(8),
                ),
                boxShadow: [
                  BoxShadow(
                    color: Color(0x480C1431),
                    blurRadius: 14,
                    offset: Offset(0, 9),
                  ),
                ],
              ),
              child: ClipRRect(
                borderRadius: const BorderRadius.horizontal(
                  right: Radius.circular(8),
                ),
                child: Stack(
                  fit: StackFit.expand,
                  children: [
                    Image.asset(
                      'assets/images/bookcover/tripitaka91_book$volume.png',
                      fit: BoxFit.fill,
                      excludeFromSemantics: true,
                    ),
                    const DecoratedBox(
                      decoration: BoxDecoration(
                        gradient: LinearGradient(
                          colors: [
                            Color(0xB804062C),
                            Colors.transparent,
                            Color(0x44FFFFFF),
                            Color(0x55000000),
                            Colors.transparent,
                          ],
                          stops: [0, .035, .06, .08, .11],
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _PageEdge extends CustomPainter {
  const _PageEdge();

  @override
  void paint(Canvas canvas, Size size) {
    final paint = Paint()..color = const Color(0xFF161A48);
    canvas.drawRect(Offset.zero & size, paint);
    final pages = Rect.fromLTRB(
      size.width * .08,
      1,
      size.width * .91,
      size.height - 1,
    );
    canvas.drawRect(pages, paint..color = const Color(0xFFE8DDC4));
    paint
      ..color = const Color(0xFFBAA889)
      ..strokeWidth = size.width * .023;
    for (var line = 1; line < 9; line++) {
      final x = pages.left + line * pages.width / 9;
      canvas.drawLine(Offset(x, pages.top), Offset(x, pages.bottom), paint);
    }
  }

  @override
  bool shouldRepaint(_PageEdge oldDelegate) => false;
}

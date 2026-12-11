import 'package:flutter/material.dart';

class ResponsiveLayoutClass extends StatelessWidget {
  static const double mobileMaxWidth = 600;
  static const double tabletMaxWidth = 900;

  const ResponsiveLayoutClass(
      {super.key,
      required this.mobileView,
      required this.tabletView,
      required this.desktopView});

  final Widget mobileView;
  final Widget tabletView;
  final Widget desktopView;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: LayoutBuilder(
        builder: (context, constraints) {
          if (constraints.maxWidth <= mobileMaxWidth) {
            return mobileView;
          } else if (constraints.maxWidth <= tabletMaxWidth) {
            return tabletView;
          } else {
            return desktopView;
          }
        },
      ),
    );
  }
}

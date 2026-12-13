import 'package:flutter/material.dart';
import 'package:tripitaka91/utils/models/users.dart';
import 'package:tripitaka91/utils/shared_preferences/shared_user.dart';
import 'package:tripitaka91/widget/login/show_logcorrect_m.dart';

class ShowCorrect extends StatefulWidget {
  final String initialStatus;
  const ShowCorrect({this.initialStatus = "all", super.key});

  @override
  State<ShowCorrect> createState() => _ShowCorrectState();
}

class _ShowCorrectState extends State<ShowCorrect> {
  Users? _usersData;

  @override
  void initState() {
    super.initState();
    _getUser();
  }

  void _getUser() async {
    _usersData = await getUsersList();
    if (mounted) setState(() {});
  }

  @override
  Widget build(BuildContext context) {
    return Center(
      child: _usersData != null
          ? LogEditScreen(initialStatus: widget.initialStatus)
          : const Center(child: CircularProgressIndicator()),
    );
  }
}

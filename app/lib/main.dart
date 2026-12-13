import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'screens/landing_screen.dart';

void main() {
  runApp(const PostStickApp());
}

class PostStickApp extends StatefulWidget {
  const PostStickApp({super.key});

  @override
  State<PostStickApp> createState() => _PostStickAppState();
}

class _PostStickAppState extends State<PostStickApp> {
  ThemeMode themeMode = ThemeMode.light;

  @override
  void initState() {
    super.initState();
    _restoreTheme();
  }

  Future<void> _restoreTheme() async {
    final prefs = await SharedPreferences.getInstance();
    if (!mounted) return;
    setState(() => themeMode = prefs.getBool('poststick_dark_mode') == true
        ? ThemeMode.dark
        : ThemeMode.light);
  }

  Future<void> _toggleTheme() async {
    final next = themeMode == ThemeMode.dark ? ThemeMode.light : ThemeMode.dark;
    setState(() => themeMode = next);
    final prefs = await SharedPreferences.getInstance();
    await prefs.setBool('poststick_dark_mode', next == ThemeMode.dark);
  }

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      debugShowCheckedModeBanner: false,
      title: 'Post Stick',
      theme: ThemeData(
        useMaterial3: true,
        colorScheme: ColorScheme.fromSeed(seedColor: const Color(0xff2864e6)),
        scaffoldBackgroundColor: const Color(0xfffffaf7),
      ),
      darkTheme: ThemeData(
        useMaterial3: true,
        brightness: Brightness.dark,
        colorScheme: ColorScheme.fromSeed(
          seedColor: const Color(0xff82a7ff),
          brightness: Brightness.dark,
        ),
        scaffoldBackgroundColor: const Color(0xff10141f),
        cardTheme: const CardThemeData(color: Color(0xff1b2230)),
      ),
      themeMode: themeMode,
      home: LandingScreen(onToggleTheme: _toggleTheme),
    );
  }
}

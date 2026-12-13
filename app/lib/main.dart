import 'package:flutter/material.dart';

import 'screens/landing_screen.dart';

void main() {
  runApp(const PostStickApp());
}

class PostStickApp extends StatelessWidget {
  const PostStickApp({super.key});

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
      home: LandingScreen(onToggleTheme: () {}),
    );
  }
}

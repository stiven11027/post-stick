import 'package:flutter/material.dart';
import 'dart:async';
import 'package:shared_preferences/shared_preferences.dart';
import 'services/push_notification_service.dart';
import 'screens/landing_screen.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  ErrorWidget.builder = (FlutterErrorDetails details) => Material(
        color: const Color(0xfff4f8ff),
        child: Center(
          child: Padding(
            padding: const EdgeInsets.all(24),
            child: Text(
                'No se pudo cargar la pantalla.\n\n${details.exception}',
                textAlign: TextAlign.center,
                style: const TextStyle(color: Color(0xff1d4ed8), fontSize: 16)),
          ),
        ),
      );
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
    unawaited(PushNotificationService.instance.initialize(
      navigatorKey: _navigatorKey,
    ));
  }

  Future<void> _restoreTheme() async {
    final prefs = await SharedPreferences.getInstance();
    if (!mounted) return;
    setState(() => themeMode = prefs.getBool('poststick_dark_mode') == true
        ? ThemeMode.dark
        : ThemeMode.light);
  }

  Future<void> toggleTheme() async {
    final next = themeMode == ThemeMode.dark ? ThemeMode.light : ThemeMode.dark;
    setState(() => themeMode = next);
    final prefs = await SharedPreferences.getInstance();
    await prefs.setBool('poststick_dark_mode', next == ThemeMode.dark);
  }

  @override
  Widget build(BuildContext context) => MaterialApp(
        navigatorKey: _navigatorKey,
        builder: (context, child) => CookieConsentBanner(
          child: child ?? const SizedBox.shrink(),
        ),
        debugShowCheckedModeBanner: false,
        title: 'Post Stick',
        theme: ThemeData(
          useMaterial3: true,
          colorScheme: ColorScheme.fromSeed(
            seedColor: const Color(0xff2563eb),
            surface: const Color(0xffffffff),
          ),
          scaffoldBackgroundColor: const Color(0xfff4f8ff),
          appBarTheme: const AppBarTheme(
            backgroundColor: Color(0xffffffff),
            foregroundColor: Color(0xff0f172a),
            surfaceTintColor: Colors.transparent,
            elevation: 0,
          ),
          cardTheme: CardThemeData(
            color: Colors.white,
            elevation: 0,
            margin: EdgeInsets.zero,
            shape: RoundedRectangleBorder(
              borderRadius: BorderRadius.circular(16),
              side: const BorderSide(color: Color(0xffdbeafe)),
            ),
          ),
          inputDecorationTheme: InputDecorationTheme(
            filled: true,
            fillColor: const Color(0xffffffff),
            border: OutlineInputBorder(
              borderRadius: BorderRadius.circular(12),
              borderSide: const BorderSide(color: Color(0xffbfdbfe)),
            ),
            enabledBorder: OutlineInputBorder(
              borderRadius: BorderRadius.circular(12),
              borderSide: const BorderSide(color: Color(0xffbfdbfe)),
            ),
            focusedBorder: OutlineInputBorder(
              borderRadius: BorderRadius.circular(12),
              borderSide:
                  const BorderSide(color: Color(0xff2563eb), width: 1.5),
            ),
          ),
          filledButtonTheme: FilledButtonThemeData(
            style: FilledButton.styleFrom(
              backgroundColor: const Color(0xff2563eb),
              foregroundColor: Colors.white,
              minimumSize: const Size(0, 48),
              shape: RoundedRectangleBorder(
                  borderRadius: BorderRadius.circular(12)),
            ),
          ),
          outlinedButtonTheme: OutlinedButtonThemeData(
            style: OutlinedButton.styleFrom(
              foregroundColor: const Color(0xff1d4ed8),
              minimumSize: const Size(0, 48),
              side: const BorderSide(color: Color(0xff93c5fd)),
              shape: RoundedRectangleBorder(
                  borderRadius: BorderRadius.circular(12)),
            ),
          ),
        ),
        darkTheme: ThemeData(
          useMaterial3: true,
          brightness: Brightness.dark,
          colorScheme: ColorScheme.fromSeed(
            seedColor: const Color(0xffe84a66),
            brightness: Brightness.dark,
          ),
          scaffoldBackgroundColor: const Color(0xff151214),
          appBarTheme: const AppBarTheme(
            backgroundColor: Color(0xff191517),
            foregroundColor: Color(0xfffff5f6),
            surfaceTintColor: Colors.transparent,
            elevation: 0,
          ),
          cardTheme: CardThemeData(
            color: Color(0xff211b1d),
            elevation: 0,
            margin: EdgeInsets.zero,
            shape: RoundedRectangleBorder(
              borderRadius: BorderRadius.all(Radius.circular(16)),
              side: BorderSide(color: Color(0xff3c2d31)),
            ),
          ),
          inputDecorationTheme: InputDecorationTheme(
            filled: true,
            fillColor: Color(0xff241d20),
            border: OutlineInputBorder(
              borderRadius: BorderRadius.all(Radius.circular(12)),
              borderSide: BorderSide(color: Color(0xff4a363b)),
            ),
            enabledBorder: OutlineInputBorder(
              borderRadius: BorderRadius.all(Radius.circular(12)),
              borderSide: BorderSide(color: Color(0xff4a363b)),
            ),
            focusedBorder: OutlineInputBorder(
              borderRadius: BorderRadius.all(Radius.circular(12)),
              borderSide: BorderSide(color: Color(0xfff06a80), width: 1.5),
            ),
          ),
          filledButtonTheme: FilledButtonThemeData(
            style: FilledButton.styleFrom(
              backgroundColor: const Color(0xfff06a80),
              foregroundColor: const Color(0xff29171b),
              minimumSize: const Size(0, 48),
              shape: RoundedRectangleBorder(
                  borderRadius: BorderRadius.circular(12)),
            ),
          ),
          outlinedButtonTheme: OutlinedButtonThemeData(
            style: OutlinedButton.styleFrom(
              foregroundColor: const Color(0xffffb5c0),
              minimumSize: const Size(0, 48),
              side: const BorderSide(color: Color(0xffb76270)),
              shape: RoundedRectangleBorder(
                  borderRadius: BorderRadius.circular(12)),
            ),
          ),
        ),
        themeMode: themeMode,
        home: LandingScreen(onToggleTheme: toggleTheme),
      );

  static final _navigatorKey = GlobalKey<NavigatorState>();
}

class CookieConsentBanner extends StatefulWidget {
  final Widget child;

  const CookieConsentBanner({super.key, required this.child});

  @override
  State<CookieConsentBanner> createState() => _CookieConsentBannerState();
}

class _CookieConsentBannerState extends State<CookieConsentBanner> {
  bool visible = false;

  @override
  void initState() {
    super.initState();
    _loadConsent();
  }

  Future<void> _loadConsent() async {
    final prefs = await SharedPreferences.getInstance();
    if (!mounted) return;
    setState(() => visible = prefs.getBool('poststick_cookie_consent') != true);
  }

  Future<void> _accept() async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setBool('poststick_cookie_consent', true);
    if (mounted) setState(() => visible = false);
  }

  @override
  Widget build(BuildContext context) => Stack(
        children: [
          widget.child,
          if (visible)
            Positioned(
              left: 12,
              right: 12,
              bottom: 12,
              child: Material(
                elevation: 8,
                borderRadius: BorderRadius.circular(16),
                color: Theme.of(context).colorScheme.surface,
                child: Padding(
                  padding: const EdgeInsets.fromLTRB(16, 14, 12, 14),
                  child: Row(
                    children: [
                      const Expanded(
                        child: Text(
                          'Usamos cookies necesarias para mantener tu sesión y recordar tus preferencias.',
                        ),
                      ),
                      const SizedBox(width: 12),
                      FilledButton(
                        onPressed: _accept,
                        child: const Text('Aceptar'),
                      ),
                    ],
                  ),
                ),
              ),
            ),
        ],
      );
}

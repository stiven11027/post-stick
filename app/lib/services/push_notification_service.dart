import 'dart:async';

import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../firebase_options.dart';

@pragma('vm:entry-point')
Future<void> firebaseMessagingBackgroundHandler(RemoteMessage message) async {
  if (Firebase.apps.isEmpty) {
    await Firebase.initializeApp(options: DefaultFirebaseOptions.android);
  }
}

class PushNotificationService {
  PushNotificationService._();

  static final instance = PushNotificationService._();
  StreamSubscription<String>? _tokenSubscription;
  StreamSubscription<String>? _registrationSubscription;
  GlobalKey<NavigatorState>? _navigatorKey;
  bool _initialized = false;

  Future<void> initialize({GlobalKey<NavigatorState>? navigatorKey}) async {
    _navigatorKey = navigatorKey ?? _navigatorKey;
    if (_initialized) return;

    try {
      await Firebase.initializeApp(
        options: DefaultFirebaseOptions.currentPlatform,
      );
      FirebaseMessaging.onBackgroundMessage(
        firebaseMessagingBackgroundHandler,
      );
      FirebaseMessaging.onMessage.listen(_showForegroundMessage);
      FirebaseMessaging.onMessageOpenedApp.listen(_handleNotificationTap);
      final initialMessage =
          await FirebaseMessaging.instance.getInitialMessage();
      if (initialMessage != null) _handleNotificationTap(initialMessage);
      _tokenSubscription = FirebaseMessaging.instance.onTokenRefresh.listen(
        _rememberToken,
      );
      _registrationSubscription =
          FirebaseMessaging.instance.onRegistered.listen(
        (_) async {
          if (!kIsWeb) {
            await FirebaseMessaging.instance
                .subscribeToTopic('poststick_avisos');
          }
        },
      );
      _initialized = true;
    } on FirebaseException catch (error) {
      // The app remains usable when Web config/VAPID has not been supplied.
      debugPrint('Firebase no pudo inicializarse: ${error.code}');
    } catch (error) {
      debugPrint('Notificaciones push no disponibles: $error');
    }
  }

  Future<void> requestAfterLogin(BuildContext context) async {
    if (!_initialized) return;
    final prefs = await SharedPreferences.getInstance();
    if (prefs.getBool('poststick_push_explained') != true && context.mounted) {
      final accepted = await showDialog<bool>(
        context: context,
        builder: (dialogContext) => AlertDialog(
          title: const Text('Recibe avisos de tu pedido'),
          content: const Text(
            'Te avisaremos cuando cambie el estado de tu pedido o exista una alerta importante. Puedes cambiar este permiso desde los ajustes del dispositivo.',
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(dialogContext, false),
              child: const Text('Ahora no'),
            ),
            FilledButton(
              onPressed: () => Navigator.pop(dialogContext, true),
              child: const Text('Continuar'),
            ),
          ],
        ),
      );
      await prefs.setBool('poststick_push_explained', true);
      if (accepted != true) return;
    }

    final messaging = FirebaseMessaging.instance;
    await messaging.requestPermission(
      alert: true,
      badge: true,
      sound: true,
      provisional: false,
    );
    if (kIsWeb) {
      const vapidKey = String.fromEnvironment(
        'FIREBASE_WEB_VAPID_KEY',
        defaultValue:
            'BLYV8CF1JZQ7OD_-QwtQYlzs_9Quk68hwBCk1IiFEAaI0wfcrpT6O2wZrMYboFhGx7fqMtfmPo2IRs41nou6wU8',
      );
      if (vapidKey.isEmpty) return;
      await messaging.register(
        vapidKey: vapidKey,
        serviceWorkerScriptPath: 'firebase-messaging-sw.js',
      );
    } else {
      await messaging.register();
    }
    if (!kIsWeb) {
      await messaging.subscribeToTopic('poststick_avisos');
    }
    final token = await _getToken();
    if (token != null) await _rememberToken(token);
  }

  Future<String?> _getToken() async {
    if (kIsWeb) {
      const vapidKey = String.fromEnvironment(
        'FIREBASE_WEB_VAPID_KEY',
        defaultValue:
            'BLYV8CF1JZQ7OD_-QwtQYlzs_9Quk68hwBCk1IiFEAaI0wfcrpT6O2wZrMYboFhGx7fqMtfmPo2IRs41nou6wU8',
      );
      if (vapidKey.isEmpty) return null;
      return FirebaseMessaging.instance.getToken(vapidKey: vapidKey);
    }
    return FirebaseMessaging.instance.getToken();
  }

  Future<void> _rememberToken(String token) async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString('poststick_push_token', token);
  }

  void _showForegroundMessage(RemoteMessage message) {
    final title = message.notification?.title ?? 'Post Stick';
    final body =
        message.notification?.body ?? 'Tienes una nueva actualización.';
    final messenger = _navigatorKey?.currentState?.overlay?.context;
    if (messenger == null) return;
    ScaffoldMessenger.maybeOf(messenger)?.showSnackBar(
      SnackBar(content: Text('$title: $body')),
    );
  }

  void _handleNotificationTap(RemoteMessage message) {
    final context = _navigatorKey?.currentState?.overlay?.context;
    if (context == null) return;
    final route = message.data['route'];
    ScaffoldMessenger.maybeOf(context)?.showSnackBar(
      SnackBar(
        content: Text(
          route is String && route.isNotEmpty
              ? 'Abre $route para revisar el aviso.'
              : 'Abre Pedidos para revisar el aviso.',
        ),
      ),
    );
  }

  void dispose() {
    _tokenSubscription?.cancel();
    _registrationSubscription?.cancel();
  }
}

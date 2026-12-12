import 'package:firebase_core/firebase_core.dart';
import 'package:flutter/foundation.dart';

/// Firebase client configuration.
///
/// Android values come from android/app/google-services.json. Web values are
/// supplied at build time so they are never confused with server secrets:
/// --dart-define=FIREBASE_WEB_API_KEY=...
/// --dart-define=FIREBASE_WEB_AUTH_DOMAIN=...
/// --dart-define=FIREBASE_WEB_APP_ID=...
class DefaultFirebaseOptions {
  static FirebaseOptions get currentPlatform {
    if (kIsWeb) return web;
    switch (defaultTargetPlatform) {
      case TargetPlatform.android:
        return android;
      default:
        throw UnsupportedError(
          'Firebase no está configurado para esta plataforma.',
        );
    }
  }

  static const android = FirebaseOptions(
    apiKey: 'AIzaSyCHxopj1iipjHxxJaeIlSF9ImpWDjwKnboQ',
    appId: '1:128636168719:android:a92ee4616ad8fed5eb917a',
    messagingSenderId: '128636168719',
    projectId: 'freove',
    storageBucket: 'freove.firebasestorage.app',
  );

  static const web = FirebaseOptions(
    apiKey: String.fromEnvironment(
      'FIREBASE_WEB_API_KEY',
      defaultValue: 'AIzaSyBlFJtaP8kbnsLjc1ccC1Fb2BSXjSkRd28',
    ),
    appId: String.fromEnvironment(
      'FIREBASE_WEB_APP_ID',
      defaultValue: '1:128636168719:web:dc87cb871069b8cceb917a',
    ),
    authDomain: String.fromEnvironment(
      'FIREBASE_WEB_AUTH_DOMAIN',
      defaultValue: 'freove.firebaseapp.com',
    ),
    messagingSenderId: '128636168719',
    projectId: 'freove',
    storageBucket: 'freove.firebasestorage.app',
  );
}

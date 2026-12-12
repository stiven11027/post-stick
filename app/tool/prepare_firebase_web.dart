import 'dart:io';

void main() {
  final values = <String, String>{
    '__FIREBASE_WEB_API_KEY__':
        Platform.environment['FIREBASE_WEB_API_KEY'] ?? '',
    '__FIREBASE_WEB_AUTH_DOMAIN__':
        Platform.environment['FIREBASE_WEB_AUTH_DOMAIN'] ?? '',
    '__FIREBASE_WEB_APP_ID__':
        Platform.environment['FIREBASE_WEB_APP_ID'] ?? '',
  };

  final file = File('web/firebase-messaging-sw.js');
  var source = file.readAsStringSync();
  for (final entry in values.entries) {
    if (entry.value.isNotEmpty)
      source = source.replaceAll(entry.key, entry.value);
  }
  file.writeAsStringSync(source);
}

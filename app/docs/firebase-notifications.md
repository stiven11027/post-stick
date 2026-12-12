# Notificaciones Firebase de Post Stick

## Android

Android ya usa `android/app/google-services.json`, solicita el permiso después
del inicio de sesión y se suscribe al tema `poststick_avisos`. El inicio de la
interfaz no queda bloqueado si Firebase no está disponible.

## Web

La configuración Web y la clave VAPID son valores públicos de Firebase, pero
dependen de registrar la aplicación Web en el proyecto `freove`. Para compilar
la versión Web con mensajería, usa:

```text
flutter build web --release \
  --dart-define=FIREBASE_WEB_API_KEY=... \
  --dart-define=FIREBASE_WEB_AUTH_DOMAIN=... \
  --dart-define=FIREBASE_WEB_APP_ID=... \
  --dart-define=FIREBASE_WEB_VAPID_KEY=...
```

No guardes esos valores en contraseñas, commits ni variables privadas del
servidor. El archivo `web/firebase-messaging-sw.js` contiene marcadores para
la configuración del service worker. `tool/prepare_firebase_web.dart` los
reemplaza durante CI cuando existen los secretos públicos de Web.

La suscripción a temas se hace en Android. En Web, Firebase requiere que el
backend mantenga tokens y envíe mensajes dirigidos; la app no intenta llamar a
la API de administración desde el navegador.

## Prueba manual

1. En Firebase Console, Cloud Messaging, registra la app Web y configura la
   clave VAPID.
2. Inicia sesión en la app y acepta el aviso de notificaciones.
3. Envía un mensaje de prueba a la instancia Android desde Firebase Console.
4. Verifica primer plano, segundo plano, app cerrada y toque de la alerta.

Las credenciales SMTP/Gmail y cualquier credencial de Firebase Admin deben
permanecer únicamente en el backend. La app no contiene contraseñas ni claves
privadas.

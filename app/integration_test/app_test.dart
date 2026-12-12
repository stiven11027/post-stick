import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:integration_test/integration_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'package:poststick_app/main.dart';

void main() {
  IntegrationTestWidgetsFlutterBinding.ensureInitialized();

  const e2eEmail = String.fromEnvironment('E2E_EMAIL');
  const e2ePassword = String.fromEnvironment('E2E_PASSWORD');

  testWidgets('landing pública permite entrar al login', (tester) async {
    final preferences = await SharedPreferences.getInstance();
    await preferences.clear();

    await tester.pumpWidget(const PostStickApp());
    await tester.pumpAndSettle(const Duration(seconds: 10));

    expect(find.text('Hecho hoy,\npara compartir'), findsOneWidget);
    expect(find.text('Ver el menú'), findsOneWidget);

    await tester.tap(find.text('Ver el menú'));
    await tester.pumpAndSettle();

    expect(find.text('Inicia sesión'), findsOneWidget);
    expect(find.text('Correo electrónico'), findsOneWidget);

    // The authenticated flow is opt-in so credentials never live in source.
    if (e2eEmail.isNotEmpty && e2ePassword.isNotEmpty) {
      final fields = find.byType(TextField);
      expect(fields, findsNWidgets(2));
      await tester.enterText(fields.at(0), e2eEmail);
      await tester.enterText(fields.at(1), e2ePassword);
      await tester.tap(find.text('Iniciar sesión'));
      await tester.pumpAndSettle(const Duration(seconds: 15));

      expect(find.text('ADMINISTRADOR MASTER'), findsOneWidget);
      expect(find.text('Administración'), findsOneWidget);
    }
  });
}

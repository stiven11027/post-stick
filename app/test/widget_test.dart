// This is a basic Flutter widget test.
//
// To perform an interaction with a widget in your test, use the WidgetTester
// utility in the flutter_test package. For example, you can send tap and scroll
// gestures. You can also use WidgetTester to find child widgets in the widget
// tree, read text, and verify that the values of widget properties are correct.

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'package:poststick_app/main.dart';
import 'package:poststick_app/screens/landing_screen.dart';

void main() {
  testWidgets('la aplicación muestra una tienda demo', (tester) async {
    await tester.pumpWidget(const PostStickApp());
    await tester.pump();

    expect(find.byType(MaterialApp), findsOneWidget);
    expect(find.byType(MaterialApp), findsOneWidget);
    expect(find.byType(LandingScreen), findsOneWidget);
    expect(find.byType(Image), findsNothing);
  });
}

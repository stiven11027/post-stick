import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'package:poststick_app/services/api_service.dart';
import 'package:poststick_app/screens/home_screen.dart';

Widget homeForRole(int role, String name) {
  return MaterialApp(
    home: HomeScreen(
      api: ApiService(),
      user: {'rol_id': role, 'rol_nombre': name, 'nombre': 'Prueba'},
    ),
  );
}

void main() {
  testWidgets('cliente ve solo su espacio de compra', (tester) async {
    await tester.pumpWidget(homeForRole(2, 'Cliente'));
    await tester.pump();

    expect(find.text('Productos'), findsOneWidget);
    expect(find.text('Carrito'), findsOneWidget);
    expect(find.text('Mis pedidos'), findsOneWidget);
    expect(find.text('Notificaciones'), findsOneWidget);
    expect(find.text('Mi tarjeta de sellos'), findsOneWidget);
    expect(find.text('Mi perfil'), findsOneWidget);
    expect(find.text('Dashboard'), findsNothing);
    expect(find.text('Usuarios'), findsNothing);
    expect(find.text('Administración'), findsNothing);
  });

  testWidgets('administrador master ve módulos operativos y administrativos',
      (tester) async {
    await tester.pumpWidget(homeForRole(1, 'Administrador master'));
    await tester.pump();

    expect(find.text('Dashboard'), findsOneWidget);
    expect(find.text('Punto de venta'), findsOneWidget);
    expect(find.text('Pedidos'), findsOneWidget);

    await tester.drag(find.byType(ListView).first, const Offset(0, -600));
    await tester.pump(const Duration(milliseconds: 300));
    expect(find.text('Administración'), findsOneWidget);

    await tester.tap(find.text('Administración'));
    await tester.pump(const Duration(milliseconds: 300));
    for (final module in [
      'Productos',
      'Inventario',
      'Materias primas',
      'Recetas de inventario',
      'Proveedores',
      'Salsas',
      'Toppings',
      'Puntos de recogida',
      'Adiciones',
      'Variantes',
      'Usuarios',
      'Roles',
      'Configuración',
    ]) {
      expect(find.text(module), findsOneWidget,
          reason: 'El master debe ver $module');
    }
  });

  testWidgets('administrador de tienda no expone roles ni configuración',
      (tester) async {
    await tester.pumpWidget(homeForRole(3, 'Administrador de tienda'));
    await tester.pump();

    expect(find.text('Materias primas'), findsOneWidget);

    await tester.drag(find.byType(ListView).first, const Offset(0, -600));
    await tester.pump(const Duration(milliseconds: 300));
    expect(find.text('Administración'), findsOneWidget);

    await tester.tap(find.text('Administración'));
    await tester.pump(const Duration(milliseconds: 300));
    for (final module in [
      'Productos',
      'Inventario',
      'Proveedores',
      'Salsas',
      'Toppings',
      'Puntos de recogida',
      'Adiciones',
      'Variantes',
      'Usuarios',
    ]) {
      expect(find.text(module), findsOneWidget,
          reason: 'El administrador de tienda debe ver $module');
    }
    expect(find.text('Recetas de inventario'), findsNothing);
    expect(find.text('Roles'), findsNothing);
    expect(find.text('Configuración'), findsNothing);
  });

  testWidgets('empleado no expone panel administrativo ni perfil',
      (tester) async {
    await tester.pumpWidget(homeForRole(4, 'Empleado'));
    await tester.pump();

    expect(find.text('EMPLEADO DE TIENDA'), findsOneWidget);
    for (final module in [
      'Dashboard',
      'Punto de venta',
      'Mesas 1–4',
      'Pedidos',
      'Clientes',
      'Colocar sellos',
      'Materias primas',
    ]) {
      expect(find.text(module), findsOneWidget,
          reason: 'El empleado debe ver $module');
    }
    for (final module in [
      'Productos',
      'Inventario',
      'Proveedores',
      'Usuarios',
      'Roles',
      'Configuración',
      'Mi perfil',
    ]) {
      expect(find.text(module), findsNothing,
          reason: 'El empleado no debe ver $module');
    }
    expect(find.text('Administración'), findsNothing);
  });
}

import 'package:flutter/material.dart';
import '../services/api_service.dart';
import 'module_screen.dart';
import 'login_screen.dart';

class AppModule {
  final String name, endpoint;
  final IconData icon;
  const AppModule(this.name, this.endpoint, this.icon);
}

class HomeScreen extends StatefulWidget {
  final ApiService api;
  final dynamic user;
  final VoidCallback? onToggleTheme;
  const HomeScreen(
      {super.key, required this.api, required this.user, this.onToggleTheme});

  @override
  State<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends State<HomeScreen> {
  Map<String, dynamic>? dashboard;
  String? dashboardError;
  bool dashboardLoading = false;

  @override
  void initState() {
    super.initState();
    _loadDashboard();
  }

  Future<void> _loadDashboard() async {
    final role = int.tryParse('${widget.user['rol_id']}') ?? 2;
    if (role == 2) return;
    if (dashboardLoading) return;
    if (mounted) setState(() => dashboardLoading = true);
    try {
      final result = await widget.api.get('modulos.php?modulo=dashboard');
      if (mounted)
        setState(() {
          dashboard = result;
          dashboardError = null;
        });
    } catch (e) {
      if (mounted)
        setState(() =>
            dashboardError = e.toString().replaceFirst('Exception: ', ''));
    } finally {
      if (mounted) setState(() => dashboardLoading = false);
    }
  }

  int get currentRole => int.tryParse('${widget.user['rol_id']}') ?? 2;

  String get roleName => '${widget.user['rol_nombre'] ?? ''}'.toLowerCase();

  bool get isEmployee => roleName.contains('empleado') || currentRole >= 4;

  String get roleLabel {
    switch (currentRole) {
      case 1:
        return 'ADMINISTRADOR MASTER';
      case 3:
        return 'ADMINISTRADOR DE TIENDA';
      default:
        return isEmployee ? 'EMPLEADO DE TIENDA' : 'CLIENTE POST STICK';
    }
  }

  List<AppModule> modulesForRole() {
    final role = int.tryParse('${widget.user['rol_id']}') ?? 2;
    if (role == 2) {
      return const [
        AppModule('Productos', 'productos.php', Icons.storefront),
        AppModule('Carrito', 'carrito.php', Icons.shopping_cart),
        AppModule('Mis pedidos', 'pedidos_online.php', Icons.receipt_long),
        AppModule('Notificaciones', 'notificaciones.php', Icons.notifications),
        AppModule('Mi tarjeta de sellos', 'tarjeta.php', Icons.card_giftcard),
        AppModule('Mi perfil', 'me.php', Icons.person),
      ];
    }
    if (role == 1) {
      return const [
        AppModule('Dashboard', 'modulos.php?modulo=dashboard', Icons.dashboard),
        AppModule(
            'Punto de venta', 'modulos.php?modulo=pos', Icons.point_of_sale),
        AppModule(
            'Mesas 1–4', 'modulos.php?modulo=mesas', Icons.table_restaurant),
        AppModule('Pedidos', 'modulos.php?modulo=pedidos', Icons.receipt_long),
        AppModule('Ventas', 'modulos.php?modulo=ventas', Icons.point_of_sale),
        AppModule('Clientes', 'modulos.php?modulo=clientes', Icons.people),
        AppModule('Colocar sellos', 'tarjeta.php', Icons.card_giftcard),
        AppModule('Mi perfil', 'me.php', Icons.person),
      ];
    }
    if (role == 3) {
      return const [
        AppModule('Dashboard', 'modulos.php?modulo=dashboard', Icons.dashboard),
        AppModule(
            'Punto de venta', 'modulos.php?modulo=pos', Icons.point_of_sale),
        AppModule(
            'Mesas 1–4', 'modulos.php?modulo=mesas', Icons.table_restaurant),
        AppModule('Pedidos', 'modulos.php?modulo=pedidos', Icons.receipt_long),
        AppModule('Clientes', 'modulos.php?modulo=clientes', Icons.people),
        AppModule('Colocar sellos', 'tarjeta.php', Icons.card_giftcard),
        AppModule('Ventas', 'modulos.php?modulo=ventas', Icons.analytics),
        AppModule('Materias primas', 'modulos.php?modulo=materias_primas',
            Icons.scale),
        AppModule('Mi perfil', 'me.php', Icons.person),
      ];
    }
    return const [
      AppModule('Dashboard', 'modulos.php?modulo=dashboard', Icons.dashboard),
      AppModule(
          'Punto de venta', 'modulos.php?modulo=pos', Icons.point_of_sale),
      AppModule(
          'Mesas 1–4', 'modulos.php?modulo=mesas', Icons.table_restaurant),
      AppModule('Pedidos', 'pedidos.php', Icons.receipt_long),
      AppModule('Clientes', 'modulos.php?modulo=clientes', Icons.people),
      AppModule('Colocar sellos', 'tarjeta.php', Icons.card_giftcard),
      AppModule(
          'Materias primas', 'modulos.php?modulo=materias_primas', Icons.scale),
      // El empleado no tiene acceso al módulo de perfil.
    ];
  }

  List<AppModule> adminModulesForRole() {
    final role = int.tryParse('${widget.user['rol_id']}') ?? 2;
    if (role == 1)
      return const [
        AppModule(
            'Productos', 'modulos.php?modulo=productos', Icons.inventory_2),
        AppModule(
            'Inventario', 'modulos.php?modulo=inventario', Icons.warehouse),
        AppModule('Materias primas', 'modulos.php?modulo=materias_primas',
            Icons.scale),
        AppModule('Recetas de inventario', 'modulos.php?modulo=recetas',
            Icons.science_outlined),
        AppModule('Proveedores', 'modulos.php?modulo=proveedores',
            Icons.local_shipping),
        AppModule('Salsas', 'modulos.php?modulo=salsas', Icons.water_drop),
        AppModule('Toppings', 'modulos.php?modulo=toppings', Icons.icecream),
        AppModule('Puntos de recogida', 'modulos.php?modulo=puntos_recogida',
            Icons.store),
        AppModule(
            'Adiciones', 'modulos.php?modulo=adiciones', Icons.add_circle),
        AppModule('Variantes', 'modulos.php?modulo=variantes', Icons.tune),
        AppModule('Usuarios', 'modulos.php?modulo=usuarios', Icons.people),
        AppModule(
            'Roles', 'modulos.php?modulo=roles', Icons.admin_panel_settings),
        AppModule('Configuración', 'modulos.php?modulo=configuracion',
            Icons.settings),
      ];
    if (role == 3)
      return const [
        AppModule(
            'Productos', 'modulos.php?modulo=productos', Icons.inventory_2),
        AppModule(
            'Inventario', 'modulos.php?modulo=inventario', Icons.warehouse),
        AppModule('Proveedores', 'modulos.php?modulo=proveedores',
            Icons.local_shipping),
        AppModule('Salsas', 'modulos.php?modulo=salsas', Icons.water_drop),
        AppModule('Toppings', 'modulos.php?modulo=toppings', Icons.icecream),
        AppModule('Puntos de recogida', 'modulos.php?modulo=puntos_recogida',
            Icons.store),
        AppModule(
            'Adiciones', 'modulos.php?modulo=adiciones', Icons.add_circle),
        AppModule('Variantes', 'modulos.php?modulo=variantes', Icons.tune),
        AppModule('Usuarios', 'modulos.php?modulo=usuarios', Icons.people),
      ];
    return const [];
  }

  List<AppModule> _filterByPermissions(List<AppModule> modules) {
    final raw = widget.user['permisos'];
    if (raw is! List || raw.isEmpty) return modules;
    const rules = <String, String>{
      'Dashboard': 'dashboard.ver',
      'Punto de venta': 'pedidos.gestionar',
      'Mesas 1–4': 'pedidos.gestionar',
      'Pedidos': 'pedidos.gestionar',
      'Ventas': 'ventas.ver',
      'Clientes': 'clientes.ver',
      'Colocar sellos': 'clientes.ver',
      'Productos': 'productos.gestionar',
      'Inventario': 'productos.gestionar',
      'Materias primas': 'inventario.materias.gestionar',
      'Proveedores': 'catalogo.gestionar',
      'Salsas': 'catalogo.gestionar',
      'Toppings': 'catalogo.gestionar',
      'Puntos de recogida': 'catalogo.gestionar',
      'Adiciones': 'catalogo.gestionar',
      'Variantes': 'productos.gestionar',
      'Usuarios': 'usuarios.gestionar',
      'Roles': 'roles.gestionar',
      'Configuración': 'configuracion.gestionar',
    };
    final permissions = raw.map((value) => '$value').toSet();
    return modules.where((module) {
      final permission = rules[module.name];
      return permission == null || permissions.contains(permission);
    }).toList();
  }

  void _openModules(BuildContext context, List<AppModule> modules) {
    showModalBottomSheet<void>(
      context: context,
      backgroundColor: Theme.of(context).scaffoldBackgroundColor,
      showDragHandle: true,
      builder: (sheetContext) => SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(20, 4, 20, 20),
          child: ListView(
            shrinkWrap: true,
            children: [
              Text('Módulos',
                  style: Theme.of(context)
                      .textTheme
                      .titleLarge
                      ?.copyWith(fontWeight: FontWeight.w600)),
              const SizedBox(height: 6),
              Text('Accesos disponibles para tu cuenta',
                  style: TextStyle(
                      color: Theme.of(context).colorScheme.onSurfaceVariant)),
              const SizedBox(height: 14),
              ...modules.map((module) => ListTile(
                    contentPadding: const EdgeInsets.symmetric(vertical: 3),
                    leading: Icon(module.icon,
                        color: Theme.of(context).colorScheme.primary),
                    title: Text(module.name),
                    trailing: const Icon(Icons.chevron_right),
                    onTap: () {
                      Navigator.pop(sheetContext);
                      Navigator.push(
                          context,
                          MaterialPageRoute(
                              builder: (_) => ModuleScreen(
                                  api: widget.api, module: module)));
                    },
                  )),
            ],
          ),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final modules = _filterByPermissions(modulesForRole());
    final adminModules = _filterByPermissions(adminModulesForRole());
    final allModules = [...modules, ...adminModules];
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    return Scaffold(
      backgroundColor: theme.scaffoldBackgroundColor,
      appBar: AppBar(
        backgroundColor: theme.appBarTheme.backgroundColor,
        surfaceTintColor: Colors.transparent,
        title: const Row(children: [
          Icon(Icons.local_florist_outlined,
              color: Color(0xffd92f4b), size: 22),
          SizedBox(width: 8),
          Text('Post Stick', style: TextStyle(fontWeight: FontWeight.w700)),
        ]),
        actions: [
          IconButton(
            tooltip: 'Cambiar tema',
            onPressed: widget.onToggleTheme,
            icon: Icon(Theme.of(context).brightness == Brightness.dark
                ? Icons.light_mode_outlined
                : Icons.dark_mode_outlined),
          ),
          if (!isEmployee)
            IconButton(
              tooltip: 'Mi perfil',
              onPressed: () => Navigator.push(
                  context,
                  MaterialPageRoute(
                      builder: (_) => ModuleScreen(
                          api: widget.api,
                          module: const AppModule(
                              'Mi perfil', 'me.php', Icons.person_outline)))),
              icon: const Icon(Icons.person_outline),
            ),
          IconButton(
            tooltip: 'Actualizar datos',
            onPressed: dashboardLoading ? null : _loadDashboard,
            icon: dashboardLoading
                ? const SizedBox(
                    width: 20,
                    height: 20,
                    child: CircularProgressIndicator(strokeWidth: 2))
                : const Icon(Icons.refresh),
          ),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: _loadDashboard,
        child: ListView(
          padding: const EdgeInsets.all(20),
          children: [
            Container(
              padding: const EdgeInsets.all(20),
              decoration: BoxDecoration(
                  color: theme.cardColor,
                  borderRadius: BorderRadius.circular(16),
                  border: Border.all(color: theme.dividerColor),
                  boxShadow: const [
                    BoxShadow(
                        color: Color(0x0d6f2735),
                        blurRadius: 18,
                        offset: Offset(0, 6))
                  ]),
              child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(roleLabel,
                        style: TextStyle(
                            color: scheme.primary,
                            fontSize: 11,
                            fontWeight: FontWeight.w800,
                            letterSpacing: 1.2)),
                    const SizedBox(height: 8),
                    Text('Hola, ${widget.user['nombre']}',
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: TextStyle(
                            fontSize: 27,
                            fontWeight: FontWeight.w800,
                            color: scheme.onSurface)),
                    const SizedBox(height: 5),
                    Text(
                        currentRole == 2
                            ? 'Haz tu pedido y disfruta tus beneficios.'
                            : 'Gestiona tu negocio desde aquí.',
                        style: TextStyle(
                            fontSize: 15, color: scheme.onSurfaceVariant)),
                  ]),
            ),
            const SizedBox(height: 22),
            if (dashboardError != null)
              Card(
                  color: const Color(0xffffe5e8),
                  child: Padding(
                      padding: const EdgeInsets.all(12),
                      child: Text(dashboardError!,
                          style: const TextStyle(color: Colors.red)))),
            if ((int.tryParse('${widget.user['rol_id']}') ?? 2) != 2 &&
                dashboard == null &&
                dashboardError == null)
              const Padding(
                  padding: EdgeInsets.all(20),
                  child: Center(child: CircularProgressIndicator())),
            if (dashboard != null) _stats(),
            const SizedBox(height: 22),
            Text(currentRole == 2 ? 'Tu espacio' : 'Operación',
                style: TextStyle(
                    fontSize: 22,
                    fontWeight: FontWeight.w800,
                    color: scheme.onSurface)),
            GridView.builder(
              shrinkWrap: true,
              physics: const NeverScrollableScrollPhysics(),
              itemCount: modules.length,
              gridDelegate: const SliverGridDelegateWithMaxCrossAxisExtent(
                  maxCrossAxisExtent: 220,
                  mainAxisExtent: 135,
                  crossAxisSpacing: 12,
                  mainAxisSpacing: 12),
              itemBuilder: (context, index) {
                final module = modules[index];
                return Card(
                  child: InkWell(
                    borderRadius: BorderRadius.circular(12),
                    onTap: () => Navigator.push(
                        context,
                        MaterialPageRoute(
                            builder: (_) =>
                                ModuleScreen(api: widget.api, module: module))),
                    child: Padding(
                      padding: const EdgeInsets.all(15),
                      child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            Container(
                                width: 44,
                                height: 44,
                                decoration: BoxDecoration(
                                    color: scheme.primaryContainer,
                                    borderRadius: BorderRadius.circular(14)),
                                child: Icon(module.icon,
                                    color: scheme.primary, size: 25)),
                            Row(children: [
                              Expanded(
                                  child: Text(module.name,
                                      maxLines: 2,
                                      overflow: TextOverflow.ellipsis,
                                      style: const TextStyle(
                                          fontWeight: FontWeight.w700))),
                              Icon(Icons.arrow_forward_ios,
                                  size: 14, color: scheme.primary)
                            ]),
                          ]),
                    ),
                  ),
                );
              },
            ),
            if (adminModules.isNotEmpty) ...[
              const SizedBox(height: 18),
              ExpansionTile(
                leading: Icon(Icons.settings_outlined, color: scheme.primary),
                title: Text('Administración',
                    style: TextStyle(
                        fontWeight: FontWeight.bold, color: scheme.onSurface)),
                subtitle: Text('Catálogo, inventario y configuración',
                    style: TextStyle(color: scheme.onSurfaceVariant)),
                children: [
                  GridView.builder(
                    shrinkWrap: true,
                    physics: const NeverScrollableScrollPhysics(),
                    itemCount: adminModules.length,
                    gridDelegate:
                        const SliverGridDelegateWithMaxCrossAxisExtent(
                            maxCrossAxisExtent: 220,
                            mainAxisExtent: 120,
                            crossAxisSpacing: 12,
                            mainAxisSpacing: 12),
                    itemBuilder: (context, index) {
                      final module = adminModules[index];
                      return Card(
                          child: InkWell(
                        borderRadius: BorderRadius.circular(12),
                        onTap: () => Navigator.push(
                            context,
                            MaterialPageRoute(
                                builder: (_) => ModuleScreen(
                                    api: widget.api, module: module))),
                        child: Padding(
                            padding: const EdgeInsets.all(14),
                            child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                mainAxisAlignment:
                                    MainAxisAlignment.spaceBetween,
                                children: [
                                  Icon(module.icon, color: scheme.primary),
                                  Text(module.name,
                                      style: const TextStyle(
                                          fontWeight: FontWeight.bold))
                                ])),
                      ));
                    },
                  ),
                ],
              ),
            ],
            if (dashboard != null) _recentData(),
          ],
        ),
      ),
      bottomNavigationBar: SafeArea(
        child: Container(
          margin: const EdgeInsets.fromLTRB(16, 4, 16, 12),
          padding: const EdgeInsets.symmetric(vertical: 8),
          decoration: BoxDecoration(
            color: theme.cardColor,
            borderRadius: BorderRadius.circular(16),
            border: Border.all(color: theme.dividerColor),
          ),
          child:
              Row(mainAxisAlignment: MainAxisAlignment.spaceAround, children: [
            _bottomItem(context, Icons.home, 'Inicio', true, () {}),
            _bottomItem(context, Icons.apps, 'Módulos', false,
                () => _openModules(context, allModules)),
            _bottomItem(context, Icons.logout, 'Salir', false, () async {
              final shouldLogout = await showDialog<bool>(
                context: context,
                builder: (dialogContext) => AlertDialog(
                  title: const Text('Cerrar sesión'),
                  content: const Text('¿Quieres salir de tu cuenta?'),
                  actions: [
                    TextButton(
                        onPressed: () => Navigator.pop(dialogContext, false),
                        child: const Text('Cancelar')),
                    FilledButton(
                        onPressed: () => Navigator.pop(dialogContext, true),
                        child: const Text('Salir')),
                  ],
                ),
              );
              if (shouldLogout != true) return;
              await widget.api.logout();
              if (!context.mounted) return;
              Navigator.of(context).pushAndRemoveUntil(
                  MaterialPageRoute(builder: (_) => const LoginScreen()),
                  (_) => false);
            }),
          ]),
        ),
      ),
    );
  }

  Widget _bottomItem(BuildContext context, IconData icon, String label,
      bool selected, VoidCallback onTap) {
    return InkWell(
      borderRadius: BorderRadius.circular(24),
      onTap: onTap,
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 3),
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          Icon(icon,
              color:
                  selected ? const Color(0xffd92f4b) : const Color(0xff7b6267),
              size: 22),
          const SizedBox(height: 3),
          Text(label,
              style: TextStyle(
                  color: selected
                      ? const Color(0xffd92f4b)
                      : const Color(0xff7b6267),
                  fontSize: 11,
                  fontWeight: selected ? FontWeight.bold : FontWeight.normal)),
        ]),
      ),
    );
  }

  Widget _stats() {
    final summary = dashboard?['resumen'] is Map
        ? Map<String, dynamic>.from(dashboard!['resumen'])
        : <String, dynamic>{};
    String money(dynamic value) =>
        '\$${(double.tryParse('$value') ?? 0).toStringAsFixed(0)} COP';
    return GridView.count(
      shrinkWrap: true,
      physics: const NeverScrollableScrollPhysics(),
      crossAxisCount: 2,
      crossAxisSpacing: 10,
      mainAxisSpacing: 10,
      childAspectRatio: 1.45,
      children: [
        _statCard('Ventas hoy', money(summary['ventas_hoy']), Icons.storefront),
        _statCard('Pedidos', '${summary['pedidos'] ?? 0}', Icons.shopping_cart),
        _statCard('Clientes', '${summary['clientes'] ?? 0}', Icons.people),
        _statCard(
            'Ventas del mes', money(summary['ventas_mes']), Icons.bar_chart),
      ],
    );
  }

  Widget _statCard(String label, String value, IconData icon) => Card(
        child: Padding(
          padding: const EdgeInsets.all(12),
          child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Icon(icon,
                    color: Theme.of(context).colorScheme.primary, size: 24),
                Text(value,
                    style: TextStyle(
                        fontSize: 20,
                        fontWeight: FontWeight.w600,
                        color: Theme.of(context).colorScheme.onSurface)),
                Text(label,
                    style: TextStyle(
                        fontSize: 13,
                        color: Theme.of(context).colorScheme.onSurfaceVariant)),
              ]),
        ),
      );

  Widget _recentData() {
    final recent = dashboard?['pedidos_recientes'] is List
        ? dashboard!['pedidos_recientes'] as List
        : const [];
    final sales = dashboard?['ventas_7_dias'] is List
        ? dashboard!['ventas_7_dias'] as List
        : const [];
    String money(dynamic value) =>
        '\$${(double.tryParse('$value') ?? 0).toStringAsFixed(0)} COP';
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      const SizedBox(height: 24),
      const Text('Pedidos recientes',
          style: TextStyle(fontSize: 21, fontWeight: FontWeight.w800)),
      const SizedBox(height: 8),
      if (recent.isEmpty)
        const Card(
            child: Padding(
                padding: EdgeInsets.all(16),
                child: Text('No hay pedidos registrados todavía.'))),
      ...recent.whereType<Map>().map((order) => Card(
          child: ListTile(
              leading: const Icon(Icons.receipt_long, color: Color(0xffe4364f)),
              title: Text('#${order['numero_pedido'] ?? ''}'),
              subtitle: Text(
                  '${order['mesa'] ?? 'Para llevar'} · ${order['estado'] ?? ''}'),
              trailing: Text(money(order['total']))))),
      const SizedBox(height: 12),
      const Text('Ventas de los últimos 7 días',
          style: TextStyle(fontSize: 21, fontWeight: FontWeight.w800)),
      const SizedBox(height: 8),
      if (sales.isEmpty)
        const Card(
            child: Padding(
                padding: EdgeInsets.all(16),
                child: Text('No hay ventas registradas todavía.'))),
      ...sales.whereType<Map>().map((day) => Card(
          child: ListTile(
              leading: const Icon(Icons.bar_chart, color: Color(0xffe4364f)),
              title: Text('${day['fecha'] ?? ''}'),
              trailing: Text(money(day['total']))))),
    ]);
  }
}

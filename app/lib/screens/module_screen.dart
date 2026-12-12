import 'dart:async';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:image_picker/image_picker.dart';
import '../services/api_service.dart';
import 'home_screen.dart';
import 'order_screen.dart';

class ModuleScreen extends StatefulWidget {
  final ApiService api;
  final AppModule module;
  const ModuleScreen({super.key, required this.api, required this.module});
  @override
  State<ModuleScreen> createState() => _ModuleScreenState();
}

class _ModuleScreenState extends State<ModuleScreen> {
  Map<String, dynamic>? data;
  String? error;
  final cardSearch = TextEditingController();
  final profileName = TextEditingController();
  final profileEmail = TextEditingController();
  final profilePhone = TextEditingController();
  final profileAddress = TextEditingController();
  final profileCurrentPassword = TextEditingController();
  final profileNewPassword = TextEditingController();
  Timer? refreshTimer;
  bool loadingData = false;
  bool profileInitialized = false;
  bool profileSaving = false;
  DateTime salesFrom = DateTime(DateTime.now().year, DateTime.now().month, 1);
  DateTime salesTo = DateTime.now();
  int salesBranch = 0;
  List<Map<String, dynamic>> salesBranches = [];
  bool get isGeneric => widget.module.endpoint.startsWith('modulos.php');

  List<dynamic> listValue(dynamic value) => value is List ? value : const [];
  Map<String, dynamic>? mapValue(dynamic value) =>
      value is Map ? Map<String, dynamic>.from(value) : null;

  String _dateValue(DateTime date) =>
      '${date.year.toString().padLeft(4, '0')}-${date.month.toString().padLeft(2, '0')}-${date.day.toString().padLeft(2, '0')}';

  String imageUrl(dynamic value) {
    final image = '${value ?? ''}'.trim();
    if (image.isEmpty)
      return 'http://localhost/post-stick/assets/img/hero_fresas_crema.jpg';
    if (image.startsWith('http://') || image.startsWith('https://'))
      return image;
    return 'http://localhost/post-stick/${image.startsWith('/') ? image.substring(1) : image}';
  }

  Widget productCard(Map<String, dynamic> product) {
    final available = int.tryParse('${product['stock_disponible'] ?? 0}') ?? 0;
    final theme = Theme.of(context);
    return Card(
      clipBehavior: Clip.antiAlias,
      margin: EdgeInsets.zero,
      child: InkWell(
        onTap: available > 0
            ? () => Navigator.push(
                  context,
                  MaterialPageRoute(
                    builder: (_) => OrderScreen(
                      api: widget.api,
                      mesaId: 0,
                      mesaNumero: 0,
                      customerMode: true,
                      initialProductId: int.tryParse('${product['id']}'),
                    ),
                  ),
                )
            : null,
        child:
            Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          AspectRatio(
            aspectRatio: 1,
            child: Image.network(
              imageUrl(product['imagen']),
              fit: BoxFit.cover,
              errorBuilder: (_, __, ___) => Container(
                color: theme.colorScheme.primaryContainer,
                child: const Icon(Icons.icecream,
                    size: 52, color: Color(0xffbd3b50)),
              ),
            ),
          ),
          Padding(
            padding: const EdgeInsets.fromLTRB(10, 10, 10, 12),
            child:
                Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text('${product['nombre'] ?? ''}',
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(fontWeight: FontWeight.bold)),
              const SizedBox(height: 4),
              Text('${product['tamano'] ?? ''}',
                  style: TextStyle(color: Colors.grey.shade700)),
              const SizedBox(height: 7),
              Text('${product['precio'] ?? ''} COP',
                  style: TextStyle(
                      color: theme.colorScheme.primary,
                      fontWeight: FontWeight.w600)),
              const SizedBox(height: 4),
              Text(available > 0 ? 'Disponible' : 'Agotado',
                  style: TextStyle(
                      color: available > 0
                          ? const Color(0xff3f7654)
                          : theme.colorScheme.onSurfaceVariant,
                      fontWeight: FontWeight.w500)),
            ]),
          ),
        ]),
      ),
    );
  }

  @override
  void initState() {
    super.initState();
    load();
    refreshTimer = Timer.periodic(const Duration(seconds: 5), (_) {
      if (mounted) load();
    });
  }

  Future<void> load() async {
    if (loadingData) return;
    loadingData = true;
    try {
      await widget.api.restoreToken();
      var endpoint = widget.module.endpoint;
      if (widget.module.endpoint == 'modulos.php?modulo=ventas') {
        endpoint +=
            '&desde=${_dateValue(salesFrom)}&hasta=${_dateValue(salesTo)}';
        if (salesBranch > 0) endpoint += '&sucursal_id=$salesBranch';
      }
      final result = await widget.api.get(endpoint);
      if (widget.module.endpoint == 'modulos.php?modulo=ventas') {
        salesBranches = listValue(result['sucursales'])
            .whereType<Map>()
            .map((row) => Map<String, dynamic>.from(row))
            .toList();
      }
      if (widget.module.endpoint == 'me.php' && !profileInitialized) {
        final profile = mapValue(result['usuario']);
        if (profile != null) {
          profileName.text = '${profile['nombre'] ?? ''}';
          profileEmail.text = '${profile['email'] ?? ''}';
          profilePhone.text = '${profile['telefono'] ?? ''}';
          profileAddress.text = '${profile['direccion'] ?? ''}';
          profileInitialized = true;
        }
      }
      if (mounted) setState(() => data = result);
    } catch (e) {
      if (mounted) setState(() => error = e.toString());
    } finally {
      loadingData = false;
    }
  }

  Future<void> editCartItem(Map<String, dynamic> item, String action,
      {int? quantity}) async {
    try {
      await widget.api.post('carrito.php', {
        'accion': action,
        'detalle_id': item['id'],
        if (quantity != null) 'cantidad': quantity,
      });
      await load();
    } catch (e) {
      if (mounted)
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(
            content: Text(e.toString().replaceFirst('Exception: ', ''))));
    }
  }

  Future<void> checkout() async {
    try {
      final results = await Future.wait(
          [widget.api.get('me.php'), widget.api.get('catalogo_pos.php')]);
      final profile = results[0]['usuario'] is Map
          ? Map<String, dynamic>.from(results[0]['usuario'])
          : <String, dynamic>{};
      final catalog = results[1];
      final points = (catalog['puntos_recogida'] is List
              ? catalog['puntos_recogida'] as List
              : const [])
          .whereType<Map>()
          .toList();
      final hours = (catalog['horarios_recogida'] is List
              ? catalog['horarios_recogida'] as List
              : const [])
          .whereType<Map>()
          .toList();
      if (!mounted) return;
      final name = TextEditingController(text: '${profile['nombre'] ?? ''}');
      final email = TextEditingController(text: '${profile['email'] ?? ''}');
      final phone = TextEditingController(text: '${profile['telefono'] ?? ''}');
      final address =
          TextEditingController(text: '${profile['direccion'] ?? ''}');
      final tomorrow = DateTime.now().add(const Duration(days: 1));
      final date = TextEditingController(
          text:
              '${tomorrow.year.toString().padLeft(4, '0')}-${tomorrow.month.toString().padLeft(2, '0')}-${tomorrow.day.toString().padLeft(2, '0')}');
      String delivery = 'domicilio';
      String payment = 'efectivo';
      int? pointId =
          points.isEmpty ? null : int.tryParse('${points.first['id']}');
      String? time = hours.isEmpty ? null : '${hours.first['hora']}';
      final form = await showDialog<Map<String, dynamic>>(
          context: context,
          builder: (dialogContext) => StatefulBuilder(
              builder: (context, setDialogState) => AlertDialog(
                    title: const Text('Confirmar pedido'),
                    content: SizedBox(
                        width: 460,
                        child: SingleChildScrollView(
                            child: Column(
                                mainAxisSize: MainAxisSize.min,
                                children: [
                              TextField(
                                  controller: name,
                                  decoration: const InputDecoration(
                                      labelText: 'Nombre')),
                              TextField(
                                  controller: email,
                                  keyboardType: TextInputType.emailAddress,
                                  decoration: const InputDecoration(
                                      labelText: 'Correo')),
                              TextField(
                                  controller: phone,
                                  keyboardType: TextInputType.phone,
                                  decoration: const InputDecoration(
                                      labelText: 'Teléfono')),
                              DropdownButtonFormField<String>(
                                  initialValue: delivery,
                                  decoration: const InputDecoration(
                                      labelText: 'Entrega'),
                                  items: const [
                                    DropdownMenuItem(
                                        value: 'domicilio',
                                        child: Text('Domicilio')),
                                    DropdownMenuItem(
                                        value: 'recogida',
                                        child: Text('Recoger en tienda'))
                                  ],
                                  onChanged: (value) => setDialogState(
                                      () => delivery = value ?? 'domicilio')),
                              if (delivery == 'domicilio')
                                TextField(
                                    controller: address,
                                    decoration: const InputDecoration(
                                        labelText: 'Dirección de entrega')),
                              if (delivery == 'recogida') ...[
                                if (points.isNotEmpty)
                                  DropdownButtonFormField<int>(
                                      initialValue: pointId,
                                      decoration: const InputDecoration(
                                          labelText: 'Punto de recogida'),
                                      items: points
                                          .map((row) => DropdownMenuItem(
                                              value:
                                                  int.tryParse('${row['id']}'),
                                              child: Text('${row['nombre']}')))
                                          .toList(),
                                      onChanged: (value) => setDialogState(
                                          () => pointId = value)),
                                TextField(
                                    controller: date,
                                    readOnly: true,
                                    decoration: const InputDecoration(
                                        labelText: 'Fecha de recogida'),
                                    onTap: () async {
                                      final chosen = await showDatePicker(
                                          context: dialogContext,
                                          initialDate: tomorrow,
                                          firstDate: DateTime.now(),
                                          lastDate: DateTime.now()
                                              .add(const Duration(days: 60)));
                                      if (chosen != null)
                                        date.text =
                                            '${chosen.year.toString().padLeft(4, '0')}-${chosen.month.toString().padLeft(2, '0')}-${chosen.day.toString().padLeft(2, '0')}';
                                    }),
                                if (hours.isNotEmpty)
                                  DropdownButtonFormField<String>(
                                      initialValue: time,
                                      decoration: const InputDecoration(
                                          labelText: 'Horario'),
                                      items: hours
                                          .map((row) => DropdownMenuItem(
                                              value: '${row['hora']}',
                                              child: Text('${row['hora']}')))
                                          .toList(),
                                      onChanged: (value) =>
                                          setDialogState(() => time = value)),
                              ],
                              DropdownButtonFormField<String>(
                                  initialValue: payment,
                                  decoration: const InputDecoration(
                                      labelText: 'Método de pago'),
                                  items: const [
                                    DropdownMenuItem(
                                        value: 'efectivo',
                                        child: Text('Efectivo')),
                                    DropdownMenuItem(
                                        value: 'tarjeta',
                                        child: Text('Tarjeta')),
                                    DropdownMenuItem(
                                        value: 'nequi', child: Text('Nequi'))
                                  ],
                                  onChanged: (value) => setDialogState(
                                      () => payment = value ?? 'efectivo')),
                            ]))),
                    actions: [
                      TextButton(
                          onPressed: () => Navigator.pop(dialogContext),
                          child: const Text('Cancelar')),
                      FilledButton(
                          onPressed: () => Navigator.pop(dialogContext, {
                                'tipo_entrega': delivery,
                                'metodo_pago': payment,
                                'punto_recogida_id': pointId,
                                'fecha_recogida': date.text,
                                'hora_recogida': time
                              }),
                          child: const Text('Enviar pedido'))
                    ],
                  )));
      if (form == null) return;
      final result = await widget.api.post('pedidos_online.php', {
        ...form,
        'nombre_cliente': name.text.trim(),
        'email_cliente': email.text.trim(),
        'telefono_cliente': phone.text.trim(),
        'direccion_entrega': address.text.trim(),
      });
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(
          content: Text(
              'Pedido ${result['numero_pedido']} registrado. Consulta la factura y el seguimiento en la app.')));
      await load();
      name.dispose();
      email.dispose();
      phone.dispose();
      address.dispose();
      date.dispose();
    } catch (e) {
      if (mounted)
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(
            content: Text(e.toString().replaceFirst('Exception: ', ''))));
    }
  }

  Future<void> cancelOnlineOrder(Map<String, dynamic> order) async {
    final reason = TextEditingController();
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: const Text('Cancelar pedido'),
        content: TextField(
          controller: reason,
          maxLines: 3,
          decoration: const InputDecoration(
            labelText: 'Motivo obligatorio',
            hintText: 'Ej. Necesito cambiar la dirección',
          ),
        ),
        actions: [
          TextButton(
              onPressed: () => Navigator.pop(dialogContext, false),
              child: const Text('Volver')),
          FilledButton(
              onPressed: () => Navigator.pop(dialogContext, true),
              child: const Text('Cancelar pedido')),
        ],
      ),
    );
    if (confirmed != true) {
      reason.dispose();
      return;
    }
    if (reason.text.trim().isEmpty) {
      reason.dispose();
      if (mounted)
        ScaffoldMessenger.of(context).showSnackBar(
            const SnackBar(content: Text('Debes indicar el motivo.')));
      return;
    }
    try {
      await widget.api.post('pedidos_online.php', {
        'accion': 'cancelar',
        'pedido_id': int.tryParse('${order['id']}') ?? 0,
        'motivo': reason.text.trim(),
      });
      await load();
      if (mounted)
        ScaffoldMessenger.of(context)
            .showSnackBar(const SnackBar(content: Text('Pedido cancelado.')));
    } catch (e) {
      if (mounted)
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(
            content: Text(e.toString().replaceFirst('Exception: ', ''))));
    } finally {
      reason.dispose();
    }
  }

  Future<void> respondReplacement(
      Map<String, dynamic> replacement, bool accept) async {
    try {
      await widget.api.post('pedidos_online.php', {
        'accion': accept ? 'aprobar_reemplazo' : 'rechazar_reemplazo',
        'reemplazo_id': int.tryParse('${replacement['id']}') ?? 0,
      });
      await load();
      if (mounted)
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(
            content:
                Text(accept ? 'Reemplazo aceptado.' : 'Reemplazo rechazado.')));
    } catch (e) {
      if (mounted)
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(
            content: Text(e.toString().replaceFirst('Exception: ', ''))));
    }
  }

  Future<void> showOrderInvoice(Map<String, dynamic> order) async {
    final details = listValue(order['detalles']).whereType<Map>().toList();
    final history = listValue(order['historial']).whereType<Map>().toList();
    await showModalBottomSheet<void>(
        context: context,
        isScrollControlled: true,
        builder: (sheetContext) => SafeArea(
              child: DraggableScrollableSheet(
                expand: false,
                initialChildSize: .72,
                maxChildSize: .95,
                builder: (_, controller) => ListView(
                  controller: controller,
                  padding: const EdgeInsets.all(20),
                  children: [
                    Text('Factura #${order['numero_pedido'] ?? ''}',
                        style: const TextStyle(
                            fontSize: 22, fontWeight: FontWeight.bold)),
                    const SizedBox(height: 6),
                    Text(
                        '${order['tipo_entrega'] ?? ''} · ${order['estado'] ?? ''}'),
                    const Divider(height: 24),
                    ...details.map((item) => ListTile(
                          contentPadding: EdgeInsets.zero,
                          title: Text('${item['nombre_producto'] ?? ''}'),
                          subtitle: Text(
                              '${item['cantidad']} × ${item['precio_unitario']} COP · ${item['tamano_producto'] ?? ''}'),
                          trailing: Text('${item['subtotal'] ?? 0} COP'),
                        )),
                    const Divider(height: 24),
                    _invoiceLine('Subtotal', '${order['subtotal'] ?? 0} COP'),
                    _invoiceLine('Entrega', '${order['costo_envio'] ?? 0} COP'),
                    _invoiceLine('Total', '${order['total'] ?? 0} COP',
                        bold: true),
                    const SizedBox(height: 20),
                    const Text('Seguimiento',
                        style: TextStyle(
                            fontSize: 18, fontWeight: FontWeight.bold)),
                    const SizedBox(height: 8),
                    if (history.isEmpty)
                      const Text('Aún no hay eventos registrados.'),
                    ...history.map((event) => ListTile(
                          contentPadding: EdgeInsets.zero,
                          leading: const Icon(Icons.check_circle,
                              color: Color(0xffe4364f)),
                          title: Text('${event['estado_nuevo'] ?? ''}'),
                          subtitle: Text(
                              '${event['fecha_creacion'] ?? ''}${event['motivo'] == null || event['motivo'] == '' ? '' : '\n${event['motivo']}'}'),
                        )),
                  ],
                ),
              ),
            ));
  }

  Widget _invoiceLine(String label, String value, {bool bold = false}) =>
      Padding(
        padding: const EdgeInsets.symmetric(vertical: 3),
        child: Row(
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            Text(label,
                style: TextStyle(fontWeight: bold ? FontWeight.bold : null)),
            Text(value,
                style: TextStyle(fontWeight: bold ? FontWeight.bold : null)),
          ],
        ),
      );

  Widget cartContent() {
    final items = listValue(data?['items'])
        .whereType<Map>()
        .map((row) => Map<String, dynamic>.from(row))
        .toList();
    final total = double.tryParse('${data?['total']}') ?? 0;
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      if (items.isEmpty)
        const Card(
            child: Padding(
                padding: EdgeInsets.all(24),
                child: Text('Tu carrito está vacío.'))),
      ...items.map((item) => Card(
              child: ListTile(
            leading: const Icon(Icons.icecream, color: Color(0xffe4364f)),
            title: Text('${item['nombre'] ?? ''}'),
            subtitle: Text(
                '${item['tamano'] ?? ''} · ${item['cantidad']} × ${item['precio_unitario']} COP'),
            trailing: Row(mainAxisSize: MainAxisSize.min, children: [
              IconButton(
                  onPressed: () {
                    final quantity = int.tryParse('${item['cantidad']}') ?? 1;
                    editCartItem(item, quantity <= 1 ? 'eliminar' : 'cantidad',
                        quantity: quantity <= 1 ? null : quantity - 1);
                  },
                  icon: const Icon(Icons.remove_circle_outline)),
              IconButton(
                  onPressed: () => editCartItem(item, 'cantidad',
                      quantity: (int.tryParse('${item['cantidad']}') ?? 0) + 1),
                  icon: const Icon(Icons.add_circle_outline)),
              IconButton(
                  onPressed: () => editCartItem(item, 'eliminar'),
                  icon: const Icon(Icons.delete_outline, color: Colors.red)),
            ]),
          ))),
      if (items.isNotEmpty) ...[
        Card(
            child: Padding(
                padding: const EdgeInsets.all(16),
                child: Text('Subtotal: ${total.toStringAsFixed(0)} COP',
                    style: const TextStyle(
                        fontSize: 18, fontWeight: FontWeight.bold)))),
        FilledButton.icon(
            onPressed: checkout,
            icon: const Icon(Icons.check_circle_outline),
            label: const Text('Continuar al pago')),
      ],
    ]);
  }

  Widget customerProductsContent() {
    final items = listValue(data?['items'])
        .whereType<Map>()
        .map((row) => Map<String, dynamic>.from(row))
        .toList();
    if (items.isEmpty)
      return const Card(
          child: Padding(
              padding: EdgeInsets.all(20),
              child: Text('No hay productos disponibles ahora.')));
    return GridView.builder(
      shrinkWrap: true,
      physics: const NeverScrollableScrollPhysics(),
      itemCount: items.length,
      gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
          crossAxisCount: 2,
          crossAxisSpacing: 10,
          mainAxisSpacing: 10,
          childAspectRatio: .58),
      itemBuilder: (context, index) {
        final product = items[index];
        return Card(
            clipBehavior: Clip.antiAlias,
            child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Expanded(
                      child: Image.network(imageUrl(product['imagen']),
                          fit: BoxFit.cover,
                          errorBuilder: (_, __, ___) => const Icon(
                              Icons.icecream,
                              size: 46,
                              color: Color(0xffe4364f)))),
                  Padding(
                      padding: const EdgeInsets.all(10),
                      child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text('${product['nombre'] ?? ''}',
                                maxLines: 2,
                                overflow: TextOverflow.ellipsis,
                                style: const TextStyle(
                                    fontWeight: FontWeight.bold)),
                            Text('${product['precio'] ?? ''} COP',
                                style: const TextStyle(
                                    color: Color(0xffe4364f),
                                    fontWeight: FontWeight.bold)),
                            const SizedBox(height: 6),
                            FilledButton(
                                onPressed: () => Navigator.push(
                                    context,
                                    MaterialPageRoute(
                                        builder: (_) => OrderScreen(
                                            api: widget.api,
                                            mesaId: 0,
                                            mesaNumero: 0,
                                            customerMode: true,
                                            initialProductId: int.tryParse(
                                                '${product['id']}')))),
                                child: const Text('Personalizar')),
                          ])),
                ]));
      },
    );
  }

  Future<void> searchCards() async {
    try {
      final query = Uri.encodeQueryComponent(cardSearch.text.trim());
      final result = await widget.api.get('tarjeta.php?q=$query');
      if (mounted)
        setState(() {
          data = result;
          error = null;
        });
    } catch (e) {
      if (mounted) setState(() => error = e.toString());
    }
  }

  Future<void> updateCard(Map<String, dynamic> card, String action) async {
    try {
      final result = await widget.api.post('tarjeta.php', {
        'busqueda': card['codigo'],
        'accion': action,
      });
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
            content: Text('${result['mensaje'] ?? 'Tarjeta actualizada.'}')),
      );
      await searchCards();
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(e.toString().replaceFirst('Exception: ', ''))),
        );
      }
    }
  }

  Future<void> closeTable(int tableId) async {
    try {
      final result = await widget.api.post('mesas.php', {
        'accion': 'cerrar',
        'mesa_id': tableId,
      });
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text('${result['mensaje'] ?? 'Mesa cerrada.'}')),
      );
      await load();
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(e.toString().replaceFirst('Exception: ', ''))),
        );
      }
    }
  }

  String get moduleKey {
    if (widget.module.endpoint.contains('modulo='))
      return widget.module.endpoint.split('modulo=').last;
    return widget.module.endpoint == 'pedidos.php' ? 'pedidos' : '';
  }

  bool get canManage => const {
        'productos',
        'inventario',
        'proveedores',
        'salsas',
        'toppings',
        'puntos_recogida',
        'adiciones',
        'variantes',
        'usuarios',
        'roles',
        'configuracion',
        'pedidos',
        'materias_primas'
      }.contains(moduleKey);

  List<Map<String, dynamic>> _formFields(String module) {
    const fields = <String, List<Map<String, dynamic>>>{
      'productos': [
        {'key': 'nombre', 'label': 'Nombre'},
        {'key': 'tamano', 'label': 'Tamaño'},
        {'key': 'descripcion', 'label': 'Descripción'},
        {'key': 'precio_base', 'label': 'Precio de venta', 'number': true},
        {'key': 'costo', 'label': 'Costo', 'number': true},
        {'key': 'imagen', 'label': 'URL o ruta de imagen'},
        {'key': 'stock_minimo', 'label': 'Stock mínimo', 'number': true},
        {'key': 'max_salsas', 'label': 'Máximo de salsas', 'number': true},
        {
          'key': 'max_toppings_clasicos',
          'label': 'Máximo de toppings clásicos',
          'number': true
        },
        {
          'key': 'max_toppings_especiales',
          'label': 'Máximo de toppings especiales',
          'number': true
        },
      ],
      'proveedores': [
        {'key': 'nombre', 'label': 'Nombre'},
        {'key': 'contacto', 'label': 'Contacto'},
        {'key': 'telefono', 'label': 'Teléfono'},
        {'key': 'email', 'label': 'Correo'}
      ],
      'salsas': [
        {'key': 'nombre', 'label': 'Nombre'}
      ],
      'toppings': [
        {'key': 'nombre', 'label': 'Nombre'},
        {'key': 'tipo', 'label': 'Tipo: clasico o especial'}
      ],
      'puntos_recogida': [
        {'key': 'nombre', 'label': 'Nombre del punto'},
        {'key': 'direccion', 'label': 'Dirección'},
        {'key': 'telefono', 'label': 'Teléfono'},
        {'key': 'horario_atencion', 'label': 'Horario de atención'},
        {'key': 'sucursal_id', 'label': 'ID de sucursal', 'number': true}
      ],
      'adiciones': [
        {'key': 'nombre', 'label': 'Nombre'},
        {'key': 'precio', 'label': 'Precio', 'number': true}
      ],
      'variantes': [
        {'key': 'producto_id', 'label': 'ID del producto', 'number': true},
        {'key': 'nombre', 'label': 'Nombre'},
        {'key': 'precio_adicional', 'label': 'Precio adicional', 'number': true}
      ],
      'usuarios': [
        {'key': 'nombre', 'label': 'Nombre completo'},
        {'key': 'email', 'label': 'Correo'},
        {'key': 'telefono', 'label': 'Teléfono'},
        {'key': 'password', 'label': 'Contraseña (mínimo 8 caracteres)'},
        {'key': 'rol_id', 'label': 'ID del rol', 'number': true}
      ],
      'roles': [
        {'key': 'nombre', 'label': 'Nombre del rol'},
        {'key': 'sucursal_id', 'label': 'ID de sucursal', 'number': true}
      ],
      'configuracion': [
        {'key': 'nombre', 'label': 'Nombre de sucursal'},
        {'key': 'direccion', 'label': 'Dirección'},
        {'key': 'telefono', 'label': 'Teléfono'}
      ],
    };
    return fields[module] ?? const [];
  }

  String? _validateManagePayload(
      String module, Map<String, dynamic> payload, Map<String, dynamic>? row) {
    if (row != null && '${payload['id'] ?? ''}'.trim().isEmpty) {
      return 'No se identificó el registro que se va a editar.';
    }
    const requiredByModule = <String, List<String>>{
      'productos': ['nombre', 'precio_base'],
      'proveedores': ['nombre'],
      'salsas': ['nombre'],
      'toppings': ['nombre', 'tipo'],
      'puntos_recogida': ['nombre', 'direccion'],
      'adiciones': ['nombre', 'precio'],
      'variantes': ['producto_id', 'nombre'],
      'usuarios': ['nombre', 'email', 'rol_id'],
      'roles': ['nombre'],
      'configuracion': ['nombre'],
    };
    for (final key in requiredByModule[module] ?? const <String>[]) {
      final rawValue = payload[key];
      final value = rawValue == null ? '' : '$rawValue'.trim();
      if (value.isEmpty || (key.endsWith('_id') && value == '0')) {
        return 'Completa el campo requerido: $key.';
      }
    }
    final price = double.tryParse('${payload['precio_base'] ?? ''}');
    if (module == 'productos' && (price == null || price <= 0)) {
      return 'El precio de venta debe ser mayor que cero.';
    }
    if (module == 'usuarios' &&
        row == null &&
        '${payload['password'] ?? ''}'.length < 8) {
      return 'La contraseña debe tener mínimo 8 caracteres.';
    }
    return null;
  }

  Future<void> openManageForm(
      {Map<String, dynamic>? row, String? action}) async {
    final module = moduleKey;
    final fields = _formFields(module);
    if (module == 'inventario') {
      await _inventoryForm(row ?? const {});
      return;
    }
    if (module == 'materias_primas') {
      if (action == 'editar_movimiento' && row != null) {
        await _rawMaterialEditForm(row);
      } else {
        await _rawMaterialForm();
      }
      return;
    }
    if (module == 'pedidos') {
      await _orderStatusForm(row ?? const {});
      return;
    }
    final controllers = <String, TextEditingController>{};
    for (final field in fields) {
      final key = '${field['key']}';
      controllers[key] = TextEditingController(text: '${row?[key] ?? ''}');
    }
    final roleOptions = module == 'usuarios'
        ? listValue(mapValue(data?['opciones'])?['roles'])
            .whereType<Map>()
            .toList()
        : const <Map>[];
    int? selectedRoleId = int.tryParse('${row?['rol_id']}');
    String? selectedProductImagePath;
    final imagePicker = ImagePicker();
    if (module == 'usuarios' &&
        !roleOptions
            .any((role) => int.tryParse('${role['id']}') == selectedRoleId)) {
      selectedRoleId = roleOptions.isEmpty
          ? null
          : int.tryParse('${roleOptions.first['id']}');
    }
    final saved = await showDialog<bool>(
        context: context,
        builder: (dialogContext) => StatefulBuilder(
            builder: (dialogContext, setDialogState) => AlertDialog(
                  title:
                      Text(row == null ? 'Crear registro' : 'Editar registro'),
                  content: SizedBox(
                      width: 440,
                      child: SingleChildScrollView(
                          child: Column(
                              mainAxisSize: MainAxisSize.min,
                              children: fields.map((field) {
                                final key = '${field['key']}';
                                if (key == 'rol_id') {
                                  return Padding(
                                      padding: const EdgeInsets.only(bottom: 8),
                                      child: DropdownButtonFormField<int>(
                                          initialValue: selectedRoleId,
                                          decoration: InputDecoration(
                                              labelText: '${field['label']}',
                                              border:
                                                  const OutlineInputBorder()),
                                          items: roleOptions
                                              .map((role) =>
                                                  DropdownMenuItem<int>(
                                                      value: int.tryParse(
                                                          '${role['id']}'),
                                                      child: Text(
                                                          '${role['nombre']}')))
                                              .toList(),
                                          onChanged: (value) =>
                                              selectedRoleId = value));
                                }
                                final input = Padding(
                                    padding: const EdgeInsets.only(bottom: 8),
                                    child: TextField(
                                      controller: controllers[key],
                                      keyboardType: field['number'] == true
                                          ? const TextInputType
                                              .numberWithOptions(decimal: true)
                                          : TextInputType.text,
                                      maxLines: key == 'descripcion' ? 3 : 1,
                                      obscureText: key == 'password',
                                      decoration: InputDecoration(
                                          labelText: '${field['label']}',
                                          border: const OutlineInputBorder()),
                                    ));
                                if (module != 'productos' || key != 'imagen') {
                                  return input;
                                }
                                return Column(
                                    crossAxisAlignment:
                                        CrossAxisAlignment.stretch,
                                    children: [
                                      input,
                                      OutlinedButton.icon(
                                          onPressed: () async {
                                            final picked =
                                                await imagePicker.pickImage(
                                                    source: ImageSource.gallery,
                                                    imageQuality: 85,
                                                    maxWidth: 1600,
                                                    maxHeight: 1600);
                                            if (picked != null) {
                                              setDialogState(() =>
                                                  selectedProductImagePath =
                                                      picked.path);
                                            }
                                          },
                                          icon: const Icon(
                                              Icons.photo_library_outlined),
                                          label: Text(selectedProductImagePath ==
                                                  null
                                              ? 'Elegir imagen desde el teléfono'
                                              : 'Imagen seleccionada')),
                                    ]);
                              }).toList()))),
                  actions: [
                    TextButton(
                        onPressed: () => Navigator.pop(dialogContext, false),
                        child: const Text('Cancelar')),
                    FilledButton(
                        onPressed: () => Navigator.pop(dialogContext, true),
                        child: const Text('Guardar'))
                  ],
                )));
    if (saved == true) {
      try {
        final payload = <String, dynamic>{
          'modulo': module == 'configuracion' ? 'sucursales' : module,
          'accion': action ?? (row == null ? 'guardar' : 'editar'),
          if (row != null) 'id': row['id']
        };
        for (final field in fields) {
          final key = '${field['key']}';
          final value = controllers[key]!.text.trim();
          if (module == 'usuarios' &&
              key == 'password' &&
              row != null &&
              value.isEmpty) {
            continue;
          }
          payload[key] = key == 'rol_id'
              ? selectedRoleId
              : (field['number'] == true
                  ? (double.tryParse(value) ?? 0)
                  : value);
        }
        final validationError = _validateManagePayload(module, payload, row);
        if (validationError != null) {
          if (mounted) {
            ScaffoldMessenger.of(context)
                .showSnackBar(SnackBar(content: Text(validationError)));
          }
          for (final controller in controllers.values) {
            controller.dispose();
          }
          return;
        }
        if (module == 'productos' && selectedProductImagePath != null) {
          final uploaded =
              await widget.api.uploadImage(selectedProductImagePath!);
          payload['imagen'] = uploaded['imagen'];
        }
        final result = await widget.api.post('gestion.php', payload);
        if (!mounted) return;
        ScaffoldMessenger.of(context).showSnackBar(
            SnackBar(content: Text('${result['mensaje'] ?? 'Guardado.'}')));
        await load();
      } catch (e) {
        if (mounted)
          ScaffoldMessenger.of(context).showSnackBar(SnackBar(
              content: Text(e.toString().replaceFirst('Exception: ', ''))));
      }
    }
    for (final controller in controllers.values) {
      controller.dispose();
    }
  }

  Future<void> _inventoryForm(Map<String, dynamic> row) async {
    final products = listValue(mapValue(data?['opciones'])?['productos'])
        .whereType<Map>()
        .toList();
    final branches = listValue(mapValue(data?['opciones'])?['sucursales'])
        .whereType<Map>()
        .toList();
    final quantity = TextEditingController();
    final reason = TextEditingController();
    var type = 'entrada';
    var productId = int.tryParse('${row['id']}') ??
        (products.isEmpty ? null : int.tryParse('${products.first['id']}'));
    var branchId =
        branches.isEmpty ? null : int.tryParse('${branches.first['id']}');
    final ok = await showDialog<bool>(
        context: context,
        builder: (dialogContext) => StatefulBuilder(
            builder: (context, setDialogState) => AlertDialog(
                  title: const Text('Registrar movimiento de inventario'),
                  content: SingleChildScrollView(
                      child: Column(mainAxisSize: MainAxisSize.min, children: [
                    DropdownButtonFormField<int>(
                        initialValue: productId,
                        decoration:
                            const InputDecoration(labelText: 'Producto'),
                        items: products
                            .map((p) => DropdownMenuItem(
                                value: int.tryParse('${p['id']}'),
                                child: Text('${p['nombre']}')))
                            .toList(),
                        onChanged: (v) => setDialogState(() => productId = v)),
                    if (branches.isNotEmpty)
                      DropdownButtonFormField<int>(
                          initialValue: branchId,
                          decoration:
                              const InputDecoration(labelText: 'Sucursal'),
                          items: branches
                              .map((p) => DropdownMenuItem(
                                  value: int.tryParse('${p['id']}'),
                                  child: Text('${p['nombre']}')))
                              .toList(),
                          onChanged: (v) => setDialogState(() => branchId = v)),
                    DropdownButtonFormField<String>(
                        initialValue: type,
                        decoration:
                            const InputDecoration(labelText: 'Movimiento'),
                        items: const [
                          DropdownMenuItem(
                              value: 'entrada', child: Text('Entrada')),
                          DropdownMenuItem(
                              value: 'salida', child: Text('Salida')),
                          DropdownMenuItem(
                              value: 'ajuste',
                              child: Text('Ajuste: cantidad final'))
                        ],
                        onChanged: (v) =>
                            setDialogState(() => type = v ?? 'entrada')),
                    TextField(
                        controller: quantity,
                        keyboardType: TextInputType.number,
                        decoration:
                            const InputDecoration(labelText: 'Cantidad')),
                    TextField(
                        controller: reason,
                        decoration: const InputDecoration(labelText: 'Motivo')),
                  ])),
                  actions: [
                    TextButton(
                        onPressed: () => Navigator.pop(dialogContext, false),
                        child: const Text('Cancelar')),
                    FilledButton(
                        onPressed: () => Navigator.pop(dialogContext, true),
                        child: const Text('Registrar'))
                  ],
                )));
    if (ok == true) {
      try {
        await widget.api.post('gestion.php', {
          'modulo': 'inventario',
          'accion': 'ajustar',
          'producto_id': productId,
          'sucursal_id': branchId,
          'tipo': type,
          'cantidad': int.tryParse(quantity.text) ?? 0,
          'motivo': reason.text
        });
        await load();
      } catch (e) {
        if (mounted)
          ScaffoldMessenger.of(context).showSnackBar(SnackBar(
              content: Text(e.toString().replaceFirst('Exception: ', ''))));
      }
    }
    quantity.dispose();
    reason.dispose();
  }

  Future<void> _rawMaterialForm() async {
    final options = mapValue(data?['opciones']) ?? {};
    final materials =
        listValue(options['materias_primas']).whereType<Map>().toList();
    final providers =
        listValue(options['proveedores']).whereType<Map>().toList();
    if (materials.isEmpty) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(
            content: Text('No hay materias primas configuradas.')));
      }
      return;
    }
    final grams = TextEditingController();
    final cost = TextEditingController();
    final reason = TextEditingController();
    var type = 'entrada';
    int? materialId = int.tryParse('${materials.first['id']}');
    int? providerId;
    final ok = await showDialog<bool>(
        context: context,
        builder: (dialogContext) => StatefulBuilder(
            builder: (context, setDialogState) => AlertDialog(
                  title: const Text('Movimiento de materia prima'),
                  content: SingleChildScrollView(
                      child: Column(mainAxisSize: MainAxisSize.min, children: [
                    DropdownButtonFormField<int>(
                        initialValue: materialId,
                        decoration:
                            const InputDecoration(labelText: 'Materia prima'),
                        items: materials
                            .map((row) => DropdownMenuItem(
                                value: int.tryParse('${row['id']}'),
                                child: Text('${row['nombre']}')))
                            .toList(),
                        onChanged: (value) =>
                            setDialogState(() => materialId = value)),
                    DropdownButtonFormField<String>(
                        initialValue: type,
                        decoration:
                            const InputDecoration(labelText: 'Movimiento'),
                        items: const [
                          DropdownMenuItem(
                              value: 'entrada',
                              child: Text('Registrar entrada')),
                          DropdownMenuItem(
                              value: 'desperdicio',
                              child: Text('Registrar desperdicio')),
                        ],
                        onChanged: (value) =>
                            setDialogState(() => type = value ?? 'entrada')),
                    TextField(
                        controller: grams,
                        keyboardType: const TextInputType.numberWithOptions(
                            decimal: true),
                        decoration: const InputDecoration(
                            labelText: 'Cantidad en gramos')),
                    if (providers.isNotEmpty)
                      DropdownButtonFormField<int?>(
                          initialValue: providerId,
                          decoration: const InputDecoration(
                              labelText: 'Proveedor (opcional)'),
                          items: [
                            const DropdownMenuItem<int?>(
                                value: null, child: Text('Sin proveedor')),
                            ...providers.map((row) => DropdownMenuItem<int?>(
                                value: int.tryParse('${row['id']}'),
                                child: Text('${row['nombre']}'))),
                          ],
                          onChanged: (value) =>
                              setDialogState(() => providerId = value)),
                    TextField(
                        controller: cost,
                        keyboardType: const TextInputType.numberWithOptions(
                            decimal: true),
                        decoration: const InputDecoration(
                            labelText: 'Costo (opcional)')),
                    TextField(
                        controller: reason,
                        decoration: const InputDecoration(
                            labelText: 'Motivo (opcional)')),
                  ])),
                  actions: [
                    TextButton(
                        onPressed: () => Navigator.pop(dialogContext, false),
                        child: const Text('Cancelar')),
                    FilledButton(
                        onPressed: () => Navigator.pop(dialogContext, true),
                        child: const Text('Guardar')),
                  ],
                )));
    if (ok == true) {
      try {
        await widget.api.post('gestion.php', {
          'modulo': 'materias_primas',
          'accion': type,
          'materia_prima_id': materialId,
          'cantidad_gramos': double.tryParse(grams.text) ?? 0,
          'proveedor_id': providerId,
          'costo': cost.text.trim().isEmpty ? null : double.tryParse(cost.text),
          'motivo': reason.text.trim(),
        });
        await load();
        if (mounted) {
          ScaffoldMessenger.of(context).showSnackBar(const SnackBar(
              content: Text('Movimiento de materia prima guardado.')));
        }
      } catch (e) {
        if (mounted) {
          ScaffoldMessenger.of(context).showSnackBar(SnackBar(
              content: Text(e.toString().replaceFirst('Exception: ', ''))));
        }
      }
    }
    grams.dispose();
    cost.dispose();
    reason.dispose();
  }

  Future<void> _rawMaterialEditForm(Map<String, dynamic> row) async {
    final options = mapValue(data?['opciones']) ?? {};
    final providers =
        listValue(options['proveedores']).whereType<Map>().toList();
    final grams =
        TextEditingController(text: '${row['cantidad_gramos'] ?? ''}');
    final cost = TextEditingController(text: '${row['costo'] ?? ''}');
    final reason = TextEditingController();
    int? providerId = int.tryParse('${row['proveedor_id']}');
    final ok = await showDialog<bool>(
        context: context,
        builder: (dialogContext) => AlertDialog(
              title: const Text('Corregir movimiento'),
              content: SingleChildScrollView(
                  child: Column(mainAxisSize: MainAxisSize.min, children: [
                Align(
                    alignment: Alignment.centerLeft,
                    child: Text(
                        '${row['materia_prima'] ?? 'Materia prima'} · ${row['tipo'] ?? ''}',
                        style: const TextStyle(fontWeight: FontWeight.bold))),
                const SizedBox(height: 10),
                TextField(
                    controller: grams,
                    keyboardType:
                        const TextInputType.numberWithOptions(decimal: true),
                    decoration:
                        const InputDecoration(labelText: 'Cantidad en gramos')),
                if (providers.isNotEmpty)
                  DropdownButtonFormField<int?>(
                      initialValue: providers.any(
                              (p) => int.tryParse('${p['id']}') == providerId)
                          ? providerId
                          : null,
                      decoration: const InputDecoration(
                          labelText: 'Proveedor (opcional)'),
                      items: [
                        const DropdownMenuItem<int?>(
                            value: null, child: Text('Sin proveedor')),
                        ...providers.map((p) => DropdownMenuItem<int?>(
                            value: int.tryParse('${p['id']}'),
                            child: Text('${p['nombre']}'))),
                      ],
                      onChanged: (value) => providerId = value),
                TextField(
                    controller: cost,
                    keyboardType:
                        const TextInputType.numberWithOptions(decimal: true),
                    decoration:
                        const InputDecoration(labelText: 'Costo (opcional)')),
                TextField(
                    controller: reason,
                    decoration: const InputDecoration(
                        labelText: 'Motivo de la corrección *')),
              ])),
              actions: [
                TextButton(
                    onPressed: () => Navigator.pop(dialogContext, false),
                    child: const Text('Cancelar')),
                FilledButton(
                    onPressed: () => Navigator.pop(dialogContext, true),
                    child: const Text('Guardar corrección')),
              ],
            ));
    if (ok == true) {
      try {
        await widget.api.post('gestion.php', {
          'modulo': 'materias_primas',
          'accion': 'editar_movimiento',
          'movimiento_id': row['id'],
          'cantidad_gramos': double.tryParse(grams.text) ?? 0,
          'proveedor_id': providerId,
          'costo': cost.text.trim().isEmpty ? null : double.tryParse(cost.text),
          'motivo': reason.text.trim(),
        });
        await load();
        if (mounted) {
          ScaffoldMessenger.of(context).showSnackBar(const SnackBar(
              content: Text('Movimiento corregido y auditado.')));
        }
      } catch (e) {
        if (mounted) {
          ScaffoldMessenger.of(context).showSnackBar(SnackBar(
              content: Text(e.toString().replaceFirst('Exception: ', ''))));
        }
      }
    }
    grams.dispose();
    cost.dispose();
    reason.dispose();
  }

  Future<void> _orderStatusForm(Map<String, dynamic> row) async {
    const states = [
      'Pendiente',
      'Confirmado',
      'Preparando',
      'Listo para recoger',
      'Entregado',
      'Cancelado'
    ];
    var status =
        states.contains('${row['estado']}') ? '${row['estado']}' : states.first;
    var paymentConfirmed = '${row['pago_confirmado']}' == '1' ||
        '${row['pago_confirmado']}'.toLowerCase() == 'true';
    final details = listValue(row['detalles']).whereType<Map>().toList();
    final products = listValue(mapValue(data?['opciones'])?['productos'])
        .whereType<Map>()
        .toList();
    int? detailId;
    int? replacementProductId;
    final replacementReason = TextEditingController();
    final cancellationReason = TextEditingController();
    final ok = await showDialog<bool>(
        context: context,
        builder: (dialogContext) => StatefulBuilder(
            builder: (context, setDialogState) => AlertDialog(
                    title: Text('Pedido ${row['numero_pedido'] ?? ''}'),
                    content: SingleChildScrollView(
                        child:
                            Column(mainAxisSize: MainAxisSize.min, children: [
                      if (details.isNotEmpty) ...[
                        const Align(
                            alignment: Alignment.centerLeft,
                            child: Text('Productos y personalización',
                                style: TextStyle(fontWeight: FontWeight.bold))),
                        const SizedBox(height: 8),
                        ...details.map((raw) {
                          final detail = Map<String, dynamic>.from(raw);
                          final sauces = listValue(detail['salsas'])
                              .map((value) => '$value')
                              .join(', ');
                          final toppings = listValue(detail['toppings'])
                              .map((value) => '$value')
                              .join(', ');
                          final additions = listValue(detail['adiciones'])
                              .map((value) => value is Map
                                  ? '${value['nombre_adicion'] ?? ''}'
                                  : '$value')
                              .where((value) => value.isNotEmpty)
                              .join(', ');
                          return Card(
                              margin: const EdgeInsets.only(bottom: 8),
                              color: const Color(0xfffff4f4),
                              child: Padding(
                                  padding: const EdgeInsets.all(10),
                                  child: Column(
                                      crossAxisAlignment:
                                          CrossAxisAlignment.start,
                                      children: [
                                        Text(
                                            '${detail['nombre_producto'] ?? ''} · ${detail['tamano_producto'] ?? ''} · x${detail['cantidad'] ?? 0}',
                                            style: const TextStyle(
                                                fontWeight: FontWeight.bold)),
                                        if (sauces.isNotEmpty)
                                          Text('Salsas: $sauces'),
                                        if (toppings.isNotEmpty)
                                          Text('Toppings: $toppings'),
                                        if (additions.isNotEmpty)
                                          Text('Adiciones: $additions'),
                                        if (sauces.isEmpty &&
                                            toppings.isEmpty &&
                                            additions.isEmpty)
                                          const Text('Sin personalización',
                                              style: TextStyle(
                                                  color: Colors.black54)),
                                      ])));
                        }),
                        const SizedBox(height: 8),
                      ],
                      DropdownButtonFormField<String>(
                          initialValue: status,
                          items: states
                              .map((s) =>
                                  DropdownMenuItem(value: s, child: Text(s)))
                              .toList(),
                          onChanged: (v) =>
                              setDialogState(() => status = v ?? status)),
                      if (status == 'Cancelado')
                        TextField(
                          controller: cancellationReason,
                          decoration: const InputDecoration(
                              labelText: 'Motivo de cancelación *'),
                        ),
                      CheckboxListTile(
                          contentPadding: EdgeInsets.zero,
                          title: const Text('Pago confirmado'),
                          value: paymentConfirmed,
                          onChanged: paymentConfirmed
                              ? null
                              : (value) => setDialogState(
                                  () => paymentConfirmed = value ?? false)),
                      if (details.isNotEmpty &&
                          (status == 'Pendiente' ||
                              status == 'Confirmado')) ...[
                        const SizedBox(height: 14),
                        const Align(
                            alignment: Alignment.centerLeft,
                            child: Text('Proponer reemplazo',
                                style: TextStyle(fontWeight: FontWeight.bold))),
                        DropdownButtonFormField<int>(
                            initialValue: detailId,
                            decoration: const InputDecoration(
                                labelText: 'Detalle afectado'),
                            items: details
                                .map((d) => DropdownMenuItem(
                                    value: int.tryParse('${d['id']}'),
                                    child: Text(
                                        '${d['nombre_producto']} · x${d['cantidad']}')))
                                .toList(),
                            onChanged: (v) =>
                                setDialogState(() => detailId = v)),
                        DropdownButtonFormField<int>(
                            initialValue: replacementProductId,
                            decoration: const InputDecoration(
                                labelText: 'Producto disponible'),
                            items: products
                                .map((p) => DropdownMenuItem(
                                    value: int.tryParse('${p['id']}'),
                                    child: Text(
                                        '${p['nombre']} · ${p['tamano']}')))
                                .toList(),
                            onChanged: (v) =>
                                setDialogState(() => replacementProductId = v)),
                        TextField(
                            controller: replacementReason,
                            decoration: const InputDecoration(
                                labelText: 'Motivo del reemplazo')),
                      ],
                    ])),
                    actions: [
                      TextButton(
                          onPressed: () => Navigator.pop(dialogContext, false),
                          child: const Text('Cancelar')),
                      FilledButton(
                          onPressed: () => Navigator.pop(dialogContext, true),
                          child: const Text('Guardar'))
                    ])));
    if (ok == true) {
      try {
        if (status == 'Cancelado' && cancellationReason.text.trim().isEmpty) {
          if (mounted) {
            ScaffoldMessenger.of(context).showSnackBar(const SnackBar(
                content: Text('Indica el motivo de cancelación.')));
          }
          replacementReason.dispose();
          cancellationReason.dispose();
          return;
        }
        await widget.api.post('gestion.php', {
          'modulo': 'pedidos',
          'accion': 'estado',
          'id': row['id'],
          'estado': status,
          if (status == 'Cancelado')
            'motivo_cancelacion': cancellationReason.text.trim(),
        });
        if (paymentConfirmed && '${row['pago_confirmado']}' != '1') {
          await widget.api.post('gestion.php', {
            'modulo': 'pedidos',
            'accion': 'confirmar_pago',
            'id': row['id'],
          });
        }
        if (detailId != null &&
            replacementProductId != null &&
            (status == 'Pendiente' || status == 'Confirmado')) {
          await widget.api.post('gestion.php', {
            'modulo': 'pedidos',
            'accion': 'solicitar_reemplazo',
            'id': row['id'],
            'detalle_id': detailId,
            'producto_nuevo_id': replacementProductId,
            'motivo': replacementReason.text.trim(),
          });
        }
        await load();
      } catch (e) {
        if (mounted)
          ScaffoldMessenger.of(context).showSnackBar(SnackBar(
              content: Text(e.toString().replaceFirst('Exception: ', ''))));
      }
    }
    replacementReason.dispose();
    cancellationReason.dispose();
  }

  Widget staffCardsContent() {
    final cards = listValue(data?['items']).whereType<Map>().toList();
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      TextField(
        controller: cardSearch,
        textInputAction: TextInputAction.search,
        onSubmitted: (_) => searchCards(),
        decoration: InputDecoration(
          hintText: 'Buscar cliente por nombre o código',
          prefixIcon: const Icon(Icons.search),
          suffixIcon: IconButton(
              icon: const Icon(Icons.search), onPressed: searchCards),
          border: const OutlineInputBorder(),
        ),
      ),
      const SizedBox(height: 12),
      if (cards.isEmpty)
        const Card(
            child: Padding(
                padding: EdgeInsets.all(20),
                child: Text('No se encontraron tarjetas.'))),
      ...cards.map((raw) {
        final card = Map<String, dynamic>.from(raw);
        final stamps = int.tryParse('${card['sellos']}') ?? 0;
        return Card(
            child: Padding(
          padding: const EdgeInsets.all(14),
          child:
              Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text('${card['nombre'] ?? ''}',
                style:
                    const TextStyle(fontWeight: FontWeight.bold, fontSize: 18)),
            Text('${card['email'] ?? ''} · Código ${card['codigo'] ?? ''}'),
            const SizedBox(height: 8),
            Wrap(
                spacing: 5,
                children: List.generate(
                    10,
                    (i) => CircleAvatar(
                          radius: 12,
                          backgroundColor: i < stamps
                              ? const Color(0xffe4364f)
                              : const Color(0xffffdce2),
                          child: Icon(Icons.star,
                              size: 14,
                              color: i < stamps
                                  ? Colors.white
                                  : const Color(0xffe4364f)),
                        ))),
            const SizedBox(height: 8),
            Text(
                '$stamps/10 sellos · Premios entregados: ${card['premios_entregados'] ?? 0}'),
            const SizedBox(height: 8),
            Row(children: [
              if (stamps < 10)
                Expanded(
                    child: FilledButton.icon(
                  onPressed: () => updateCard(card, 'agregar_sello'),
                  icon: const Icon(Icons.add_circle_outline),
                  label: const Text('Colocar sello'),
                )),
              if (stamps >= 10)
                Expanded(
                    child: FilledButton.icon(
                  onPressed: () => updateCard(card, 'redimir'),
                  icon: const Icon(Icons.card_giftcard),
                  label: const Text('Entregar premio'),
                )),
            ]),
          ]),
        ));
      }),
    ]);
  }

  Widget genericContent() {
    final items = listValue(data?['items']);
    final summary = mapValue(data?['resumen']) ?? {};
    if (moduleKey == 'mesas') {
      return tablesContent(items.whereType<Map>().toList());
    }
    if (moduleKey == 'pedidos') {
      return ordersContent(items.whereType<Map>().toList());
    }
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      if (canManage &&
          moduleKey != 'inventario' &&
          moduleKey != 'pedidos' &&
          moduleKey != 'configuracion')
        Align(
            alignment: Alignment.centerRight,
            child: FilledButton.icon(
                onPressed: () => openManageForm(),
                icon: const Icon(Icons.add),
                label: const Text('Crear'))),
      if (canManage && moduleKey == 'configuracion')
        Align(
            alignment: Alignment.centerRight,
            child: FilledButton.icon(
                onPressed: () => openManageForm(),
                icon: const Icon(Icons.add_business),
                label: const Text('Agregar sucursal'))),
      if (canManage && moduleKey == 'inventario')
        Align(
            alignment: Alignment.centerRight,
            child: FilledButton.icon(
                onPressed: () => openManageForm(),
                icon: const Icon(Icons.swap_horiz),
                label: const Text('Movimiento'))),
      if (summary.isNotEmpty)
        Wrap(
            spacing: 10,
            runSpacing: 10,
            children: summary.entries
                .map((e) => Card(
                    child: Padding(
                        padding: const EdgeInsets.all(14),
                        child: Column(children: [
                          Text('${e.value}',
                              style: const TextStyle(
                                  fontSize: 22,
                                  fontWeight: FontWeight.bold,
                                  color: Color(0xffe4364f))),
                          Text(e.key)
                        ]))))
                .toList()),
      if (items.isEmpty && summary.isEmpty)
        Card(
            child: Padding(
                padding: const EdgeInsets.all(24),
                child: Column(children: [
                  Icon(widget.module.icon,
                      size: 52, color: const Color(0xffe4364f)),
                  const SizedBox(height: 12),
                  const Text('No hay registros para mostrar todavía.')
                ]))),
      ...items.whereType<Map>().map((item) {
        final row = Map<String, dynamic>.from(item);
        final title = row['nombre'] ??
            row['titulo'] ??
            row['fecha'] ??
            row['numero'] ??
            row['numero_pedido'] ??
            'Registro';
        final subtitle = row.entries
            .where((e) => e.key != 'nombre')
            .map((e) => '${e.key}: ${e.value}')
            .take(3)
            .join(' · ');
        final editable =
            canManage && !{'inventario', 'pedidos'}.contains(moduleKey);
        final activeToggle = editable && row.containsKey('activo');
        final apiModule =
            moduleKey == 'configuracion' ? 'sucursales' : moduleKey;
        return Card(
            child: ListTile(
          leading: Icon(widget.module.icon, color: const Color(0xffe4364f)),
          title: Text('$title'),
          subtitle: Text(subtitle),
          onTap: moduleKey == 'inventario'
              ? () => openManageForm(row: row)
              : (moduleKey == 'pedidos'
                  ? () => openManageForm(row: row)
                  : null),
          trailing: editable
              ? Row(mainAxisSize: MainAxisSize.min, children: [
                  IconButton(
                      tooltip: 'Editar',
                      onPressed: () => openManageForm(row: row),
                      icon: const Icon(Icons.edit_outlined)),
                  if (activeToggle)
                    TextButton.icon(
                        style: TextButton.styleFrom(
                            foregroundColor: const Color(0xffe4364f),
                            padding: const EdgeInsets.symmetric(horizontal: 8)),
                        label: Text(row['activo'] == 1 || row['activo'] == true
                            ? 'Eliminar'
                            : 'Reactivar'),
                        onPressed: () async {
                          final active =
                              row['activo'] == 1 || row['activo'] == true;
                          final confirmed = await showDialog<bool>(
                              context: context,
                              builder: (dialogContext) => AlertDialog(
                                    title: Text(active
                                        ? 'Eliminar registro'
                                        : 'Reactivar registro'),
                                    content: Text(active
                                        ? 'Se ocultará del catálogo y se conservará para los pedidos históricos.'
                                        : 'El registro volverá a estar disponible.'),
                                    actions: [
                                      TextButton(
                                          onPressed: () => Navigator.pop(
                                              dialogContext, false),
                                          child: const Text('Cancelar')),
                                      FilledButton(
                                          onPressed: () => Navigator.pop(
                                              dialogContext, true),
                                          child: Text(active
                                              ? 'Eliminar'
                                              : 'Reactivar')),
                                    ],
                                  ));
                          if (confirmed != true) return;
                          try {
                            final usesActiveField =
                                {'usuarios', 'roles', 'configuracion'}
                                    .contains(moduleKey);
                            await widget.api.post('gestion.php', {
                              'modulo': apiModule,
                              'accion': usesActiveField
                                  ? 'editar'
                                  : (active ? 'eliminar' : 'estado'),
                              'id': row['id'],
                              if (usesActiveField) 'activo': active ? 0 : 1,
                            });
                            await load();
                          } catch (e) {
                            if (mounted)
                              ScaffoldMessenger.of(context).showSnackBar(
                                  SnackBar(
                                      content: Text(e
                                          .toString()
                                          .replaceFirst('Exception: ', ''))));
                          }
                        },
                        icon: Icon(
                            row['activo'] == 1 || row['activo'] == true
                                ? Icons.delete_outline
                                : Icons.restore,
                            color: const Color(0xffe4364f),
                            size: 20)),
                ])
              : (moduleKey == 'pedidos' ? const Icon(Icons.edit_note) : null),
        ));
      }),
      if (moduleKey == 'materias_primas') rawMaterialMovementsContent(),
    ]);
  }

  String orderMoney(dynamic value) {
    final amount = (double.tryParse('$value') ?? 0).round().toString();
    return '\$${amount.replaceAllMapped(RegExp(r'\B(?=(\d{3})+(?!\d))'), (match) => '.')} COP';
  }

  String orderDate(dynamic value) {
    final parsed = DateTime.tryParse('${value ?? ''}');
    if (parsed == null) return '${value ?? ''}';
    final day = parsed.day.toString().padLeft(2, '0');
    final month = parsed.month.toString().padLeft(2, '0');
    final hour = parsed.hour.toString().padLeft(2, '0');
    final minute = parsed.minute.toString().padLeft(2, '0');
    return '$day/$month $hour:$minute';
  }

  Widget ordersContent(List<Map> orders) {
    if (orders.isEmpty) {
      return const Card(
          child: Padding(
              padding: EdgeInsets.all(24),
              child: Text('No hay pedidos para mostrar todavía.')));
    }
    return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: orders.map((raw) {
          final order = Map<String, dynamic>.from(raw);
          final customer = '${order['nombre_cliente'] ?? ''}'.trim();
          final delivery = '${order['tipo_entrega'] ?? ''}'.toLowerCase();
          final mode = '${order['modo_local'] ?? ''}'.toLowerCase();
          final tableNumber = '${order['mesa_numero'] ?? ''}'.trim();
          final modality = delivery == 'domicilio'
              ? 'Domicilio'
              : mode == 'para_llevar'
                  ? 'Para llevar'
                  : tableNumber.isNotEmpty
                      ? 'Mesa $tableNumber'
                      : 'Recogida';
          final payment = '${order['pago_confirmado']}' == '1' ||
              '${order['pago_confirmado']}'.toLowerCase() == 'true';
          return Card(
              margin: const EdgeInsets.only(bottom: 12),
              child: InkWell(
                  borderRadius: BorderRadius.circular(12),
                  onTap: () => _orderStatusForm(order),
                  child: Padding(
                      padding: const EdgeInsets.fromLTRB(14, 12, 8, 12),
                      child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Row(children: [
                              const Icon(Icons.receipt_long,
                                  color: Color(0xffe4364f)),
                              const SizedBox(width: 10),
                              Expanded(
                                  child: Text('${order['numero_pedido'] ?? ''}',
                                      style: const TextStyle(
                                          fontWeight: FontWeight.bold))),
                              Text(orderMoney(order['total']),
                                  style: const TextStyle(
                                      color: Color(0xffe4364f),
                                      fontWeight: FontWeight.bold)),
                            ]),
                            const SizedBox(height: 8),
                            Text(customer.isEmpty ? 'Venta local' : customer,
                                style: const TextStyle(
                                    fontWeight: FontWeight.w600)),
                            const SizedBox(height: 3),
                            Text('$modality · ${order['estado'] ?? ''}'),
                            const SizedBox(height: 3),
                            Row(children: [
                              Expanded(
                                  child: Text(
                                      orderDate(order['fecha_creacion']),
                                      style: const TextStyle(
                                          color: Colors.black54))),
                              Text(
                                  payment
                                      ? 'Pago confirmado'
                                      : 'Pago pendiente',
                                  style: TextStyle(
                                      color: payment
                                          ? Colors.green.shade700
                                          : Colors.orange.shade800,
                                      fontWeight: FontWeight.w600)),
                              const SizedBox(width: 4),
                              const Icon(Icons.chevron_right),
                            ]),
                          ]))));
        }).toList());
  }

  Future<void> setSalesPeriod(String period) async {
    final today = DateTime.now();
    final end = DateTime(today.year, today.month, today.day);
    final start = period == 'hoy'
        ? end
        : period == 'semana'
            ? end.subtract(Duration(days: end.weekday - 1))
            : DateTime(end.year, end.month, 1);
    setState(() {
      salesFrom = start;
      salesTo = end;
    });
    await load();
  }

  Widget salesContent() {
    final products =
        listValue(data?['productos_vendidos']).whereType<Map>().toList();
    final filters = mapValue(data?['filtros']) ?? {};
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      Card(
        child: Padding(
          padding: const EdgeInsets.all(14),
          child:
              Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            const Text('Filtros de ventas',
                style: TextStyle(fontWeight: FontWeight.bold, fontSize: 17)),
            const SizedBox(height: 10),
            Wrap(spacing: 8, runSpacing: 8, children: [
              OutlinedButton(
                  onPressed: () => setSalesPeriod('hoy'),
                  child: const Text('Hoy')),
              OutlinedButton(
                  onPressed: () => setSalesPeriod('semana'),
                  child: const Text('Esta semana')),
              OutlinedButton(
                  onPressed: () => setSalesPeriod('mes'),
                  child: const Text('Este mes')),
            ]),
            const SizedBox(height: 10),
            LayoutBuilder(builder: (context, constraints) {
              final narrow = constraints.maxWidth < 420;
              final fromButton = OutlinedButton.icon(
                onPressed: () async {
                  final picked = await showDatePicker(
                    context: context,
                    firstDate: DateTime(2020),
                    lastDate: DateTime.now(),
                    initialDate: salesFrom,
                  );
                  if (picked != null && mounted) {
                    setState(() => salesFrom = picked);
                    await load();
                  }
                },
                icon: const Icon(Icons.calendar_today_outlined, size: 18),
                label: Text('Desde ${_dateValue(salesFrom)}'),
              );
              final toButton = OutlinedButton.icon(
                onPressed: () async {
                  final picked = await showDatePicker(
                    context: context,
                    firstDate: DateTime(2020),
                    lastDate: DateTime.now(),
                    initialDate: salesTo,
                  );
                  if (picked != null && mounted) {
                    setState(() => salesTo = picked);
                    await load();
                  }
                },
                icon: const Icon(Icons.calendar_today_outlined, size: 18),
                label: Text('Hasta ${_dateValue(salesTo)}'),
              );
              final branch = salesBranches.isEmpty
                  ? const SizedBox.shrink()
                  : DropdownButtonFormField<int>(
                      initialValue: salesBranches.any((row) =>
                              int.tryParse('${row['id']}') == salesBranch)
                          ? salesBranch
                          : 0,
                      decoration: const InputDecoration(
                          labelText: 'Sucursal', border: OutlineInputBorder()),
                      items: [
                        const DropdownMenuItem(value: 0, child: Text('Todas')),
                        ...salesBranches.map((row) => DropdownMenuItem(
                            value: int.tryParse('${row['id']}') ?? 0,
                            child: Text('${row['nombre']}'))),
                      ],
                      onChanged: (value) async {
                        setState(() => salesBranch = value ?? 0);
                        await load();
                      },
                    );
              if (narrow) {
                return Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      fromButton,
                      toButton,
                      if (salesBranches.isNotEmpty) branch
                    ]);
              }
              return Row(children: [
                Expanded(child: fromButton),
                const SizedBox(width: 8),
                Expanded(child: toButton),
                if (salesBranches.isNotEmpty) ...[
                  const SizedBox(width: 8),
                  Expanded(child: branch),
                ],
              ]);
            }),
          ]),
        ),
      ),
      const SizedBox(height: 12),
      Card(
        color: const Color(0xffffedf0),
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Row(children: [
            const Icon(Icons.insights, color: Color(0xffe4364f), size: 30),
            const SizedBox(width: 12),
            Expanded(
                child: Text(
                    'Productos vendidos · ${filters['desde'] ?? ''} a ${filters['hasta'] ?? ''}',
                    style: const TextStyle(fontWeight: FontWeight.bold))),
          ]),
        ),
      ),
      const SizedBox(height: 12),
      if (products.isEmpty)
        const Card(
            child: Padding(
                padding: EdgeInsets.all(20),
                child: Text('No hay productos vendidos en este periodo.'))),
      ...products.map((raw) {
        final product = Map<String, dynamic>.from(raw);
        return Card(
          child: ListTile(
            leading: const CircleAvatar(
                backgroundColor: Color(0xffffdce2),
                child: Icon(Icons.icecream, color: Color(0xffe4364f))),
            title: Text('${product['nombre_producto'] ?? 'Producto'}',
                style: const TextStyle(fontWeight: FontWeight.bold)),
            subtitle:
                Text('${product['cantidad_vendida'] ?? 0} unidades vendidas'),
            trailing: Text('${product['ingresos'] ?? 0} COP',
                style: const TextStyle(
                    fontWeight: FontWeight.bold, color: Color(0xffe4364f))),
          ),
        );
      }),
    ]);
  }

  Widget rawMaterialMovementsContent() {
    final movements = listValue(data?['movimientos']).whereType<Map>().toList();
    return Card(
        margin: const EdgeInsets.only(top: 16),
        child: Padding(
            padding: const EdgeInsets.all(14),
            child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  const Text('Últimos movimientos manuales',
                      style:
                          TextStyle(fontSize: 18, fontWeight: FontWeight.bold)),
                  const SizedBox(height: 8),
                  if (movements.isEmpty)
                    const Text(
                        'Todavía no hay entradas o desperdicios registrados.'),
                  ...movements.map((raw) {
                    final row = Map<String, dynamic>.from(raw);
                    final isEntry = '${row['tipo']}' == 'entrada';
                    return ListTile(
                        contentPadding: EdgeInsets.zero,
                        leading: Icon(
                            isEntry ? Icons.add_circle : Icons.delete_outline,
                            color: isEntry ? Colors.green : Colors.orange),
                        title: Text(
                            '${row['materia_prima'] ?? ''} · ${row['cantidad_gramos'] ?? 0} g'),
                        subtitle: Text(
                            '${isEntry ? 'Entrada' : 'Desperdicio'} · ${row['usuario_nombre'] ?? 'Sistema'} · ${row['motivo'] ?? ''}'),
                        trailing: IconButton(
                            tooltip: 'Corregir',
                            onPressed: () => openManageForm(
                                row: row, action: 'editar_movimiento'),
                            icon: const Icon(Icons.edit_outlined)));
                  }),
                ])));
  }

  Widget posContent() {
    final tables = listValue(data?['items']).whereType<Map>().toList();
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      const Text('Registrar venta local',
          style: TextStyle(fontSize: 22, fontWeight: FontWeight.bold)),
      const SizedBox(height: 4),
      const Text('Elige cómo vas a registrar la compra',
          style: TextStyle(color: Colors.black54)),
      const SizedBox(height: 12),
      LayoutBuilder(builder: (context, constraints) {
        final cards = [
          _posModeCard(
            icon: Icons.bolt,
            title: 'Venta local',
            subtitle: 'Mesa o mostrador · entrega inmediata',
            onTap: () => _showQuickSaleDestination(tables),
          ),
          _posModeCard(
            icon: Icons.shopping_bag_outlined,
            title: 'Para llevar',
            subtitle: 'Preparar y entregar',
            onTap: () => Navigator.push(
                context,
                MaterialPageRoute(
                    builder: (_) => OrderScreen(
                        api: widget.api,
                        mesaId: 0,
                        mesaNumero: 0,
                        localMode: 'para_llevar'))).then((_) => load()),
          ),
        ];
        if (constraints.maxWidth < 420) {
          return Column(children: [
            cards[0],
            const SizedBox(height: 10),
            cards[1],
          ]);
        }
        return Row(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          Expanded(child: cards[0]),
          const SizedBox(width: 12),
          Expanded(child: cards[1]),
        ]);
      }),
      const SizedBox(height: 20),
      const Text('Mesas',
          style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold)),
      const SizedBox(height: 8),
      ...tables.map((raw) {
        final table = Map<String, dynamic>.from(raw);
        final id = int.tryParse('${table['id']}') ?? 0;
        final number = int.tryParse('${table['numero']}') ?? id;
        final state = '${table['estado'] ?? 'libre'}';
        return Card(
          child: InkWell(
            borderRadius: BorderRadius.circular(12),
            onTap: () => Navigator.push(
                context,
                MaterialPageRoute(
                    builder: (_) => OrderScreen(
                        api: widget.api,
                        mesaId: id,
                        mesaNumero: number))).then((_) => load()),
            child: ListTile(
              leading: const Icon(Icons.point_of_sale,
                  color: Color(0xffe4364f), size: 34),
              title: Text('Mesa $number',
                  style: const TextStyle(fontWeight: FontWeight.bold)),
              subtitle: Text('Estado: $state · Toca para tomar pedido'),
              trailing: state == 'ocupada'
                  ? IconButton(
                      tooltip: 'Cerrar mesa',
                      icon:
                          const Icon(Icons.task_alt, color: Color(0xffe4364f)),
                      onPressed: () => closeTable(id),
                    )
                  : const Icon(Icons.chevron_right),
            ),
          ),
        );
      }),
    ]);
  }

  Widget tablesContent(List<Map> tables) {
    if (tables.isEmpty) {
      return const Card(
          child: Padding(
              padding: EdgeInsets.all(24),
              child: Text('No hay mesas activas para mostrar.')));
    }
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      const Text('Selecciona una mesa',
          style: TextStyle(fontSize: 20, fontWeight: FontWeight.bold)),
      const SizedBox(height: 6),
      const Text('Toca una mesa para tomar el pedido.',
          style: TextStyle(color: Colors.black54)),
      const SizedBox(height: 12),
      ...tables.map((raw) {
        final table = Map<String, dynamic>.from(raw);
        final id = int.tryParse('${table['id']}') ?? 0;
        final number = int.tryParse('${table['numero']}') ?? id;
        final state = '${table['estado'] ?? 'libre'}';
        return Card(
          child: InkWell(
            borderRadius: BorderRadius.circular(12),
            onTap: id <= 0
                ? null
                : () => Navigator.push(
                    context,
                    MaterialPageRoute(
                        builder: (_) => OrderScreen(
                            api: widget.api,
                            mesaId: id,
                            mesaNumero: number,
                            localMode: 'venta_rapida'))).then((_) => load()),
            child: ListTile(
              leading: const Icon(Icons.table_restaurant,
                  color: Color(0xffe4364f), size: 32),
              title: Text('Mesa $number',
                  style: const TextStyle(fontWeight: FontWeight.bold)),
              subtitle: Text(state == 'ocupada'
                  ? 'Ocupada · toca para agregar pedido'
                  : 'Libre · toca para tomar pedido'),
              trailing: state == 'ocupada'
                  ? IconButton(
                      tooltip: 'Cerrar mesa',
                      icon:
                          const Icon(Icons.task_alt, color: Color(0xffe4364f)),
                      onPressed: () => closeTable(id),
                    )
                  : const Icon(Icons.chevron_right),
            ),
          ),
        );
      }),
    ]);
  }

  Widget _posModeCard(
      {required IconData icon,
      required String title,
      required String subtitle,
      required VoidCallback onTap}) {
    return Card(
      color: const Color(0xffffedf0),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(12),
        child: Padding(
          padding: const EdgeInsets.all(16),
          child:
              Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            CircleAvatar(
              backgroundColor: const Color(0xffffd8df),
              foregroundColor: const Color(0xffe4364f),
              child: Icon(icon),
            ),
            const SizedBox(height: 12),
            Text(title,
                style:
                    const TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
            const SizedBox(height: 4),
            Text(subtitle,
                style: const TextStyle(color: Colors.black54, fontSize: 12)),
          ]),
        ),
      ),
    );
  }

  Future<void> _showQuickSaleDestination(List<Map> tables) async {
    final choice = await showModalBottomSheet<String>(
      context: context,
      builder: (sheetContext) => SafeArea(
        child: ListView(
          shrinkWrap: true,
          padding: const EdgeInsets.all(16),
          children: [
            const Text('¿Dónde se entrega?',
                style: TextStyle(fontSize: 20, fontWeight: FontWeight.bold)),
            const SizedBox(height: 8),
            ListTile(
              minVerticalPadding: 14,
              leading: const Icon(Icons.storefront, color: Color(0xffe4364f)),
              title: const Text('Mostrador'),
              subtitle: const Text('Venta rápida sin mesa'),
              onTap: () => Navigator.pop(sheetContext, 'counter'),
            ),
            ...tables.map((raw) => ListTile(
                  minVerticalPadding: 12,
                  leading: const Icon(Icons.table_restaurant,
                      color: Color(0xffe4364f)),
                  title: Text('Mesa ${raw['numero']}'),
                  subtitle: Text('Estado: ${raw['estado'] ?? 'libre'}'),
                  onTap: () => Navigator.pop(
                      sheetContext, '${raw['id']}:${raw['numero']}'),
                )),
          ],
        ),
      ),
    );
    if (!mounted || choice == null) return;
    if (choice == 'counter') {
      await Navigator.push(
          context,
          MaterialPageRoute(
              builder: (_) => OrderScreen(
                  api: widget.api,
                  mesaId: 0,
                  mesaNumero: 0,
                  localMode: 'venta_rapida')));
    } else {
      final parts = choice.split(':');
      await Navigator.push(
          context,
          MaterialPageRoute(
              builder: (_) => OrderScreen(
                  api: widget.api,
                  mesaId: int.parse(parts[0]),
                  mesaNumero: int.parse(parts[1]),
                  localMode: 'venta_rapida')));
    }
    if (mounted) load();
  }

  Widget profileContent() {
    final profile = mapValue(data?['usuario']) ?? {};
    final name = '${profile['nombre'] ?? profileName.text}'.trim();
    final email = '${profile['email'] ?? profileEmail.text}'.trim();
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      Card(
        color: const Color(0xffffedf0),
        child: Padding(
          padding: const EdgeInsets.all(20),
          child: Row(children: [
            CircleAvatar(
              radius: 32,
              backgroundColor: const Color(0xffe4364f),
              child: Text(
                name.isEmpty ? '?' : name.substring(0, 1).toUpperCase(),
                style: const TextStyle(
                    color: Colors.white,
                    fontSize: 26,
                    fontWeight: FontWeight.bold),
              ),
            ),
            const SizedBox(width: 16),
            Expanded(
              child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(name.isEmpty ? 'Mi cuenta' : name,
                        style: const TextStyle(
                            fontSize: 22, fontWeight: FontWeight.bold)),
                    const SizedBox(height: 4),
                    Text(email.isEmpty ? 'Cliente Post Stick' : email,
                        style: TextStyle(color: Colors.grey.shade700)),
                    const SizedBox(height: 8),
                    const Text('Mantén tus datos listos para tus pedidos.',
                        style: TextStyle(fontSize: 12)),
                  ]),
            ),
          ]),
        ),
      ),
      const SizedBox(height: 14),
      Card(
        child: Padding(
          padding: const EdgeInsets.all(18),
          child:
              Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            const Text('Datos personales',
                style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold)),
            const SizedBox(height: 14),
            TextField(
              controller: profileName,
              textCapitalization: TextCapitalization.words,
              decoration: const InputDecoration(
                  labelText: 'Nombre completo',
                  prefixIcon: Icon(Icons.person_outline)),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: profileEmail,
              decoration: const InputDecoration(
                  labelText: 'Correo electrónico',
                  prefixIcon: Icon(Icons.email_outlined),
                  helperText: 'Debe ser único y se usará para iniciar sesión.'),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: profilePhone,
              keyboardType: TextInputType.phone,
              decoration: const InputDecoration(
                  labelText: 'Teléfono',
                  prefixIcon: Icon(Icons.phone_outlined)),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: profileAddress,
              maxLines: 2,
              textCapitalization: TextCapitalization.sentences,
              decoration: const InputDecoration(
                  labelText: 'Dirección de entrega',
                  prefixIcon: Icon(Icons.location_on_outlined)),
            ),
            const SizedBox(height: 22),
            const Text('Cambiar contraseña',
                style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold)),
            const SizedBox(height: 6),
            Text('Déjalos vacíos si no deseas cambiarla.',
                style: TextStyle(color: Colors.grey.shade700, fontSize: 12)),
            const SizedBox(height: 12),
            TextField(
              controller: profileCurrentPassword,
              obscureText: true,
              decoration: const InputDecoration(
                  labelText: 'Contraseña actual',
                  prefixIcon: Icon(Icons.lock_outline)),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: profileNewPassword,
              obscureText: true,
              decoration: const InputDecoration(
                  labelText: 'Nueva contraseña',
                  helperText: 'Mínimo 8 caracteres',
                  prefixIcon: Icon(Icons.lock_reset_outlined)),
            ),
            const SizedBox(height: 18),
            FilledButton.icon(
              onPressed: profileSaving ? null : saveProfile,
              icon: profileSaving
                  ? const SizedBox(
                      width: 18,
                      height: 18,
                      child: CircularProgressIndicator(
                          strokeWidth: 2, color: Colors.white))
                  : const Icon(Icons.save_outlined),
              label: Text(profileSaving ? 'Guardando...' : 'Guardar cambios'),
            ),
          ]),
        ),
      ),
    ]);
  }

  Future<void> saveProfile() async {
    FocusScope.of(context).unfocus();
    if (profileName.text.trim().isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Escribe tu nombre completo.')));
      return;
    }
    setState(() => profileSaving = true);
    try {
      final result = await widget.api.post('me.php', {
        'nombre': profileName.text.trim(),
        'email': profileEmail.text.trim(),
        'telefono': profilePhone.text.trim(),
        'direccion': profileAddress.text.trim(),
        'password_actual': profileCurrentPassword.text,
        'password_nueva': profileNewPassword.text,
      });
      profileInitialized = false;
      profileCurrentPassword.clear();
      profileNewPassword.clear();
      if (mounted) {
        setState(() => data = result);
        ScaffoldMessenger.of(context).showSnackBar(
            const SnackBar(content: Text('Perfil actualizado correctamente.')));
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(
            content: Text(e.toString().replaceFirst('Exception: ', ''))));
      }
    } finally {
      if (mounted) setState(() => profileSaving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final products = listValue(data?['productos']);
    final orders = listValue(data?['pedidos']);
    final card = mapValue(data?['tarjeta']);
    final rewards = listValue(data?['premios']);
    return Scaffold(
        appBar: AppBar(title: Text(widget.module.name)),
        body: RefreshIndicator(
            onRefresh: load,
            child: ListView(padding: const EdgeInsets.all(20), children: [
              if (error != null)
                Card(
                  color: const Color(0xffffe5e8),
                  child: Padding(
                    padding: const EdgeInsets.all(14),
                    child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(error!,
                              style: const TextStyle(color: Colors.red)),
                          const SizedBox(height: 8),
                          OutlinedButton.icon(
                              onPressed: load,
                              icon: const Icon(Icons.refresh),
                              label: const Text('Reintentar')),
                        ]),
                  ),
                ),
              if (isGeneric &&
                  widget.module.endpoint == 'modulos.php?modulo=pos')
                posContent(),
              if (isGeneric &&
                  widget.module.endpoint == 'modulos.php?modulo=ventas')
                salesContent(),
              if (isGeneric &&
                  widget.module.endpoint != 'modulos.php?modulo=pos' &&
                  widget.module.endpoint != 'modulos.php?modulo=personalizar' &&
                  widget.module.endpoint != 'modulos.php?modulo=ventas')
                genericContent(),
              if (widget.module.endpoint == 'modulos.php?modulo=personalizar')
                customerProductsContent(),
              if (widget.module.endpoint == 'carrito.php') cartContent(),
              if (widget.module.endpoint == 'pedidos_online.php')
                ...listValue(data?['pedidos']).whereType<Map>().map((raw) {
                  final order = Map<String, dynamic>.from(raw);
                  final canCancel = order['estado'] == 'Pendiente' ||
                      order['estado'] == 'Confirmado';
                  return Card(
                      child: Padding(
                          padding: const EdgeInsets.all(12),
                          child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                ListTile(
                                    contentPadding: EdgeInsets.zero,
                                    leading: const Icon(Icons.delivery_dining,
                                        color: Color(0xffe4364f)),
                                    title:
                                        Text('${order['numero_pedido'] ?? ''}'),
                                    subtitle: Text(
                                        '${order['tipo_entrega'] ?? ''} · ${order['estado'] ?? ''}'),
                                    trailing: canCancel
                                        ? PopupMenuButton<String>(
                                            onSelected: (value) {
                                              if (value == 'cancelar')
                                                cancelOnlineOrder(order);
                                            },
                                            itemBuilder: (_) => const [
                                                  PopupMenuItem(
                                                      value: 'cancelar',
                                                      child: Text(
                                                          'Cancelar pedido'))
                                                ])
                                        : Text('${order['total'] ?? ''} COP')),
                                ...listValue(order['reemplazos'])
                                    .whereType<Map>()
                                    .map((raw) {
                                  final replacement =
                                      Map<String, dynamic>.from(raw);
                                  final pending =
                                      replacement['estado'] == 'pendiente';
                                  return Container(
                                      margin: const EdgeInsets.only(top: 4),
                                      padding: const EdgeInsets.all(10),
                                      decoration: BoxDecoration(
                                          color: const Color(0xfffff4dc),
                                          borderRadius:
                                              BorderRadius.circular(10)),
                                      child: Column(
                                          crossAxisAlignment:
                                              CrossAxisAlignment.start,
                                          children: [
                                            Text(
                                                'Reemplazo: ${replacement['producto_original']} → ${replacement['producto_nuevo']}',
                                                style: const TextStyle(
                                                    fontWeight:
                                                        FontWeight.bold)),
                                            Text(
                                                'Diferencia: ${replacement['diferencia_total']} COP'),
                                            if (pending)
                                              Row(
                                                  mainAxisAlignment:
                                                      MainAxisAlignment.end,
                                                  children: [
                                                    TextButton(
                                                        onPressed: () =>
                                                            respondReplacement(
                                                                replacement,
                                                                false),
                                                        child: const Text(
                                                            'Rechazar')),
                                                    FilledButton(
                                                        onPressed: () =>
                                                            respondReplacement(
                                                                replacement,
                                                                true),
                                                        child: const Text(
                                                            'Aceptar'))
                                                  ])
                                            else
                                              Text(
                                                  'Estado: ${replacement['estado']}')
                                          ]));
                                }),
                                OutlinedButton.icon(
                                    onPressed: () => showOrderInvoice(order),
                                    icon: const Icon(Icons.receipt_long),
                                    label: const Text(
                                        'Ver factura y seguimiento')),
                              ])));
                }),
              if (widget.module.endpoint == 'tarjeta.php' &&
                  data?['items'] is List)
                staffCardsContent(),
              if (widget.module.endpoint == 'me.php') profileContent(),
              if (!isGeneric && widget.module.endpoint == 'productos.php')
                GridView.builder(
                  shrinkWrap: true,
                  physics: const NeverScrollableScrollPhysics(),
                  itemCount: products.length,
                  gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
                    crossAxisCount: 2,
                    crossAxisSpacing: 12,
                    mainAxisSpacing: 12,
                    // La imagen cuadrada más el nombre, tamaño y precio
                    // necesitan un poco más de alto para evitar overflow.
                    childAspectRatio: .62,
                  ),
                  itemBuilder: (_, index) =>
                      productCard(mapValue(products[index]) ?? {}),
                ),
              if (!isGeneric && widget.module.endpoint == 'pedidos.php')
                ...orders.whereType<Map>().map((o) => Card(
                    child: ListTile(
                        leading: const Icon(Icons.receipt_long),
                        title: Text('#${o['numero_pedido']}'),
                        subtitle: Text('${o['estado']}'),
                        trailing: Text('${o['total']}')))),
              if (!isGeneric &&
                  widget.module.endpoint == 'tarjeta.php' &&
                  card != null) ...[
                Card(
                    color: Theme.of(context).colorScheme.primary,
                    child: Padding(
                        padding: const EdgeInsets.all(22),
                        child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              const Text('MI TARJETA',
                                  style: TextStyle(color: Colors.white70)),
                              Text('#${card['codigo']}',
                                  style: const TextStyle(
                                      color: Colors.white,
                                      fontSize: 28,
                                      fontWeight: FontWeight.bold)),
                              Text('${card['sellos']}/10 sellos',
                                  style: const TextStyle(
                                      color: Colors.white, fontSize: 20)),
                              const SizedBox(height: 16),
                              Wrap(
                                  spacing: 8,
                                  children: List.generate(10, (i) {
                                    final stamps =
                                        int.tryParse('${card['sellos']}') ?? 0;
                                    return CircleAvatar(
                                        backgroundColor: i < stamps
                                            ? Colors.white
                                            : Colors.white24,
                                        child: Icon(Icons.stars,
                                            color: i < stamps
                                                ? const Color(0xffe4364f)
                                                : Colors.white));
                                  }))
                            ]))),
                const SizedBox(height: 16),
                ...rewards.whereType<Map>().map((r) => Card(
                    child: ListTile(
                        title: Text(r['tipo'] == 'gratis'
                            ? 'Fress Mini gratis'
                            : '${r['porcentaje']}% de descuento'),
                        subtitle: Text('Código: ${r['codigo']}'),
                        trailing: IconButton(
                            icon: const Icon(Icons.copy),
                            onPressed: () => Clipboard.setData(
                                ClipboardData(text: '${r['codigo']}')))))),
              ],
              if (!isGeneric &&
                  widget.module.endpoint == 'tarjeta.php' &&
                  data?['items'] == null &&
                  card == null &&
                  error == null)
                const Card(
                    child: Padding(
                        padding: EdgeInsets.all(20),
                        child:
                            Text('Todavía no tienes una tarjeta de sellos.'))),
            ])));
  }

  @override
  void dispose() {
    refreshTimer?.cancel();
    cardSearch.dispose();
    profileName.dispose();
    profileEmail.dispose();
    profilePhone.dispose();
    profileAddress.dispose();
    profileCurrentPassword.dispose();
    profileNewPassword.dispose();
    super.dispose();
  }
}

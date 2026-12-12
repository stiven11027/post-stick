import 'package:flutter/material.dart';
import '../services/api_service.dart';

class OrderScreen extends StatefulWidget {
  final ApiService api;
  final int mesaId;
  final int mesaNumero;
  final bool customerMode;
  final String localMode;
  final int? initialProductId;
  const OrderScreen(
      {super.key,
      required this.api,
      required this.mesaId,
      required this.mesaNumero,
      this.customerMode = false,
      this.localMode = 'venta_rapida',
      this.initialProductId});

  @override
  State<OrderScreen> createState() => _OrderScreenState();
}

class _ConfiguredLine {
  final int productId;
  final String label;
  final Map<String, dynamic> options;

  const _ConfiguredLine({
    required this.productId,
    required this.label,
    required this.options,
  });

  Map<String, dynamic> toItem() => {
        'producto_id': productId,
        'cantidad': 1,
        ...options,
      };
}

class _OrderScreenState extends State<OrderScreen> {
  List<dynamic> products = [];
  Map<String, dynamic> catalog = {};
  final configuredLines = <_ConfiguredLine>[];
  String paymentMethod = 'efectivo';
  bool loading = true;
  bool saving = false;
  bool showOptionalDetails = false;
  String? error;
  final nameController = TextEditingController();
  final phoneController = TextEditingController();
  final cardSearchController = TextEditingController();

  String formatCop(dynamic value) {
    final amount = (double.tryParse('$value') ?? 0).round().toString();
    final grouped = amount.replaceAllMapped(
        RegExp(r'\B(?=(\d{3})+(?!\d))'), (match) => '.');
    return '\$$grouped COP';
  }

  @override
  void initState() {
    super.initState();
    loadProducts();
  }

  Future<void> loadProducts() async {
    try {
      final results = await Future.wait([
        widget.api.get('productos.php'),
        widget.api.get('catalogo_pos.php'),
      ]);
      if (mounted) {
        setState(() {
          final available = results[0]['productos'] is List
              ? List<dynamic>.from(results[0]['productos'])
              : <dynamic>[];
          products = widget.initialProductId == null
              ? available
              : available
                  .where((item) =>
                      item is Map &&
                      int.tryParse('${item['id']}') == widget.initialProductId)
                  .toList();
          catalog = results[1];
          loading = false;
        });
      }
      if (widget.customerMode &&
          widget.initialProductId != null &&
          mounted &&
          products.any((item) =>
              item is Map &&
              (int.tryParse('${item['stock_disponible'] ?? 0}') ?? 0) > 0)) {
        final selected = products
            .whereType<Map>()
            .where((item) =>
                int.tryParse('${item['id']}') == widget.initialProductId)
            .toList();
        if (selected.isNotEmpty)
          await customizeProduct(Map<String, dynamic>.from(selected.first));
      }
    } catch (e) {
      if (mounted)
        setState(() {
          error = e.toString();
          loading = false;
        });
    }
  }

  Future<void> customizeProduct(Map<String, dynamic> product) async {
    final id = int.tryParse('${product['id']}') ?? 0;
    final sauces = <int>[];
    final classic = <int>[];
    final special = <int>[];
    final extras = <int>[];
    int? variantId;
    final variants =
        (catalog['variantes'] is List ? catalog['variantes'] as List : const [])
            .whereType<Map>()
            .where((row) => '${row['producto_id']}' == '$id')
            .toList();
    final sauceRows =
        (catalog['salsas'] is List ? catalog['salsas'] as List : const [])
            .whereType<Map>()
            .toList();
    final toppingRows =
        (catalog['toppings'] is List ? catalog['toppings'] as List : const [])
            .whereType<Map>()
            .toList();
    final classicRows = toppingRows
        .where((row) => '${row['tipo']}'.toLowerCase() == 'clasico')
        .toList();
    final specialRows = toppingRows
        .where((row) => '${row['tipo']}'.toLowerCase() == 'especial')
        .toList();
    final extraRows =
        (catalog['adiciones'] is List ? catalog['adiciones'] as List : const [])
            .whereType<Map>()
            .toList();
    final maxSauces = int.tryParse('${product['max_salsas']}') ?? 0;
    final maxClassic = int.tryParse('${product['max_toppings_clasicos']}') ?? 0;
    final maxSpecial =
        int.tryParse('${product['max_toppings_especiales']}') ?? 0;

    final saved = await showDialog<bool>(
        context: context,
        builder: (dialogContext) =>
            StatefulBuilder(builder: (context, setDialogState) {
              Widget section(
                      String title, List<Map> rows, List<int> selected, int max,
                      {bool freeAdditions = false}) =>
                  Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Padding(
                          padding: const EdgeInsets.only(top: 10, bottom: 4),
                          child: Text(
                              '$title${freeAdditions ? ' (opcional)' : ' (máx. $max)'}',
                              style: const TextStyle(
                                  fontWeight: FontWeight.bold))),
                      ...rows.map((row) {
                        final itemId = int.tryParse('${row['id']}') ?? 0;
                        final checked = selected.contains(itemId);
                        final price = row['precio'] == null
                            ? ''
                            : ' · +${row['precio']} COP';
                        return CheckboxListTile(
                          dense: true,
                          contentPadding: EdgeInsets.zero,
                          title: Text('${row['nombre'] ?? ''}$price'),
                          value: checked,
                          onChanged:
                              checked || freeAdditions || selected.length < max
                                  ? (value) => setDialogState(() {
                                        value == true
                                            ? selected.add(itemId)
                                            : selected.remove(itemId);
                                      })
                                  : null,
                        );
                      }),
                    ],
                  );

              return AlertDialog(
                title:
                    Text('${product['nombre']} · ${product['tamano'] ?? ''}'),
                content: SizedBox(
                    width: 460,
                    height: 520,
                    child: ListView(children: [
                      if (variants.isNotEmpty)
                        DropdownButtonFormField<int?>(
                          initialValue: variants.any((row) =>
                                  int.tryParse('${row['id']}') == variantId)
                              ? variantId
                              : null,
                          decoration: const InputDecoration(
                              labelText: 'Tamaño o variante'),
                          items: [
                            const DropdownMenuItem<int?>(
                                value: null, child: Text('Normal')),
                            ...variants.map((row) => DropdownMenuItem<int?>(
                                value: int.tryParse('${row['id']}'),
                                child: Text(
                                    '${row['nombre']} (+${row['precio_adicional']})')))
                          ],
                          onChanged: (value) =>
                              setDialogState(() => variantId = value),
                        ),
                      section('Salsas', sauceRows, sauces, maxSauces),
                      section('Toppings clásicos', classicRows, classic,
                          maxClassic),
                      section('Toppings especiales', specialRows, special,
                          maxSpecial),
                      section('Adiciones', extraRows, extras, extraRows.length,
                          freeAdditions: true),
                    ])),
                actions: [
                  TextButton(
                      onPressed: () => Navigator.pop(dialogContext, false),
                      child: const Text('Cancelar')),
                  FilledButton(
                      onPressed: () => Navigator.pop(dialogContext, true),
                      child: const Text('Guardar')),
                ],
              );
            }));
    if (saved == true && mounted) {
      setState(() => configuredLines.add(_ConfiguredLine(
            productId: id,
            label: '${product['nombre']} · ${product['tamano'] ?? ''}',
            options: {
              'salsas': sauces,
              'toppings_clasicos': classic,
              'toppings_especiales': special,
              'adiciones': extras,
              'variante_id': variantId,
            },
          )));
    }
  }

  String imageUrl(dynamic value) {
    final image = '${value ?? ''}'.trim();
    if (image.isEmpty)
      return 'http://localhost/post-stick/assets/img/hero_fresas_crema.jpg';
    return image.startsWith('http')
        ? image
        : 'http://localhost/post-stick/${image.startsWith('/') ? image.substring(1) : image}';
  }

  Future<void> saveOrder() async {
    final items = configuredLines.map((line) => line.toItem()).toList();
    if (items.isEmpty) {
      setState(() => error = 'Selecciona al menos un producto.');
      return;
    }
    final unavailable = items.any((item) {
      final id = int.tryParse('${item['producto_id']}');
      final product = products.whereType<Map>().firstWhere(
            (row) => int.tryParse('${row['id']}') == id,
            orElse: () => <String, dynamic>{},
          );
      return (int.tryParse('${product['stock_disponible'] ?? 0}') ?? 0) <= 0;
    });
    if (unavailable) {
      setState(
          () => error = 'Uno de los productos seleccionados está agotado.');
      return;
    }
    setState(() {
      saving = true;
      error = null;
    });
    try {
      if (widget.customerMode) {
        for (final item in items) {
          await widget.api.post('carrito.php', {
            'accion': 'agregar',
            ...item,
          });
        }
        if (!mounted) return;
        ScaffoldMessenger.of(context).showSnackBar(
            const SnackBar(content: Text('Producto agregado al carrito.')));
        Navigator.pop(context, true);
        return;
      }
      final result = await widget.api.post('pedidos.php', {
        'mesa_id': widget.mesaId,
        'modo_local': widget.localMode,
        'nombre_cliente': nameController.text.trim(),
        'telefono': phoneController.text.trim(),
        'tarjeta_busqueda': cardSearchController.text.trim(),
        'metodo_pago': paymentMethod,
        'items': items,
      });
      if (!mounted) return;
      await showDialog<void>(
          context: context,
          builder: (_) => AlertDialog(
                  title: const Text('Pedido registrado'),
                  content: Text(widget.mesaNumero > 0
                      ? 'Pedido tomado: ${result['numero_pedido']}\nEl pago se registra después en el módulo Pedidos.'
                      : 'Número: ${result['numero_pedido']}'),
                  actions: [
                    TextButton(
                        onPressed: () => Navigator.pop(context),
                        child: const Text('Aceptar'))
                  ]));
      if (mounted) Navigator.pop(context, true);
    } catch (e) {
      if (mounted)
        setState(() => error = e.toString().replaceFirst('Exception: ', ''));
    } finally {
      if (mounted) setState(() => saving = false);
    }
  }

  @override
  void dispose() {
    nameController.dispose();
    phoneController.dispose();
    cardSearchController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
          title: Text(widget.customerMode
              ? 'Personaliza tu Post Stick'
              : widget.localMode == 'para_llevar'
                  ? 'Pedido para llevar'
                  : widget.mesaNumero > 0
                      ? 'Venta directa · Mesa ${widget.mesaNumero}'
                      : 'Venta rápida · Mostrador')),
      body: loading
          ? const Center(child: CircularProgressIndicator())
          : ListView(padding: const EdgeInsets.all(16), children: [
              if (error != null)
                Card(
                    color: const Color(0xffffe5e8),
                    child: Padding(
                        padding: const EdgeInsets.all(12),
                        child: Text(error!,
                            style: const TextStyle(color: Colors.red)))),
              Text(
                  widget.customerMode
                      ? 'Elige y personaliza tus productos'
                      : 'Elige los productos',
                  style: const TextStyle(
                      fontSize: 20, fontWeight: FontWeight.bold)),
              if (!widget.customerMode) ...[
                const SizedBox(height: 12),
                if (widget.localMode == 'para_llevar' ||
                    showOptionalDetails) ...[
                  TextField(
                    controller: nameController,
                    textCapitalization: TextCapitalization.words,
                    decoration: InputDecoration(
                      labelText: widget.localMode == 'para_llevar'
                          ? 'Nombre del cliente *'
                          : 'Nombre del cliente (opcional)',
                      prefixIcon: const Icon(Icons.person_outline),
                    ),
                  ),
                  const SizedBox(height: 10),
                  TextField(
                    controller: phoneController,
                    keyboardType: TextInputType.phone,
                    decoration: const InputDecoration(
                      labelText: 'Teléfono (opcional)',
                      prefixIcon: Icon(Icons.phone_outlined),
                    ),
                  ),
                  const SizedBox(height: 10),
                  TextField(
                    controller: cardSearchController,
                    textInputAction: TextInputAction.next,
                    decoration: const InputDecoration(
                      labelText:
                          'Tarjeta de sellos (nombre o código, opcional)',
                      hintText: 'Ej. 0006 o nombre del cliente',
                      prefixIcon: Icon(Icons.card_membership_outlined),
                    ),
                  ),
                  const SizedBox(height: 10),
                ] else
                  Align(
                    alignment: Alignment.centerLeft,
                    child: TextButton.icon(
                      onPressed: () =>
                          setState(() => showOptionalDetails = true),
                      icon: const Icon(Icons.person_add_alt_1),
                      label: const Text('Agregar cliente o tarjeta (opcional)'),
                    ),
                  ),
                if (widget.mesaNumero == 0)
                  DropdownButtonFormField<String>(
                    initialValue: paymentMethod,
                    decoration: const InputDecoration(
                      labelText: 'Método de pago',
                      prefixIcon: Icon(Icons.payments_outlined),
                    ),
                    items: const [
                      DropdownMenuItem(
                          value: 'efectivo', child: Text('Efectivo')),
                      DropdownMenuItem(
                          value: 'tarjeta', child: Text('Tarjeta')),
                      DropdownMenuItem(
                          value: 'nequi', child: Text('Nequi / Daviplata')),
                    ],
                    onChanged: (value) =>
                        setState(() => paymentMethod = value ?? 'efectivo'),
                  ),
              ],
              const SizedBox(height: 12),
              GridView.builder(
                shrinkWrap: true,
                physics: const NeverScrollableScrollPhysics(),
                itemCount: products.length,
                // La tarjeta contiene imagen, precio, disponibilidad y
                // personalización. Una altura explícita evita que
                // el contenido se corte en pantallas estrechas.
                gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
                    crossAxisCount: 2,
                    crossAxisSpacing: 12,
                    mainAxisSpacing: 12,
                    mainAxisExtent: 340),
                itemBuilder: (_, index) {
                  final product = products[index] is Map
                      ? Map<String, dynamic>.from(products[index])
                      : <String, dynamic>{};
                  final available =
                      int.tryParse('${product['stock_disponible'] ?? 0}') ?? 0;
                  return Card(
                      clipBehavior: Clip.antiAlias,
                      child: InkWell(
                          onTap: available > 0
                              ? () => customizeProduct(product)
                              : null,
                          child: Column(
                              crossAxisAlignment: CrossAxisAlignment.stretch,
                              children: [
                                AspectRatio(
                                    aspectRatio: 1,
                                    child: Image.network(
                                        imageUrl(product['imagen']),
                                        fit: BoxFit.cover,
                                        errorBuilder: (_, __, ___) =>
                                            const Icon(Icons.icecream,
                                                size: 50,
                                                color: Color(0xffe4364f)))),
                                Padding(
                                    padding: const EdgeInsets.all(9),
                                    child: Column(
                                        crossAxisAlignment:
                                            CrossAxisAlignment.start,
                                        children: [
                                          Text('${product['nombre']}',
                                              maxLines: 2,
                                              overflow: TextOverflow.ellipsis,
                                              style: const TextStyle(
                                                  fontWeight: FontWeight.bold)),
                                          Text(formatCop(product['precio']),
                                              style: const TextStyle(
                                                  color: Color(0xffe4364f),
                                                  fontWeight: FontWeight.bold)),
                                          Text(
                                              available > 0
                                                  ? 'Disponible'
                                                  : 'Agotado',
                                              style: TextStyle(
                                                  color: available > 0
                                                      ? Colors.green
                                                      : Colors.grey,
                                                  fontWeight: FontWeight.w700)),
                                          TextButton.icon(
                                              onPressed: available > 0
                                                  ? () =>
                                                      customizeProduct(product)
                                                  : null,
                                              icon: const Icon(Icons.tune,
                                                  size: 18),
                                              label:
                                                  const Text('Personalizar')),
                                        ])),
                              ])));
                },
              ),
              if (configuredLines.isNotEmpty) ...[
                const SizedBox(height: 12),
                Card(
                  margin: EdgeInsets.zero,
                  child: Padding(
                    padding: const EdgeInsets.fromLTRB(12, 12, 8, 8),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        const Text('Personalizaciones agregadas',
                            style: TextStyle(fontWeight: FontWeight.bold)),
                        const SizedBox(height: 4),
                        ...configuredLines.asMap().entries.map((entry) {
                          final line = entry.value;
                          final options = line.options;
                          final count =
                              (options['salsas'] as List?)?.length ?? 0;
                          final classic =
                              (options['toppings_clasicos'] as List?)?.length ??
                                  0;
                          final special =
                              (options['toppings_especiales'] as List?)
                                      ?.length ??
                                  0;
                          final extras =
                              (options['adiciones'] as List?)?.length ?? 0;
                          final details = <String>[];
                          if (count > 0) details.add('$count salsa');
                          if (classic > 0)
                            details.add('$classic topping clásico');
                          if (special > 0)
                            details.add('$special topping especial');
                          if (extras > 0) details.add('$extras adición');
                          return ListTile(
                            dense: true,
                            contentPadding: EdgeInsets.zero,
                            leading: const Icon(Icons.tune,
                                color: Color(0xffe4364f)),
                            title: Text(line.label),
                            subtitle: Text(details.isEmpty
                                ? 'Sin complementos'
                                : details.join(' · ')),
                            trailing: IconButton(
                              tooltip: 'Quitar línea',
                              icon: const Icon(Icons.close),
                              onPressed: () => setState(
                                  () => configuredLines.removeAt(entry.key)),
                            ),
                          );
                        }),
                      ],
                    ),
                  ),
                ),
              ],
              const SizedBox(height: 12),
              FilledButton.icon(
                  onPressed: saving ? null : saveOrder,
                  icon: Icon(widget.customerMode
                      ? Icons.add_shopping_cart
                      : Icons.receipt_long),
                  label: Text(saving
                      ? 'Guardando...'
                      : widget.customerMode
                          ? 'Agregar al carrito'
                          : widget.mesaNumero > 0
                              ? 'Tomar pedido de mesa'
                              : widget.localMode == 'para_llevar'
                                  ? 'Registrar pedido para llevar'
                                  : 'Registrar venta de mostrador')),
            ]),
    );
  }
}

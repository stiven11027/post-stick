import 'package:flutter/material.dart';

import '../services/api_service.dart';
import 'home_screen.dart';
import 'login_screen.dart';

class LandingScreen extends StatefulWidget {
  final VoidCallback onToggleTheme;

  const LandingScreen({super.key, required this.onToggleTheme});

  @override
  State<LandingScreen> createState() => _LandingScreenState();
}

class _LandingScreenState extends State<LandingScreen> {
  final api = ApiService();
  late Future<Map<String, dynamic>> productsFuture;
  bool checkingSession = true;

  static const ink = Color(0xff2d2524);
  static const mutedInk = Color(0xff756967);
  static const berry = Color(0xffbd3b50);
  static const blush = Color(0xffffe3df);
  static const cream = Color(0xfffbf7f1);
  static const sand = Color(0xffeaded3);

  @override
  void initState() {
    super.initState();
    productsFuture = api.get('productos.php');
    _restoreSession();
  }

  Future<void> _restoreSession() async {
    await api.restoreToken();
    if (api.token == null || api.token!.isEmpty) {
      if (mounted) setState(() => checkingSession = false);
      return;
    }

    try {
      final response = await api.get('me.php');
      if (!mounted) return;
      final user = response['usuario'];
      if (user is Map) {
        Navigator.of(context).pushReplacement(MaterialPageRoute(
          builder: (_) => HomeScreen(
            api: api,
            user: Map<String, dynamic>.from(user),
            onToggleTheme: widget.onToggleTheme,
          ),
        ));
        return;
      }
      await api.logout();
    } catch (_) {
      await api.logout();
    }

    if (mounted) setState(() => checkingSession = false);
  }

  void openLogin() {
    Navigator.of(context).push(MaterialPageRoute(
      builder: (_) => LoginScreen(onToggleTheme: widget.onToggleTheme),
    ));
  }

  @override
  Widget build(BuildContext context) {
    final isDark = Theme.of(context).brightness == Brightness.dark;

    return Scaffold(
      backgroundColor: isDark ? const Color(0xff181313) : cream,
      body: checkingSession
          ? const Center(child: CircularProgressIndicator())
          : SafeArea(
              child: CustomScrollView(
                slivers: [
                  SliverToBoxAdapter(
                      child: _Header(
                          onLogin: openLogin,
                          onToggleTheme: widget.onToggleTheme)),
                  SliverToBoxAdapter(child: _Hero(onShop: openLogin)),
                  SliverToBoxAdapter(child: _MenuHeader()),
                  _Products(
                      productsFuture: productsFuture, onProductTap: openLogin),
                  SliverToBoxAdapter(child: _Footer(onLogin: openLogin)),
                ],
              ),
            ),
    );
  }
}

class _Header extends StatelessWidget {
  final VoidCallback onLogin;
  final VoidCallback onToggleTheme;

  const _Header({required this.onLogin, required this.onToggleTheme});

  @override
  Widget build(BuildContext context) {
    final wide = MediaQuery.sizeOf(context).width >= 760;
    final dark = Theme.of(context).brightness == Brightness.dark;
    final foreground = dark ? Colors.white : _LandingScreenState.ink;

    return Padding(
      padding: EdgeInsets.fromLTRB(wide ? 56 : 24, 20, wide ? 56 : 24, 12),
      child: Row(
        children: [
          const Icon(Icons.local_florist_outlined,
              color: _LandingScreenState.berry, size: 24),
          const SizedBox(width: 10),
          Text('Post Stick',
              style: Theme.of(context).textTheme.titleLarge?.copyWith(
                  color: foreground,
                  fontWeight: FontWeight.w600,
                  letterSpacing: -0.4)),
          const Spacer(),
          if (wide) ...[
            TextButton(onPressed: () {}, child: const Text('Inicio')),
            TextButton(onPressed: onLogin, child: const Text('Productos')),
            TextButton(onPressed: onLogin, child: const Text('Mi cuenta')),
          ],
          IconButton(
              onPressed: onToggleTheme,
              tooltip: 'Cambiar tema',
              icon: Icon(
                  dark ? Icons.light_mode_outlined : Icons.dark_mode_outlined)),
          IconButton(
              onPressed: onLogin,
              tooltip: 'Abrir carrito',
              icon: const Icon(Icons.shopping_bag_outlined,
                  color: _LandingScreenState.berry)),
        ],
      ),
    );
  }
}

class _Hero extends StatelessWidget {
  final VoidCallback onShop;

  const _Hero({required this.onShop});

  @override
  Widget build(BuildContext context) {
    final wide = MediaQuery.sizeOf(context).width >= 760;
    final dark = Theme.of(context).brightness == Brightness.dark;

    final copy = Padding(
      padding: EdgeInsets.fromLTRB(
          wide ? 56 : 24, wide ? 52 : 28, wide ? 32 : 24, wide ? 52 : 32),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          Text('Hecho hoy,\npara compartir',
              style: Theme.of(context).textTheme.displaySmall?.copyWith(
                  color: dark ? Colors.white : _LandingScreenState.ink,
                  fontWeight: FontWeight.w600,
                  height: 1.02,
                  letterSpacing: -1.2)),
          const SizedBox(height: 18),
          Text('Fresas frescas, crema artesanal y toppings elegidos por ti.',
              style: Theme.of(context).textTheme.bodyLarge?.copyWith(
                  color: dark
                      ? const Color(0xffd8caca)
                      : _LandingScreenState.mutedInk,
                  height: 1.45)),
          const SizedBox(height: 28),
          Wrap(spacing: 12, runSpacing: 12, children: [
            FilledButton.icon(
                onPressed: onShop,
                icon: const Icon(Icons.arrow_forward, size: 18),
                label: const Text('Ver el menú')),
            TextButton(onPressed: onShop, child: const Text('Iniciar sesión')),
          ]),
        ],
      ),
    );

    final image = ClipRRect(
      borderRadius: BorderRadius.circular(24),
      child: Stack(
        fit: StackFit.expand,
        children: [
          Image.asset('assets/images/hero_fresas_crema.jpg', fit: BoxFit.cover),
          Align(
            alignment: Alignment.bottomLeft,
            child: Container(
              margin: const EdgeInsets.all(16),
              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
              decoration: BoxDecoration(
                  color: Colors.white.withValues(alpha: 0.92),
                  borderRadius: BorderRadius.circular(12)),
              child: const Text('Copa de fresas con crema',
                  style: TextStyle(
                      color: _LandingScreenState.ink,
                      fontWeight: FontWeight.w500)),
            ),
          ),
        ],
      ),
    );

    return Padding(
      padding: EdgeInsets.fromLTRB(wide ? 40 : 16, 8, wide ? 40 : 16, 52),
      child: wide
          ? Row(children: [
              Expanded(flex: 5, child: copy),
              Expanded(flex: 6, child: SizedBox(height: 420, child: image))
            ])
          : Column(children: [copy, SizedBox(height: 300, child: image)]),
    );
  }
}

class _MenuHeader extends StatelessWidget {
  @override
  Widget build(BuildContext context) {
    final wide = MediaQuery.sizeOf(context).width >= 760;
    return Padding(
      padding: EdgeInsets.fromLTRB(wide ? 56 : 24, 8, wide ? 56 : 24, 20),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.end,
        children: [
          Expanded(
              child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                Text('El menú',
                    style: Theme.of(context).textTheme.labelLarge?.copyWith(
                        color: _LandingScreenState.berry,
                        fontWeight: FontWeight.w600)),
                const SizedBox(height: 6),
                Text('Elige tu copa',
                    style: Theme.of(context).textTheme.headlineMedium?.copyWith(
                        fontWeight: FontWeight.w600, letterSpacing: -0.5)),
              ])),
          if (wide)
            const Text('Preparaciones con crema artesanal',
                style: TextStyle(color: _LandingScreenState.mutedInk)),
        ],
      ),
    );
  }
}

class _Products extends StatelessWidget {
  final Future<Map<String, dynamic>> productsFuture;
  final VoidCallback onProductTap;

  const _Products({required this.productsFuture, required this.onProductTap});

  @override
  Widget build(BuildContext context) {
    final wide = MediaQuery.sizeOf(context).width >= 760;
    return SliverToBoxAdapter(
      child: FutureBuilder<Map<String, dynamic>>(
        future: productsFuture,
        builder: (context, snapshot) {
          if (snapshot.connectionState == ConnectionState.waiting) {
            return const Padding(
                padding: EdgeInsets.all(48),
                child: Center(child: CircularProgressIndicator()));
          }
          final products = (snapshot.data?['productos'] as List?) ?? [];
          if (products.isEmpty) {
            return const Padding(
                padding: EdgeInsets.fromLTRB(24, 20, 24, 64),
                child: Text('El menú estará disponible pronto.'));
          }
          return Padding(
            padding: EdgeInsets.fromLTRB(wide ? 56 : 20, 0, wide ? 56 : 20, 56),
            child: Wrap(
                spacing: 16,
                runSpacing: 16,
                children: products
                    .take(6)
                    .map((product) => SizedBox(
                        width: wide ? 300 : double.infinity,
                        child: _ProductCard(
                            product: product, onTap: onProductTap)))
                    .toList()),
          );
        },
      ),
    );
  }
}

class _ProductCard extends StatelessWidget {
  final dynamic product;
  final VoidCallback onTap;

  const _ProductCard({required this.product, required this.onTap});

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(16),
      child: Ink(
        padding: const EdgeInsets.all(18),
        decoration: BoxDecoration(
            color: Theme.of(context).brightness == Brightness.dark
                ? const Color(0xff241b1d)
                : Colors.white,
            borderRadius: BorderRadius.circular(16),
            border: Border.all(color: _LandingScreenState.sand)),
        child: Row(children: [
          Container(
              width: 44,
              height: 44,
              decoration: BoxDecoration(
                  color: _LandingScreenState.blush,
                  borderRadius: BorderRadius.circular(12)),
              child: const Icon(Icons.icecream_outlined,
                  color: _LandingScreenState.berry)),
          const SizedBox(width: 14),
          Expanded(
              child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                Text('${product['nombre']}',
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: const TextStyle(fontWeight: FontWeight.w600)),
                const SizedBox(height: 5),
                Text('${product['tamano'] ?? 'Porción'}',
                    style: const TextStyle(
                        color: _LandingScreenState.mutedInk, fontSize: 13)),
              ])),
          const SizedBox(width: 8),
          Text('${product['precio'] ?? ''} COP',
              style: const TextStyle(
                  color: _LandingScreenState.berry,
                  fontWeight: FontWeight.w600,
                  fontSize: 13)),
        ]),
      ),
    );
  }
}

class _Footer extends StatelessWidget {
  final VoidCallback onLogin;

  const _Footer({required this.onLogin});

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.fromLTRB(24, 28, 24, 36),
      color: _LandingScreenState.blush,
      child: Row(children: [
        const Expanded(
            child: Text('Un antojo sencillo, bien hecho.',
                style: TextStyle(
                    color: _LandingScreenState.ink,
                    fontWeight: FontWeight.w500))),
        TextButton(onPressed: onLogin, child: const Text('Entrar a mi cuenta')),
      ]),
    );
  }
}

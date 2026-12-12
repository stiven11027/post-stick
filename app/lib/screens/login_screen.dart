import 'package:flutter/material.dart';
import 'package:google_sign_in/google_sign_in.dart';
import 'package:shared_preferences/shared_preferences.dart';
import '../services/api_service.dart';
import '../services/push_notification_service.dart';
import 'home_screen.dart';
import 'register_screen.dart';

class LoginScreen extends StatefulWidget {
  final VoidCallback? onToggleTheme;
  const LoginScreen({super.key, this.onToggleTheme});
  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final email = TextEditingController();
  final password = TextEditingController();
  final api = ApiService();
  bool loading = false;
  String? error;
  bool googleEnabled = false;
  bool showPassword = false;
  bool rememberEmail = false;
  final google = GoogleSignIn.instance;

  @override
  void initState() {
    super.initState();
    api.restoreToken();
    _configureGoogle();
    _loadRememberedEmail();
  }

  Future<void> _loadRememberedEmail() async {
    final prefs = await SharedPreferences.getInstance();
    final saved = prefs.getString('poststick_login_email');
    if (saved != null && mounted) {
      email.text = saved;
      setState(() => rememberEmail = true);
    }
  }

  Future<void> _saveRememberedEmail() async {
    final prefs = await SharedPreferences.getInstance();
    if (rememberEmail && email.text.trim().isNotEmpty) {
      await prefs.setString('poststick_login_email', email.text.trim());
    } else {
      await prefs.remove('poststick_login_email');
    }
  }

  Future<void> _configureGoogle() async {
    try {
      final config = await api.googleConfig();
      final clientId = '${config['client_id'] ?? ''}'.trim();
      if (clientId.isEmpty || config['habilitado'] != true) return;
      await google.initialize(serverClientId: clientId);
      if (mounted) setState(() => googleEnabled = true);
    } catch (_) {
      // El acceso con correo y contraseña sigue disponible si Google no está configurado.
    }
  }

  Future<void> submit() async {
    setState(() {
      loading = true;
      error = null;
    });
    try {
      final data = await api.login(email.text.trim(), password.text);
      await _saveRememberedEmail();
      if (!mounted) return;
      await PushNotificationService.instance.requestAfterLogin(context);
      if (!mounted) return;
      Navigator.pushReplacement(
          context,
          MaterialPageRoute(
              builder: (_) => HomeScreen(
                  api: api,
                  user: data['usuario'],
                  onToggleTheme: widget.onToggleTheme)));
    } catch (e) {
      if (mounted)
        setState(() => error = e.toString().replaceFirst('Exception: ', ''));
    } finally {
      if (mounted) setState(() => loading = false);
    }
  }

  Future<void> submitGoogle() async {
    setState(() {
      loading = true;
      error = null;
    });
    try {
      if (!google.supportsAuthenticate())
        throw Exception(
            'El inicio con Google no está disponible en este dispositivo.');
      final account = await google.authenticate();
      final idToken = account.authentication.idToken;
      if (idToken == null || idToken.isEmpty)
        throw Exception(
            'Google no entregó un token de acceso. Revisa la configuración OAuth de Android.');
      final data = await api.loginWithGoogle(idToken);
      await _saveRememberedEmail();
      if (!mounted) return;
      await PushNotificationService.instance.requestAfterLogin(context);
      if (!mounted) return;
      Navigator.pushReplacement(
          context,
          MaterialPageRoute(
              builder: (_) => HomeScreen(
                  api: api,
                  user: data['usuario'],
                  onToggleTheme: widget.onToggleTheme)));
    } on GoogleSignInException catch (e) {
      // Cancelar la hoja de cuentas es una acción normal, no un error para mostrar.
      if (mounted && e.code != GoogleSignInExceptionCode.canceled) {
        setState(() => error = e.toString());
      }
    } catch (e) {
      if (mounted)
        setState(() => error = e.toString().replaceFirst('Exception: ', ''));
    } finally {
      if (mounted) setState(() => loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    const wine = Color(0xff951c35);
    const rose = Color(0xffdf4354);
    final keyboardOpen = MediaQuery.viewInsetsOf(context).bottom > 0;
    return Scaffold(
      backgroundColor: Theme.of(context).scaffoldBackgroundColor,
      body: Stack(children: [
        Positioned(
          top: 8,
          right: 12,
          child: IconButton(
            tooltip: 'Cambiar tema',
            onPressed: widget.onToggleTheme,
            icon: Icon(Theme.of(context).brightness == Brightness.dark
                ? Icons.light_mode_outlined
                : Icons.dark_mode_outlined),
          ),
        ),
        SafeArea(
            child: LayoutBuilder(
                builder: (context, constraints) => SingleChildScrollView(
                      padding: const EdgeInsets.fromLTRB(22, 22, 22, 24),
                      child: Center(
                          child: ConstrainedBox(
                              constraints: const BoxConstraints(maxWidth: 480),
                              child: Column(
                                  crossAxisAlignment:
                                      CrossAxisAlignment.stretch,
                                  children: [
                                    const SizedBox(height: 14),
                                    const Row(
                                        mainAxisAlignment:
                                            MainAxisAlignment.center,
                                        children: [
                                          Icon(Icons.local_florist_outlined,
                                              color: rose, size: 48),
                                          SizedBox(width: 9),
                                          Text('Fress',
                                              style: TextStyle(
                                                  fontSize: 39,
                                                  fontWeight: FontWeight.w900,
                                                  color: Color(0xff35151d),
                                                  letterSpacing: -1.5)),
                                          Text('Love',
                                              style: TextStyle(
                                                  fontSize: 39,
                                                  fontWeight: FontWeight.w900,
                                                  color: Color(0xffe3183d),
                                                  letterSpacing: -1.5)),
                                        ]),
                                    const SizedBox(height: 22),
                                    const Text('Inicia sesión',
                                        textAlign: TextAlign.center,
                                        style: TextStyle(
                                            fontSize: 27,
                                            fontWeight: FontWeight.w600,
                                            color: wine)),
                                    const SizedBox(height: 5),
                                    Text(
                                        'Ingresa para ver tu tarjeta, tus pedidos\ny ofertas exclusivas.',
                                        textAlign: TextAlign.center,
                                        style: TextStyle(
                                            fontSize: 16,
                                            height: 1.4,
                                            color: Colors.brown.shade700)),
                                    const SizedBox(height: 22),
                                    Container(
                                      padding: const EdgeInsets.all(17),
                                      decoration: BoxDecoration(
                                          color: Colors.white
                                              .withValues(alpha: .78),
                                          borderRadius:
                                              BorderRadius.circular(28),
                                          border: Border.all(
                                              color: Colors.white, width: 2),
                                          boxShadow: const [
                                            BoxShadow(
                                                color: Color(0x1a8d263c),
                                                blurRadius: 20,
                                                offset: Offset(0, 8))
                                          ]),
                                      child: Column(
                                          crossAxisAlignment:
                                              CrossAxisAlignment.stretch,
                                          children: [
                                            TextField(
                                                controller: email,
                                                keyboardType:
                                                    TextInputType.emailAddress,
                                                textInputAction:
                                                    TextInputAction.next,
                                                decoration: InputDecoration(
                                                    hintText:
                                                        'Correo electrónico',
                                                    prefixIcon: const Icon(
                                                        Icons.mail_outline,
                                                        color: wine),
                                                    filled: true,
                                                    fillColor:
                                                        const Color(0xfffff9f9),
                                                    border: OutlineInputBorder(
                                                        borderRadius:
                                                            BorderRadius.circular(
                                                                18),
                                                        borderSide:
                                                            const BorderSide(
                                                                color: Color(
                                                                    0xffe6c9ce))),
                                                    enabledBorder: OutlineInputBorder(
                                                        borderRadius:
                                                            BorderRadius.circular(
                                                                18),
                                                        borderSide: const BorderSide(
                                                            color: Color(0xffe6c9ce))),
                                                    focusedBorder: OutlineInputBorder(borderRadius: BorderRadius.circular(18), borderSide: const BorderSide(color: rose, width: 1.5)))),
                                            const SizedBox(height: 12),
                                            TextField(
                                                controller: password,
                                                obscureText: !showPassword,
                                                onSubmitted: (_) =>
                                                    loading ? null : submit(),
                                                decoration: InputDecoration(
                                                    hintText: 'Contraseña',
                                                    prefixIcon: const Icon(
                                                        Icons.lock_outline,
                                                        color: wine),
                                                    suffixIcon: IconButton(
                                                        onPressed: () => setState(
                                                            () => showPassword =
                                                                !showPassword),
                                                        icon: Icon(showPassword ? Icons.visibility_off : Icons.visibility,
                                                            color: Colors.brown
                                                                .shade400)),
                                                    filled: true,
                                                    fillColor:
                                                        const Color(0xfffff9f9),
                                                    border: OutlineInputBorder(
                                                        borderRadius: BorderRadius.circular(18),
                                                        borderSide: const BorderSide(color: Color(0xffe6c9ce))),
                                                    enabledBorder: OutlineInputBorder(borderRadius: BorderRadius.circular(18), borderSide: const BorderSide(color: Color(0xffe6c9ce))),
                                                    focusedBorder: OutlineInputBorder(borderRadius: BorderRadius.circular(18), borderSide: const BorderSide(color: rose, width: 1.5)))),
                                            const SizedBox(height: 4),
                                            Row(children: [
                                              Checkbox(
                                                  value: rememberEmail,
                                                  activeColor: rose,
                                                  onChanged: (value) =>
                                                      setState(() =>
                                                          rememberEmail =
                                                              value ?? false)),
                                              const Text('Recordarme',
                                                  style: TextStyle(
                                                      fontWeight:
                                                          FontWeight.w600)),
                                              const Spacer()
                                            ]),
                                            if (error != null)
                                              Padding(
                                                  padding:
                                                      const EdgeInsets.only(
                                                          bottom: 10),
                                                  child: Text(error!,
                                                      textAlign:
                                                          TextAlign.center,
                                                      style: const TextStyle(
                                                          color: Colors.red,
                                                          fontSize: 14))),
                                            SizedBox(
                                              height: 52,
                                              child: FilledButton.icon(
                                                onPressed:
                                                    loading ? null : submit,
                                                icon: const Icon(Icons.login,
                                                    color: Colors.white),
                                                label: Text(
                                                    loading
                                                        ? 'Ingresando...'
                                                        : 'Iniciar sesión',
                                                    style: const TextStyle(
                                                        fontSize: 17,
                                                        fontWeight:
                                                            FontWeight.bold)),
                                                style: FilledButton.styleFrom(
                                                    backgroundColor: rose,
                                                    shape:
                                                        RoundedRectangleBorder(
                                                            borderRadius:
                                                                BorderRadius
                                                                    .circular(
                                                                        12))),
                                              ),
                                            ),
                                            if (googleEnabled) ...[
                                              const Padding(
                                                  padding: EdgeInsets.symmetric(
                                                      vertical: 15),
                                                  child: Row(children: [
                                                    Expanded(
                                                        child: Divider(
                                                            color: Color(
                                                                0xffe7cbd0))),
                                                    Padding(
                                                        padding: EdgeInsets
                                                            .symmetric(
                                                                horizontal: 13),
                                                        child: Text('o',
                                                            style: TextStyle(
                                                                color: Color(
                                                                    0xff79575c)))),
                                                    Expanded(
                                                        child: Divider(
                                                            color: Color(
                                                                0xffe7cbd0)))
                                                  ])),
                                              SizedBox(
                                                height: 54,
                                                child: OutlinedButton(
                                                  onPressed: loading
                                                      ? null
                                                      : submitGoogle,
                                                  style:
                                                      OutlinedButton.styleFrom(
                                                    foregroundColor: wine,
                                                    side: const BorderSide(
                                                        color: wine,
                                                        width: 1.3),
                                                    shape:
                                                        RoundedRectangleBorder(
                                                            borderRadius:
                                                                BorderRadius
                                                                    .circular(
                                                                        18)),
                                                  ),
                                                  child: Row(
                                                      mainAxisAlignment:
                                                          MainAxisAlignment
                                                              .center,
                                                      children: [
                                                        const Text('G',
                                                            style: TextStyle(
                                                                fontSize: 23,
                                                                fontWeight:
                                                                    FontWeight
                                                                        .w900,
                                                                color: Color(
                                                                    0xff4285f4))),
                                                        const SizedBox(
                                                            width: 12),
                                                        Text(
                                                            'Continuar con Google',
                                                            style: TextStyle(
                                                                fontSize: 16,
                                                                fontWeight:
                                                                    FontWeight
                                                                        .w700,
                                                                color: wine)),
                                                      ]),
                                                ),
                                              ),
                                            ],
                                          ]),
                                    ),
                                    if (!keyboardOpen) ...[
                                      const SizedBox(height: 8),
                                      Center(
                                        child: Wrap(
                                          alignment: WrapAlignment.center,
                                          children: [
                                            const Text(
                                                '¿Aún no tienes cuenta? '),
                                            GestureDetector(
                                              onTap: () => Navigator.push(
                                                  context,
                                                  MaterialPageRoute(
                                                      builder: (_) => RegisterScreen(
                                                          onToggleTheme: widget
                                                              .onToggleTheme))),
                                              child: const Text(
                                                  'Regístrate aquí',
                                                  style: TextStyle(
                                                      color: Color(0xff951c35),
                                                      fontWeight:
                                                          FontWeight.w800,
                                                      decoration: TextDecoration
                                                          .underline)),
                                            ),
                                          ],
                                        ),
                                      ),
                                      const SizedBox(height: 17),
                                      Row(children: [
                                        _feature(Icons.shopping_cart_outlined,
                                            'Realiza\ntus pedidos'),
                                        const SizedBox(width: 9),
                                        _feature(Icons.card_membership_outlined,
                                            'Consulta\ntu tarjeta'),
                                        const SizedBox(width: 9),
                                        _feature(Icons.sell_outlined,
                                            'Descubre\nofertas'),
                                      ]),
                                      const SizedBox(height: 13),
                                      ClipRRect(
                                          borderRadius:
                                              BorderRadius.circular(22),
                                          child: SizedBox(
                                              height:
                                                  constraints.maxHeight * .20,
                                              child: Stack(
                                                  fit: StackFit.expand,
                                                  children: [
                                                    Image.asset(
                                                        'assets/images/hero_fresas_crema.jpg',
                                                        fit: BoxFit.cover),
                                                    const Positioned(
                                                        left: 14,
                                                        bottom: 12,
                                                        child: Text(
                                                            'Un antojo hecho con amor',
                                                            style: TextStyle(
                                                                color: Colors
                                                                    .white,
                                                                fontWeight:
                                                                    FontWeight
                                                                        .w800,
                                                                fontSize: 16,
                                                                shadows: [
                                                                  Shadow(
                                                                      color: Colors
                                                                          .black54,
                                                                      blurRadius:
                                                                          5)
                                                                ])))
                                                  ]))),
                                    ],
                                  ]))),
                    ))),
      ]),
    );
  }

  Widget _feature(IconData icon, String text) => Expanded(
      child: Container(
          height: 83,
          decoration: BoxDecoration(
              color: Colors.white.withValues(alpha: .78),
              borderRadius: BorderRadius.circular(18),
              border: Border.all(color: Colors.white, width: 1.5)),
          child: Column(mainAxisAlignment: MainAxisAlignment.center, children: [
            Icon(icon, color: const Color(0xff9c2038), size: 24),
            const SizedBox(height: 3),
            Text(text,
                textAlign: TextAlign.center,
                style: const TextStyle(
                    fontSize: 11,
                    height: 1.15,
                    fontWeight: FontWeight.w700,
                    color: Color(0xff4d2930)))
          ])));
}

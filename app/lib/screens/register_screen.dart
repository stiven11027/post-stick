import 'package:flutter/material.dart';
import '../services/api_service.dart';
import '../services/push_notification_service.dart';
import 'home_screen.dart';

class RegisterScreen extends StatefulWidget {
  final VoidCallback? onToggleTheme;
  const RegisterScreen({super.key, this.onToggleTheme});
  @override
  State<RegisterScreen> createState() => _RegisterScreenState();
}

class _RegisterScreenState extends State<RegisterScreen> {
  final name = TextEditingController();
  final email = TextEditingController();
  final phone = TextEditingController();
  final password = TextEditingController();
  final confirm = TextEditingController();
  final api = ApiService();
  bool loading = false;
  String? error;

  Future<void> submit() async {
    if (name.text.trim().length < 2 ||
        !email.text.contains('@') ||
        password.text.length < 8) {
      setState(() => error =
          'Completa nombre, correo y una contraseña de mínimo 8 caracteres.');
      return;
    }
    if (password.text != confirm.text) {
      setState(() => error = 'Las contraseñas no coinciden.');
      return;
    }
    setState(() {
      loading = true;
      error = null;
    });
    try {
      final data = await api.register(name.text.trim(), email.text.trim(),
          phone.text.trim(), password.text);
      if (!mounted) return;
      await PushNotificationService.instance.requestAfterLogin(context);
      if (!mounted) return;
      Navigator.pushAndRemoveUntil(
          context,
          MaterialPageRoute(
              builder: (_) => HomeScreen(
                  api: api,
                  user: data['usuario'],
                  onToggleTheme: widget.onToggleTheme)),
          (_) => false);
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
    InputDecoration decoration(String hint) => InputDecoration(
          hintText: hint,
          filled: true,
          fillColor: const Color(0xfffff9f9),
          border: OutlineInputBorder(
              borderRadius: BorderRadius.circular(18),
              borderSide: const BorderSide(color: Color(0xffe6c9ce))),
          enabledBorder: OutlineInputBorder(
              borderRadius: BorderRadius.circular(18),
              borderSide: const BorderSide(color: Color(0xffe6c9ce))),
        );
    return Scaffold(
      backgroundColor: const Color(0xfffff4f4),
      appBar: AppBar(
        title: const Text('Crear cuenta'),
        backgroundColor: Colors.transparent,
        elevation: 0,
        actions: [
          IconButton(
            tooltip: 'Cambiar tema',
            onPressed: widget.onToggleTheme,
            icon: Icon(Theme.of(context).brightness == Brightness.dark
                ? Icons.light_mode_outlined
                : Icons.dark_mode_outlined),
          ),
        ],
      ),
      body: SafeArea(
          child: SingleChildScrollView(
              padding: const EdgeInsets.all(22),
              child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    const SizedBox(height: 20),
                    const Icon(Icons.local_florist_outlined,
                        color: wine, size: 52),
                    const SizedBox(height: 8),
                    const Text('Únete a Post Stick',
                        textAlign: TextAlign.center,
                        style: TextStyle(
                            fontSize: 28,
                            fontWeight: FontWeight.w900,
                            color: wine)),
                    const SizedBox(height: 24),
                    TextField(
                        controller: name,
                        decoration: decoration('Nombre completo')),
                    const SizedBox(height: 12),
                    TextField(
                        controller: email,
                        keyboardType: TextInputType.emailAddress,
                        decoration: decoration('Correo electrónico')),
                    const SizedBox(height: 12),
                    TextField(
                        controller: phone,
                        keyboardType: TextInputType.phone,
                        decoration:
                            decoration('Teléfono / WhatsApp (opcional)')),
                    const SizedBox(height: 12),
                    TextField(
                        controller: password,
                        obscureText: true,
                        decoration:
                            decoration('Contraseña (mínimo 8 caracteres)')),
                    const SizedBox(height: 12),
                    TextField(
                        controller: confirm,
                        obscureText: true,
                        decoration: decoration('Confirmar contraseña')),
                    if (error != null)
                      Padding(
                          padding: const EdgeInsets.only(top: 12),
                          child: Text(error!,
                              textAlign: TextAlign.center,
                              style: const TextStyle(color: Colors.red))),
                    const SizedBox(height: 18),
                    SizedBox(
                        height: 54,
                        child: FilledButton(
                            onPressed: loading ? null : submit,
                            style: FilledButton.styleFrom(
                                backgroundColor: wine,
                                shape: RoundedRectangleBorder(
                                    borderRadius: BorderRadius.circular(18))),
                            child: Text(loading
                                ? 'Creando cuenta...'
                                : 'Crear cuenta'))),
                    TextButton(
                        onPressed: () => Navigator.pop(context),
                        child: const Text('Ya tengo una cuenta')),
                  ]))),
    );
  }
}

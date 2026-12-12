import 'dart:convert';
import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';

class ApiService {
  static final ApiService _shared = ApiService._internal();
  factory ApiService() => _shared;
  ApiService._internal() : _client = http.Client();
  ApiService.forTesting({http.Client? client})
      : _client = client ?? http.Client();

  static const baseUrl = String.fromEnvironment(
    'POST_STICK_API_URL',
    defaultValue: 'http://localhost/post-stick/api',
  );
  final http.Client _client;
  String? token;

  Future<void> restoreToken() async {
    final prefs = await SharedPreferences.getInstance();
    token = prefs.getString('poststick_api_token');
  }

  Future<Map<String, dynamic>> login(String email, String password) async {
    final response = await _client.post(Uri.parse('$baseUrl/login.php'),
        headers: {'Content-Type': 'application/json'},
        body: jsonEncode({'email': email, 'password': password}));
    final data = _decode(response.body);
    if (response.statusCode >= 400)
      throw Exception(data['error'] ?? 'No se pudo iniciar sesión');
    await _saveSession(data);
    return data;
  }

  Future<Map<String, dynamic>> register(
      String nombre, String email, String telefono, String password) async {
    final response = await _client.post(Uri.parse('$baseUrl/registro.php'),
        headers: {'Content-Type': 'application/json'},
        body: jsonEncode({
          'nombre': nombre,
          'email': email,
          'telefono': telefono,
          'password': password
        }));
    final data = _decode(response.body);
    if (response.statusCode >= 400) {
      throw Exception(data['error'] ?? 'No se pudo crear la cuenta.');
    }
    await _saveSession(data);
    return data;
  }

  Future<Map<String, dynamic>> googleConfig() async {
    final response = await _client.get(Uri.parse('$baseUrl/google_login.php'));
    final data = _decode(response.body);
    if (response.statusCode >= 400)
      throw Exception(data['error'] ?? 'No se pudo consultar Google.');
    return data;
  }

  Future<Map<String, dynamic>> loginWithGoogle(String idToken) async {
    final response = await _client.post(Uri.parse('$baseUrl/google_login.php'),
        headers: {'Content-Type': 'application/json'},
        body: jsonEncode({'id_token': idToken}));
    final data = _decode(response.body);
    if (response.statusCode >= 400)
      throw Exception(data['error'] ?? 'No se pudo iniciar con Google.');
    await _saveSession(data);
    return data;
  }

  Future<void> _saveSession(Map<String, dynamic> data) async {
    token = data['token'] as String;
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString('poststick_api_token', token!);
  }

  Future<void> logout() async {
    token = null;
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove('poststick_api_token');
  }

  Future<Map<String, dynamic>> get(String endpoint) async {
    // La pantalla de módulos puede abrirse después de reconstruir widgets.
    // Siempre recuperamos la sesión guardada antes de preparar el encabezado.
    await restoreToken();
    final isPublic = endpoint.startsWith('productos.php');
    if (!isPublic && (token == null || token!.isEmpty))
      throw Exception('Debes iniciar sesión para usar este módulo.');
    final headers = token == null || token!.isEmpty
        ? <String, String>{}
        : {
            'Authorization': 'Bearer ${token!.trim()}',
            'X-API-Token': token!.trim(),
          };
    final response =
        await _client.get(Uri.parse('$baseUrl/$endpoint'), headers: headers);
    final data = _decode(response.body);
    if (response.statusCode >= 400)
      throw Exception(data['error'] ?? 'Error de API');
    return data;
  }

  Future<Map<String, dynamic>> post(
      String endpoint, Map<String, dynamic> body) async {
    await restoreToken();
    if (token == null || token!.isEmpty)
      throw Exception('Debes iniciar sesión para usar este módulo.');
    final response = await _client.post(
      Uri.parse('$baseUrl/$endpoint'),
      headers: {
        'Content-Type': 'application/json',
        'Authorization': 'Bearer ${token!.trim()}',
        'X-API-Token': token!.trim(),
      },
      body: jsonEncode(body),
    );
    final data = _decode(response.body);
    if (response.statusCode >= 400)
      throw Exception(data['error'] ?? 'Error de API');
    return data;
  }

  Future<Map<String, dynamic>> uploadImage(String filePath) async {
    await restoreToken();
    if (token == null || token!.isEmpty) {
      throw Exception('Debes iniciar sesión para cargar una imagen.');
    }
    if (filePath.trim().isEmpty) {
      throw Exception('Selecciona una imagen antes de cargarla.');
    }
    final request = http.MultipartRequest(
      'POST',
      Uri.parse('$baseUrl/subir_imagen.php'),
    )
      ..headers['Authorization'] = 'Bearer ${token!.trim()}'
      ..headers['X-API-Token'] = token!.trim()
      ..files
          .add(await http.MultipartFile.fromPath('imagen_archivo', filePath));
    final http.StreamedResponse response;
    try {
      response = await _client.send(request).timeout(
            const Duration(seconds: 45),
            onTimeout: () =>
                throw Exception('La carga de la imagen tardó demasiado.'),
          );
    } on Exception catch (error) {
      throw Exception(
          'No se pudo leer la imagen seleccionada: ${error.toString().replaceFirst('Exception: ', '')}');
    }
    final data = _decode(await response.stream.bytesToString());
    if (response.statusCode >= 400) {
      throw Exception(data['error'] ?? 'No se pudo cargar la imagen.');
    }
    if (data['ok'] != true || '${data['imagen'] ?? ''}'.trim().isEmpty) {
      throw Exception('El servidor no confirmó la imagen cargada.');
    }
    return data;
  }

  Map<String, dynamic> _decode(String body) {
    try {
      final parsed = jsonDecode(body);
      if (parsed is Map<String, dynamic>) return parsed;
      throw const FormatException('La API no devolvió un objeto JSON.');
    } on FormatException {
      if (body.trimLeft().startsWith('<')) {
        throw Exception(
            'La API devolvió un error del servidor. Ejecuta la migración de base de datos y revisa los logs de Render.');
      }
      throw Exception('Respuesta inválida de la API.');
    }
  }
}

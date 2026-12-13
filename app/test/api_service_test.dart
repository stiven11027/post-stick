import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';

import 'package:poststick_app/services/api_service.dart';

class RecordingClient extends http.BaseClient {
  final Map<String, dynamic> responseBody;
  final int statusCode;
  http.BaseRequest? lastRequest;

  RecordingClient(this.responseBody, {this.statusCode = 200});

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    lastRequest = request;
    return http.StreamedResponse(
      Stream.value(utf8.encode(jsonEncode(responseBody))),
      statusCode,
      request: request,
    );
  }
}

void main() {
  setUp(() {
    SharedPreferences.setMockInitialValues(
        {'poststick_api_token': 'test-token'});
  });

  test('uploadImage sends authenticated multipart and returns image URL',
      () async {
    final client = RecordingClient(
        {'ok': true, 'imagen': 'https://example.com/product.jpg'});
    final api = ApiService.forTesting(client: client);

    final result = await api.uploadImage('assets/images/hero_fresas_crema.jpg');

    expect(result['imagen'], 'https://example.com/product.jpg');
    expect(client.lastRequest, isA<http.MultipartRequest>());
    expect(client.lastRequest!.headers['Authorization'], 'Bearer test-token');
    expect(client.lastRequest!.headers['X-API-Token'], 'test-token');
  });

  test('uploadImage rejects a successful response without image URL', () async {
    final client = RecordingClient({'ok': true});
    final api = ApiService.forTesting(client: client);

    expect(
      () => api.uploadImage('assets/images/hero_fresas_crema.jpg'),
      throwsA(isA<Exception>()),
    );
  });

  test('uploadImage rejects an empty path before HTTP request', () async {
    final client = RecordingClient({'ok': true, 'imagen': 'unused'});
    final api = ApiService.forTesting(client: client);

    expect(() => api.uploadImage(''), throwsA(isA<Exception>()));
    expect(client.lastRequest, isNull);
  });

  test('post sends a gestion CRUD payload with authentication', () async {
    final client = RecordingClient({'ok': true, 'mensaje': 'Guardado'});
    final api = ApiService.forTesting(client: client);

    final result = await api.post('gestion.php', {
      'modulo': 'salsas',
      'accion': 'guardar',
      'nombre': 'Salsa QA',
    });

    final request = client.lastRequest! as http.Request;
    expect(result['ok'], true);
    expect(request.url.path, endsWith('/api/gestion.php'));
    expect(request.headers['Authorization'], 'Bearer test-token');
    expect(request.headers['X-API-Token'], 'test-token');
    expect(jsonDecode(request.body), {
      'modulo': 'salsas',
      'accion': 'guardar',
      'nombre': 'Salsa QA',
    });
  });

  test('post rejects CRUD requests without a session token', () async {
    SharedPreferences.setMockInitialValues({});
    final client = RecordingClient({'ok': true});
    final api = ApiService.forTesting(client: client);

    expect(
      () => api.post('gestion.php', {'modulo': 'salsas', 'accion': 'guardar'}),
      throwsA(isA<Exception>()),
    );
    expect(client.lastRequest, isNull);
  });
}

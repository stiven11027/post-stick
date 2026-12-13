import 'package:flutter/material.dart';

void main() {
  runApp(const EmptyApp());
}

class EmptyApp extends StatelessWidget {
  const EmptyApp({super.key});

  @override
  Widget build(BuildContext context) {
    return const MaterialApp(
      debugShowCheckedModeBanner: false,
      title: '',
      home: Scaffold(
        body: SizedBox.expand(),
      ),
    );
  }
}

// Mantiene el nombre usado por las pruebas y por integraciones externas.
class PostStickApp extends EmptyApp {
  const PostStickApp({super.key});
}

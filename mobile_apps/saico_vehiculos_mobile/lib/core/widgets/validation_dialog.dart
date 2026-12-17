import 'package:flutter/material.dart';

Future<void> showValidationDialog(
  BuildContext context, {
  required String title,
  required List<String> errors,
}) =>
    showDialog<void>(
        context: context,
        builder: (context) => AlertDialog(
              title: Text(title),
              content: SingleChildScrollView(
                  child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: errors
                    .toSet()
                    .map((message) => Padding(
                          padding: const EdgeInsets.only(bottom: 8),
                          child: Text('• $message'),
                        ))
                    .toList(),
              )),
              actions: [
                TextButton(
                    onPressed: () => Navigator.pop(context),
                    child: const Text('Entendido'))
              ],
            ));

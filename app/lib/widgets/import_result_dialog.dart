import 'package:flutter/material.dart';

/// After an Excel import: what was done ([summary]) and the rows that were skipped
/// ([problems], e.g. "Row 7: no university ID.").
void showImportResult(
  BuildContext context,
  List<String> summary,
  List<String> problems,
) {
  showDialog(
    context: context,
    builder: (context) => AlertDialog(
      title: const Text('Import finished'),
      content: SingleChildScrollView(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          mainAxisSize: MainAxisSize.min,
          children: [
            for (final line in summary) Text(line),
            if (problems.isNotEmpty) ...[
              const SizedBox(height: 12),
              const Text(
                'Skipped:',
                style: TextStyle(fontWeight: FontWeight.bold),
              ),
              for (final problem in problems) Text(problem),
            ],
          ],
        ),
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.pop(context),
          child: const Text('OK'),
        ),
      ],
    ),
  );
}

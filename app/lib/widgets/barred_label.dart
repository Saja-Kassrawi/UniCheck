import 'package:flutter/material.dart';

/// Shown to a student on their section, and to the instructor next to the student, once the
/// student was absent more often than the course allows.
class BarredLabel extends StatelessWidget {
  const BarredLabel({super.key});

  @override
  Widget build(BuildContext context) {
    final color = Theme.of(context).colorScheme.error;

    return Row(
      children: [
        Icon(Icons.block, size: 16, color: color),
        const SizedBox(width: 4),
        Flexible(
          child: Text(
            'Barred from this section',
            style: TextStyle(color: color, fontWeight: FontWeight.bold),
          ),
        ),
      ],
    );
  }
}

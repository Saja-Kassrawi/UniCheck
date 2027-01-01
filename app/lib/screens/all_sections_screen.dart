import 'package:flutter/material.dart';

import '../apis/sections_api.dart';
import '../services/api_service.dart';
import '../models/models.dart';
import 'students_screen.dart';

/// Admins: every section. Tap one to see its students and add more from an Excel file.
class AllSectionsScreen extends StatefulWidget {
  const AllSectionsScreen({super.key});

  @override
  State<AllSectionsScreen> createState() => _AllSectionsScreenState();
}

class _AllSectionsScreenState extends State<AllSectionsScreen> {
  List<Section> sections = [];
  bool loading = true;
  String? error;

  @override
  void initState() {
    super.initState();
    loadSections();
  }

  Future<void> loadSections() async {
    try {
      final result = await SectionsApi.getSections();
      if (!mounted) return;
      setState(() {
        sections = result;
        error = null;
        loading = false;
      });
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        error = e.message;
        loading = false;
      });
    }
  }

  Future<void> openStudents(Section section) async {
    await Navigator.push(
      context,
      MaterialPageRoute(
        builder: (context) => StudentsScreen(section: section, isAdmin: true),
      ),
    );
    loadSections(); // the number of students may have changed
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('All sections')),
      body: buildBody(),
    );
  }

  Widget buildBody() {
    if (loading) {
      return const Center(child: CircularProgressIndicator());
    }

    if (error != null) {
      return Center(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(error!, textAlign: TextAlign.center),
            const SizedBox(height: 16),
            OutlinedButton(onPressed: loadSections, child: const Text('Retry')),
          ],
        ),
      );
    }

    // Pull down to refresh.
    return RefreshIndicator(
      onRefresh: loadSections,
      child: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          const Text('Tap a section to see its students or add more.'),
          const SizedBox(height: 12),
          if (sections.isEmpty) const Text('There are no sections yet.'),
          for (final section in sections)
            Card(
              clipBehavior: Clip.antiAlias,
              child: ListTile(
                title: Text(
                  '${section.courseCode} - ${section.courseName} (section ${section.number})',
                ),
                subtitle: Text(
                  '${section.instructorName}\n'
                  '${section.scheduleLabel != null ? '${section.scheduleLabel}\n' : ''}'
                  '${section.studentsCount} students, ${section.semester}',
                ),
                trailing: const Icon(Icons.chevron_right),
                onTap: () => openStudents(section),
              ),
            ),
        ],
      ),
    );
  }
}

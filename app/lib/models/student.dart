/// A student in a class list.
class Student {
  final int id;
  final String universityId;
  final String name;
  final bool
  barred; // in a class list: missed more lectures than the course allows

  Student({
    required this.id,
    required this.universityId,
    required this.name,
    required this.barred,
  });

  factory Student.fromJson(Map<String, dynamic> json) {
    return Student(
      id: json['id'],
      universityId: json['university_id'],
      name: json['name'],
      barred: json['barred'] ?? false,
    );
  }
}

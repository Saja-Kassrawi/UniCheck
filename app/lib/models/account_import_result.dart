/// What happened when an admin created student accounts from an Excel file.
class AccountImportResult {
  final int newAccounts;
  final int alreadyExist;
  final List<String> problems; // e.g. "Row 7: I1001 is not a student."

  AccountImportResult({
    required this.newAccounts,
    required this.alreadyExist,
    required this.problems,
  });

  factory AccountImportResult.fromJson(Map<String, dynamic> json) {
    return AccountImportResult(
      newAccounts: json['new_accounts'],
      alreadyExist: json['already_exist'],
      problems: List<String>.from(json['problems']),
    );
  }
}

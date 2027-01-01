<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;

// Reads an Excel (.xlsx, .xls) or .csv file whose first row has the column headings.
class SpreadsheetReader
{
    // Returns the headings and the rows. Headings are in lowercase and are the keys of each row:
    //   'headings' => ['university id', 'name'],
    //   'rows'     => [2 => ['university id' => 'S0001', 'name' => 'Ali Ahmad'], 3 => [...]]
    // Each row's key is its row number in the file (the headings are row 1), so error
    // messages can say "Row 7: ...". Empty rows are skipped.
    public static function read(string $path, string $extension): array
    {
        $type = match (strtolower($extension)) {
            'xlsx' => 'Xlsx',
            'xls' => 'Xls',
            default => 'Csv',
        };

        $cells = IOFactory::createReader($type)->load($path)->getActiveSheet()->toArray(null, true, false);

        $headings = array_map(fn ($heading) => strtolower(trim((string) $heading)), $cells[0] ?? []);

        $rows = [];
        foreach (array_slice($cells, 1) as $index => $row) {
            $values = array_map(fn ($value) => trim((string) $value), $row);

            if (implode('', $values) === '') {
                continue; // empty row
            }

            $rows[$index + 2] = array_combine($headings, $values);
        }

        return ['headings' => $headings, 'rows' => $rows];
    }

    // Reads a list of students that an admin uploaded, and returns its rows (see read()).
    // Stops with a message for the admin if the file doesn't have the needed headings.
    public static function readStudents(UploadedFile $file): array
    {
        // Creating an account takes about a quarter of a second (the password is hashed), so a
        // long list needs more than PHP's usual 30 seconds.
        set_time_limit(300);

        $sheet = self::read($file->getRealPath(), $file->getClientOriginalExtension());

        if (! in_array('university id', $sheet['headings']) || ! in_array('name', $sheet['headings'])) {
            abort(422, 'The first row of the file must have the headings "University ID" and "Name".');
        }

        return $sheet['rows'];
    }
}

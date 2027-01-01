<?php

namespace App\Models;

use App\Notifications\AbsenceWarning;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

// One class group of a course in a semester, taught by one instructor.
class Section extends Model
{
    use HasFactory;

    protected $fillable = [
        'course_id', 'number', 'semester', 'instructor_id', 'default_room_id',
        'building', 'room_number', 'latitude', 'longitude',
        'days', 'start_time', 'end_time',
    ];

    // days: "sun_tue_thu" or "mon_wed". start_time / end_time: "HH:MM", e.g. "08:00".

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
    ];

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function instructor()
    {
        return $this->belongsTo(User::class, 'instructor_id');
    }

    public function defaultRoom()
    {
        return $this->belongsTo(Room::class, 'default_room_id');
    }

    public function students()
    {
        return $this->belongsToMany(User::class, 'enrollments', 'section_id', 'student_id')->withTimestamps();
    }

    public function lectureSessions()
    {
        return $this->hasMany(LectureSession::class);
    }

    public function excuses()
    {
        return $this->hasMany(Excuse::class);
    }

    // The lecture running right now, if any. A section has at most one.
    public function openSession()
    {
        return $this->hasOne(LectureSession::class)->where('status', 'open');
    }

    // The section's instructor and admins can start lectures and change attendance.
    public function canManage(User $user): bool
    {
        return $user->role === 'admin' || $this->instructor_id == $user->id;
    }

    public function hasStudent(User $user): bool
    {
        return $this->students()->where('users.id', $user->id)->exists();
    }

    // How many of this section's lectures the student was absent from (excused ones don't count).
    public function absencesOf(User $student): int
    {
        return $this->absences()->where('student_id', $student->id)->count();
    }

    // The same for the whole class, in one query: [student id => absences].
    // Students who were never absent are not in it.
    public function absencesByStudent(): Collection
    {
        return $this->absences()
            ->selectRaw('student_id, count(*) as total')
            ->groupBy('student_id')
            ->pluck('total', 'student_id');
    }

    private function absences(): Builder
    {
        return AttendanceRecord::where('status', 'absent')
            ->whereHas('lectureSession', fn ($lecture) => $lecture->where('section_id', $this->id));
    }

    // Students may miss `max_absences` lectures; one more and they are barred from the section.
    public function isBarredAfter(int $absences): bool
    {
        return $absences > $this->course->max_absences;
    }

    // Call this right after a student is marked absent: it notifies them if they now have
    // 1 or 0 absences left.
    public function warnAboutAbsences(User $student): void
    {
        $remaining = $this->course->max_absences - $this->absencesOf($student);

        if ($remaining === 1 || $remaining === 0) {
            $student->notify(new AbsenceWarning($this->course, $remaining));
        }
    }
}

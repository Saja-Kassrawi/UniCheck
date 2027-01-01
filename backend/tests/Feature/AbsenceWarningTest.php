<?php

namespace Tests\Feature;

use App\Models\LectureSession;
use App\Models\Section;
use App\Models\User;
use App\Notifications\AbsenceWarning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Support\Facades\Notification;
use Kreait\Firebase\Exception\Messaging\ApiConnectionFailed;
use Kreait\Firebase\Exception\Messaging\NotFound;
use Kreait\Firebase\Messaging\MessageTarget;
use Kreait\Firebase\Messaging\SendReport;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AbsenceWarningTest extends TestCase
{
    use RefreshDatabase;

    private Section $section;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->section = Section::factory()->create(); // 6 absences allowed
        $this->student = User::factory()->create();
        $this->section->students()->attach($this->student);
        Sanctum::actingAs($this->section->instructor);
    }

    // Past lectures of the section that the student missed.
    private function missLectures(int $count, string $status = 'absent'): void
    {
        for ($i = 0; $i < $count; $i++) {
            LectureSession::factory()->for($this->section)->create()->attendanceRecords()->create([
                'student_id' => $this->student->id, 'status' => $status, 'source' => 'auto', 'recorded_at' => now(),
            ]);
        }
    }

    // Starts a lecture and ends it without the student checking in.
    private function endLecture(): void
    {
        $lecture = LectureSession::factory()->open()->for($this->section)->create();
        $this->postJson("/api/sessions/{$lecture->id}/close")->assertOk();
    }

    private function mark(LectureSession $lecture, string $status): void
    {
        $this->putJson("/api/sessions/{$lecture->id}/attendance/{$this->student->id}", ['status' => $status])
            ->assertSuccessful();
    }

    public function test_student_is_warned_when_one_absence_is_left(): void
    {
        $this->missLectures(4);

        $this->endLecture(); // absence 5 of 6

        Notification::assertSentTo($this->student, function (AbsenceWarning $warning) {
            $message = $warning->toFcm($this->student)->notification;

            return $warning->remaining === 1
                && $message->title === $this->section->course->code.': 1 absence left'
                && $message->body === 'You have used 5 of 6 allowed absences.';
        });
    }

    public function test_student_is_told_when_the_limit_is_reached(): void
    {
        $this->missLectures(5);

        $this->endLecture(); // absence 6 of 6

        Notification::assertSentTo($this->student, function (AbsenceWarning $warning) {
            $message = $warning->toFcm($this->student)->notification;

            return $warning->remaining === 0
                && $message->title === $this->section->course->code.': absence limit reached'
                && str_contains($message->body, '6 of 6 used');
        });
    }

    public function test_no_warning_with_more_absences_left_or_past_the_limit(): void
    {
        $this->missLectures(3);
        $this->endLecture(); // absence 4 of 6
        Notification::assertNothingSent();

        $this->missLectures(2);
        $this->endLecture(); // absence 7 of 6
        Notification::assertNothingSent();
    }

    public function test_excused_lectures_and_other_sections_do_not_count(): void
    {
        $this->missLectures(4, 'excused');
        $otherSection = LectureSession::factory()->create();
        $otherSection->attendanceRecords()->create([
            'student_id' => $this->student->id, 'status' => 'absent', 'source' => 'auto', 'recorded_at' => now(),
        ]);

        $this->endLecture(); // absence 1 of 6

        Notification::assertNothingSent();
    }

    public function test_students_who_came_are_not_warned(): void
    {
        $this->missLectures(5);
        $lecture = LectureSession::factory()->open()->for($this->section)->create();
        $this->mark($lecture, 'present');

        $this->postJson("/api/sessions/{$lecture->id}/close")->assertOk();

        Notification::assertNothingSent();
    }

    public function test_marking_absent_by_hand_warns_only_once(): void
    {
        $this->missLectures(4);
        $lecture = LectureSession::factory()->open()->for($this->section)->create();

        $this->mark($lecture, 'absent');
        $this->mark($lecture, 'absent'); // tapped again
        $this->postJson("/api/sessions/{$lecture->id}/close")->assertOk();

        Notification::assertSentToTimes($this->student, AbsenceWarning::class, 1);
    }

    public function test_marking_present_or_excused_by_hand_does_not_warn(): void
    {
        $this->missLectures(5);
        $lecture = LectureSession::factory()->open()->for($this->section)->create();

        $this->mark($lecture, 'present');
        $this->mark($lecture, 'excused');

        Notification::assertNothingSent();
    }

    public function test_a_phone_that_deleted_the_app_is_forgotten(): void
    {
        $login = $this->loginWithPushToken('dead-token');

        $this->failWith(['report' => SendReport::failure(MessageTarget::with('token', 'dead-token'), new NotFound('Not registered'))]);

        $this->assertNull($login->fresh()->fcm_token);
    }

    public function test_a_connection_problem_keeps_the_phone_and_tries_again(): void
    {
        $login = $this->loginWithPushToken('good-token');

        try {
            $this->failWith(['report' => SendReport::failure(MessageTarget::with('token', 'good-token'), new ApiConnectionFailed('No internet'))]);
            $this->fail('The job must fail, so the queue tries again.');
        } catch (ApiConnectionFailed) {
            $this->assertSame('good-token', $login->fresh()->fcm_token);
        }
    }

    public function test_an_error_before_reaching_firebase_does_not_hide_the_real_reason(): void
    {
        $this->failWith(['exception' => new \RuntimeException('Key file is missing')]);

        $this->expectNotToPerformAssertions();
    }

    private function loginWithPushToken(string $fcmToken): PersonalAccessToken
    {
        $login = $this->student->createToken('phone-1')->accessToken;
        $login->forceFill(['fcm_token' => $fcmToken])->save();

        return $login;
    }

    // What Laravel does when a push notification isn't delivered.
    private function failWith(array $data): void
    {
        event(new NotificationFailed($this->student, new AbsenceWarning($this->section->course, 1), 'fcm', $data));
    }
}

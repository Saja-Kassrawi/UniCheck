<?php

namespace App\Notifications;

use App\Models\Course;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use NotificationChannels\Fcm\FcmChannel;
use NotificationChannels\Fcm\FcmMessage;
use NotificationChannels\Fcm\Resources\Notification as FcmNotification;

// Tells a student that they have 1 or 0 absences left in a course.
// Sent in the background by `php artisan queue:work`, so ending a lecture stays fast.
class AbsenceWarning extends Notification implements ShouldQueue
{
    use Queueable;

    // If Firebase can't be reached, try 3 times, 30 seconds apart.
    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(public Course $course, public int $remaining) {}

    public function via(object $notifiable): array
    {
        return [FcmChannel::class];
    }

    public function toFcm(object $notifiable): FcmMessage
    {
        return new FcmMessage(notification: new FcmNotification(
            title: $this->title(),
            body: $this->body(),
        ));
    }

    public function title(): string
    {
        $code = $this->course->code;

        return $this->remaining === 0 ? "$code: absence limit reached" : "$code: 1 absence left";
    }

    public function body(): string
    {
        $max = $this->course->max_absences;

        if ($this->remaining === 0) {
            return "You have no absences left ($max of $max used). Another absence may bar you from the final exam.";
        }

        return 'You have used '.($max - 1)." of $max allowed absences.";
    }
}

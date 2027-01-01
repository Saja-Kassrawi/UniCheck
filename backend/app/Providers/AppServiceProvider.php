<?php

namespace App\Providers;

use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // API docs (/docs/api): add an "Authorize" button for the token from /api/auth/login.
        Scramble::configure()->withDocumentTransformers(function (OpenApi $openApi) {
            $openApi->secure(SecurityScheme::http('bearer'));
        });

        // Give up on Firebase after 10 seconds. Without a limit, one stuck request stops
        // `queue:work`, and then no notifications are sent at all.
        config(['firebase.projects.app.http_client_options.timeout' => 10]);

        // A push notification wasn't delivered.
        Event::listen(function (NotificationFailed $event) {
            $report = $event->data['report'] ?? null;
            if (! $report) {
                return; // not an answer from Firebase (e.g. the key file is missing): the job fails by itself
            }

            // The app was deleted from that phone: forget its token.
            if ($report->messageWasSentToUnknownToken()) {
                PersonalAccessToken::where('fcm_token', $report->target()->value())->update(['fcm_token' => null]);

                return;
            }

            // Anything else, e.g. no internet: fail the job, so the queue logs it and tries again.
            throw $report->error();
        });
    }
}

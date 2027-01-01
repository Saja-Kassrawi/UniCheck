<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Device;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

class DeviceController extends Controller
{
    /**
     * My phones (students).
     *
     * Every phone the student has logged in from. `is_this_phone` marks the one making the request.
     */
    public function index(Request $request)
    {
        $currentToken = $request->user()->currentAccessToken()?->name;

        $devices = $request->user()->devices()->orderByDesc('last_used_at')->get();

        foreach ($devices as $device) {
            $device->is_this_phone = $device->tokenName() === $currentToken;
        }

        return $devices;
    }

    /**
     * Save this phone's push notification token (students).
     *
     * The app sends the token it got from Firebase every time it opens. Absence warnings are
     * sent to it until the phone is logged out or removed.
     */
    public function updatePushToken(Request $request)
    {
        $request->validate(['fcm_token' => 'required|string|max:500']);

        $login = $request->user()->currentAccessToken();

        // A phone only gets the notifications of the last user who logged in on it.
        PersonalAccessToken::where('fcm_token', $request->fcm_token)
            ->where('id', '!=', $login->id)
            ->update(['fcm_token' => null]);

        $login->forceFill(['fcm_token' => $request->fcm_token])->save();

        return response()->noContent();
    }

    /**
     * Remove one of my phones.
     *
     * For a lost or sold phone: it is logged out, and another student can use it after that.
     */
    public function destroy(Request $request, Device $device)
    {
        if ($device->student_id != $request->user()->id) {
            abort(404);
        }

        // Log the phone out.
        $request->user()->tokens()->where('name', $device->tokenName())->delete();
        $device->delete();

        return response()->noContent();
    }
}

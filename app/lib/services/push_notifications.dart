import 'dart:async';

import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';

import '../apis/phones_api.dart';

/// Push notifications from Firebase, for students: "1 absence left" and
/// "absence limit reached". The backend decides when to send them.
class PushNotifications {
  /// Android only for now. iPhones also need an Apple developer account, a push key in
  /// Firebase and GoogleService-Info.plist; instructors on the web don't get any.
  static bool get _supported =>
      !kIsWeb && defaultTargetPlatform == TargetPlatform.android;

  static List<StreamSubscription> _subscriptions = [];

  /// Asks for permission and tells the server where to send this phone's notifications.
  ///
  /// Android shows them by itself while the app is closed or in the background. While the
  /// app is open it doesn't, so [onMessage] gets the text to show. [onOpened] is called when
  /// the student taps a notification and the app comes back to the front.
  static Future<void> start({
    required void Function(String text) onMessage,
    required void Function() onOpened,
  }) async {
    if (!_supported) return;

    try {
      await Firebase.initializeApp();
      final messaging = FirebaseMessaging.instance;
      await messaging.requestPermission();

      stop();
      _subscriptions = [
        FirebaseMessaging.onMessage.listen((message) {
          final notification = message.notification;
          if (notification == null) return;
          onMessage('${notification.title}\n${notification.body}');
        }),
        FirebaseMessaging.onMessageOpenedApp.listen((_) => onOpened()),
        // ignore: deprecated_member_use
        messaging.onTokenRefresh.listen(_sendToken),
      ];

      // Sent every time the app opens, so the server always has the newest one.
      // The newer register() gives another kind of ID, which the backend's Firebase package
      // (kreait/firebase-php) can't send to yet, so this uses getToken() on purpose.
      // ignore: deprecated_member_use
      final token = await messaging.getToken();
      if (token != null) await _sendToken(token);
    } catch (e) {
      // The app works without notifications, e.g. on phones without Google Play services.
      debugPrint('Push notifications are off: $e');
    }
  }

  /// Stops listening, when the student logs out.
  static void stop() {
    for (final subscription in _subscriptions) {
      subscription.cancel();
    }
    _subscriptions = [];
  }

  static Future<void> _sendToken(String token) async {
    try {
      await PhonesApi.savePushToken(token);
    } catch (e) {
      // No internet: it's sent again the next time the app opens.
      debugPrint("Couldn't save the push token: $e");
    }
  }
}

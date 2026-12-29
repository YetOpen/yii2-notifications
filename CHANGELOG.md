# CHANGELOG

## 0.4.2 Dec 29, 2026

- Security: `default/delete-all` deletes only the notifications of the logged-in user. It emptied the whole
  table, scheduled notifications not sent yet included, for any logged-in user. Broadcast notifications
  (`user_id = 0`) are one row shared by everyone and are not deleted.
- Security: `default/read` marks only a notification that the user can see (their own or a broadcast one), where
  it took the id of anyone's.
- Security: `default/read`, `default/read-all` and `default/delete-all` accept POST only, with the CSRF token: a
  link on another site was enough to run them. The widget and the notifications page are updated; an application
  that calls these actions from its own code or views must send a POST.
- `default/delete-all` updates the realtime counter.

## 0.4.1 Dec 3, 2026

- Web push: `WebChannel` reads the push services' answers again. It sent each device with
  `sendOneNotification()`, which consumes the report, so the `flush()` after it returned nothing:
  `sendNotification()` always answered `false`, and a subscription the push service reported
  gone (404/410) was never deleted — every later notification was sent to it again. Devices are
  now queued and sent in one `flush()`. The notification's urgency and TTL are passed too, where
  they were ignored: a notification lives `Notification::DEFAULT_TTL` (2 hours) unless it sets its
  own, instead of the push service's default of 4 weeks.

- Web push: the service worker is registered for the application root. The widget's default scope
  was `./`, resolved against the page, so with pretty URLs it was the page's directory (`/site/`),
  outside the script's own directory (`/notifications/web-push-notification/`): the browser
  refused to register the worker and never asked for the notification permission. The default
  scope is now the application's base URL, and the `service-worker` action allows it with a
  `Service-Worker-Allowed` header. Without pretty URLs page and script both sit at the root, so the
  scope and the existing registrations stay the same.

- Security, web push: a subscription's endpoint must be a known push service
  (`WebPushSubscription::$pushServiceHosts`: FCM, Mozilla, Windows, Apple — https, default port).
  `WebChannel` sends every notification with a request from the server to the stored endpoint, and
  the endpoint came from the browser unchecked, so any user allowed to subscribe could make the
  server send requests to a host of their choosing, internal ones included (SSRF). `subscribe`
  answers 400 for such an endpoint, `getUserSubscriptions()` skips (and logs) rows already stored
  with one, and `WebChannel` no longer follows redirects. An application whose users' browsers use
  another push service adds its host to `WebPushSubscription::$pushServiceHosts`.

- Web push: when the VAPID key pair is changed, `web-notifications.js` replaces a browser
  subscription made with the old public key (which no longer receives pushes, and makes the
  browser refuse a new subscription) with one made with the current key, without asking the user
  again. It also subscribes only after checking for an existing subscription (it used to call
  `subscribe()` before the check had completed).
- Web push: `subscribe` and `unsubscribe` no longer disable CSRF validation and accept POST only.
  They read the subscription from the raw body whatever its content type, so another site could
  post a subscription with its own endpoint for the logged-in user and receive their
  notifications. The widget passes the CSRF token to the script, which sends it as `X-CSRF-Token`.
- Web push: a request without a valid subscription gets a 400 instead of an error on
  `http\Exception\InvalidArgumentException`, a class that exists only with the PECL `http` extension.

## 0.4.0 Sep 16, 2026

- Added realtime push for the `screen` channel badge, via `Module::$counter_notifier`
  (`base\NotificationCounterNotifier`) and new `realtimeClient`/`realtimeTopic`/`realtimeAsset`
  widget options. Falls back to polling when unset, same as before.
- `model\Notifications::countUnseenFor()` is now the single query behind the badge count, shared by
  polling and push.
- Fixed the badge racing itself when the dropdown is opened (`showList()`'s client-side decrement vs
  the server-side update).
- `DefaultController` now notifies the counter after its raw-SQL `seen` updates, which never fired an
  ActiveRecord event.
- Fixed: notifications with no `send_at` (i.e. not scheduled) were never counted or listed by the
  badge, since `send_at <= now` excludes `NULL` rows in SQL.
- `Module::send()` now publishes the counter once per call instead of once per channel.
- Fixed implicit nullable parameter for PHP 8.5 compatibility

## 0.3.6 Jul 18, 2024

- CS fixes
- Fixed notification not sent even if the user was confirmed
- Improved attachments handling to email notifications.

## 0.3.5 Jul 21, 2023

- Added parameter to prevent sending of notifications to non-active users (blocked or not confirmed). 

## 0.3.4 May 17, 2023

- Fixed default alias in `Module::$attachmentsPath`
- Fixed name of method after library update in `WebChannel`

## 0.3.3 April 3, 2023

- Fixed receiver on the channel when multiple notifications are sent;
- Fixed `NotificationsAsset::$sourcePath`.
- Fixed typos.
 
## 0.3.2 May 19, 2022

- Fixed caching of channels in worker;
- Commands controller no longer extends [yii\queue\cli\Command] since its methods are no longer required and keeping it
  caused some errors;
- Fixed an error that prevented the worker to set correctly the language of the notifications.

## 0.3.1 November 9, 2021

- Adds worker so that notifications can be sent at another time;
- The email channel now passes a parameter 'language' to the view of the mailer.

## 0.2 October 11, 2021

- Refactoring and improvements from the original repository

## 0.1 October 11, 2017

- First release

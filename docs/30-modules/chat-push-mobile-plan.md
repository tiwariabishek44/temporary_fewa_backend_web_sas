# Chat Push Notifications — Mobile (Flutter) Implementation Plan

> Backend is done. Chat messages are delivered as **background FCM push only** —
> they are intentionally **NOT** written to the in-app notifications inbox
> (`GET /api/v1/notifications`). This mirrors WhatsApp/Telegram: a chat ping is an
> OS notification, not an inbox item. This doc is the handoff for the Flutter app.

---

## 1. The push payload contract (what the backend sends)

Every chat message fires one FCM message per eligible recipient. Both the
`notification` block (so the OS auto-displays when backgrounded) and a `data`
block (so the app has structured content in every state) are sent.

**`notification` block**
| field | value |
|-------|-------|
| `title` | DM → sender name. Group → group name. |
| `body`  | DM → message preview (≤120 chars). Group → `"Sender: preview"`. Attachment with no text → "Sent an attachment". |

**`data` block** (all values are strings — FCM requirement)
| key | example | use |
|-----|---------|-----|
| `type` | `chat_message_received` | Route this notification as a chat ping. |
| `chat_id` | `"42"` | **Deep-link target** — open this chat. |
| `chat_type` | `dm` / `group` | UI hint. |
| `message_id` | `"9183"` | Dedupe / scroll-to. |
| `sender_type` | `user` / `admin` | `admin` = a support/staff message. |
| `link` | `/chats/42` | Convenience mirror of the target. |
| `title`, `body` | (same as above) | Fallback for the data-only / foreground path. |
| `notification_id` | `""` | Empty on purpose — chat pings are not persisted, so there is no inbox id. **Do not** call mark-as-read with this. |

**Delivery config already set server-side:** Android `priority: high` +
`channel_id: high_importance_channel` + `sound: default`; APNs `apns-priority: 10`
+ `sound: default`.

### When the backend sends (and does NOT send)
- Sent to every **active user participant** of the chat **except the sender**.
- **Not** sent to a participant who muted the chat (`muted_until` in the future).
- **Not** sent to a user who turned off the preference (see §3).
- **Not** sent to admins (admins have no device tokens in this model).
- Admin→member messages **do** currently push (`sender_type: admin`). Flag if you
  want those suppressed.

---

## 2. Device token registration (prerequisite)

Push only reaches users with an active row in `device_tokens`. The app must
register the FCM token on login and on refresh.

- **Register / upsert:** `POST /api/v1/devices`
  ```json
  { "token": "<fcm-token>", "platform": "android|ios|web", "subscribed": true }
  ```
  (idempotent upsert keyed on `token`; sets `is_active`, `last_seen_at`.)
- **Remove on logout:** `DELETE /api/v1/devices/{token}`
- Re-register on `FirebaseMessaging.instance.onTokenRefresh`.

> If tokens aren't registered, **no chat push will ever arrive** — verify this first.

---

## 3. Preference toggle ("Chat notifications" switch)

Backed by `users.push_notifications_chat_enabled` (default **true**). Wired into
the existing profile endpoint — no new endpoint.

- **Read:** `GET /api/v1/me/profile` → `data.profile.push_notifications_chat_enabled` (bool)
- **Write:** `PATCH /api/v1/me/profile`
  ```json
  { "push_notifications_chat_enabled": false }
  ```
  Response echoes the new value at `data.profile.push_notifications_chat_enabled`.

Build a switch in the app's notification settings screen bound to this field.
When off, the server skips push for that user entirely.

---

## 4. Flutter implementation steps

### 4.1 Dependencies & platform setup
- `firebase_core`, `firebase_messaging`, `flutter_local_notifications`.
- **Android:** declare the `high_importance_channel` notification channel (id must
  match exactly) with high importance; without it, Android 8+ won't display.
  Add `POST_NOTIFICATIONS` runtime permission for Android 13+.
- **iOS:** enable Push Notifications + Background Modes (remote notifications)
  capabilities; upload the APNs key to Firebase; call
  `requestPermission()` and register for remote notifications.

### 4.2 Token lifecycle
- On login / app start (after auth): get `getToken()`, `POST /api/v1/devices`.
- Listen to `onTokenRefresh` → re-register.
- On logout: `DELETE /api/v1/devices/{token}`.

### 4.3 Handle the three delivery states (key by `data.type == "chat_message_received"`)
1. **Background / terminated:** OS shows the notification automatically (the
   `notification` block is present). Handle taps:
   - `getInitialMessage()` (terminated → tapped) and
     `onMessageOpenedApp` (background → tapped) → read `data.chat_id` → navigate
     to that chat screen.
2. **Foreground:** FCM does **not** auto-display. In `onMessage`:
   - If the user is **currently viewing that `chat_id`** → do nothing (just let
     the chat stream/poll update). **Suppress the banner** — this is the one
     suppression the server can't do for you.
   - Otherwise → show a local notification via `flutter_local_notifications`
     using the `high_importance_channel`, carrying `chat_id` in the payload for
     tap → navigate.
3. **Background isolate (optional):** register
   `FirebaseMessaging.onBackgroundMessage` only if you need to update a local
   unread badge/count from `data`. Keep it lightweight.

### 4.4 Navigation / deep-link
- Single entry point: `openChat(chatId)` that pushes the chat screen.
- Called from: foreground local-notification tap, `onMessageOpenedApp`,
  `getInitialMessage`. Guard against double-navigation when the chat is already on top.

### 4.5 Unread & read state
- Chat unread/read uses the **existing chat endpoints**, not the notifications
  inbox: `markRead` via the chat read endpoint, unread count via the chat list /
  unread-count endpoints. Push is purely a real-time ping — never reconcile chat
  state from the push payload alone; treat it as "go fetch / a message arrived".
- Do **not** route chat pings into the in-app notifications list UI; that list is
  for persisted notifications (membership, payments, notices, etc.) and will
  never contain chat items.

### 4.6 Settings UI
- Add the "Chat notifications" switch (see §3). On change, `PATCH` the profile and
  optimistically update local state; revert on failure.

---

## 5. Test checklist (device/emulator)
- [ ] Token registers on login (`device_tokens` row created, `is_active = true`).
- [ ] DM from user B → user A: A gets a push when app is **terminated**, **background**, and **foreground-but-on-another-screen**.
- [ ] A is **on that exact chat** in foreground → **no** banner; messages still appear live.
- [ ] Tapping the push (all 3 states) opens the correct chat.
- [ ] Group message → title = group name, body = `Sender: text`.
- [ ] Attachment-only message → body reads "Sent an attachment".
- [ ] Toggle off in settings → no further chat push; toggle on → resumes.
- [ ] Muting a chat (existing mute) → no push for that chat.
- [ ] Chat pings never appear in the in-app notifications inbox screen.
- [ ] Logout → `DELETE /api/v1/devices/{token}`; no push after logout.

---

## 6. Open product decisions (confirm with backend owner)
- **Admin→member messages push** with `sender_type: admin`. Suppress? (one-line server filter.)
- **No batching:** rapid-fire messages each push. Add server-side coalescing later if noisy.

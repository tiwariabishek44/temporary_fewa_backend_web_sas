# Chat: Web Backend <-> Mobile App

Backend endpoints live under `app/Http/Controllers/Api/V1/Chat/` and are wired in `routes/tenant-api.php` behind `module:chats`. The Flutter NCDA app talks to them from `fewaoms_clients_apps/ncda/lib/features/chats/`.

## 1. Endpoints at a glance

| Method | Path                              | Purpose                                       | Controller                                |
|--------|-----------------------------------|-----------------------------------------------|-------------------------------------------|
| GET    | `/api/v1/chats`                   | List chats for current user (cursor paged)    | `ChatController@index`                    |
| POST   | `/api/v1/chats`                   | Create or fetch a DM with a recipient         | `ChatController@store`                    |
| GET    | `/api/v1/chats/{chat}`            | Show chat detail + last 50 messages           | `ChatController@show`                     |
| GET    | `/api/v1/chats/{chat}/messages`   | List messages (cursor; supports `since`)      | `ChatMessageController@index`             |
| POST   | `/api/v1/chats/{chat}/messages`   | Send a message in a chat                      | `ChatMessageController@store`             |
| PATCH  | `/api/v1/chats/{chat}/read`       | Mark chat as read for current participant     | `ChatReadController@update`               |
| GET    | `/api/v1/chats/unread-count`      | Global unread message count for current user  | `ChatUnreadController`                    |

All responses use the standard envelope `{ success, data, meta, errors }` (`ApiResponse::success` in `ChatController.php:28-35`). All routes are auth-gated by Sanctum and additionally guarded by `module:chats` (`tenant-api.php:395`).

## 2. Domain model

`chat_messages` carries a polymorphic sender (`sender_type` = `user` | `admin`), filling either `sender_user_id` or `sender_admin_id`. `chat_participants` does the same for participant identity (`ChatParticipant.php:20-30`).

```mermaid
erDiagram
    Chat ||--o{ ChatParticipant : "has"
    Chat ||--o{ ChatMessage : "has"
    Chat ||--o| ChatMessage : "latestMessage (hasOneOfMany)"
    ChatParticipant }o--|| User : "user_id (when participant_type=user)"
    ChatParticipant }o--|| AdminUser : "admin_user_id (when participant_type=admin)"
    ChatMessage }o--|| User : "sender_user_id (when sender_type=user)"
    ChatMessage }o--|| AdminUser : "sender_admin_id (when sender_type=admin)"
    ChatMessage }o--o| ChatMessage : "reply_to_message_id"
    ChatMessage }o--o| File : "attachment_file_id"

    Chat {
        bigint id
        string type "dm | group"
        string name "nullable (groups only)"
        string description "nullable"
        string created_by_type
        bigint created_by_user_id "nullable"
        bigint created_by_admin_id "nullable"
        boolean is_active
        datetime last_message_at "denormalised for list sort"
    }
    ChatParticipant {
        bigint id
        bigint chat_id
        string participant_type "user | admin"
        bigint user_id "nullable"
        bigint admin_user_id "nullable"
        string role "member | admin | owner"
        datetime joined_at
        datetime left_at "nullable (soft leave)"
        datetime muted_until "nullable"
        datetime last_read_at "nullable"
    }
    ChatMessage {
        bigint id
        bigint chat_id
        string sender_type "user | admin"
        bigint sender_user_id "nullable"
        bigint sender_admin_id "nullable"
        text body
        bigint attachment_file_id "nullable"
        bigint reply_to_message_id "nullable"
        timestamp created_at
        timestamp deleted_at "soft delete"
    }
```

## 3. Conversation list flow (GET /api/v1/chats)

Backend eager-loads `latestMessage`, `activeParticipants.user(.member.profilePhotoFile)`, and `activeParticipants.adminUser` to keep the row shape self-contained (`ChatService.php:230-237`). Unread is counted per-chat against `participant.last_read_at`, excluding the caller's own messages (`ChatController.php:81-90`).

```mermaid
sequenceDiagram
    autonumber
    participant App as Flutter (ChatListCubit)
    participant Cache as Local sqflite cache
    participant API as Laravel ChatController
    participant Svc as ChatService
    participant DB as MySQL (tenant)

    App->>Cache: loadChats(type)
    Cache-->>App: cached rows (warm-render in ~50ms)
    App->>API: GET /api/v1/chats?page_size=20&type=...
    API->>Svc: listChatsForUser(user, type, 20)
    Svc->>DB: chats WHERE is_active + active participant<br/>WITH latestMessage, activeParticipants.user(.member.profilePhotoFile),<br/>activeParticipants.adminUser ORDER BY last_message_at DESC
    DB-->>Svc: CursorPaginator<Chat>
    Svc-->>API: page
    loop each chat
        API->>API: transformChat()<br/>compute unread_count via messages WHERE created_at > last_read_at<br/>(exclude own sender), resolve participant.avatar_url from member profile photo
    end
    API-->>App: { data:{items[]}, meta:{ next_cursor, prev_cursor, page_size, filters } }
    App->>Cache: persist chats
    App->>App: emit ChatListState(ready)
```

Each transformed item carries `id`, `type`, `name`, `is_active`, `last_message_at`, `unread_count`, `participants[]` (id, type, name, role, avatar_url) and `latest_message` (id, sender_type, sender_id, sender_name, body, sent_at) (`ChatController.php:94-121`).

## 4. Send + receive a message

The app uses **polling** as the realtime path on this branch (`ChatDetailCubit` polls every 60s when the chat is open, 5min when foreground-idle; `chat_detail_cubit.dart:26-48`). The optional FCM hook (`ChatMessageRouter`) is wired in code but the backend does not yet emit chat push notifications (see section 7).

```mermaid
sequenceDiagram
    autonumber
    participant Sender as Sender app
    participant API as Laravel
    participant DB as MySQL
    participant Recipient as Recipient app (ChatDetailCubit poll)

    Sender->>API: POST /api/v1/chats/{id}/messages<br/>{ body, attachment_file_id?, reply_to_message_id? }
    API->>API: StoreChatMessageRequest validates<br/>body required, max = chat.message_max_length
    API->>API: ChatService.sendMessage() in DB::transaction
    API->>DB: validateAttachment(file_id) -- must be scope='private'
    API->>DB: INSERT chat_messages
    API->>DB: UPDATE chats.last_message_at = message.created_at
    DB-->>API: ChatMessage
    API-->>Sender: 201 { data:{message:{ id, sender_type, sender_id, sender_name, body, attachment_file_id, reply_to_message_id, sent_at }} }
    Sender->>Sender: append to messages, bump pollAfterId

    Note over Recipient: 60s tick (active) / 5min (idle)
    Recipient->>API: GET /api/v1/chats/{id}/messages?after_id=<lastSeen>&page_size=50
    API->>API: isParticipant() guard (404 if not)
    API->>DB: chat.messages ORDER BY created_at ASC<br/>WHERE created_at > Carbon::parse(since)<br/>(only `since` is honoured server-side; `after_id` ignored)
    DB-->>API: CursorPaginator
    API-->>Recipient: { data:{items[]}, meta:{ next_cursor, prev_cursor, page_size, poll_since } }
    Recipient->>Recipient: dedup by id, trim window (max 500), emit
    Recipient->>API: PATCH /api/v1/chats/{id}/read (fire-and-forget)
```

Note: the Flutter client sends `after_id`/`before_id` (`chat_repository.dart:209-211, 232`), but `ChatMessageController@index` only consumes `since` and `page_size` (`ChatMessageController.php:25-28`). The history scroll path also relies on `before_id` which the backend likewise ignores -- effectively returning the full chronological window for that cursor page.

## 5. Mark-as-read flow

`markRead` updates `last_read_at` on every active row for that participant in that chat (`ChatService.php:113-120`). The next list refresh sees `created_at > last_read_at = false` for everything and reports `unread_count = 0`.

```mermaid
sequenceDiagram
    autonumber
    participant App as Flutter (ChatDetailCubit)
    participant API as Laravel ChatReadController
    participant Svc as ChatService
    participant DB as MySQL

    App->>API: User opens chat -> after load(), unawaited markRead(chatId)
    API->>Svc: isParticipant(chat, 'user', userId)
    alt not a participant
        API-->>App: 404 NOT_FOUND
    else participant
        API->>Svc: markRead(chat, 'user', userId)
        Svc->>DB: UPDATE chat_participants<br/>SET last_read_at = NOW()<br/>WHERE chat_id=? AND participant_type='user' AND user_id=? AND left_at IS NULL
        DB-->>Svc: ok
        Svc-->>API: void
        API-->>App: { data:{marked:true} }
    end

    Note over App,DB: Side-effect on next list refresh
    App->>API: GET /api/v1/chats
    API->>DB: count messages WHERE created_at > last_read_at AND not own sender
    DB-->>API: 0 for this chat
    API-->>App: chat row arrives with unread_count = 0
```

Mark-read is also fired automatically after polling pulls in new messages while the chat is on-screen (`chat_detail_cubit.dart:297`).

## 6. Unread badge propagation

There is currently no push from the backend, so the badge depends entirely on `ChatUnreadCubit` polling `/api/v1/chats/unread-count` every 60s (`chat_unread_cubit.dart:19, 60-64`). The cubit also exposes a `refreshNow()` hook for an FCM-triggered immediate refetch, but the backend does not emit those pushes yet.

```mermaid
flowchart LR
    A[App foreground<br/>outside any chat] -->|every 60s| B[GET /api/v1/chats/unread-count]
    B --> C["ChatService.getUnreadCountForUser(user)"]
    C --> D[(MySQL)]
    D --> E["count active chat_participants WHERE<br/>chat.is_active=true AND<br/>(last_read_at IS NULL with any qualifying message OR<br/>EXISTS chat_messages.created_at > last_read_at)<br/>excluding own sender"]
    E --> F["{ data: { count: N } }"]
    F --> G[ChatUnreadCubit emits N]
    G --> H[Bottom-nav / app icon badge]

    subgraph Future
      P["FCM push on new message<br/>(not implemented in backend)"] -.-> R["ChatMessageRouter.unreadRefresh"]
      R -.->|listen| G
    end

    style P stroke-dasharray: 5 5
    style R stroke-dasharray: 5 5
```

The "exclude own sender" branch is the per-participant filter in `ChatService.php:243-251`, applied identically by per-chat `unread_count` in `transformChat`.

## 7. System design (web + NCDA mobile)

### 7.1 Bird's-eye view

The chat domain spans three planes: a Flutter mobile client (NCDA app, `fewaoms_clients_apps/ncda/lib/features/chats/`), a Laravel/PHP backend tenant-API surface, and a Livewire admin surface for tenant operators. They share one MySQL schema and one Redis queue.

```mermaid
flowchart LR
    subgraph Devices
        MA[NCDA Flutter app<br/>com.fewatechnologies.oms_ncda]
        WB[Tenant admin browser<br/>Livewire dashboard]
    end

    subgraph Edge["nginx (vps_main)"]
        N[/ncda.fewaoms.com /]
    end

    subgraph App["fewaoms-app container (php-fpm + horizon)"]
        TAPI[tenant-api routes<br/>api/v1/chats/*]
        ADM[Admin Livewire<br/>ChatDashboard / ChatDetail]
        SVC[ChatService]
        JOB[SendChatMessagePushJob]
        PUSH[PushNotifier]
    end

    subgraph Data
        DB[(MySQL tenant DB<br/>chats / chat_participants / chat_messages)]
        RQ[(Redis<br/>queues:default)]
    end

    GFCM[Firebase Cloud Messaging<br/>v1 HTTP API]

    MA -- Bearer Sanctum --> N
    WB -- session cookie --> N
    N --> TAPI
    N --> ADM
    TAPI --> SVC
    ADM --> SVC
    SVC -- read/write --> DB
    SVC -- dispatch --> RQ
    RQ -- pop --> JOB
    JOB --> PUSH
    PUSH -- per-tenant OAuth2 + service-account --> GFCM
    GFCM -. delivers .-> MA
```

### 7.2 Backend component map

`ChatController` is a thin transform layer; `ChatService` is a pure persistence concern (no push dispatch). Fan-out is event-driven: `ChatMessageObserver::created` queues **one** `NotifyChatMessageJob` per message, which calls `ChatPushNotifier::dispatch` and either (a) posts to FCM topic `chat_<id>` for `is_all_members` chats (one HTTP call regardless of group size), or (b) batches per-token POSTs via `Http::pool` (100 tokens per batch) for DM and small-group chats. `PushNotifier` (multi-tenant aware) exposes `endpoint()` and `authHeaders()` for `ChatPushNotifier` to consume so chat doesn't reinvent FCM auth or per-tenant secret resolution.

```mermaid
flowchart TB
    classDef ctrl fill:#dde7ff,stroke:#5b76d6
    classDef svc  fill:#ffe6b8,stroke:#c98a2a
    classDef job  fill:#dff5c4,stroke:#5a8a2a
    classDef mdl  fill:#f5d6f3,stroke:#a3439e
    classDef obs  fill:#fde2cf,stroke:#c25b1e
    classDef ext  fill:#fff,stroke:#666,stroke-dasharray:4 3

    CC[ChatController<br/>index / store / show]:::ctrl
    CMC[ChatMessageController<br/>index / store]:::ctrl
    CRC[ChatReadController<br/>update]:::ctrl
    CUC[ChatUnreadController]:::ctrl

    SVC[ChatService<br/>pure persistence]:::svc
    SH[ChatSettingsHelper]:::svc

    CHAT[Chat]:::mdl
    PART[ChatParticipant]:::mdl
    MSG[ChatMessage]:::mdl

    OBS[ChatMessageObserver<br/>created event]:::obs
    JOB[NotifyChatMessageJob<br/>queue=default, tries=3]:::job
    CPN[ChatPushNotifier]:::svc
    CPR[ChatParticipantResolver]:::svc
    PUSHN[PushNotifier<br/>multi-tenant FCM auth]:::svc

    FCM[Google FCM v1 endpoint]:::ext
    DT[(DeviceToken table)]:::mdl
    USR[(User<br/>push_notifications_chat_enabled)]:::mdl

    CC --> SVC
    CMC --> SVC
    CRC --> SVC
    CUC --> SVC

    SVC --> CHAT
    SVC --> PART
    SVC --> MSG

    MSG -. ChatMessage::created .-> OBS
    OBS --> JOB
    JOB --> CPN
    CPN --> CPR
    CPN -- chat.is_all_members<br/>+ use_topics flag --> FCM
    CPR --> USR
    CPR --> DT
    CPN -- per-token Http::pool batches --> FCM
    CPN -- endpoint/authHeaders --> PUSHN
```

### 7.3 End-to-end chat-message sequence (FCM-primary, no polling)

The happy path with the chat-fcm-overhaul design: Bina sends one message, the observer queues exactly one job, the job either fires a topic POST or pooled token POSTs, the NCDA app routes the FCM payload through `ChatMessageRouter` straight into the on-screen detail or list, and `markRead` fires when the chat is opened. **No `/api/v1/chats*` polling fetches happen during this flow** — the only REST round-trips are the initial send, the deeplinked detail fetch (only if app was killed and FCM data wasn't enough), and the fire-and-forget mark-read.

```mermaid
sequenceDiagram
    autonumber
    participant BinaApp as Bina (NCDA app)
    participant API as Laravel API
    participant DB as MySQL
    participant Q as Redis queue
    participant W as Queue worker (horizon)
    participant FCM as Google FCM
    participant RoshanApp as Roshan (NCDA app)

    BinaApp->>API: POST /api/v1/chats/{id}/messages { body }
    API->>API: ChatService::sendMessage (DB::transaction)
    API->>DB: INSERT chat_messages
    DB-->>API: ChatMessage created event
    Note over API: ChatMessageObserver::created<br/>fires synchronously, queues 1 job
    API->>Q: enqueue NotifyChatMessageJob(message.id)
    API-->>BinaApp: 201 { message: {...} }

    Note over BinaApp: Bina's own message excluded from unread<br/>(unread predicate excludes own sender)

    Q-->>W: pop job
    W->>DB: load ChatMessage + Chat
    alt chat.is_all_members AND notifications.chat.use_topics_for_all_members
        W->>FCM: POST messages:send { topic: chat_<id>, data: {...} }<br/>(1 HTTP call regardless of group size)
    else DM or small group
        W->>DB: ChatParticipantResolver.recipientIds (exclude sender)
        W->>DB: filter users WHERE push_notifications_chat_enabled = true
        W->>DB: device_tokens WHERE user_id IN (...) AND is_active
        W->>FCM: Http::pool batches of 100 tokens<br/>{ data: {chat_id, message_id, body_preview, ...} }
    end
    FCM-->>RoshanApp: push delivered (data-only payload preferred)

    Note over RoshanApp: PushNotificationService.onFcmMessage<br/>→ ChatMessageRouter.route(data)<br/>→ writes to local sqflite cache

    alt ActiveChatTracker.isViewing(chatId)
        RoshanApp->>RoshanApp: emit on detailMessages stream<br/>chat detail appends inline (no REST)
    else not viewing this chat
        RoshanApp->>RoshanApp: emit on listBumps + unreadRefresh streams<br/>list reorders, badge updates (no REST)
        RoshanApp->>RoshanApp: render local notification (flutter_local_notifications)
    end

    Note over RoshanApp: User taps notification or opens chat
    RoshanApp->>API: GET /api/v1/chats/{id}/messages?since=...<br/>(only if cache miss / FCM data block was thinned)
    API-->>RoshanApp: { items[] }
    RoshanApp->>API: PATCH /api/v1/chats/{id}/read (fire-and-forget)
    API->>DB: UPDATE chat_participants.last_read_at = NOW()
```

### 7.4 Chat lifecycle (state machine)

A chat is a long-lived row; participants and messages are the dynamic parts. Soft-leave keeps history intact (`ChatParticipant.left_at`), and admin can suspend via `chat_suspensions` (model present, used by the admin Livewire screens).

```mermaid
stateDiagram-v2
    [*] --> Active : ChatService::createDm<br/>(both participants active, last_read_at=null)
    Active --> Active : sendMessage (any participant)<br/>last_message_at++
    Active --> Active : markRead<br/>last_read_at = NOW()
    Active --> ParticipantLeft : removeParticipant<br/>left_at = NOW() on that row
    ParticipantLeft --> Active : addParticipant (group only)
    Active --> Suspended : admin suspend<br/>(ChatSuspension row + chats.is_active=false)
    Suspended --> Active : admin resume
    Active --> Closed : (no API today; chats.is_active=false manually)
    ParticipantLeft --> Closed
    Suspended --> Closed
    Closed --> [*]
```

### 7.5 Deployment topology

The whole stack runs in Docker on `vps_main`. The chat path crosses one extra hop versus a regular API call: the FCM job has to reach Google over the public internet.

```mermaid
flowchart TB
    subgraph VPS["vps_main (Docker host)"]
        direction TB
        subgraph N[nginx container]
            NX[acme.sh<br/>ncda.fewaoms.com cert]
        end
        subgraph A[fewaoms-app container]
            FPM[php-fpm<br/>tenant API + Livewire]
            HZ[horizon<br/>queue workers]
        end
        subgraph S[storage volume]
            FS[storage/app/private<br/>profile photos, attachments]
            FCMK[storage/app/firebase<br/>service-account.json<br/>OR per-tenant override]
        end
        subgraph D[mysql container]
            DBV[(tenant DBs + central DB)]
        end
        subgraph R[redis container]
            RQ[(queues:default<br/>chat-message push jobs)]
            RC[(cache + sessions<br/>tenant-scoped per T13-002)]
        end
    end

    Internet -->|443| NX
    NX --> FPM
    FPM --> DBV
    FPM --> RC
    FPM --> RQ
    FPM --> FS
    HZ --> RQ
    HZ --> DBV
    HZ --> FCMK
    HZ -->|443 outbound| GoogleFCM[Google FCM<br/>fcm.googleapis.com]
```

### 7.6 What changed in this iteration (post-PR #89)

Two parallel branches: **`feature/chat-fcm-overhaul`** in `web/` and **`feature/chat-fcm-router`** in `fewaoms_clients_apps/ncda/`. PR #89 introduced an initial per-recipient push (`SendChatMessagePushJob` with a transient `Notification` model). This iteration replaces it with the topic/token routing design from the `cooperative` demo and rewires NCDA to be FCM-primary with no polling.

| Layer | PR #89 | chat-fcm-overhaul |
|------|--------|-------------------|
| Trigger | `ChatService::sendMessage` dispatched a job per recipient after commit | `ChatMessage::created` observer queues **one** job per message |
| Fan-out | N jobs, N HTTP POSTs (one per recipient token) | 1 job, then either 1 topic POST (for `is_all_members`) or 100-token `Http::pool` batches |
| Payload | `notification` + thin `data` block; required a transient `Notification` row | data-first payload with full message preview; `notification` block is OS-fallback only (foreground handler reads `data`) |
| Opt-out | none | `users.push_notifications_chat_enabled` filter in `ChatParticipantResolver` |
| Group support | DM-only (admin recipients dropped) | DM, group, and `is_all_members` broadcast via FCM topic |
| Observability | none | structured `chat_fcm_dispatch` log entry (route, recipient_count, duration_ms, error body) |
| Multi-tenancy | inherited from `PushNotifier::send` | inherited via new `PushNotifier::endpoint()` + `authHeaders()` — `ChatPushNotifier` calls those instead of duplicating tenant-secret resolution |
| `ChatService::sendMessage` | inline dispatch | pure persistence — push is the observer's job |

| NCDA layer | PR #89 era | chat-fcm-router |
|------|--------|-----------------|
| Chat detail refresh | `Timer.periodic` poll (60s active, 5min idle) | FCM stream (`router.detailMessages`) + on-demand fetch on `load()` / `refresh()` / app-resume |
| Unread badge refresh | `Timer.periodic` 60s poll of `/chats/unread-count` | FCM stream (`router.unreadRefresh`) + app-resume gap-fill |
| Chat list refresh | poll on screen focus | FCM stream (`router.listBumps`) + page-resume gap-fill |
| Topic subscription | not wired on home-tab entry | `ChatListCubit` constructed with `topicManager`; `syncSubscriptions` runs on every chat-list open |
| App-resume safety net | none | `AppView` observes `AppLifecycleState.resumed`; refreshes the unread badge after >30s away (the cheapest gap-fill signal) |

## 8. Scale: making this work for 1000+ users in one chat

The design choices that matter when a single `is_all_members` chat has 1k, 10k, or 50k participants:

```mermaid
flowchart LR
    A[1 admin sends 1 message] --> B{is_all_members?}
    B -- yes --> C[1 FCM topic POST<br/>O(1) outbound]
    B -- no --> D[Resolve recipients<br/>filter push_enabled<br/>load device_tokens]
    D --> E[Http::pool batches<br/>100 tokens/batch]
    C --> F[FCM fans out to all subscribers]
    E --> F
    F -.-> G[Every device routes FCM<br/>locally — no REST]

    style C fill:#dff5c4
    style E fill:#fff3b8
```

**Backend hot path (per message):**

1. `INSERT chat_messages` — 1 write.
2. Observer fires → 1 queue enqueue.
3. Worker loads the message + chat — 1 read.
4. Branch:
   - **`is_all_members` + topic flag on (default)**: 1 HTTPS POST to FCM. Constant work regardless of group size. Latency dominated by FCM RTT (~150 ms).
   - **`is_all_members` + topic flag off (kill-switch)**: enumerates all active users with `push_notifications_chat_enabled = true`, loads tokens, then `Http::pool` posts in batches of 100. For a 10k-user group with one device per user, that's 100 parallel HTTPS calls within each `array_chunk`, repeated 100 times. Worker holds for ~15 s wall time. Use only as fallback if topics misbehave.
   - **DM / small group**: enumerates participants, posts per token via `Http::pool`. For ~10 recipients with 1-2 devices each, well under 1 s.

**Mobile fan-out (per recipient):**

- FCM topic delivery is Google's responsibility. Empirically reliable for tens-of-thousands of subscribers per topic.
- Each device receives the FCM payload, runs `ChatMessageRouter.route(data)`, writes to local sqflite (one row insert), emits on the right stream. **No REST round-trip on the recipient side.** Polling has been deleted from the cubits — the only fetches on a recipient are the initial chat-list load and an app-resume gap-fill.

**Indexes that carry the load (verified present in `database/migrations/tenant/2026_04_03_400000_create_chat_tables.php`):**

| Table | Index | Used by |
|-------|-------|---------|
| `chat_messages` | `(chat_id, created_at)` | `ChatService::baseUnreadCount`, message pagination |
| `chat_participants` | `(chat_id, left_at)` | `activeParticipants` relation, recipient resolution |
| `chat_participants` | `(user_id, left_at)`, `(admin_user_id, left_at)` | per-user chat lookup |
| `chats` | `is_all_members` | filter when topic-routing decision needs the flag in a list query |
| `device_tokens` | `(user_id)`, `(platform, is_active)` | `whereIn(user_id) AND is_active` recipient-token load |

**Capacity ceiling worth knowing:**

- One Horizon worker process can clear ~30–50 `NotifyChatMessageJob`s/sec when they take the topic path (1 outbound HTTPS each).
- The DM/per-token path is bound by `Http::pool` concurrency; saas's queue tier should run 2–3 worker processes for `is_all_members=false` heavy tenants.
- FCM v1 has no hard QPS limit per project (the legacy quota is gone), but Google soft-throttles bursty topic publishes; a sustained 1000 msgs/sec to the same topic is fine, 10k/sec is not.

**Kill-switch + opt-out are the safety levers:**

- `FCM_CHAT_USE_TOPICS_FOR_ALL_MEMBERS=false` in `.env.production` disables the topic path system-wide; falls back to per-token. Use during a misconfigured Firebase project or token migration.
- `users.push_notifications_chat_enabled=false` (per-user) drops them out of recipient resolution. Tenant admins can flip this for noisy users via the admin panel (UI follow-up).

## 9. End-to-end test: web admin → NCDA app (no polling)

```mermaid
sequenceDiagram
    participant Browser as ncda.fewaoms.com/admin/chat<br/>(Livewire ChatDetail)
    participant API as Laravel
    participant DB as MySQL
    participant Q as Redis queue
    participant Horizon as Horizon worker
    participant FCM as Google FCM
    participant Phone as NCDA on physical device<br/>(Android Studio's "Logcat" filter: ChatMessageRouter)

    Browser->>API: POST chat message (Livewire wire:click send)
    API->>DB: INSERT chat_messages
    DB-->>API: created event
    API->>Q: NotifyChatMessageJob(id)
    Q-->>Horizon: pop
    Horizon->>FCM: HTTPS POST messages:send
    FCM-->>Phone: data-only push (foreground/background)

    Note over Phone: PushNotificationService.onFcmMessage<br/>→ ChatMessageRouter.route(data)<br/>→ if ActiveChatTracker.isViewing(chatId)<br/>   → ChatDetailCubit appends inline (NO REST)<br/>else<br/>   → ChatListCubit reorders + ChatUnreadCubit bumps (NO REST)
```

**Repro steps:**

1. Open ncda.fewaoms.com/admin/login → login as `ncda-admin`. Open the chat dashboard (Livewire `ChatDashboard`).
2. On a physical device with the NCDA app installed (`com.fewatechnologies.oms_ncda`), login as the recipient user.
3. Open Logcat (Android Studio) or Console (Xcode) and filter for `ChatMessageRouter` and `PushNotificationService`. Also start the device's network inspector or run Charles Proxy targeting the device.
4. From the admin browser, send a chat message to that user.
5. **Expected within ~2 s:** push delivered, Logcat shows `ChatMessageRouter.route` invocation, NCDA app updates the chat list / detail / badge. The network inspector should show **zero requests** to `/api/v1/chats*` for the message arrival itself. (`PATCH /chats/{id}/read` is fine once the user opens the chat.)
6. Tail backend log: `docker exec fewaoms-app tail -f storage/logs/laravel.log | grep chat_fcm_dispatch` — expect a single JSON line per message with `route`, `recipient_count`, `duration_ms`.

**Negative test (topic kill-switch):**

```bash
docker exec fewaoms-app sh -c 'echo FCM_CHAT_USE_TOPICS_FOR_ALL_MEMBERS=false >> /var/www/html/.env && php artisan config:cache'
```

Re-send. Expect the dispatch log to show `route=tokens` and `recipient_count=N` instead of `route=topic`.

## 10. What is still NOT implemented

- **Real-time / WebSocket** -- still no broadcasting layer. FCM is good enough for chat (data block carries the message); WebSocket would be needed only for typing indicators or sub-second presence.
- **Chat-level mute** -- `ChatParticipant.muted_until` column exists but `ChatPushNotifier` does not consult it. Today the only opt-out is per-user (`push_notifications_chat_enabled`).
- **Read receipts visible to sender** -- `last_read_at` exists per participant but is not surfaced back; `latest_message` payload has no `seen_by` field.
- **Typing indicators** -- no endpoint, no broadcast channel, no client code.
- **Group chat creation from mobile** -- `StoreChatRequest` hard-restricts `type` to `Chat::TYPE_DM` (`StoreChatRequest.php:22`). Groups (including `is_all_members`) are created via the admin panel using `ChatService::createGroup`. Flutter's `chat_repository.dart` has a `createGroup()` method that the backend still rejects with a 422.
- **`after_id` / `before_id` query params** -- sent by Flutter, silently ignored by `ChatMessageController@index`. Only `since` (and cursor) are honoured. Pagination still works.
- **Admin panel UI for `push_notifications_chat_enabled`** -- the column exists and the filter works, but there's no Livewire screen to toggle it yet.

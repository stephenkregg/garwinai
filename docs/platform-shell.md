# ONSLO platform shell

Every ONSLO app runs inside the same shell. The shell has the sidebar, the top header (breadcrumbs,
Ctrl+K search, messages, notifications, theme, account), an optional app-navigation pane, and the
app's own workspace. Apps choose their own content layout.

## Files

| File | What it does |
| --- | --- |
| `app/Platform/AppRegistry.php` | The one list of apps: identity, routes, permissions, navigation. |
| `app/Platform/AppGate.php` | Server-side access check on every request (`public/index.php`). |
| `app/Platform/ShellContext.php` | Header data: breadcrumbs, plan, unread counts. |
| `app/Services/SearchService.php` | Global search providers, scoped per member, paginated. |
| `app/Services/UserNotificationService.php` | Notifications: categories, preferences, read state. |
| `app/Services/ActivityLogService.php` | Shared activity log (shown in the dashboard's Recent Activity). |
| `app/Services/FileReferenceService.php` | Stable references to stored files, with access checked on use. |
| `app/Services/StorageFolderAccess.php` | Folder permissions, shared by Storage, search and file references. |
| `app/Services/PreferenceService.php` | Per-member preferences (theme, sidebar, notifications, app settings). |
| `app/Http/Controllers/PlatformController.php` | `/search`, `/search/api`, `/notifications`, `/notifications/api`, preference endpoints. |
| `public/assets/js/platform.js` | Ctrl+K search, notifications panel, sidebar tooltips and preference. |
| `tests/platform.php` | 52 tests for all of the above. |

## Adding an app

Add one entry to `AppRegistry::APPS`:

```php
'onslo.tasks' => [
    'key' => 'tasks', 'name' => 'Tasks', 'icon' => 'check', 'version' => '1.0.0',
    'description' => 'Plan and track work.',
    'route' => '/tasks', 'paths' => ['/tasks'],
    'install' => 'default',            // core | default | appzone
    'permissions' => ['member'],       // member | admin | installed
    'nav' => 45,                       // sidebar position, or null to keep it out of the sidebar
    'module' => [                      // app navigation, [] = filled by the layout, null = no pane
        ['label' => 'My tasks', 'href' => '/tasks', 'icon' => 'check'],
    ],
    'settings' => '/apps/settings?app=tasks',
],
```

- **The id (`onslo.tasks`) is permanent.** Store it in data, preferences, activity and
  notifications. The `name` is for display only, so you can rename the app at any time.
- **Access is checked automatically.** Once the app owns `/tasks`, every request under it passes
  `AppGate` before the controller runs. Controllers still check record ownership (whose task).
- **Search:** register a provider so the app's records appear in global search:
  ```php
  $search->register('tasks', 'Tasks', 'check', fn (array $user, string $q, int $limit, int $offset): array => /* the member's own tasks */);
  ```
- **Notifications:** `(new UserNotificationService($pdo))->notify($userId, 'apps', 'Title', 'Body', '/tasks?id=1');`
  Categories and which ones members can turn off are in `UserNotificationService::CATEGORIES`.
- **Activity:** `(new ActivityLogService($pdo))->record($userId, 'onslo.tasks', 'tasks.created', 'Created task Ship v2', '/tasks?id=1');`
- **Files:** store `FileReferenceService::make($driveId, $folder, $file)`, and call `resolve()` when
  showing the file. It re-checks the member's access every time.
- **Preferences:** `(new PreferenceService($pdo))->set($userId, ['tasks.view' => 'board']);`

## Behaviour

- **Sidebar.** Order: Dashboard, New, Assistant, Messenger, Calendar, Apps, AppZone, Developer
  (once installed), Storage, Team, Help, Settings, Admin (admins only). Collapsed to icons, each
  item shows a tooltip. The collapsed state is saved to the account (`shell.sidebar_collapsed`)
  and drawn by the server, so it never flickers.
- **Search.** Ctrl+K (⌘K on a Mac) opens search from anywhere. Results arrive about 220 ms after
  typing stops, at least 2 letters, 5 per kind. "See all" opens `/search`, which pages each kind.
  - **Kinds searched:** applications, files and folders, members, conversations (Assistant chats
    and team messages), docs and projects, and calendar events.
  - **Files on remote storage:** with R2 or WebDAV storage, only folder names are searched, since
    listing remote files on every keystroke would be too slow.
  - **Not searched yet:** tasks and business records, because those apps don't exist. Each will
    add its own provider when built.
- **Notifications.** The bell shows the unread count and the 8 newest. Opening one marks it read.
  `/notifications` has categories, paging, mark all as read and preferences. Only urgent kinds
  (a message from ONSLO support, a Remote View request) still pop up as cards.
- **Sending notifications.** Messenger (a new message), Team (an invitation, or a member joining)
  and Storage (folder created, file uploaded, logged as activity) already use the shared services.

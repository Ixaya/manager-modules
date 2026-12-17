<?php

defined('BASEPATH') or exit('No direct script access allowed');

/*
| -------------------------------------------------------------------------
| Sessions and devices (module sessions)
| -------------------------------------------------------------------------
| A project overrides any of these by shipping its own
| application/config/sessions.php: this file is the default, not the copy.
*/

// The table the database session driver writes. `sess_save_path` is the same
// name, so a project that renamed the table sets both.
$config['sessions_table'] = mgr_env('SESSIONS_TABLE', 'ci_sessions');

// What a row says when the sign-in route did not declare its method.
$config['sessions_default_auth_method'] = mgr_env('SESSIONS_DEFAULT_AUTH_METHOD', 'password');

// Seconds between two last_seen_at stamps of the same session, at most.
$config['sessions_touch_interval'] = mgr_env_int('SESSIONS_TOUCH_INTERVAL', 60);

// A session idle this long is dead: the framework's own GC drops it too.
$config['sessions_expiration'] = mgr_env_int('SESSIONS_EXPIRATION', mgr_env_int('CF_SESS_EXPIRATION', 7200));

// How long a closed sign-in stays in the history before the purge removes it.
$config['sessions_history_retention_days'] = mgr_env_int('SESSIONS_HISTORY_RETENTION_DAYS', 90);

// Rows the history endpoint returns when the caller asks for none.
$config['sessions_history_limit'] = mgr_env_int('SESSIONS_HISTORY_LIMIT', 20);

// Group level that may read another user's sessions; 10 is LEVEL_ADMIN.
$config['sessions_admin_level'] = mgr_env_int('SESSIONS_ADMIN_LEVEL', defined('LEVEL_ADMIN') ? LEVEL_ADMIN : 10);

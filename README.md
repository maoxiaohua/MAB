# MAB Access Manager

A small, self-contained Web management console for **MAB-only** authentication on a
native FreeRADIUS 3 installation. It writes directly to the standard FreeRADIUS SQL
schema and adds a thin application layer on top.

- **Runtime:** PHP 8.4 (mod_php), MariaDB, FreeRADIUS 3.2
- **Public URL:** `/mab/` on the existing HTTPS virtual host (port 8443)
- **No build step / no Composer dependencies:** plain PHP, CSS and JavaScript
- **No 802.1X / EAP:** MAB is authorised through `radcheck` + `radusergroup` and group reply attributes
- **Hot NAS clients:** SQL-backed dynamic clients; adding/updating/deleting a NAS does not restart FreeRADIUS

For deploying the UI onto another server that already runs FreeRADIUS, start with
[`deploy/README.md`](deploy/README.md). The FreeRADIUS integration files are under
[`deploy/freeradius/`](deploy/freeradius/README.md).

## Source layout

```
/var/www/mab-radius/
├── app/
│   ├── bootstrap.php        Session, headers, config, autoload of app classes
│   ├── helpers.php          URL, CSRF, flash, formatting, icons, downloads
│   ├── Db.php               PDO wrapper and transaction helper
│   ├── Mac.php              MAC normalisation and validation
│   ├── Auth.php             Administrator login, throttling, password/session policy
│   ├── controllers/         HTTP route handlers
│   ├── services/
│   │   ├── MabService.php   MAC/group/NAS CRUD and FreeRADIUS SQL synchronisation
│   │   ├── Importer.php      CSV / pasted import parser (UTF-8 and GB18030)
│   │   ├── SwitchConfig.php  Vendor switch configuration templates
│   │   └── SystemService.php Restricted privileged helper client
│   └── views/               PHP templates
├── public/
│   ├── index.php            Front controller (?r=route)
│   └── assets/              app.css / app.js (no CDN)
├── bin/
│   ├── seed.php             Initial admin/group/settings + legacy MAC migration
│   ├── maintenance.php      Expiry sweep, login-attempt cleanup (cron)
│   └── reset-password.php   CLI admin password recovery
├── database/schema.sql      Application tables + radpostauth columns
└── tests/run.php            Parser / MAC / config generation tests
```

Configuration is outside the web root at `/etc/mab-radius/config.php`
(`root:www-data`, `0640`). The localhost RADIUS test secret lives in
`/etc/mab-radius/test_secret` (`root:root`, `0600`). Database credentials use a
dedicated `mabui` MariaDB user with `SELECT` on the `radius` schema and DML only on
MAB-managed tables (`mab_*`, `radcheck`, `radreply`, `radusergroup`,
`radgroupreply`, `nas`).

Never commit the real config, test secret, certificates or password files. The
repository `.gitignore` excludes common local-secret paths.

## Routes

| Route | Purpose |
|---|---|
| `dashboard` | KPIs, 24-hour auth trend, service status, recent auth/audit |
| `devices`, `device_new`, `device_edit` | MAC inventory and CRUD |
| `devices_import`, `devices_export` | Batch CSV import (preview/commit), CSV export |
| `groups`, `group_new`, `group_edit` | VLAN/timeout/Filter-Id policy groups |
| `nas`, `nas_new`, `nas_edit`, `nas_config` | RADIUS clients + vendor config generation |
| `nas_import`, `nas_bundle` | Batch NAS import and multi-switch config download |
| `auth_logs`, `audit_logs` | Authentication log and application audit trail |
| `test_auth` | Real localhost RADIUS Access-Request and attribute inspection |
| `settings` | Site/RADIUS parameters, password change, FreeRADIUS check/restart |
| `login`, `logout` | Administrator session |

All routes are dispatched from `public/index.php?r=<route>`. State-changing requests
are POST-only and CSRF protected.

## FreeRADIUS integration

1. **MAC canonicalisation.** `/etc/freeradius/3.0/policy.d/mab` defines
   `mab_normalize_mac`. It is called in the `authorize` block of
   `/etc/freeradius/3.0/sites-available/default`, before `files` and `sql`.
   It turns `aabb.ccdd.eeff`, `aa-bb-...`, `aa:bb:...` and 12-hex MACs into
   `AA:BB:CC:DD:EE:FF`.
2. **Authorisation.** Active MACs have one `radcheck` row:
   `Auth-Type := Accept`, plus a `radusergroup` membership. FreeRADIUS's standard
   `-sql` authorize module resolves the user/group and returns group attributes.
3. **Policy replies.** `MabService::syncGroupRow()` writes group replies:
   - `Tunnel-Type = VLAN`
   - `Tunnel-Medium-Type = IEEE-802`
   - `Tunnel-Private-Group-Id = <vlan>`
   - optional `Session-Timeout`, `Idle-Timeout`, `Acct-Interim-Interval`, `Filter-Id`
4. **NAS clients (hot reload).** The UI manages the `nas` table. The enabled
   `sites-available/mab-dynamic` defines a SQL-backed dynamic client for all IPv4
   sources. On an unknown source IP it looks up `mab_nas_client` (a view over `nas`)
   and installs the client with its secret, shortname and MA policy. A cached client
   is cleared immediately by `/usr/local/sbin/mab-radiusctl clear-client <ip>` after
   a UI change, so no restart is needed. `read_clients` is deliberately `no`.
   Dynamic clients are cached for 300 seconds; CIDR entries therefore refresh any
   already cached source IP within that window, while exact IPs are cleared on save.

   The enabled `sites-available/mab-control` control socket is restricted to the
   `freerad` user and is only invoked by the root helper. It is used solely to
   invalidate dynamic client cache entries.
5. **Logging.** The MySQL `post-auth` query was extended to store the packet source
   IP and `Calling-Station-Id` in `radpostauth` (columns added by the installer).
   The password column remains empty.

6. **Message-Authenticator.** Dynamic clients default to requiring
   `Message-Authenticator` so the NAS shared secret is actually validated with
   `Auth-Type := Accept`. A per-NAS compatibility mode (`nas.require_ma = no`) is
   available for older switches; it should not be used long term.

The FreeRADIUS configuration backup taken before these changes is under
`/root/radius-backups/`.

## Deployment specifics

Migration templates and detailed steps: [`deploy/README.md`](deploy/README.md).

- Apache alias: `/etc/apache2/conf-available/mab-radius.conf`
- Privileged helper: `/usr/local/sbin/mab-radiusctl`
  (`status`, `check`, `restart`, `clear-client <ip...>`, `test-auth <canonical-mac>`)
- Sudoers whitelist: `/etc/sudoers.d/mab-radius` (only the helper actions above)
- Cron maintenance: `/etc/cron.d/mab-radius` (every 15 minutes, `www-data`)
- Log rotation: `/etc/logrotate.d/mab-radius`
- Logs: `/var/log/mab-radius/`
- Application tables: `mab_admins`, `mab_groups`, `mab_devices`, `mab_nas_meta`,
  `mab_settings`, `mab_audit`, `mab_login_attempts`
- Dynamic client view: `mab_nas_client`
- FreeRADIUS sites: `mab-dynamic` (SQL clients) and `mab-control` (local radmin socket)

## Tests

```bash
cd /var/www/mab-radius
php tests/run.php              # 51 checks
php -l app/Auth.php            # lint any modified PHP file
freeradius -C                  # FreeRADIUS syntax check
```

Dynamic NAS cache can be inspected/cleared manually:

```bash
sudo -u freerad radmin -d /etc/freeradius/3.0 -e 'show client list'
sudo -u www-data sudo -n /usr/local/sbin/mab-radiusctl clear-client 192.168.10.1
```

Manual RADIUS check (from the server):

```bash
printf 'User-Name=02:1B:1B:A5:03:00\nUser-Password=x\nService-Type=Call-Check\nMessage-Authenticator=0x00\n' \
  | radclient -x -S /etc/mab-radius/test_secret 127.0.0.1:1812 auth
```

Expected: `Access-Accept` for an active registered MAC; `Access-Reject` otherwise.
The UI's **认证测试** page performs the same check and shows returned attributes.

## Security model

- Administrator password is Argon2id hashed; login attempts are throttled by IP and
  account/IP pair. Password changes increment `auth_version`, invalidating older
  web sessions.
- Session cookies are `Secure`, `HttpOnly`, `SameSite=Lax`; the app only runs on HTTPS.
- CSRF tokens protect all POST routes. Output is escaped; SQL is prepared.
- Shared secrets are only displayed on the NAS config page/downloads and are masked
  everywhere else. The audit log never records secrets.
- New NAS clients require `Message-Authenticator` by default (BlastRADIUS
  mitigation). The per-NAS compatibility mode disables that check and should only
  be used for legacy equipment.
- NAS changes invalidate the affected dynamic client cache immediately for exact
  IPs; CIDR ranges refresh cached source IPs within the 5-minute dynamic lifetime.
- The privileged helper is root-owned and restricted by sudoers to fixed actions.
- Legacy DaloRADIUS remains at `/` on port 8443. It uses the same FreeRADIUS database;
  avoid editing the same MAC/NAS rows from both consoles simultaneously.

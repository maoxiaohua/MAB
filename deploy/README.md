# Deploying the MAB Access Manager UI on an existing FreeRADIUS server

This repository contains the Web UI **and** the small FreeRADIUS integration it needs.
It does not replace the target server's FreeRADIUS installation or its existing RADIUS
users/clients.

The deployment path used below is `/var/www/mab-radius`. If you deliberately choose a
different path, update the Apache alias, the cron file and `/usr/local/sbin/mab-radiusctl`
accordingly.

Tested stack: Debian 13, Apache 2.4 + PHP 8.4, MariaDB 11.8, FreeRADIUS 3.2.7 with the
MySQL SQL module. FreeRADIUS 3.0/3.2 on other Linux distributions is expected to work,
but review the config snippets against the target's stock files.

## What is in this repository

```
app/                 PHP application (controllers, services, views)
public/              Web root (front controller + static assets)
bin/                 seed, expiry maintenance, password reset
database/schema.sql  UI tables + radpostauth/nas additions + mab_nas_client view
tests/run.php        offline parser/MAC/template checks
deploy/              files needed on the server (this directory)
```

`deploy/` contains:

| File | Destination |
|---|---|
| `config/config.example.php` | `/etc/mab-radius/config.php` (edit before install) |
| `database/grants.sql.example` | MariaDB account bootstrap (edit password) |
| `apache/mab-alias.conf` | `/etc/apache2/conf-available/mab-radius.conf` |
| `apache/mab-vhost.conf.example` | Standalone TLS vhost example, if needed |
| `bin/mab-radiusctl` | `/usr/local/sbin/mab-radiusctl` |
| `sudoers/mab-radius` | `/etc/sudoers.d/mab-radius` |
| `cron/mab-radius` | `/etc/cron.d/mab-radius` |
| `logrotate/mab-radius` | `/etc/logrotate.d/mab-radius` |
| `freeradius/*` | FreeRADIUS policy/site snippets; see `freeradius/README.md` |

## Prerequisites

- Target already has a working FreeRADIUS `radius` SQL database.
- Apache 2.4 with PHP 8.1+ (`mod_php` or FastCGI), PHP modules `pdo_mysql`,
  `mbstring`, `openssl`, `session`, `json`.
- Root/sudo access and MariaDB/MySQL admin access.
- The target's FreeRADIUS uses `/etc/freeradius/3.0` and its normal management user
  (`freerad` on Debian; adjust the control-socket helper if different).
- TLS is already terminated by Apache or another reverse proxy. The app must be served
  over HTTPS because its session cookie is `Secure`.

Do **not** copy any of these from the old server into the repository:

- `/etc/mab-radius/config.php` (database password)
- `/etc/mab-radius/test_secret` (RADIUS localhost test secret)
- TLS private keys/certificates
- `/root/MAB-RADIUS-WEBUI-README.txt` (contains the admin password)
- database dumps

## 1. Copy the code and permissions

```bash
# On the target server, clone directly to the deployment path:
sudo git clone <your-repo> /var/www/mab-radius

# Or, when copying from another checkout, use a separate source path:
# sudo rsync -a --exclude='.git' /path/to/checkout/ /var/www/mab-radius/

sudo chown -R root:www-data /var/www/mab-radius
sudo chmod 750 /var/www/mab-radius
sudo find /var/www/mab-radius -type d -exec chmod 755 {} \;
sudo find /var/www/mab-radius -type f -exec chmod 644 {} \;
sudo chmod 755 /var/www/mab-radius/deploy/bin/mab-radiusctl
```

The `public/` subdirectory is the only web-exposed directory. The Apache alias below
only exposes `public/`; `app/`, `bin/`, `database/`, `tests/` and `deploy/` stay outside
the URL.

## 2. Database

Back up the target FreeRADIUS database first:

```bash
sudo mariadb-dump --single-transaction radius > /root/radius-before-mab-ui.sql
```

Create a least-privilege UI account. Generate a password and put the same value in
`/etc/mab-radius/config.php` later:

```bash
openssl rand -hex 24
sudo cp deploy/database/grants.sql.example /root/mab-grants.sql
# edit /root/mab-grants.sql: replace CHANGE_ME and, if needed, the account host
sudo mariadb < /root/mab-grants.sql
```

Apply the UI schema (idempotent: `IF NOT EXISTS` / `CREATE OR REPLACE VIEW`):

```bash
sudo mariadb radius < /var/www/mab-radius/database/schema.sql
```

This creates the `mab_*` tables, adds `radpostauth.nasipaddress`,
`radpostauth.callingstationid`, adds `nas.require_ma` if absent, and creates the
`mab_nas_client` view used by dynamic FreeRADIUS clients.

## 3. Application configuration

```bash
sudo install -d -o root -g www-data -m 750 /etc/mab-radius
sudo install -o root -g www-data -m 640 \
  deploy/config/config.example.php /etc/mab-radius/config.php
sudo editor /etc/mab-radius/config.php
```

Set `db.user`, `db.pass` and the matching DSN. On Debian's MariaDB the default Unix
socket is usually `/run/mysqld/mysqld.sock`; use TCP if your database is remote.

The UI's **认证测试** page sends a real Access-Request to `127.0.0.1:1812` using the
`client localhost` shared secret. Store that secret in a root-only file:

```bash
printf '%s\n' '<secret-for-client-localhost>' | sudo tee /etc/mab-radius/test_secret
sudo chown root:root /etc/mab-radius/test_secret
sudo chmod 600 /etc/mab-radius/test_secret
```

Find the current localhost secret in `/etc/freeradius/3.0/clients.conf`. Do not commit
the real secret. If you use a different FreeRADIUS `raddb`/config path, edit the helper
accordingly.

## 4. Runtime directories

```bash
sudo install -d -o www-data -g www-data -m 750 /var/log/mab-radius
sudo install -o www-data -g www-data -m 640 /dev/null /var/log/mab-radius/php-error.log
sudo install -o www-data -g www-data -m 640 /dev/null /var/log/mab-radius/maintenance.log
```

Check that the PHP/Apache process can read the app and configuration:

```bash
sudo -u www-data test -r /etc/mab-radius/config.php
sudo -u www-data php -r 'echo "php ok\n";'
```

## 5. Apache

Choose **one**:

### Add `/mab/` to an existing HTTPS virtual host (recommended)

```bash
sudo cp deploy/apache/mab-alias.conf /etc/apache2/conf-available/mab-radius.conf
sudo a2enconf mab-radius
sudo apache2ctl configtest
sudo systemctl reload apache2
```

The alias is loaded globally; it mounts the UI at `/mab/` on the existing TLS host.

### Standalone vhost

If port 8443 is free and you want a dedicated vhost, adapt
`deploy/apache/mab-vhost.conf.example`, install it under
`/etc/apache2/sites-available/`, and enable it. Replace the certificate paths.

The app auto-detects `/mab` as its base path. If you mount it at `/` instead, set
`app.base_path` to `''` or `null` as appropriate.

## 6. Privileged helper, sudoers, cron, log rotation

```bash
sudo install -o root -g root -m 750 deploy/bin/mab-radiusctl /usr/local/sbin/mab-radiusctl
sudo install -o root -g root -m 440 deploy/sudoers/mab-radius /etc/sudoers.d/mab-radius
sudo visudo -cf /etc/sudoers.d/mab-radius

sudo install -o root -g root -m 644 deploy/cron/mab-radius /etc/cron.d/mab-radius
sudo install -o root -g root -m 644 deploy/logrotate/mab-radius /etc/logrotate.d/mab-radius
```

Verify:

```bash
sudo -u www-data sudo -n /usr/local/sbin/mab-radiusctl status
sudo -u www-data sudo -n /usr/local/sbin/mab-radiusctl clear-client 192.0.2.10
```

If `runuser`, `/usr/sbin/radmin`, or the FreeRADIUS control socket path differs on the
target, update `mab-radiusctl` and the `mab-control` site together.

## 7. FreeRADIUS integration

This step is required for MAC normalisation, NAS hot reloading (no restart), and the
authentication log source fields. Follow **`deploy/freeradius/README.md`**.

Summary:

- copy `policy.d/mab` and enable `sites-enabled/mab-dynamic` + `mab-control`;
- add `mab_normalize_mac` after `preprocess` in the default virtual server;
- set SQL `read_clients = no` (clients are now dynamically looked up);
- update the `post-auth` INSERT to write `nasipaddress`/`callingstationid`;
- back up configs, run `freeradius -C`, then restart FreeRADIUS **once** during the
  initial deployment.

After that initial restart, adding/editing/deleting MAC devices and NAS clients from the
UI does not require another FreeRADIUS restart.

The dynamic-client site trusts the SQL `nas` table for client secrets and accepts
IPv4/CIDR ranges. Existing static `clients.conf` entries remain more specific and keep
working.

## 8. Seed the administrator and settings

```bash
cd /var/www/mab-radius
ADMIN_PASS="$(openssl rand -base64 24 | tr -d '/+=' | cut -c1-20)"
MAB_ADMIN_USER=mabadmin \
MAB_ADMIN_PASS="$ADMIN_PASS" \
MAB_SERVER_IP='<target-server-ip>' \
sudo --preserve-env=MAB_ADMIN_USER,MAB_ADMIN_PASS,MAB_SERVER_IP \
  php bin/seed.php
printf 'Initial admin: mabadmin\nInitial password: %s\n' "$ADMIN_PASS"
```

`seed.php` creates the admin, default policy group and settings. It also imports
MAC-shaped usernames and groups already present in the target's `radius` database into
the UI tables, then synchronises them back into the normal FreeRADIUS tables. Review the
result in the UI. Store the password in your password manager; do not commit it.

## 9. Verification

```bash
cd /var/www/mab-radius
php tests/run.php
freeradius -C
apache2ctl configtest
systemctl is-active freeradius mariadb apache2

curl -k -o /dev/null -w '%{http_code}\n' 'https://<target-server>/mab/?r=login'
```

Then:

1. Log in at `https://<target-server>/mab/`.
2. Add a NAS using an actual switch source IP and its shared secret.
3. Leave **认证报文校验** as “要求 Message-Authenticator” if the switch supports it.
   Use “兼容模式” only for legacy switches.
4. Send a real MAB request from the switch; it should authenticate without a restart.
5. Update the secret and confirm the old secret fails; delete the NAS and confirm its
   requests are dropped.
6. Check **认证日志** for source NAS and terminal MAC.

## 10. Moving existing UI metadata (optional)

The target's FreeRADIUS data is already in its own `radius` database, so no full DB copy
is required. If you want to carry over UI-only metadata (labels, groups, NAS vendor
templates) from the old server, dump only those tables:

```bash
mariadb-dump --single-transaction --no-create-info radius \
  mab_groups mab_devices mab_nas_meta mab_settings mab_audit \
  > mab-ui-metadata.sql
```

Review conflicts first. Do not blindly copy `mab_admins` or overwrite the target's
`nas`, `radcheck`, or `radpostauth` tables. CSV imports in the UI are safer for MAC
lists and switch inventories.

## 11. Updates

```bash
cd /var/www/mab-radius
git pull
sudo mariadb radius < database/schema.sql
sudo systemctl reload apache2   # only needed for PHP/code changes in some setups
```

Restart FreeRADIUS only if the update changes FreeRADIUS configuration; normal UI
updates do not require a restart.

## Security checklist

- Serve over HTTPS only; the session cookie is `Secure`.
- Keep `/etc/mab-radius` at `root:www-data 750`, config `0640`, and
  `/etc/mab-radius/test_secret` at `0600`.
- Use a dedicated `mabui` database account; never the MariaDB root account.
- Commit only code and templates. The `.gitignore` excludes local config, secrets,
  certificates and logs.
- The `Message-Authenticator` compatibility mode disables RADIUS packet-secret
  verification. Do not leave legacy switches in that mode longer than necessary.
- Exact-IP NAS changes are effective immediately. CIDR-range changes affect already
  cached source IPs within the dynamic-client lifetime (5 minutes).

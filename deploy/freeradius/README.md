# FreeRADIUS integration for the MAB UI

These changes let the target's existing FreeRADIUS:

- normalise common switch MAC formats (`AA-BB-…`, `aabb.ccdd.eeff`, bare 12-hex) into
  `AA:BB:CC:DD:EE:FF` before the SQL lookup;
- load NAS clients from the SQL `nas` table **on demand**, so adding/updating/deleting
  a NAS does not require a restart;
- clear a changed client from the dynamic cache through a local control socket;
- log the packet source IP and `Calling-Station-Id` for the UI's authentication log.

The UI's schema (`database/schema.sql`) must be imported first, because it creates the
`mab_nas_client` view and the `radpostauth`/`nas` columns used below.

Tested against FreeRADIUS 3.2.7 on Debian. Back up the target's FreeRADIUS config before
editing:

```bash
sudo tar -C /etc -czf /root/freeradius-before-mab-ui.tar.gz freeradius/3.0
```

## 1. Copy policy and virtual servers

From the repository root:

```bash
FR=/etc/freeradius/3.0

sudo install -o freerad -g freerad -m 640 \
  deploy/freeradius/policy.d/mab "$FR/policy.d/mab"

sudo install -o freerad -g freerad -m 640 \
  deploy/freeradius/sites-available/mab-control "$FR/sites-available/mab-control"
sudo install -o freerad -g freerad -m 640 \
  deploy/freeradius/sites-available/mab-dynamic "$FR/sites-available/mab-dynamic"

sudo ln -sfn ../sites-available/mab-control "$FR/sites-enabled/mab-control"
sudo ln -sfn ../sites-available/mab-dynamic "$FR/sites-enabled/mab-dynamic"

# The SQL-based dynamic-client server is part of the dynamic_clients machinery.
if [ ! -e "$FR/mods-enabled/dynamic_clients" ]; then
  sudo ln -s ../mods-available/dynamic_clients "$FR/mods-enabled/dynamic_clients"
fi
```

The control socket site is restricted to the local `freerad` user. The Web app never
connects to it directly; it calls the root-owned `mab-radiusctl` helper, which runs
`radmin` as `freerad` under sudo.

If the target's FreeRADIUS user is not `freerad`, change `uid`/`gid` in
`mab-control.sock` AND the `runuser -u freerad` calls in
`/usr/local/sbin/mab-radiusctl`.

## 2. Add MAC normalisation to the default virtual server

In `/etc/freeradius/3.0/sites-available/default`, inside the `authorize { … }` block,
add the policy after `preprocess` and before `files`/`sql`:

```text
	# MAB: canonicalise common switch MAC formats before files/sql.
	mab_normalize_mac
```

The exact snippet is in `authorize.snippet`. The repository's policy uses this regex:

```text
^([0-9a-f]{2})[.:-]?([0-9a-f]{2})[.:-]?([0-9a-f]{2})[.:-]?([0-9a-f]{2})[.:-]?([0-9a-f]{2})[.:-]?([0-9a-f]{2})$
```

This only rewrites MAC-shaped User-Names; other usernames are untouched.

## 3. Use dynamic SQL clients instead of startup preload

In `/etc/freeradius/3.0/mods-available/sql`, set:

```text
	read_clients = no
```

The supplied `mab-dynamic` site defines a `0.0.0.0/0` parent client whose dynamic
authorize block queries `mab_nas_client` by the packet source IP. Only IPs present in
`nas` are installed as real clients; unknown source IPs are dropped.

The view supports exact IPv4 addresses and IPv4/CIDR ranges:

```sql
SELECT shortname, secret, require_ma
FROM mab_nas_client
WHERE INET_ATON('<source-ip>') BETWEEN ip_start AND ip_end
ORDER BY (ip_start = ip_end) DESC, (ip_end - ip_start) ASC
LIMIT 1;
```

The dynamic client cache lifetime is 300 seconds. The UI clears exact affected source
IPs immediately through the control socket after a NAS change; for CIDR rows, already
cached source IPs refresh within that 5-minute window.

Existing static clients in `clients.conf` remain more specific than the `/0` parent and
continue to work. Do not put `read_clients = yes` back unless you also accept that NAS
changes will be loaded only at startup.

## 4. Enrich the post-auth log

In `/etc/freeradius/3.0/mods-config/sql/main/mysql/queries.conf`, replace the
`post-auth { query = … }` INSERT with the contents of `postauth-query.snippet` (or add
the two columns to your existing INSERT):

```text
(username, pass, reply, authdate, nasipaddress, callingstationid ...)
VALUES (..., '%{Packet-Src-IP-Address}', '%{%{Calling-Station-Id}:-}', ...)
```

The database columns are created by `database/schema.sql`. This step is what lets the UI
show the source NAS and terminal MAC in **认证日志**. If your target's query has been
customised, merge only these two fields; do not overwrite unrelated customisations.

## 5. Check and apply once

```bash
sudo freeradius -C
sudo systemctl restart freeradius
```

This initial restart is required to load the new policy/sites/control socket. After
that:

- MAC additions are already live through SQL;
- NAS additions are discovered on the first packet;
- NAS updates/deletes are immediate for exact IPs (the UI clears the cache);
- no further FreeRADIUS restart is needed for normal UI operations.

If `freeradius -C` fails, restore the backup or examine the expanded error output with:

```bash
sudo freeradius -CX
```

## 6. Verify the dynamic lookup

From the target server, with a test NAS row that is **not** in `clients.conf`:

```bash
# Only for a NAS IP you control; do not run this against production switches.
sudo -u freerad radmin -d /etc/freeradius/3.0 -e 'show client list'
```

After the first real request from that switch, the client is cached dynamically. The UI
will display the NAS in the auth log. To clear a cached exact IP:

```bash
sudo -u www-data sudo -n /usr/local/sbin/mab-radiusctl clear-client 192.0.2.10
```

To test the MAB lookup locally, the UI uses the secret in
`/etc/mab-radius/test_secret` and the **认证测试** page; do not edit the test secret if
you rely on that feature.

## Troubleshooting

- **All new MAB requests are silently dropped**: check that the dynamic site is enabled,
  the database view exists, `mab_nas_client` returns the NAS row, and the switch's source
  IP matches `nasname`. Run `freeradius -CX` and send one request.
- **Authentication times out after adding a NAS**: if the switch does not send
  `Message-Authenticator`, set the NAS to **兼容模式** in the UI. The default requires MA.
- **`radmin` control socket error**: ensure `/run/freeradius/mab-control.sock` exists and
  is owned by `freerad:freerad`; restart FreeRADIUS after adding the site. The helper
  runs `radmin` as `freerad`.
- **CIDR update seems delayed**: this is the 5-minute dynamic-client cache lifetime for
  already-seen source IPs; exact IPs are cleared immediately.
- **Target uses a different FreeRADIUS config layout**: adjust paths and the
  `uid`/`gid` in `mab-control`; the SQL view and Web UI logic remain the same.

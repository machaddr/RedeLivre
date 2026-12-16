# Live chat and notifications

The optional relay is a single-host Workerman process. A change to a local marker file asks it to compare chat and notification state for connected accounts. A socket receives short hints such as `chat` and `notifications`. The client fetches the actual content through normal authenticated HTTP endpoints. If the relay stops, the browser checks for changes over HTTP.

## Linux setup

1. Install the same CLI PHP version and extensions as the app, plus PCNTL and POSIX for the worker. Check them with `php -m`. Install the locked Composer dependencies if building from source.
2. In `config/app.php`, add or update the top-level `live` section. Keep the generated secret from the installer or generate a separate one with `php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'`. Do not commit the result. Both the web workers and the relay must read the same configuration. Set `enabled` to true, `url` to `/ws`, `port` to `8001` and `marker` to `base_path('storage/cache/live.version')`. Keep the marker in a shared writable directory on this host.
3. Test the relay from the release directory with `php scripts/live.php start`. It binds to loopback. Keep the port private. Use a supervisor in production. Here is an example systemd service for a dedicated account called redelivre.

```ini
[Unit]
Description=Rede Livre live updates
After=network.target

[Service]
Type=simple
User=redelivre
Group=redelivre
WorkingDirectory=/srv/redelivre/current
ExecStart=/usr/bin/php scripts/live.php start
Restart=on-failure
RestartSec=3
KillSignal=SIGINT
UMask=0027
NoNewPrivileges=true
PrivateTmp=true

[Install]
WantedBy=multi-user.target
```

Add the following location to the HTTPS virtual host on Nginx. Preserve the same public origin as the website. Configure equivalent WebSocket forwarding on other servers.

```nginx
location = /ws {
    proxy_pass http://127.0.0.1:8001;
    proxy_http_version 1.1;
    proxy_set_header Host $host;
    proxy_set_header Upgrade $http_upgrade;
    proxy_set_header Connection "upgrade";
    proxy_read_timeout 75s;
    proxy_send_timeout 75s;
}
```

## Verification

Open two separate browser profiles with test accounts. Look for an HTTP 101 upgrade, a ready event and periodic heartbeats. Send a chat message, check the notification count and leave both tabs visible for longer than five minutes to test renewal. Disable the relay briefly on staging and check HTTP refresh. Restore it and check reconnection.

Tickets are signed and expire after five minutes. Never log ticket contents. Check time synchronization, proxy idle timeouts and the worker log in the marker directory if connections fail. Check the marker path and read permissions when messages arrive only on periodic refresh.

The relay batches work for active users. Monitor query latency and the number of active sockets. Multiple independent web hosts with separate local files need a shared event transport before enabling this deployment pattern. Set `live.enabled` to false and stop the supervisor to return to HTTP refresh only.

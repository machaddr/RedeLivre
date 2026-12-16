# Connecting two Rede Livre instances

Federation is opt-in. The two operators decide which sites to trust. Each side chooses separately whether to send public discussions. Rede Livre uses its own signed protocol. An ActivityPub address alone will not connect a server.

## Before activation

- Use two distinct public DNS hostnames and valid HTTPS certificates. The delivery job needs a public IPv4 address for the peer, outbound HTTPS, PHP CLI with cURL, a scheduler and database support for named locks.
- Check that the host in `federation.public_url` matches `federation.node_id`. Choose this identity when setting up the instance. Existing installations with a different identifier need a migration plan before changing identity, since user and post records contain it.
- Use the same signature algorithm at both ends. Keep the clocks within five minutes. Check the public manifest at `/federation/manifest` before connecting.
- Agree on a separate random secret for this pair of servers. Use a password manager to generate and exchange at least 32 random characters. Keep the database, backups and delivery logs private.

## Pair the sites

Both operators open **Administration → Federation**. Register the other hostname without a scheme, port or path. Enter a recognizable name and the shared secret. Each side must activate the peer. An active peer can submit signed public discussions to the inbox and request eligible public posts from the authenticated feed. Grant this access only to a site you trust.

## Send public posts and replies

Run these commands from the installation directory as the service account. Replace `peer.example.org` with the other hostname. Decide the starting point once per peer.

```sh
php scripts/federation.php peer.example.org --from-now
```

This saves the current position. It sends nothing by itself. To include existing public posts in the initial push, choose `--include-existing` **instead of** `--from-now` when initializing. That choice can expose old public discussions to a wider audience. The starting point applies to the scheduled push only.

Schedule the following command once a minute for each peer. Use absolute paths in cron.

```sh
php scripts/federation.php peer.example.org --run
```

Each run attempts up to 25 public posts and 25 replies. Acknowledged items advance the saved position. If the connection fails, investigate the job output and let the next run retry. Duplicate deliveries reuse the same remote identifiers. For two-way discussions, set up the reverse job on the other host too.

## Verify the connection

Publish a test discussion in a public Space on a staging pair. Check the topic and author on the other instance. Reply from there and run the reverse job. In **Federation**, Last seen records incoming signed requests. Last accepted records the most recent acknowledged outgoing event. An idle instance can have an old timestamp. Check scheduler logs to confirm jobs are still running.

If delivery fails, verify peer status, DNS, certificates, clock settings, the shared secret, and the CLI PHP extensions. Suspending the peer pauses exchange. It does not recall copies already accepted by another instance.

## Limits

The publisher sends public local post text, author names, Space identifiers and threaded replies. It skips private and unlisted posts, nonpublic Spaces, and suspended accounts. It does not synchronize uploaded files, chat messages, newsletters, reactions, edits or deletions. Replies to a remote post travel back to its origin. There is no full mesh redistribution.

Run `python tests/federation.py` from the source distribution on the Windows preview setup to exercise two disposable local instances. This test substitutes a loopback connection for the public HTTPS transport. Check DNS, TLS and scheduling separately before enabling delivery in production.

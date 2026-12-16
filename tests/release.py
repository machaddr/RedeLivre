"""Exercise a web release on the Windows preview or a disposable MariaDB server."""
from contextlib import contextmanager
from functools import partial
import argparse
import base64
import http.client
import json
import os
from pathlib import Path
import secrets
import socket
import subprocess
import tempfile
import time
import zipfile

ROOT = Path(__file__).resolve().parents[1]
PREVIEW = ((Path(os.environ["LOCALAPPDATA"]) / "RedeLivrePreview") if os.name == "nt"
           else Path(tempfile.gettempdir())).resolve()
PACKAGE = ROOT / "dist/RedeLivre-web.zip"
PHP = ["php"]
loaded = subprocess.check_output(["php", "-m"], text=True).splitlines()
for name in ["openssl", "gd", "intl", "fileinfo"]:
    if name not in loaded:
        PHP += ["-d", f"extension={name}"]
HIDDEN = getattr(subprocess, "CREATE_NO_WINDOW", 0)


def execute(client, port, key, statement):
    command = [client, "--no-defaults", "--protocol=tcp", f"--port={port}", "--host=127.0.0.1",
               "--user=root", "--batch", "--skip-column-names", "--raw"]
    result = subprocess.run(command, input=statement, capture_output=True, text=True,
                            env=dict(os.environ, MYSQL_PWD=key), creationflags=HIDDEN, timeout=20)
    if result.returncode:
        raise RuntimeError(f"Local database query failed on port {port}.")
    return result.stdout.strip()


@contextmanager
def linux_mariadb(binaries):
    """Keep local databases, option files and network-admin credentials out of tests."""
    if os.geteuid() == 0:
        raise RuntimeError("Run as a regular user so the temporary server runs without root privileges.")
    base = binaries.parent
    daemon = next((d / "mariadbd" for d in [base / "sbin", binaries] if (d / "mariadbd").is_file()), None)
    if daemon is None:
        raise RuntimeError("Install MariaDB server and client tools, then pass the client bin directory.")
    with tempfile.TemporaryDirectory(prefix="rede-maria-") as directory:
        root = Path(directory)
        data = root / "data"
        sock = root / "server.sock"
        subprocess.run([binaries / "mariadb-install-db", "--no-defaults", f"--basedir={base}",
                        f"--datadir={data}", "--auth-root-authentication-method=socket", "--skip-test-db"],
                       check=True, stdout=subprocess.DEVNULL, timeout=60)
        with socket.socket() as test:
            test.bind(("127.0.0.1", 0))
            port = test.getsockname()[1]
        command = [daemon, "--no-defaults", f"--basedir={base}", f"--datadir={data}",
                   f"--socket={sock}", f"--pid-file={root / 'server.pid'}", f"--port={port}",
                   "--bind-address=127.0.0.1", "--skip-name-resolve", "--innodb-buffer-pool-size=32M"]

        def sql(statement):
            result = subprocess.run([binaries / "mariadb", "--no-defaults", "--protocol=socket",
                                     f"--socket={sock}", "--batch", "--skip-column-names", "--raw"],
                                    text=True, input=statement, capture_output=True, timeout=30)
            if result.returncode:
                raise RuntimeError("Temporary MariaDB query failed.")
            return result.stdout.strip()

        with open(root / "server.log", "w") as log:
            server = subprocess.Popen(command, cwd=root, stdout=log, stderr=log)
            try:
                for _ in range(150):
                    if server.poll() is not None:
                        raise RuntimeError("Temporary MariaDB stopped during startup.")
                    try:
                        if sock.exists() and sql("SELECT @@port;") == str(port):
                            break
                    except RuntimeError:
                        pass
                    time.sleep(.1)
                else:
                    raise RuntimeError("Temporary MariaDB did not respond.")
                yield port, sql
            finally:
                if server.poll() is None:
                    server.terminate()
                    server.wait(timeout=20)


@contextmanager
def engine(mariadb_bin):
    if os.name == "posix":
        with linux_mariadb((mariadb_bin or Path("/usr/bin")).resolve(strict=True)) as connection:
            yield connection
        return
    if mariadb_bin is None:
        key = json.loads((PREVIEW / "keys.json").read_text(encoding="ascii"))["root"]
        sql = partial(execute, "mysql", 3308, key)
        if sql("SELECT DATABASE() IS NULL AND @@port=3308 AND EXISTS (SELECT 1 FROM "
               "information_schema.SCHEMATA WHERE SCHEMA_NAME='redelivre_preview');") != "1":
            raise RuntimeError("The isolated preview database must be running.")
        yield 3308, sql
        return

    # Start an ephemeral server from a portable Windows distribution. Never
    # register a service or use a server, credentials or data directory from the host.
    binaries = mariadb_bin.resolve(strict=True)
    with tempfile.TemporaryDirectory(dir=PREVIEW, prefix="maria-") as directory:
        data = Path(directory).resolve()
        assert data.parent == PREVIEW and data.name.startswith("maria-")
        with socket.socket() as test:
            test.bind(("127.0.0.1", 0))
            port = test.getsockname()[1]
        key = secrets.token_hex(18)
        init = subprocess.run([binaries / "mariadb-install-db.exe", f"--datadir={data}",
                               f"--password={key}", f"--port={port}", "--silent"],
                              cwd=binaries, creationflags=HIDDEN, capture_output=True)
        if init.returncode:
            raise RuntimeError("Could not initialise the temporary MariaDB data directory.")
        command = [binaries / "mariadbd.exe", "--no-defaults", f"--datadir={data}",
                   f"--basedir={binaries.parent}", f"--port={port}", "--bind-address=127.0.0.1",
                   "--innodb-buffer-pool-size=32M", "--console"]
        server = subprocess.Popen(command, cwd=binaries, creationflags=HIDDEN,
                                  stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        sql = partial(execute, binaries / "mariadb.exe", port, key)
        verified = False
        try:
            for _ in range(100):
                if server.poll() is not None:
                    raise RuntimeError("Temporary MariaDB stopped during startup.")
                try:
                    db_path = sql("SELECT @@datadir;")
                    break
                except RuntimeError:
                    time.sleep(.15)
            else:
                raise RuntimeError("Temporary MariaDB did not respond.")
            if Path(db_path).resolve() != data or sql("SELECT @@port;") != str(port):
                raise RuntimeError("Unexpected server. Refusing to run the test.")
            verified = True
            print("Testing", sql("SELECT VERSION();"), flush=True)
            yield port, sql
        finally:
            if verified and server.poll() is None:
                try:
                    sql("SHUTDOWN;")
                    server.wait(timeout=12)
                except (RuntimeError, subprocess.TimeoutExpired):
                    pass
            if server.poll() is None:
                server.terminate()
                server.wait(timeout=15)


@contextmanager
def database(sql):
    # Names are random ASCII and never supplied by a caller or loaded from the installation.
    name = "rede_test_" + secrets.token_hex(7)
    password = secrets.token_hex(26)
    sql(f"CREATE DATABASE {name} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;")
    try:
        sql(f"CREATE USER '{name}'@'127.0.0.1' IDENTIFIED BY '{password}';")
        try:
            sql(f"GRANT ALL ON {name}.* TO '{name}'@'127.0.0.1';")
            yield name, password
        finally:
            sql(f"DROP USER '{name}'@'127.0.0.1';")
    finally:
        sql(f"DROP DATABASE {name};")


@contextmanager
def serve(path, document_root="public"):
    with socket.socket() as test:
        test.bind(("127.0.0.1", 0))
        port = test.getsockname()[1]
    command = PHP + ["-S", f"127.0.0.1:{port}", "-t", document_root]
    env = {k: v for k, v in os.environ.items() if not k.startswith("REDE_")}
    server = subprocess.Popen(command, cwd=path, env=env, stdout=subprocess.DEVNULL,
                              stderr=subprocess.DEVNULL, creationflags=HIDDEN)
    try:
        for _ in range(50):
            try:
                socket.create_connection(("127.0.0.1", port), timeout=.3).close()
                break
            except OSError:
                time.sleep(.1)
        if server.poll() is not None:
            raise RuntimeError("PHP did not start")
        yield port
    finally:
        server.terminate()
        server.wait(timeout=10)


def seed_member(root):
    """Use only the throwaway installation created by this release check."""
    code = r"""
    define('BASE_PATH', getcwd());
    require 'src/Support/helpers.php';
    require 'src/Core/Autoloader.php';
    RedeLivre\Core\Autoloader::register();
    $cfg = require 'config/app.php';
    $db = RedeLivre\Database\Connection::make($cfg['database']);
    if (!preg_match('/^rede_test_[a-f0-9]{14}$/D', $db->query('SELECT DATABASE()')->fetchColumn())) exit(2);
    $members = new RedeLivre\Models\UserRepository($db);
    $hash = password_hash(stream_get_contents(STDIN), PASSWORD_DEFAULT);
    $members->create('testmember','member@example.invalid','Example Member',$hash,$cfg['federation']['node_id']);
    $members->create('remoteuser','outside@example.invalid','Remote Member',$hash,'remote.example.invalid');
    """
    secret = secrets.token_hex(18)
    subprocess.run(PHP + ["-r", code], cwd=root, input=secret.encode(), capture_output=True,
                   creationflags=HIDDEN, check=True)
    return secret


def verify_roles(root, request, password, elevated, proof, basic):
    secret = seed_member(root)
    directory = "/api/v1/admin/directory"
    def lookup(name):
        return request(directory + "?q=" + name, 200, token=elevated, proof=proof)["entries"][0]

    def grant_url(name):
        return f"/api/v1/admin/members/{lookup(name)['id']}/role"

    def token():
        return request("/api/v1/auth/token", 201, {"identifier": "testmember", "password": secret,
                       "scopes": ["admin:access", "posts:read"]})["token"]["access_token"]

    fields = {"action": "grant", "confirm": "testmember", "password": password}
    role = grant_url("testmember")
    assert lookup("testmember")["can_manage_role"]
    for name in ("qaowner", "remoteuser"):
        assert not lookup(name)["can_manage_role"]
        request(grant_url(name), 409, dict(fields, confirm=name), elevated, proof)
    before = token()
    request(role, 403, fields, basic, proof)
    request(role, 403, fields, before, proof)
    request(role, 403, fields, elevated)
    request(role, 422, dict(fields, password="wrong"), elevated, proof)
    request(role, 409, dict(fields, confirm="mistake"), elevated, proof)
    assert request(role, 200, fields, elevated, proof)["updated"]
    assert lookup("testmember")["is_admin"]
    request("/api/v1/admin/bans", 400, {"type": "user", "user_identifier": "testmember"}, elevated, proof)
    request(role, 409, fields, elevated, proof)
    request("/api/v1/admin/overview", 401, token=before)
    current = token()
    key = request("/api/v1/admin/session", 200, {"password": secret}, current)["confirmation"]
    request(directory, 200, token=current, proof=key)
    request(role, 409, dict(fields, action="revoke", password=secret), current, key)
    request(role, 200, dict(fields, action="revoke"), elevated, proof)
    assert not lookup("testmember")["is_admin"]
    ban_path = "/api/v1/admin/bans"
    bans = request(ban_path, 201, {"type": "user", "user_identifier": "testmember"}, elevated, proof)
    assert not lookup("testmember")["can_manage_role"]
    request(role, 409, fields, elevated, proof)
    request(ban_path + "/" + str(bans["bans"][0]["id"]), 200, token=elevated, proof=proof, method="DELETE")
    assert lookup("testmember")["can_manage_role"]
    request(directory, 401, token=current, proof=key)
    audit = request(directory + "?section=activity", 200, token=elevated, proof=proof)["entries"]
    events = {entry["event"] for entry in audit}
    assert {"admin.role.grant", "admin.role.revoke", "admin.role.failed"}.issubset(events)
    assert secret not in str(audit) and password not in str(audit)
    print("Role grants, revocation, stale decisions, self/remote restrictions, audit and session invalidation passed.")
    return secret


def smoke(port, password, root, browser):
    def request(url, expected, data=None, token=None, proof=None, method=None, upload=None, binary=False,
                multipart=False, file_field="attachment"):
        headers = {"Accept": "application/json" if url.startswith("/api/") else "text/html"}
        payload = json.dumps(data) if data else None
        if upload or multipart:
            boundary = secrets.token_hex(20)
            headers["Content-Type"] = "multipart/form-data; boundary=" + boundary
            payload = b""
            for field, value in (data or {}).items():
                payload += (f'--{boundary}\r\nContent-Disposition: form-data; name="{field}"\r\n\r\n'
                            f'{value}\r\n').encode()
            if upload:
                name, mime, content = upload
                payload += (f'--{boundary}\r\nContent-Disposition: form-data; name="{file_field}"; filename="{name}"\r\n'
                            f'Content-Type: {mime}\r\n\r\n').encode() + content + b'\r\n'
            payload += f'--{boundary}--\r\n'.encode()
        elif data:
            headers["Content-Type"] = "application/json"
        if token:
            headers["Authorization"] = "Bearer " + token
        if proof:
            headers["X-Admin-Session"] = proof
        connection = http.client.HTTPConnection("127.0.0.1", port, timeout=15)
        try:
            connection.request(method or ("POST" if payload else "GET"), url, payload, headers)
            response = connection.getresponse()
            body = response.read()
            if response.status != expected:
                raise AssertionError(f"{url} expected {expected}, received {response.status}")
            if binary:
                return body
            if url.startswith("/api/"):
                return json.loads(body)
            assert b"Rede Livre" in body and b"Warning:" not in body, url
            if url == "/credits":
                catalog = json.loads((root / "config/credits.json").read_text(encoding="utf-8"))
                assert catalog and all(item.encode() in body for item in catalog)
                assert b"Mark James" in body and b"Highlight.js" in body
            assert response.getheader("X-Content-Type-Options") == "nosniff"
            assert response.getheader("X-Powered-By") is None
            policy = response.getheader("Content-Security-Policy", "")
            assert "script-src 'self'" in policy and "object-src 'none'" in policy
            assert "frame-ancestors 'none'" in policy and "form-action 'self'" in policy
        finally:
            connection.close()

    for page in ["/", "/spaces", "/newsletters", "/credits", "/about", "/login", "/register"]:
        request(page, 200)
    print("Public pages on empty installation passed.")
    admin = "/api/v1/admin/overview"
    session = "/api/v1/admin/session"

    def issue(scopes):
        payload = {"identifier": "qaowner", "password": password, "scopes": scopes}
        return request("/api/v1/auth/token", 201, payload)["token"]["access_token"]

    basic = issue(["posts:read"])
    request(admin, 403, token=basic)
    elevated = issue(["admin:access", "posts:read"])
    request(admin, 403, token=elevated)
    proof = request(session, 200, {"password": password}, elevated)["confirmation"]
    snapshot = request(admin + "?days=7", 200, token=elevated, proof=proof)
    assert len(snapshot["metrics"]) == 6 and all(m["days"] == 7 for m in snapshot["metrics"])
    assert snapshot["metrics"][0]["current"] == 1 and snapshot["metrics"][0]["previous"] == 0
    directory = "/api/v1/admin/directory"
    request(directory, 403, token=elevated)
    found = request(directory + "?q=qaowner", 200, token=elevated, proof=proof)
    assert len(found["entries"]) == 1 and found["entries"][0]["username"] == "qaowner"
    assert not {"email", "password_hash", "private_key"}.intersection(found["entries"][0])
    assert request(directory + "?group=spaces", 200, token=elevated, proof=proof)["entries"] == []
    assert request(directory + "?section=activity", 200, token=elevated, proof=proof)["entries"]
    request(admin, 403, token=basic, proof=proof)
    another = issue(["admin:access"])
    request(admin, 403, token=another, proof=proof)
    assert request("/api/v1/auth/token", 200, token=another, method="DELETE")["revoked"]
    request(admin, 401, token=another)
    member_secret = verify_roles(root, request, password, elevated, proof, basic)
    print("Admin scope, confirmation and token binding passed.")

    member = issue(["chats:read", "chats:write", "posts:read", "posts:write", "search:read"])
    chats = "/api/v1/chats"
    chat = request(chats, 201, {"title": "Formatting"}, member)["chat"]
    messages = f"{chats}/{chat['public_id']}/messages"
    for body, preview in [
        ("**Olá** [Ana](https://example.org)", "Olá Ana"),
        ("0", "0"),
        ("![Porto](https://example.org/porto.png)", "Image · Porto"),
        ("See this\n\n```c\n#include <stdio.h>\n```", "See this Code · C"),
        ("A `private()` line", "A Code line"),
    ]:
        request(messages, 201, {"body": body}, member)
        last = request(chats, 200, token=member)["data"][0]["last_message"]
        assert last["preview"] == preview and last["body"] == body, last
    print("The API returns both an accessible summary and the complete Markdown message.")

    files = root / "storage/documents"
    png = base64.b64decode("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=")
    upload = ("map.png", "image/png", png)
    body = """## Map

**Porto** and *Lisbon* · [Trip](https://example.org)

> Remember this route

- North
- South

1. Walk
2. Read

---

`inline` and @qaowner

| Route | Distance |
| --- | --- |
| City | 2 km |

```c
#include <stdio.h>
```"""
    message = request(messages, 201, {"body": body}, member, upload=upload)["message"]
    attachment = message["attachment"]
    assert request(chats, 200, token=member)["data"][0]["last_message"]["attachment"] == attachment
    assert request("/" + attachment["path"], 200, token=member, binary=True) == png
    request("/" + attachment["path"], 401, binary=True)
    assert len(list(files.rglob("*.bin"))) == 1
    verify_rollback(root, chat["id"])
    assert request("/" + attachment["path"], 200, token=member, binary=True) == png

    def stage(channel, name, content):
        url = "/api/v1/uploads/" + channel
        limits = request(url, 200, token=member)
        size = min(limits["part"], 1024 * 1024)
        assert 65536 <= size <= limits["direct"]
        receipt = None
        for offset in range(0, len(content), size):
            part = content[offset:offset + size]
            fields = {"total": len(content), "offset": offset, "filename": name}
            if receipt:
                fields["receipt"] = receipt
            ack = request(url, 200, fields, member, file_field="part",
                          upload=("part.bin", "application/octet-stream", part))
            assert ack["offset"] == offset + len(part)
            assert not receipt or ack["receipt"] == receipt
            receipt = ack["receipt"]
        return receipt

    request("/api/v1/uploads/chats", 403, token=basic)
    request("/api/v1/uploads/posts", 401)
    cache = root / "storage/cache"
    part = ("part.bin", "application/octet-stream", bytes(65536))
    for filename, max_mb in [("map.PNG", 2), ("map.pdf", 5), ("audio.wav", 25)]:
        fields = {"total": max_mb * 1024 * 1024 + 1, "offset": 0, "filename": filename}
        request("/api/v1/uploads/chats", 400, fields, member, upload=part, file_field="part")
    assert not list(cache.glob("upload-*.part")) and not list(cache.glob("upload-*.state"))
    abandoned = stage("chats", "map.png", png)
    old_state, = cache.glob("upload-*.state")
    old_part, = cache.glob("upload-*.part")
    # Age only our own extracted fixture. The next upload for this shard should
    # retire both files and reject the previous receipt.
    for file in (old_state, old_part):
        os.utime(file, (1_000_000_000, 1_000_000_000))
    for lock in cache.glob("upload-*.lock"):
        lock.write_text("0", encoding="ascii")
    request(messages, 400, {"upload_receipt": abandoned}, member, multipart=True)
    assert not old_state.exists()
    # A small PCM wave with sufficient sample data to span several requests.
    import io
    import wave
    buffer = io.BytesIO()
    with wave.open(buffer, "wb") as track:
        track.setparams((1, 2, 44100, 0, "NONE", "not compressed"))
        track.writeframes(bytes(3 * 1024 * 1024))
    audio = buffer.getvalue()
    fields = {"upload_receipt": stage("chats", "sound.wav", audio), "body": "Recording"}
    assert not old_part.exists()
    request("/api/v1/posts", 400, dict(fields, title="Wrong channel"), member, multipart=True)
    message = request(messages, 201, fields, member, multipart=True)["message"]
    assert request("/" + message["attachment"]["path"], 200, token=member, binary=True) == audio
    request(messages, 400, fields, member, multipart=True)
    assert not list(cache.glob("upload-*.state*")) and not list(cache.glob("upload-*.part"))
    assert len(list(files.rglob("*.bin"))) == 2
    print("Multiple upload parts, scope checks, single use and byte-for-byte audio passed.")
    from office import verify_office
    reader = request("/api/v1/auth/token", 201, {
        "identifier": "testmember", "password": member_secret, "scopes": ["chats:read"],
    })["token"]["access_token"]
    verify_office(request, messages, member, reader, png)
    posts = "/api/v1/posts"
    content = "A guide to the river. " * 35 + "\n\n**At the end**"
    post = request(posts, 201, {"title": "Field notes", "body": content}, member, upload=upload)["post"]
    request("/api/v1/search?q=Field", 403, token=basic)
    names = request("/api/v1/search?q=%40testmember", 200, token=member)["results"]
    assert names["users"][0]["username"] == "testmember"
    assert not any(key in names["users"][0] for key in ["email", "password_hash", "is_admin"])
    matches = request("/api/v1/search?q=river&type=posts", 200, token=member)["results"]
    assert matches["posts"][0]["excerpt"].startswith("A guide to the river")
    assert not matches["users"] and not matches["spaces"] and not matches["newsletters"]
    assert not any(request("/api/v1/search?q=%25", 200, token=member)["results"].values())
    print("Network search scope, @username, literal wildcard and post previews passed.")
    if browser:
        from chat_ui import verify_dashboard
        # Leave a complete formatted message and a photo at the top of the test chat.
        request(messages, 201, {"body": body}, member, upload=upload)
        verify_dashboard(port, password, png, browser, member_secret)
        # A profile-level account block signs the member out, including API tokens.
        request(chats, 401, token=reader)
    request(chats + "/" + chat["public_id"], 200, token=member, method="DELETE")
    assert len(list(files.rglob("*.bin"))) == 1
    request("/" + attachment["path"], 404, token=member, binary=True)
    print("Chat attachment, authenticated read and final participant cleanup passed.")

    sample_ids = [request(chats, 201, {"title": name}, member)["chat"]["public_id"]
                  for name in ("First", "Second", "Third")]
    first = request(chats + "?limit=2", 200, token=member)
    assert first["meta"]["next_offset"] == 2
    last = request(chats + "?limit=2&offset=2", 200, token=member)
    assert last["meta"]["offset"] == 2 and last["meta"]["next_offset"] is None
    assert [row["public_id"] for row in first["data"] + last["data"]] == sample_ids[::-1]
    for chat_id in sample_ids:
        request(chats + "/" + chat_id, 200, token=member, method="DELETE")
    print("Chat directory pages include every conversation, including tied timestamps.")

    assert request("/" + post["attachment"]["path"], 200, token=member, binary=True) == png
    post_url = posts + "/" + post["public_id"]
    comment = request(post_url + "/comments", 201, {"body": "Photo"}, member, upload=upload)["comment"]
    assert request("/" + comment["attachment"]["path"], 200, token=member, binary=True) == png
    fields = {"upload_receipt": stage("posts", "photo.png", png), "parent_id": comment["id"]}
    reply = request(post_url + "/comments", 201, fields, member, multipart=True)["comment"]
    assert request("/" + reply["attachment"]["path"], 200, token=member, binary=True) == png
    assert len(list(files.rglob("*.bin"))) == 3
    from newsletter_inbox import verify_newsletter_inbox
    from reports import verify_reports
    assert request("/api/v1/auth/token", 200, token=basic, method="DELETE")["revoked"]
    scopes = ["posts:read", "posts:write", "newsletters:write", "newsletters:read", "spaces:read",
              "notifications:read", "profile:read", "profile:write"]
    reporting = issue(scopes)
    author = request("/api/v1/auth/token", 201, {"identifier": "testmember",
                     "password": member_secret, "scopes": scopes})["token"]["access_token"]
    verify_newsletter_inbox(request, reporting, author, browser, port, password)
    verify_reports(request, issue, elevated, proof, member_secret, post["public_id"], member, reporting, author)
    request(post_url, 200, token=member, method="DELETE")
    assert not list(files.rglob("*.bin")) and not list(files.rglob("*.json"))
    print("Deleting a post also removed its private comment attachments.")


def verify_rollback(root, chat_id):
    # Run inside the extracted, disposable installation. The SQL rollback must also
    # cancel the file deletion queued by the repository.
    code = r"""
    define('BASE_PATH', getcwd());
    require 'src/Support/helpers.php';
    require 'src/Core/Autoloader.php';
    RedeLivre\Core\Autoloader::register();
    $cfg = require 'config/app.php';
    $db = RedeLivre\Database\Connection::make($cfg['database']);
    if (!str_starts_with($db->query('SELECT DATABASE()')->fetchColumn(), 'rede_test_')) exit(2);
    try {
        RedeLivre\Documents\AttachmentCleanup::deleting($db, function ($files) use ($db, $argv) {
            $files->chat((int)$argv[1]);
            $db->prepare('DELETE FROM chats WHERE id = ?')->execute([(int)$argv[1]]);
            throw new RuntimeException('intentional rollback');
        });
    } catch (RuntimeException $error) {
        exit($error->getMessage() === 'intentional rollback' ? 0 : 1);
    }
    exit(3);
    """
    subprocess.run(PHP + ["-r", code, str(int(chat_id))], cwd=root, creationflags=HIDDEN, check=True)
    print("Simulated rollback left the original file and chat intact.")


def run(db_port, sql, browser=None):
    with zipfile.ZipFile(PACKAGE) as package, tempfile.TemporaryDirectory(
            dir=PREVIEW, prefix="install-") as directory, database(sql) as (name, db_password):
        root = Path(directory).resolve()
        assert root.parent == PREVIEW and root.name.startswith("install-")
        for entry in package.namelist():
            assert (root / entry).resolve().is_relative_to(root)
        package.extractall(root)
        config = root / "config/app.php"
        assert not config.exists()
        password = secrets.token_urlsafe(27)
        env = dict(os.environ, REDE_URL="https://qa.example.invalid", REDE_DB_HOST="127.0.0.1", REDE_NAME="Rede Livre",
                   REDE_DB_PORT=str(db_port), REDE_DB_USER=name, REDE_DB_NAME=name, REDE_DB_PASSWORD=db_password,
                   REDE_ADMIN="qaowner", REDE_ADMIN_EMAIL="test@example.invalid", REDE_ADMIN_PASSWORD=password)
        env.pop("REDE_LIVRE_PREVIEW", None)

        def setup(action, expected=0):
            result = subprocess.run(PHP + ["scripts/instance.php", action], cwd=root, env=env,
                                    capture_output=True, text=True, creationflags=HIDDEN)
            message = (result.stdout + result.stderr).replace(password, "[hidden]").replace(db_password, "[hidden]")
            print(message[:560].strip(), flush=True)
            assert result.returncode == expected, action

        setup("hosting")
        assert not config.exists()
        disabled = subprocess.run(PHP + ["-d", "file_uploads=0", "scripts/instance.php", "hosting"],
                                  cwd=root, env=env, capture_output=True, text=True, creationflags=HIDDEN)
        assert disabled.returncode == 1 and "file_uploads" in disabled.stderr
        assert not config.exists()
        if os.name == "posix":
            # Run the guide's interactive path without handing the answers to
            # the installer through inherited REDE_* variables.
            clean_env = {k: v for k, v in os.environ.items() if not k.startswith("REDE_")}
            answers = [env["REDE_URL"], "", "127.0.0.1", str(db_port), name, name,
                       db_password, "qaowner", env["REDE_ADMIN_EMAIL"], password]

            def guided(confirm, expected):
                result = subprocess.run(["bash", "scripts/setup.sh"], cwd=root, env=clean_env,
                                        input="\n".join(answers + [confirm]) + "\n", text=True,
                                        capture_output=True, timeout=60)
                assert password not in result.stdout + result.stderr
                assert db_password not in result.stdout + result.stderr
                assert result.returncode == expected, "Guided installation failed"

            guided("mismatch", 1)
            assert not config.exists() and not sql(f"SHOW TABLES FROM {name};")
            guided(password, 0)
            print("Guided setup refused mismatched passwords, then installed the empty instance.")
        else:
            setup("install")
        original = config.read_bytes()
        if os.name == "posix":
            assert config.stat().st_mode & 0o077 == 0
        assert password.encode() not in original
        assert not (root / "scripts/preview").exists()
        assert sql(f"SELECT COUNT(*) FROM {name}.users;") == "1"
        assert sql(f"SELECT COUNT(*) FROM {name}.posts;") == "0"
        print("One founder, no sample posts, private config and no plaintext administrator password.")
        setup("install", 1)
        upload = root / "public/uploads/probe.txt"
        upload.write_text("test", encoding="ascii")
        sql(f"ALTER TABLE {name}.chat_messages DROP INDEX idx_chat_messages_cursor;")
        # Simulate the old schema in the throwaway installation, then exercise the upgrade twice.
        sql(f"DROP TABLE {name}.content_report_events; DROP TABLE {name}.content_reports;")
        package.extractall(root)
        setup("check", 1)
        for _ in range(2):
            for file in ("002_content_reports.sql", "003_report_timeline.sql", "004_profile_reports.sql"):
                migration = (root / "database/migrations" / file).read_text("utf8")
                sql(f"USE {name};\n{migration}")
                if _ == 0 and file == "003_report_timeline.sql":
                    setup("check", 1)  # enum still lacks profile reports
        setup("check")
        assert original == config.read_bytes() and upload.read_text() == "test"
        print("Web overlay preserved instance configuration and uploads.")
        with serve(root) as port:
            if browser:
                # The throwaway PHP test server speaks plain HTTP. Give it its actual
                # loopback origin so the session cookie matches the test transport.
                assert b"https://qa.example.invalid" in original
                config.write_bytes(original.replace(b"https://qa.example.invalid", f"http://127.0.0.1:{port}".encode()))
            smoke(port, password, root, browser)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--browser", choices=("chromium", "firefox", "webkit"),
                        help="Also test the packaged chat dashboard in Playwright")
    parser.add_argument("--mariadb-bin", type=Path,
                        help="MariaDB bin directory (default /usr/bin on Linux, preview on Windows)")
    args = parser.parse_args()
    PREVIEW.mkdir(exist_ok=True)
    with engine(args.mariadb_bin) as (db_port, sql):
        run(db_port, sql, args.browser)

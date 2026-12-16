"""Two packaged instances on loopback. No external delivery, credentials or application data."""
import argparse
from contextlib import contextmanager
import hashlib
import http.client
import json
import os
from pathlib import Path
import secrets
import subprocess
import tempfile
import zipfile

from release import PREVIEW, PACKAGE, PHP, HIDDEN, database, engine, serve


@contextmanager
def site(sql, db_port, host):
    with database(sql) as (name, password), tempfile.TemporaryDirectory(
            dir=PREVIEW, prefix="node-") as directory, zipfile.ZipFile(PACKAGE) as package:
        root = Path(directory).resolve()
        assert root.parent == PREVIEW and root.name.startswith("node-")
        for entry in package.namelist():
            assert (root / entry).resolve().is_relative_to(root)
        package.extractall(root)
        env = dict(os.environ, REDE_URL="https://" + host, REDE_DB_HOST="127.0.0.1",
                   REDE_DB_PORT=str(db_port), REDE_DB_USER=name, REDE_DB_NAME=name, REDE_DB_PASSWORD=password,
                   REDE_ADMIN="qaowner", REDE_ADMIN_EMAIL="test@example.invalid", REDE_ADMIN_PASSWORD=secrets.token_urlsafe(27))
        env.pop("REDE_LIVRE_PREVIEW", None)
        subprocess.run(PHP + ["scripts/instance.php", "install"], cwd=root, env=env, capture_output=True,
                       creationflags=HIDDEN, check=True)
        with serve(root) as http_port:
            yield root, http_port, lambda statement: sql(f"USE {name}; " + statement)


# Inject only the test transport. The publisher, signature check and inbox are the packaged PHP code.
SEND = r"""
define('BASE_PATH', getcwd());
require 'vendor/autoload.php';
require 'src/Support/helpers.php';
require 'src/Core/Autoloader.php';
RedeLivre\Core\Autoloader::register();
$config = require 'config/app.php';
$db = RedeLivre\Database\Connection::make($config['database']);
$worker = new RedeLivre\Federation\Publisher($db, $config['federation']['node_id'], 'sha3-512');
$send = function ($domain, $headers, $json) use ($argv) {
    $context = stream_context_create(['http' => [
        'method' => 'POST', 'header' => $headers, 'content' => $json, 'timeout' => 6,
        'follow_location' => 0, 'ignore_errors' => true,
    ]]);
    $url = 'http://127.0.0.1:' . (int)$argv[2] . '/federation/inbox';
    $body = file_get_contents($url, false, $context);
    if ((json_decode($body, true)['status'] ?? '') !== 'accepted') throw new RuntimeException('Rejected', 2);
    // Simulate a lost acknowledgement and repeat an identical delivery.
    $again = file_get_contents($url, false, $context);
    if ((json_decode($again, true)['status'] ?? '') !== 'accepted') throw new RuntimeException('Retry rejected', 3);
};
try {
    echo $worker->publish($argv[1], $argv[3], $send);
} catch (RuntimeException $error) {
    exit($error->getCode() ?: 1);
}
"""


def publish(source, destination, domain, mode="--run", expected=0):
    result = subprocess.run(PHP + ["-r", SEND, domain, str(destination[1]), mode], cwd=source[0], timeout=30,
                            capture_output=True, creationflags=HIDDEN)
    assert result.returncode == expected, (mode, result.returncode)
    if not expected:
        return int(result.stdout.strip())


def check(port, sql):
    a, b = "one.example.invalid", "two.example.invalid"
    key = hashlib.sha3_512(secrets.token_bytes(42)).hexdigest()
    with site(sql, port, a) as one, site(sql, port, b) as two:
        for node, peer in [(one, b), (two, a)]:
            node[2]("INSERT INTO federation_nodes(domain,display_name,shared_secret_hash,status) "
                    f"VALUES ('{peer}','Partner','{key}','active')")
            client = http.client.HTTPConnection("127.0.0.1", node[1], timeout=6)
            client.request("GET", "/federation/manifest")
            assert json.loads(client.getresponse().read())["base_url"] == "https://" + (a if peer == b else b)
            client.close()
        first, second = one[2], two[2]
        first("INSERT INTO spaces(owner_id,name,slug,visibility) VALUES (1,'Gardens','gardens','public'),"
              "(1,'Members','members','private');"
              "INSERT INTO posts(public_id,user_id,space_id,title,body,visibility,federated_id,federated_source) VALUES "
              f"('1234567890123456',1,1,'Herbs','Thyme','public','post|{a}|1','{a}'),"
              "('2234567890123456',1,1,'Draft','Hidden','private',NULL,NULL),"
              "('3234567890123456',1,2,'Private space','Hidden','public',NULL,NULL);"
              "INSERT INTO comments(public_id,post_id,user_id,parent_comment_id,body,federated_id,federated_source) VALUES "
              f"('4234567890123456',1,1,NULL,'Mint','comment|{a}|1','{a}'),"
              f"('5234567890123456',1,1,1,'In pots','comment|{a}|2','{a}'),"
              "('6234567890123456',2,1,NULL,'Hidden',NULL,NULL);")
        assert publish(one, two, b, "--include-existing") == 0
        assert publish(two, one, a, "--from-now") == 0
        second("UPDATE federation_nodes SET status='suspended'")
        publish(one, two, b, expected=2)
        assert first("SELECT status FROM federation_events WHERE event_type='delivery.cursor'") == "failed"
        assert second("SELECT COUNT(*) FROM posts") == "0"
        second("UPDATE federation_nodes SET status='active'")
        assert publish(one, two, b) == 3
        assert first("SELECT COUNT(*) FROM federation_events WHERE event_type='delivery.cursor' "
                     "AND status='processed' AND processed_at IS NOT NULL") == "1"
        assert publish(one, two, b) == 0
        assert second("SELECT COUNT(*) FROM posts") == "1"
        assert second("SELECT COUNT(*) FROM comments") == "2"
        assert second("SELECT LENGTH(public_id) FROM posts") == "16"
        assert second("SELECT COUNT(*) FROM posts p JOIN spaces s ON s.id=p.space_id WHERE s.name LIKE 'Gardens%'") == "1"
        assert second("SELECT COUNT(*) FROM comments WHERE parent_comment_id IS NOT NULL") == "1"
        second("INSERT INTO comments(public_id,post_id,user_id,parent_comment_id,body,federated_id,federated_source) "
               f"VALUES ('7234567890123456',1,1,2,'Good idea','comment|{b}|3','{b}')")
        assert publish(two, one, a) == 1
        assert first("SELECT COUNT(*) FROM comments WHERE parent_comment_id=2 AND body='Good idea' AND is_remote=1") == "1"
        assert publish(one, two, b) == 0
        print("Two local nodes passed. Public posts, Space, nested replies, return reply, private exclusions,"
              " suspension, retry, duplicate delivery and no echo.")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--mariadb-bin", type=Path)
    args = parser.parse_args()
    PREVIEW.mkdir(exist_ok=True)
    with engine(args.mariadb_bin) as connection:
        check(*connection)

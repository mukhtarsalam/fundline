"""Exercise the actual PHP login and delete endpoints against a disposable database."""
import http.cookiejar
import os
from pathlib import Path
import re
import socket
import subprocess
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parents[1]
PHP = os.environ.get("PHP_BINARY", "php")
if os.environ.get("FUNDLINE_DB_NAME") != "fundline_test":
    raise RuntimeError("Use the disposable fundline_test database only")
subprocess.run([PHP, str(ROOT / "tests/database_test.php")], check=True)
subprocess.run([PHP, str(ROOT / "tests/payment_test.php")], check=True)

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None

def client():
    return urllib.request.build_opener(
        urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()), NoRedirect()
    )

with socket.socket() as sock:
    sock.bind(("127.0.0.1", 0))
    port = sock.getsockname()[1]
base = f"http://127.0.0.1:{port}"

def request(opener, path, values=None):
    data = urllib.parse.urlencode(values).encode() if values is not None else None
    try:
        response = opener.open(urllib.request.Request(base + path, data=data), timeout=5)
    except urllib.error.HTTPError as response:
        return response.code, response.read().decode()
    return response.status, response.read().decode()

def csrf(body):
    return re.search(r"name=['\"]csrf_token['\"] value=['\"]([^'\"]+)", body).group(1)

with tempfile.TemporaryDirectory() as sessions, tempfile.TemporaryFile() as log:
    server_env = os.environ.copy()
    server_env.pop("FUNDLINE_PAYMENT_SECRET", None)
    server = subprocess.Popen([PHP, "-d", "session.save_path=" + sessions, "-S", f"127.0.0.1:{port}", "-t", str(ROOT)], stdout=log, stderr=log, env=server_env)
    try:
        anonymous = client()
        for _ in range(100):
            try:
                status, body = request(anonymous, "/login.php")
                break
            except urllib.error.URLError:
                time.sleep(0.05)
        else:
            raise RuntimeError("PHP test server did not start")
        assert status == 200
        assert request(anonymous, "/tests/database_test.php")[0] == 404
        assert request(anonymous, "/status.php?txref=test-reference-1")[0] == 503
        assert request(anonymous, "/status.php?txref[]=bad")[0] == 400
        assert request(anonymous, "/status.php", {"txref": "test-reference-1"})[0] == 405
        assert request(anonymous, "/delete_post.php?id=1")[0] == 405
        assert request(anonymous, "/delete_post.php", {"id": "1"})[0] == 401
        assert request(anonymous, "/login.php", {"login_user": "", "username": "owner", "password": "legacy'password\\value"})[0] == 403
        signed_in = client()
        _, body = request(signed_in, "/login.php")
        token = csrf(body)
        status, _ = request(signed_in, "/login.php", {"login_user": "", "username": "owner", "password": "legacy'password\\value", "csrf_token": token})
        assert status == 303
        status, body = request(signed_in, "/dashboard.php")
        assert status == 200
        token = csrf(body)
        assert request(signed_in, "/delete_post.php", {"id": "1", "csrf_token": "wrong"})[0] == 403
        assert request(signed_in, "/delete_post.php", {"id": "1 OR 1=1", "csrf_token": token})[0] == 400
        assert request(signed_in, "/delete_post.php", {"id": "2", "csrf_token": token})[0] == 404
        assert request(signed_in, "/delete_post.php", {"id": "1", "csrf_token": token})[0] == 303
        assert request(signed_in, "/delete_post.php", {"id": "1", "csrf_token": token})[0] == 404
        code = "require 'includes/db_cons.php'; $db = new mysqli($servername,$db_user,$db_password,$database); echo $db->query('SELECT id FROM posts ORDER BY id')->fetch_assoc()['id'];"
        remaining = subprocess.check_output([PHP, "-r", code], cwd=ROOT, text=True)
        assert remaining == "2", "The other user's post must remain"
        print("HTTP method, session, CSRF, ID validation and ownership tests passed.")
    finally:
        server.terminate()
        server.wait(timeout=5)

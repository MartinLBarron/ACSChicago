"""Exercise the HTTP endpoints against an isolated, disposable SQLite database."""
import re
import secrets
from http.cookiejar import CookieJar
from urllib.parse import urlencode
from datetime import date, timedelta
import json
import os
from pathlib import Path
import shutil
import socket
import sqlite3
import subprocess
import tempfile
import time
from urllib.error import HTTPError, URLError
from urllib.request import Request, build_opener, HTTPCookieProcessor

repo = Path(__file__).resolve().parents[1]
with tempfile.TemporaryDirectory() as tmp:
    root = Path(tmp) / "public"
    root.mkdir()
    shutil.copytree(repo / "html/admin", root / "admin")
    for name in ("visit.php", "analytics-common.php"):
        shutil.copy(repo / "html" / name, root)
    private = Path(tmp) / "private"
    env = dict(os.environ, CHICAGO_RENT_PRIVATE_DIR=str(private))
    password = secrets.token_urlsafe(24)
    hashed = subprocess.check_output(["php", "-r", "echo password_hash(stream_get_contents(STDIN), PASSWORD_BCRYPT);"],
                                     input=password, text=True)
    subprocess.run(["php", repo / "scripts/setup-analytics.php", root], input=hashed+"\n",
                   env=env, text=True, check=True, capture_output=True)
    opener = build_opener(HTTPCookieProcessor(CookieJar()))
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        port = sock.getsockname()[1]
    server = subprocess.Popen(["php", "-S", f"127.0.0.1:{port}", "-t", root], env=env,
                              stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    def request(path, headers=None, event=None, form=None):
        body = json.dumps(event).encode() if event is not None else None
        if form is not None:
            body = urlencode(form).encode()
        req = Request(f"http://127.0.0.1:{port}" + path, data=body, headers=headers or {})
        try:
            with opener.open(req, timeout=3) as response:
                return response.status, response.read().decode()
        except HTTPError as error:
            return error.code, error.read().decode()

    try:
        for attempt in range(80):
            try:
                status, page = request("/admin/")
                assert status == 200 and "Admin sign in" in page and "All-time traffic" not in page
                break
            except URLError:
                time.sleep(.05)
        else:
            raise RuntimeError("Test server did not start")
        csrf = re.search(r'name="csrf" value="([^"]+)"', page)[1]
        assert request("/admin/", form={"username":"admin","password":password})[0] == 403
        assert request("/admin/", form={"username":"admin","password":"incorrect","csrf":csrf})[0] == 401
        assert request("/visit.php")[0] == 405
        status, page = request("/admin/", form={"username":"admin","password":password,"csrf":csrf})
        assert status == 200 and "No visits recorded yet" in page
        assert request("/visit.php", {"Content-Type": "application/json"}, {"page": "admin"})[0] == 400
        for page, visitor in [("dashboard", "a"*32), ("dashboard", "a"*32), ("model", "a"*32),
                              ("dashboard", "b"*32), ("dashboard", "")]:
            assert request("/visit.php", {"Content-Type": "application/json"},
                           {"page": page, "visitor": visitor})[0] == 204
        with sqlite3.connect(private / "visits.sqlite") as db:
            today, visitor = db.execute("SELECT day, visitor FROM visits WHERE page='model'").fetchone()
            prev = date.fromisoformat(today).replace(day=1) - timedelta(days=1)
            db.execute("INSERT INTO visits VALUES(?,?,?,?)", (prev.isoformat(), "model", visitor, 2))
        status, page = request("/admin/?period=monthly&page=model")
        assert status == 200
        assert '<strong>2</strong>' in page and '<strong>7</strong>' in page
        assert f'<th scope="row">{prev:%Y-%m}</th><td>1</td><td>2</td>' in page
        assert f'<th scope="row">{today[:7]}</th><td>1</td><td>1</td>' in page
        assert '<th scope="row">Dashboard</th><td>2</td>' in page
        assert '<th scope="row">Model</th><td>1</td>' in page
        assert '/admin/' not in (repo / "html/index.html").read_text()
        for file in ["index.html", "model.html", "about.html", "data.html"]:
            assert 'data-page="' in (repo / "html" / file).read_text()
        csrf = re.search(r'name="csrf" value="([^"]+)"', page)[1]
        assert request("/admin/", form={"action":"logout","csrf":csrf})[0] == 200
        assert "Admin sign in" in request("/admin/")[1]
        print("PASS: authentication, repeat and anonymous views, deduplicated totals, page filters, monthly rollups and public tracking tags")
    finally:
        server.terminate()
        server.wait(timeout=5)

"""Exercise the HTTP endpoints against an isolated, disposable SQLite database."""
import base64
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
from urllib.request import Request, urlopen

repo = Path(__file__).resolve().parents[1]
with tempfile.TemporaryDirectory() as tmp:
    root = Path(tmp) / "public"
    root.mkdir()
    shutil.copytree(repo / "html/admin", root / "admin")
    for name in ("visit.php", "analytics-common.php"):
        shutil.copy(repo / "html" / name, root)
    private = Path(tmp) / "private"
    env = dict(os.environ, CHICAGO_RENT_PRIVATE_DIR=str(private))
    login = subprocess.check_output(["php", repo / "scripts/setup-analytics.php", root], env=env, text=True)
    password = login.split("Password: ")[1].strip()
    auth = "Basic " + base64.b64encode(("admin:" + password).encode()).decode()
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        port = sock.getsockname()[1]
    server = subprocess.Popen(["php", "-S", f"127.0.0.1:{port}", "-t", root], env=env,
                              stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    def request(path, headers=None, event=None):
        body = json.dumps(event).encode() if event is not None else None
        req = Request(f"http://127.0.0.1:{port}" + path, data=body, headers=headers or {})
        try:
            with urlopen(req, timeout=3) as response:
                return response.status, response.read().decode()
        except HTTPError as error:
            return error.code, error.read().decode()

    try:
        for attempt in range(80):
            try:
                assert request("/admin/")[0] == 401
                break
            except URLError:
                time.sleep(.05)
        else:
            raise RuntimeError("Test server did not start")
        assert request("/admin/", {"Authorization": "Basic YWRtaW46YmFk"})[0] == 401
        assert request("/visit.php")[0] == 405
        headers = {"Authorization": auth}
        status, page = request("/admin/", headers)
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
        status, page = request("/admin/?period=monthly&page=model", headers)
        assert status == 200
        assert '<strong>2</strong>' in page and '<strong>7</strong>' in page
        assert f'<th scope="row">{prev:%Y-%m}</th><td>1</td><td>2</td>' in page
        assert f'<th scope="row">{today[:7]}</th><td>1</td><td>1</td>' in page
        assert '<th scope="row">Dashboard</th><td>2</td>' in page
        assert '<th scope="row">Model</th><td>1</td>' in page
        assert '/admin/' not in (repo / "html/index.html").read_text()
        for file in ["index.html", "model.html", "about.html", "data.html", "data/web/block_group_model_report.html"]:
            assert 'data-page="' in (repo / "html" / file).read_text()
        print("PASS: authentication, repeat and anonymous views, deduplicated totals, page filters, monthly rollups and public tracking tags")
    finally:
        server.terminate()
        server.wait(timeout=5)

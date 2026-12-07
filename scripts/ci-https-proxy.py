"""Disposable CI-only loopback TLS proxy. Never forward to external hosts."""
import hashlib
import http.client
import http.server
import json
import os
import re
import ssl
import sys
from urllib.parse import urlsplit

HOST = "dev.rmarchiv.de:8443"
MV_CLOSE = re.compile(r"/playtime/data/mv/[1-9][0-9]*/close")
MV_RESOURCE = re.compile(r"/mv-player/[1-9][0-9]*/resource")
SESSION_KEY = re.compile(r"[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}")
receipt_fd = None
MV_POLICY_FILE = "rm-mv-proxy-policy.json"
MV_POLICY_HEADER = "X-RMArchiv-Test-MV-Policy"


def read_mv_policy():
    """Only the disposable synthetic MV browser phase opts into this policy."""
    root = os.environ.get("RUNNER_TEMP")
    if not root:
        raise ValueError("Missing disposable runner directory")
    try:
        with open(os.path.join(root, MV_POLICY_FILE), encoding="ascii") as handle:
            value = json.load(handle)
    except FileNotFoundError:
        return None
    if (not isinstance(value, dict) or set(value) != {"file"}
            or type(value["file"]) is not int or not 1 <= value["file"] <= 4294967295):
        raise ValueError("Invalid isolated MV proxy policy")
    return value["file"]


def mv_request_allowed(file_id, method, target):
    """Server-side equivalent of the synthetic MV browser route boundary.

    Unlike CDP Fetch interception, a native unload request can complete at
    this boundary after its originating renderer has been destroyed.
    """
    parsed = urlsplit(target)
    if parsed.scheme or parsed.netloc or not parsed.path.startswith("/") or parsed.path.startswith("//"):
        return False
    path = parsed.path
    if path.startswith("/mv-runtime/"):
        return False
    if MV_RESOURCE.fullmatch(path):
        return method == "POST" and not parsed.query and path == f"/mv-player/{file_id}/resource"
    if method in ("GET", "HEAD"):
        return True
    if method != "POST" or parsed.query:
        return False
    saves = f"/mv-player/{file_id}/saves"
    time = f"/playtime/data/mv/{file_id}/"
    return path in {"/login", "/logout", "/library/privacy/all/erase",
                    saves, saves + "/2", time + "start", time + "event", time + "close"}


def record_mv_close(path, method, body, status, response):
    # A browser context can lose request-body observation when its tab is gone.
    # Record only a hash of the synthetic key after the real backend accepted
    # the close. Never store headers, capabilities, credentials or body bytes.
    if method != "POST" or not MV_CLOSE.fullmatch(path) or status != 200:
        return
    try:
        key = json.loads(body)["session_key"]
        data = json.loads(response)["data"]
        if not isinstance(key, str) or not SESSION_KEY.fullmatch(key):
            return
        if data["session_key"] != key or data["state"] != "ended":
            return
    except (ValueError, KeyError, TypeError):
        return
    receipt = hashlib.sha256(key.encode("ascii")).hexdigest().encode("ascii") + b"\n"
    if receipt_fd is None or os.write(receipt_fd, receipt) != len(receipt):
        raise RuntimeError("Cannot write isolated terminal receipt")


class Proxy(http.server.BaseHTTPRequestHandler):
    def log_message(self, *_):
        pass  # Never log cookies, form contents, or query strings.

    def forward(self):
        if self.headers.get("Host") != HOST or not self.path.startswith("/") or self.path.startswith("//"):
            self.send_error(400)
            return
        # In synthetic MV mode the real loopback boundary, not a Playwright
        # renderer-bound route, enforces the fixture and method restrictions.
        try:
            mv_file = read_mv_policy()
            permitted = mv_file is None or mv_request_allowed(mv_file, self.command, self.path)
        except (ValueError, OSError):
            self.send_error(503, "Invalid isolated MV policy")
            return
        if not permitted:
            self.send_response(403)
            self.send_header(MV_POLICY_HEADER, "fixture-only")
            self.send_header("Content-Length", "0")
            self.end_headers()
            return
        terminal = self.command == "POST" and self.path == "/playtime/data/sessions/close"
        mv_terminal = self.command == "POST" and MV_CLOSE.fullmatch(self.path) is not None
        if mv_terminal:
            print("CI MV terminal close reached loopback proxy", flush=True)
        if terminal:
            print("CI terminal close reached loopback proxy", flush=True)
        length = int(self.headers.get("Content-Length", "0"))
        if length < 0 or length > 1024 * 1024:
            self.send_error(413)
            return
        body = self.rfile.read(length) if length else None
        headers = {
            k: v for k, v in self.headers.items()
            if k.lower() not in {"connection", "transfer-encoding", "accept-encoding", "forwarded"}
            and not k.lower().startswith("x-forwarded-")
        }
        headers["X-Forwarded-For"] = "198.51.100.10"
        headers["X-Forwarded-Proto"] = "https"
        connection = http.client.HTTPConnection("127.0.0.1", 8000, timeout=30)
        try:
            connection.request(self.command, self.path, body, headers)
            response = connection.getresponse()
            if terminal:
                print(f"CI terminal close backend HTTP {response.status}", flush=True)
            if mv_terminal:
                print(f"CI MV terminal close backend HTTP {response.status}", flush=True)
            data = response.read()
            record_mv_close(self.path, self.command, body, response.status, data)
            self.send_response(response.status)
            for key, value in response.getheaders():
                if key.lower() not in {"connection", "transfer-encoding", "content-length", "x-rmarchiv-test-resource-bridge", MV_POLICY_HEADER.lower()}:
                    self.send_header(key, value)
            # The intercepted Playwright request may omit Chromium fetch metadata.
            # Attest the real request received at this loopback boundary, without
            # persisting or reflecting any header value, cookie or capability.
            if (self.command == "POST" and MV_RESOURCE.fullmatch(self.path) and response.status == 200
                    and self.headers.get("Origin") == "https://" + HOST
                    and self.headers.get("Cookie") and self.headers.get("Authorization") is None
                    and all(self.headers.get(k) and self.headers[k] not in self.path
                            for k in ("X-MV-Ticket", "X-MV-Bridge", "X-CSRF-TOKEN"))
                    and response.getheader("Content-Type") == "application/octet-stream"
                    and response.getheader("Access-Control-Allow-Origin") is None):
                self.send_header("X-RMArchiv-Test-Resource-Bridge", "parent-post-no-url-capability")
            if mv_file is not None:
                self.send_header(MV_POLICY_HEADER, "fixture-only")
            self.send_header("X-RMArchiv-Test-Proxy", "loopback-only")
            self.send_header("Content-Length", str(len(data)))
            self.end_headers()
            if self.command != "HEAD":
                self.wfile.write(data)
        finally:
            connection.close()

    do_GET = do_POST = do_HEAD = forward

    # An unapproved verb must never be forwarded. Provide an explicit policy
    # denial instead of relying on the base server's unsupported-method page.
    def deny_method(self):
        try:
            mv_file = read_mv_policy()
        except (ValueError, OSError):
            self.send_error(503, "Invalid isolated MV policy")
            return
        if mv_file is None:
            self.send_error(501)
            return
        self.send_response(403)
        self.send_header(MV_POLICY_HEADER, "fixture-only")
        self.send_header("Content-Length", "0")
        self.end_headers()

    do_OPTIONS = do_PUT = do_PATCH = do_DELETE = do_CONNECT = do_TRACE = deny_method

if __name__ == "__main__":
    if (os.environ.get("GITHUB_ACTIONS") != "true"
            or os.environ.get("RMARCHIV_TEST_ISOLATED") != "1"
            or not os.environ.get("RUNNER_TEMP")):
        sys.exit("Only disposable CI may start this proxy.")
    receipt_fd = os.open(os.path.join(os.environ["RUNNER_TEMP"], "rm-mv-close-receipts"),
                         os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_APPEND, 0o600)
    server = http.server.ThreadingHTTPServer(("127.0.0.1", 8443), Proxy)
    context = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
    context.load_cert_chain(sys.argv[1], sys.argv[2])
    server.socket = context.wrap_socket(server.socket, server_side=True)
    server.serve_forever()

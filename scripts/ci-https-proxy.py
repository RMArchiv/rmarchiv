"""Disposable CI-only loopback TLS proxy. Never forward to external hosts."""
import hashlib
import http.client
import http.server
import json
import os
import re
import ssl
import sys

HOST = "dev.rmarchiv.de:8443"
MV_CLOSE = re.compile(r"/playtime/data/mv/[1-9][0-9]*/close")
MV_IMAGE = re.compile(r"/mv-runtime/[1-9][0-9]*/[a-f0-9]{64}/img/system/(?:Window|Loading)\.png")
SESSION_KEY = re.compile(r"[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}")
receipt_fd = None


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
        terminal = self.command == "POST" and self.path == "/playtime/data/sessions/close"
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
            data = response.read()
            record_mv_close(self.path, self.command, body, response.status, data)
            self.send_response(response.status)
            for key, value in response.getheaders():
                if key.lower() not in {"connection", "transfer-encoding", "content-length", "x-rmarchiv-test-anonymous-image"}:
                    self.send_header(key, value)
            # The intercepted Playwright request may omit Chromium fetch metadata.
            # Attest the real request received at this loopback boundary, without
            # persisting or reflecting any header value, cookie or capability.
            if (self.command == "GET" and MV_IMAGE.fullmatch(self.path) and response.status == 200
                    and self.headers.get("Origin") == "null"
                    and self.headers.get("Cookie") is None and self.headers.get("Authorization") is None
                    and self.headers.get("Sec-Fetch-Mode") in (None, "cors")
                    and response.getheader("Access-Control-Allow-Origin") == "*"
                    and response.getheader("Access-Control-Allow-Credentials") is None):
                self.send_header("X-RMArchiv-Test-Anonymous-Image", "origin-null-no-credentials")
            self.send_header("X-RMArchiv-Test-Proxy", "loopback-only")
            self.send_header("Content-Length", str(len(data)))
            self.end_headers()
            if self.command != "HEAD":
                self.wfile.write(data)
        finally:
            connection.close()

    do_GET = do_POST = do_HEAD = forward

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

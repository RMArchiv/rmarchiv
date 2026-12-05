"""Disposable CI-only loopback TLS proxy. Never forward to external hosts."""
import http.client
import http.server
import os
import ssl
import sys

HOST = "dev.rmarchiv.de:8443"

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
            self.send_response(response.status)
            for key, value in response.getheaders():
                if key.lower() not in {"connection", "transfer-encoding", "content-length"}:
                    self.send_header(key, value)
            self.send_header("X-RMArchiv-Test-Proxy", "loopback-only")
            self.send_header("Content-Length", str(len(data)))
            self.end_headers()
            if self.command != "HEAD":
                self.wfile.write(data)
        finally:
            connection.close()

    do_GET = do_POST = do_HEAD = forward

if __name__ == "__main__":
    if os.environ.get("GITHUB_ACTIONS") != "true" or os.environ.get("RMARCHIV_TEST_ISOLATED") != "1":
        sys.exit("Only disposable CI may start this proxy.")
    server = http.server.ThreadingHTTPServer(("127.0.0.1", 8443), Proxy)
    context = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
    context.load_cert_chain(sys.argv[1], sys.argv[2])
    server.socket = context.wrap_socket(server.socket, server_side=True)
    server.serve_forever()

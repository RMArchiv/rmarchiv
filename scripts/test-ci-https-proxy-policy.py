"""Synthetic CI-only regression for the MV proxy boundary."""
import importlib.util
import json
import os
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch

spec = importlib.util.spec_from_file_location("ci_proxy", Path(__file__).with_name("ci-https-proxy.py"))
proxy = importlib.util.module_from_spec(spec)
spec.loader.exec_module(proxy)


class MvProxyPolicyTest(unittest.TestCase):
    def test_exact_allowed_operations(self):
        for method, target in [
            ("GET", "/login"),
            ("POST", "/mv-player/12/resource"),
            ("POST", "/login"),
            ("POST", "/logout"),
            ("POST", "/library/privacy/all/erase"),
            ("POST", "/mv-player/12/saves"),
            ("POST", "/mv-player/12/saves/2"),
            ("POST", "/playtime/data/mv/12/start"),
            ("POST", "/playtime/data/mv/12/event"),
            ("POST", "/playtime/data/mv/12/close"),
        ]:
            with self.subTest(method=method, target=target):
                self.assertTrue(proxy.mv_request_allowed(12, method, target))

    def test_foreign_runtime_mutations_and_invalid_targets_denied(self):
        for method, target in [
            ("GET", "/mv-runtime/13/synthetic/data.json"),
            ("GET", "/mv-runtime/12/synthetic/data.json"),
            ("GET", "/mv-player/12/resource"),
            ("POST", "/mv-player/13/resource"),
            ("POST", "/mv-player/12/resource?unexpected=1"),
            ("POST", "/playtime/data/mv/13/close"),
            ("POST", "/mv-player/12/saves/3"),
            ("POST", "/games/1/delete"),
            ("DELETE", "/mv-player/12/saves/2"),
            ("OPTIONS", "/mv-player/12/saves/2"),
            ("POST", "/playtime/data/mv/12/close?unexpected=1"),
            ("GET", "//example.invalid/"),
            ("GET", "https://example.invalid/"),
        ]:
            with self.subTest(method=method, target=target):
                self.assertFalse(proxy.mv_request_allowed(12, method, target))

    def test_policy_file_is_explicit_and_invalid_is_not_disabled(self):
        with tempfile.TemporaryDirectory() as root, patch.dict(os.environ, {"RUNNER_TEMP": root}):
            file = Path(root) / proxy.MV_POLICY_FILE
            self.assertIsNone(proxy.read_mv_policy())
            file.write_text(json.dumps({"file": 12}), encoding="ascii")
            self.assertEqual(proxy.read_mv_policy(), 12)
            for bad in [{"file": 0}, {"file": True}, {"file": "12"}, {"file": 12, "extra": True}, []]:
                file.write_text(json.dumps(bad), encoding="ascii")
                with self.assertRaises(ValueError):
                    proxy.read_mv_policy()
            file.write_text("{", encoding="ascii")
            with self.assertRaises(ValueError):
                proxy.read_mv_policy()


if __name__ == "__main__":
    unittest.main()

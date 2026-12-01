"""Offline lifecycle tests for the real adapter with a test-only child."""
import io
from pathlib import Path
import subprocess
import time
import unittest
from unittest.mock import MagicMock, patch

import convert
import solid_reader


class SolidLifecycleTest(unittest.TestCase):
    def test_adapter_reaps_blocked_child_after_exception(self):
        source = Path("/fixtures/rar3-solid.rar")
        records = solid_reader.manifest(source, 221)
        marker = Path("/output/solid-child.started")
        self.assertFalse(marker.exists())
        processes = []
        spawn = subprocess.Popen

        def tracked(*args, **kwargs):
            child = spawn(*args, **kwargs)
            processes.append(child)
            return child

        with patch.object(solid_reader.subprocess, "Popen", side_effect=tracked):
            with self.assertRaisesRegex(convert.Rejected, "synthetic consumer failure"):
                with solid_reader.reader(source, records):
                    until = time.monotonic() + 5
                    while not marker.is_file() and time.monotonic() < until:
                        time.sleep(0.02)
                    self.assertTrue(marker.is_file())
                    self.assertEqual(len(processes), 1)
                    self.assertIsNone(processes[0].poll())
                    raise convert.Rejected("synthetic consumer failure")
        self.assertEqual(processes[0].poll(), -9)
        self.assertEqual(marker.read_text(), str(processes[0].pid))

    def test_complete_stream_with_nonzero_exit_is_not_accepted(self):
        source = Path("/fixtures/rar3-solid.rar")
        child = MagicMock()
        child.__enter__.return_value = child
        child.stdout = io.BytesIO(bytes(1))
        child.wait.return_value = 1
        child.poll.return_value = 1
        with patch.object(solid_reader.subprocess, "Popen", return_value=child):
            with self.assertRaisesRegex(convert.Rejected, "did not complete successfully"):
                with solid_reader.reader(source, []) as entries:
                    self.assertEqual(list(entries), [])
        child.wait.assert_called_once_with(timeout=5)
        child.kill.assert_not_called()


if __name__ == "__main__":
    unittest.main()

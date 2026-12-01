import unittest
from runtime_security_review import prepare, summarize, CONTROL_ID


class RuntimeReviewTest(unittest.TestCase):
    def setUp(self):
        self.manifest = b"libarchive\t3.8.5-1ubuntu2.3\npython3.14\t3.14.4-1ubuntu0.2\nlibarchive\t3.8.5-1ubuntu2.3\n"
        self.query = prepare(self.manifest)
        self.control = {"vulns": [{"id": CONTROL_ID}]}

    def test_exact_package_versions_and_control(self):
        report = summarize(self.manifest, self.query, {"results": [
            {"vulns": [{"id": "UBUNTU-CVE-2026-1234"}]}, {}, self.control]})
        self.assertEqual(report["source_versions"], 2)
        self.assertEqual(report["matched_source_versions"], 1)
        self.assertEqual(report["distinct_advisories"], 1)
        self.assertEqual(report["positive_control_matches"], 1)

    def test_incomplete_or_wrong_feed_refused(self):
        for results in ([{}, self.control], [{}, {}, {}],
                        [{"next_page_token": "remaining"}, {}, self.control],
                        [{"error": "failed"}, {}, self.control],
                        [{"vulns": [{"id": "unknown"}]}, {}, self.control]):
            with self.assertRaises(ValueError):
                summarize(self.manifest, self.query, {"results": results})
        with self.assertRaises(ValueError):
            summarize(self.manifest, {"queries": []}, {"results": [{}, {}, self.control]})

    def test_malformed_manifest_refused(self):
        for data in (b"", b"bad package\t1.0", b"libarchive\t", b"libarchive 1.0"):
            with self.assertRaises(ValueError):
                prepare(data)


if __name__ == "__main__":
    unittest.main()

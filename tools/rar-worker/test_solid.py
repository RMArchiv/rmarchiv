"""Candidate-only tests; all actual decoding uses inert pinned reference data."""
import hashlib
import io
from pathlib import Path
import struct
import tempfile
import unittest
from unittest.mock import patch
import zipfile

import convert
import solid_reader
from test_convert import block4, rar4, rar5

SOURCE_SHA = "0944932546b994f282cdb3ac724112c312d406b4c1aecfe1eaf9e734e8f96aa2"
MEMBER_SHA = "2eaebb4c18cdef7f20089f8a2fa3475bc59c2a193f66e2f1513609a4bef13e22"


def fixture():
    with Path("/fixtures/rar3-solid.rar").open("rb") as handle:
        raw = handle.read(222)
    if len(raw) != 221 or hashlib.sha256(raw).hexdigest() != SOURCE_SHA:
        raise AssertionError("Unexpected fixture")
    return raw


def synthetic(entries):
    raw = rar4(entries)
    return raw[:7] + block4(0x73, 8, bytes(6)) + raw[20:]


class SolidCandidateTest(unittest.TestCase):
    def convert_fixture(self, raw, expected, reject=False):
        with tempfile.TemporaryDirectory() as work:
            source = Path(work) / "source.rar"
            source.write_bytes(raw)
            output = Path(work) / "output"
            output.mkdir()
            if reject:
                with self.assertRaises(convert.Rejected):
                    convert.convert(source, output, solid_reader)
                self.assertEqual(list(output.iterdir()), [])
            else:
                receipt = convert.convert(source, output, solid_reader)
                self.assertEqual(receipt["source_sha256"], hashlib.sha256(raw).hexdigest())
                self.assertEqual(receipt["files"], len(expected))
                self.assertEqual(receipt["derived_sha256"], convert.digest(output / "result" / "derived.zip"))
                with zipfile.ZipFile(output / "result" / "derived.zip") as archive:
                    self.assertEqual(archive.namelist(), list(expected))
                    for name, sha in expected.items():
                        self.assertEqual(hashlib.sha256(archive.read(name)).hexdigest(), sha)
            self.assertEqual(source.read_bytes(), raw)

    def test_real_solid_complete_zip_and_receipt(self):
        raw = fixture()
        self.convert_fixture(raw, {"stest1.txt": MEMBER_SHA, "stest2.txt": MEMBER_SHA})
        with tempfile.TemporaryDirectory() as work:
            source = Path(work) / "source.rar"
            source.write_bytes(raw)
            output = Path(work) / "output"
            output.mkdir()
            with self.assertRaisesRegex(convert.Rejected, "RAR4 solid archives"):
                convert.convert(source, output)
            self.assertEqual(list(output.iterdir()), [])

    def test_real_solid_corruption_no_partial_result(self):
        raw = fixture()
        member = 7 + struct.unpack_from("<H", raw, 12)[0]
        offset = member + struct.unpack_from("<H", raw, member+5)[0] + 30
        bad = raw[:offset] + bytes([raw[offset] ^ 255]) + raw[offset+1:]
        self.convert_fixture(bad, {}, True)
        self.convert_fixture(raw[:-1], {}, True)
        self.convert_fixture(raw + b"trailing", {}, True)

    def test_header_rejections_before_decoder(self):
        raw = synthetic([("safe.txt", b"fixture")])
        member = 20
        size = struct.unpack_from("<H", raw, member+5)[0]
        body = raw[member+7:member+size]
        tail = raw[member+size:]
        for invalid in (
            raw[:7] + block4(0x73, 9, bytes(6)) + raw[20:],
            raw[:7] + block4(0x73, 0x88, bytes(6)) + raw[20:],
            raw[:20] + bytes([raw[20] ^ 1]) + raw[21:],
            raw[:20] + block4(0x75, 0) + raw[20:],
            raw[:member] + block4(0x74, 0x9000, body + b"x") + tail,
            raw[:member] + block4(0x74, 0x8000, body[:4] + struct.pack("<I", 67108865) + body[8:]) + tail,
        ):
            with patch.object(solid_reader, "reader") as decoder:
                self.convert_fixture(invalid, {}, True)
                decoder.assert_not_called()
        for flags, data in [
            (0x8100, body), (0x8004, body), (0x8001, body),
            (0x8010, body), (0x8200, body),
            (0x8000, body[:21] + struct.pack("<I", 0o120777) + body[25:]),
        ]:
            with patch.object(solid_reader, "reader") as decoder:
                self.convert_fixture(raw[:member] + block4(0x74, flags, data) + tail, {}, True)
                decoder.assert_not_called()
        for name in ("../escape", "/absolute", "C:/file", "bad//path", "ä.txt"):
            with patch.object(solid_reader, "reader") as decoder:
                self.convert_fixture(synthetic([(name, b"fixture")]), {}, True)
                decoder.assert_not_called()

    def test_shared_zip_path_and_non_solid_contract(self):
        sha = hashlib.sha256(b"fixture").hexdigest()
        self.convert_fixture(synthetic([("Folder", None), ("Folder/a.txt", b"fixture")]), {"Folder/a.txt": sha})
        self.convert_fixture(synthetic([("A", b"x"), ("a", b"y")]), {}, True)
        self.convert_fixture(rar4([("fixture.txt", b"fixture")]), {"fixture.txt": sha})
        self.convert_fixture(rar5([("fixture.txt", b"fixture")]), {"fixture.txt": sha})

    def test_protocol_mismatch_truncation_and_trailing(self):
        record = (False, 1, 0, "a.txt")
        good = bytes([1]) + struct.pack("<HQ", 5, 1) + b"a.txtx" + bytes(1)
        for data in (good[:-1], good+b"x", bytes([2])+good[1:],
                     good[:1]+struct.pack("<HQ", 5, 2)+good[11:],
                     good[:11]+b"b.txt"+good[16:],
                     good[:1]+struct.pack("<HQ", 1025, 1)+good[11:],
                     good[:-2]):
            with self.assertRaises(convert.Rejected):
                for entry in solid_reader.entries(io.BytesIO(data), [record]):
                    list(entry.get_blocks(64))
        [entry] = list(solid_reader.entries(io.BytesIO(bytes([2])+struct.pack("<HQ",1,0)+b"d"+bytes(1)),
                                           [(True,0,0,"d")]))
        self.assertTrue(entry.isdir)

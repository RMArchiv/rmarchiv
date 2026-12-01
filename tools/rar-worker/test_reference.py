"""Offline tests of pinned public libarchive regression fixtures (not vendored)."""
import binascii
import hashlib
import io
import logging
from pathlib import Path
import struct
import tempfile
import unittest
import zipfile

from libarchive.exception import ArchiveError
from test_convert import block4

import convert


FIXTURES = Path("/fixtures")
REFERENCES = {
    "test_read_format_rar5_compressed.rar.uu":
        "29cbcf492b4f51ee48521632014f4301de6b591bb4e2c824220247695d512ba2",
    "test_read_format_rar5_multiple_files_solid.rar.uu":
        "bd9fabd90fbbaef31692d7aa3917cfa02ebe88a83d9b97058c86ca1d8c3b1ac8",
    "test_read_format_rar_multi_lzss_blocks.rar.uu":
        "90ce058d23082646c5500b888bf3569ab60c4e804536b97b1092b1d51ce6fb65",
    "test_read_format_rar_compress_normal.rar.uu":
        "c21886db231eb21bf948afe7636ceb94e6d4fd7e710936d53d50d019a3ff243b",
}


def fixture(name):
    with (FIXTURES / name).open('rb') as handle:
        raw = handle.read(1024 * 1024 + 1)
    if len(raw) > 1024 * 1024 or hashlib.sha256(raw).hexdigest() != REFERENCES[name]:
        raise AssertionError("Unexpected upstream fixture digest")
    lines = raw.splitlines()
    if not lines[0].startswith(b"begin ") or lines[-1] != b"end":
        raise AssertionError("Unexpected fixture encoding")
    return b"".join(binascii.a2b_uu(line) for line in lines[1:-1] if line)


def expected_numbers(magic, length):
    # The upstream test data is a deterministic sequence of LE32 integers.
    return b"".join(struct.pack("<I", max(0, k*k - 3*k + 1 + magic))
                    for k in range(1, length // 4 + 1))


class ReferenceConversionTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        logger = logging.getLogger("libarchive")
        logger.handlers = [convert.RejectWarnings()]
        logger.propagate = False
        logger.setLevel(logging.WARNING)

    def convert_reference(self, name, inspect, raw=None):
        raw = fixture(name) if raw is None else raw
        with tempfile.TemporaryDirectory() as work:
            source = Path(work) / "source.rar"
            source.write_bytes(raw)
            source.chmod(0o440)
            output = Path(work) / "output"
            output.mkdir()
            receipt = convert.convert(source, output)
            self.assertEqual(source.read_bytes(), raw)
            self.assertEqual(receipt["source_sha256"], hashlib.sha256(raw).hexdigest())
            self.assertEqual(receipt["derived_sha256"], convert.digest(output / "result" / "derived.zip"))
            with zipfile.ZipFile(output / "result" / "derived.zip") as archive:
                inspect(archive)

    def test_rar4_solid_reference_is_explicitly_refused(self):
        # Public 221-byte fixture from rarfile, pinned separately from the
        # libarchive fixtures. The second member depends on the first.
        with (FIXTURES / "rar3-solid.rar").open("rb") as handle:
            raw = handle.read(222)
        self.assertEqual(len(raw), 221)
        self.assertEqual(hashlib.sha256(raw).hexdigest(),
                         "0944932546b994f282cdb3ac724112c312d406b4c1aecfe1eaf9e734e8f96aa2")
        with tempfile.TemporaryDirectory() as work:
            source = Path(work) / "source.rar"
            source.write_bytes(raw)
            output = Path(work) / "output"
            output.mkdir()
            # Record actual native support, separately from application
            # policy. If the library gains support, review this test.
            import libarchive
            decoded = 0
            with self.assertRaisesRegex(ArchiveError, "RAR solid archive support unavailable"):
                with libarchive.file_reader(str(source), format_name="rar") as archive:
                    for index, entry in enumerate(archive):
                        data = b"".join(entry.get_blocks())
                        self.assertEqual(index, 0)
                        self.assertEqual(entry.pathname, "stest1.txt")
                        self.assertEqual(len(data), 2048)
                        self.assertEqual(binascii.crc32(data), 0xc5b7e6a2)
                        decoded += 1
            self.assertEqual(decoded, 1)
            with self.assertRaisesRegex(convert.Rejected, "^RAR4 solid archives are not supported$"):
                convert.convert(source, output)
            self.assertEqual(list(output.iterdir()), [])
            self.assertEqual(source.read_bytes(), raw)

    def test_rar5_compressed(self):
        def inspect(archive):
            self.assertEqual(archive.namelist(), ["test.bin"])
            self.assertEqual(archive.read("test.bin"), expected_numbers(0, 1200))
        self.convert_reference("test_read_format_rar5_compressed.rar.uu", inspect)

    def test_rar5_solid(self):
        def inspect(archive):
            self.assertEqual(archive.namelist(), [f"test{i}.bin" for i in range(1, 5)])
            for i in range(1, 5):
                self.assertEqual(archive.read(f"test{i}.bin"), expected_numbers(i, 4096))
        self.convert_reference("test_read_format_rar5_multiple_files_solid.rar.uu", inspect)

    def test_compressed_rar5_corruption_leaves_no_derivative(self):
        raw = fixture("test_read_format_rar5_compressed.rar.uu")
        handle = io.BytesIO(raw)
        handle.seek(len(convert.RAR5) + 4)
        main_length = convert.vint(handle)
        handle.seek(main_length + 4, io.SEEK_CUR)
        file_length = convert.vint(handle)
        handle.seek(file_length, io.SEEK_CUR)
        offset = handle.tell() + 10
        damaged = raw[:offset] + bytes([raw[offset] ^ 0xff]) + raw[offset+1:]
        with tempfile.TemporaryDirectory() as work:
            source = Path(work) / "source.rar"
            source.write_bytes(damaged)
            output = Path(work) / "output"
            output.mkdir()
            with self.assertRaises((convert.Rejected, ArchiveError)):
                convert.convert(source, output)
            self.assertEqual(list(output.iterdir()), [])
            self.assertEqual(source.read_bytes(), damaged)

    def test_rar4_compressed_single_member(self):
        name = "test_read_format_rar_compress_normal.rar.uu"
        raw = fixture(name)
        # Keep the original compressed first record in a synthetic standalone
        # archive. The full upstream archive deliberately also contains a link.
        main_offset = len(convert.RAR4)
        file_offset = main_offset + struct.unpack_from("<H", raw, main_offset + 5)[0]
        self.assertEqual(raw[file_offset + 2], 0x74)
        header_size = struct.unpack_from("<H", raw, file_offset + 5)[0]
        packed, expanded = struct.unpack_from("<II", raw, file_offset + 7)
        self.assertLess(packed, expanded)
        self.assertEqual(expanded, 20111)
        end = file_offset + header_size + packed
        standalone = raw[:end] + block4(0x7b, 0)
        def inspect(archive):
            self.assertEqual(archive.namelist(), ["LibarchiveAddingTest.html"])
            data = archive.read("LibarchiveAddingTest.html")
            self.assertEqual(len(data), 20111)
            self.assertTrue(data.endswith(b"</BODY>\n</HTML>"))
        self.convert_reference(name, inspect, standalone)

    def test_rar4_multi_lzss(self):
        # #477: the upstream multi-block fixture repeats the 20111-byte
        # HTML reference. Verify every expanded byte, not just the suffix.
        raw = fixture("test_read_format_rar_compress_normal.rar.uu")
        main_offset = len(convert.RAR4)
        file_offset = main_offset + struct.unpack_from("<H", raw, main_offset + 5)[0]
        header_size = struct.unpack_from("<H", raw, file_offset + 5)[0]
        packed = struct.unpack_from("<I", raw, file_offset + 7)[0]
        standalone = raw[:file_offset + header_size + packed] + block4(0x7b, 0)
        expected = []
        self.convert_reference("test_read_format_rar_compress_normal.rar.uu",
                               lambda archive: expected.append(archive.read("LibarchiveAddingTest.html")),
                               standalone)
        self.assertEqual(len(expected[0]), 20111)
        def inspect(archive):
            self.assertEqual(archive.namelist(), ["multi_lzss_blocks_test.txt"])
            data = archive.read("multi_lzss_blocks_test.txt")
            self.assertEqual(len(data), 20131111)
            self.assertEqual(data, expected[0] * 1001)
            self.assertEqual(binascii.crc32(data), 1805784432)
        self.convert_reference("test_read_format_rar_multi_lzss_blocks.rar.uu", inspect)

    def test_compressed_rar4_multi_lzss_corruption_leaves_no_derivative(self):
        raw = fixture("test_read_format_rar_multi_lzss_blocks.rar.uu")
        main_offset = len(convert.RAR4)
        file_offset = main_offset + struct.unpack_from("<H", raw, main_offset + 5)[0]
        self.assertEqual(raw[file_offset + 2], 0x74)
        header_size = struct.unpack_from("<H", raw, file_offset + 5)[0]
        packed = struct.unpack_from("<I", raw, file_offset + 7)[0]
        self.assertGreater(packed, 100)
        offset = file_offset + header_size + packed // 2
        damaged = raw[:offset] + bytes([raw[offset] ^ 0xff]) + raw[offset+1:]
        with tempfile.TemporaryDirectory() as work:
            source = Path(work) / "source.rar"
            source.write_bytes(damaged)
            output = Path(work) / "output"
            output.mkdir()
            with self.assertRaises((convert.Rejected, ArchiveError)):
                convert.convert(source, output)
            self.assertEqual(list(output.iterdir()), [])
            self.assertEqual(source.read_bytes(), damaged)

"""Synthetic archives only; real RAR4/RAR5 stored members, no external fixtures."""
import hashlib
import importlib.util
import logging
from pathlib import Path
import struct
import tempfile
import unittest
from unittest.mock import patch
import zipfile
import zlib

import convert


def block4(kind, flags, body=b""):
    header = struct.pack("<BHH", kind, flags, 7 + len(body)) + body
    return struct.pack("<H", zlib.crc32(header) & 0xFFFF) + header


def rar4(entries):
    data = convert.RAR4 + block4(0x73, 0, b"\0" * 6)
    for name, content in entries:
        directory = content is None
        content = b"" if directory else content
        name = name.encode("utf-8")
        body = struct.pack("<IIBIIBBHI", len(content), len(content), 3,
                           zlib.crc32(content), 0x50210000, 20, 0x30,
                           len(name), 0o040755 if directory else 0o100644) + name
        data += block4(0x74, 0x80e0 if directory else 0x8000, body) + content
    return data + block4(0x7B, 0)


def vint(value):
    out = bytearray()
    while value >= 128:
        out.append((value & 127) | 128)
        value >>= 7
    out.append(value)
    return bytes(out)


def block5(body):
    header = vint(len(body)) + body
    return struct.pack("<I", zlib.crc32(header)) + header


def rar5(entries):
    data = convert.RAR5 + block5(b"\x01\x00\x00")
    for name, content in entries:
        directory = content is None
        content = b"" if directory else content
        name = name.encode("utf-8")
        body = (b"\x02\x02" + vint(len(content)) + bytes([5 if directory else 4])
                + vint(len(content)) + vint(0o040755 if directory else 0o100644)
                + struct.pack("<I", zlib.crc32(content))
                + b"\x00\x01" + vint(len(name)) + name)
        data += block5(body) + content
    return data + block5(b"\x05\x00\x00")


class PathValidationTest(unittest.TestCase):
    def test_rejects_unsafe_member_names(self):
        for name in ("../outside", "folder/../../outside", "/absolute",
                     "C:/absolute", "a\\b", "a//b", "a/./b", "a\0b",
                     "a\nb", "x" * 1025, "/".join(["a"] * 33), b"\xff"):
            with self.subTest(name=name), self.assertRaises(convert.Rejected):
                convert.validate_name(name, False)
        self.assertEqual(convert.validate_name("Game/RPG_RT.ldb", False), "Game/RPG_RT.ldb")
        self.assertEqual(convert.validate_name("Game/", True), "Game")

    def test_real_main_headers_and_volume_rejection(self):
        with tempfile.TemporaryDirectory() as work:
            source = Path(work) / "source.rar"
            entries = [("fixture", b"fixture")]
            for raw, expected in [(rar4(entries),"rar"), (rar5(entries),"rar5")]:
                source.write_bytes(raw)
                self.assertEqual(convert.source_format(source), expected)
            for raw in [
                convert.RAR4 + block4(0x73, 1, b"\0" * 6),
                convert.RAR4 + block4(0x73, 0x80, b"\0" * 6),
                convert.RAR5 + block5(b"\x01\x00\x01"),
                convert.RAR5 + block5(b"\x01\x00\x02"),
                convert.RAR5 + block5(b"\x01\x08\x00"),
                convert.RAR5 + block5(b"\x01\x05\x10\x00"),
                convert.RAR5 + block5(b"\x04\x00\x00"),
                convert.RAR4,
                b"not a RAR",
            ]:
                source.write_bytes(raw)
                with self.assertRaises(convert.Rejected):
                    convert.source_format(source)

    def test_rar4_solid_flags_refused_before_decoder(self):
        with tempfile.TemporaryDirectory() as work:
            source = Path(work) / "source.rar"
            raw = rar4([("fixture", b"fixture")])
            main = len(convert.RAR4)
            member = main + struct.unpack_from("<H", raw, main+5)[0]
            # Archive-wide solid flag with a valid header CRC.
            flagged = raw[:main] + block4(0x73, 0x0008, b"\0" * 6) + raw[member:]
            source.write_bytes(flagged)
            with self.assertRaisesRegex(convert.Rejected, "^RAR4 solid archives are not supported$"):
                convert.source_format(source)
            with self.assertRaisesRegex(convert.Rejected, "^RAR4 solid archives are not supported$"):
                convert.integrity_manifest(source, "rar", len(flagged))
            # A member-level solid flag must also fail when the main flag
            # is absent, even for an otherwise valid stored-member fixture.
            size = struct.unpack_from("<H", raw, member+5)[0]
            flagged = (raw[:member] + block4(0x74, 0x8010, raw[member+7:member+size])
                       + raw[member+size:])
            source.write_bytes(flagged)
            self.assertEqual(convert.source_format(source), "rar")
            with self.assertRaisesRegex(convert.Rejected, "^RAR4 solid entries are not supported$"):
                convert.integrity_manifest(source, "rar", len(flagged))
            output = Path(work) / "output"
            output.mkdir()
            with patch("libarchive.file_reader") as decoder:
                with self.assertRaisesRegex(convert.Rejected, "^RAR4 solid entries are not supported$"):
                    convert.convert(source, output)
                decoder.assert_not_called()
            self.assertEqual(list(output.iterdir()), [])
            self.assertEqual(source.read_bytes(), flagged)

    def test_fingerprint_rejects_links(self):
        with tempfile.TemporaryDirectory() as work:
            target = Path(work) / "target"
            target.write_bytes(b"fixture")
            link = Path(work) / "link"
            link.symlink_to(target)
            with self.assertRaises(convert.Rejected):
                convert.fingerprint(link)
            self.assertEqual(convert.digest(target), hashlib.sha256(b"fixture").hexdigest())


class PrivateStageTest(unittest.TestCase):
    def test_normal_failure_cleans_only_generated_files(self):
        with tempfile.TemporaryDirectory() as work:
            output = Path(work)
            with self.assertRaisesRegex(convert.Rejected, "synthetic failure"):
                with convert.private_stage(output) as stage:
                    (stage / "derived.zip").write_bytes(b"partial")
                    (stage / "receipt.json").write_bytes(b"partial")
                    raise convert.Rejected("synthetic failure")
            self.assertEqual(list(output.iterdir()), [])

    def test_failure_unlinks_symlinks_without_touching_target(self):
        with tempfile.TemporaryDirectory() as work:
            root = Path(work)
            output = root / "output"
            output.mkdir()
            outside = root / "sentinel"
            outside.write_bytes(b"unchanged")
            outside.chmod(0o600)
            before = outside.stat()
            with self.assertRaisesRegex(convert.Rejected, "synthetic failure"):
                with convert.private_stage(output) as stage:
                    (stage / "derived.zip").symlink_to(outside)
                    (stage / "receipt.json").symlink_to(root)
                    raise convert.Rejected("synthetic failure")
            self.assertEqual(list(output.iterdir()), [])
            self.assertEqual(outside.read_bytes(), b"unchanged")
            self.assertEqual(outside.stat().st_mode, before.st_mode)

    def test_unknown_tree_and_replaced_stage_are_not_traversed(self):
        with tempfile.TemporaryDirectory() as work:
            root = Path(work)
            output = root / "output"
            output.mkdir()
            outside = root / "sentinel"
            outside.mkdir()
            (outside / "derived.zip").write_bytes(b"unchanged")
            with self.assertRaisesRegex(convert.Rejected, "cleanup incomplete"):
                with convert.private_stage(output) as stage:
                    unknown = stage / "unknown"
                    unknown.mkdir()
                    (unknown / "link").symlink_to(outside)
                    raise convert.Rejected("synthetic failure")
            self.assertTrue((unknown / "link").is_symlink())
            self.assertEqual((outside / "derived.zip").read_bytes(), b"unchanged")
            with self.assertRaisesRegex(convert.Rejected, "directory changed"):
                with convert.private_stage(output) as stage:
                    moved = stage.with_name("moved")
                    stage.rename(moved)
                    stage.symlink_to(outside, target_is_directory=True)
                    raise convert.Rejected("synthetic failure")
            self.assertTrue(stage.is_symlink())
            self.assertTrue(moved.is_dir())
            self.assertEqual((outside / "derived.zip").read_bytes(), b"unchanged")

    def test_successful_rename_keeps_complete_result(self):
        with tempfile.TemporaryDirectory() as work:
            output = Path(work)
            with convert.private_stage(output) as stage:
                (stage / "derived.zip").write_bytes(b"complete")
                (stage / "receipt.json").write_bytes(b"receipt")
                stage.rename(output / "result")
            self.assertEqual(list(output.iterdir()), [output / "result"])
            self.assertEqual((output / "result" / "derived.zip").read_bytes(), b"complete")
            self.assertEqual((output / "result" / "receipt.json").read_bytes(), b"receipt")


class RarConversionTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        # Deliberately fail (not skip) if the real decoder is absent.
        if importlib.util.find_spec("libarchive") is None:
            raise RuntimeError("Real libarchive decoder is required for conversion tests")
        logger = logging.getLogger("libarchive")
        logger.handlers = [convert.RejectWarnings()]
        logger.propagate = False
        logger.setLevel(logging.WARNING)

    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        self.source = self.root / "source.rar"
        self.output = self.root / "output"
        self.output.mkdir()
        self.entries = [("Game/RPG_RT.ldb", b"fixture database"),
                        ("Game/RPG_RT.lmt", b"fixture tree"),
                        ("Game/Picture/fixture.png", b"fixture image"),
                        ("Game/empty.txt", b"")]

    def check_conversion(self, original, format_name):
        self.source.write_bytes(original)
        self.source.chmod(0o440)
        receipt = convert.convert(self.source, self.output)
        result = self.output / "result"
        self.assertEqual(receipt["source_format"], format_name)
        self.assertEqual(receipt["source_sha256"], hashlib.sha256(original).hexdigest())
        self.assertEqual(receipt["derived_sha256"], convert.digest(result / "derived.zip"))
        self.assertEqual(receipt["files"], len(self.entries))
        self.assertEqual(receipt["expanded_bytes"], sum(len(data) for _, data in self.entries))
        self.assertEqual(self.source.read_bytes(), original)
        self.assertEqual(sorted(p.name for p in self.output.iterdir()), ["result"])
        with zipfile.ZipFile(result / "derived.zip") as archive:
            self.assertEqual(set(archive.namelist()), {name for name, _ in self.entries})
            for name, data in self.entries:
                self.assertEqual(archive.read(name), data)
                self.assertEqual((archive.getinfo(name).external_attr >> 16) & 0o777, 0o640)
        with self.assertRaises(convert.Rejected):
            convert.convert(self.source, self.output)
        self.assertEqual(receipt["derived_sha256"], convert.digest(result / "derived.zip"))

    def test_real_rar4_roundtrip(self):
        self.check_conversion(rar4(self.entries), "rar")

    def test_real_rar5_roundtrip(self):
        self.check_conversion(rar5(self.entries), "rar5")

    def test_collision_and_corruption_leave_no_result(self):
        fixtures = [
            rar4(self.entries + [("Game/Picture/FIXTURE.png", b"collision")]),
            rar4(self.entries + [("../outside", b"outside")]),
            rar4(self.entries + [("Game", b"conflict")]),
            rar4(self.entries).replace(b"fixture database", b"corrupt database"),
            rar5(self.entries).replace(b"fixture database", b"corrupt database"),
            rar5(self.entries + [("game/Picture/other.png", b"ambiguous")]),
            rar5(self.entries + [("../outside", b"outside")]),
            b"not a RAR",
        ]
        for index, fixture in enumerate(fixtures):
            with self.subTest(case=index, length=len(fixture)):
                self.source.write_bytes(fixture)
                output = self.root / f'case-{index}'
                output.mkdir()
                with self.assertRaises(Exception):
                    convert.convert(self.source, output)
                self.assertEqual(list(output.iterdir()), [])
                self.assertEqual(self.source.read_bytes(), fixture)
        self.assertFalse((self.root / "outside").exists())

    def test_independent_integrity_manifest_rejects_bad_headers_and_truncation(self):
        for builder, format_name in [(rar4, "rar"), (rar5, "rar5")]:
            raw = builder(self.entries)
            self.source.write_bytes(raw)
            self.assertEqual(convert.integrity_manifest(self.source, format_name, len(raw)), [
                (False, len(data), zlib.crc32(data)) for _, data in self.entries
            ])
            offset = len(builder([])) - (len(block4(0x7b, 0)) if format_name == "rar"
                                         else len(block5(b"\x05\x00\x00")))
            # Damage the first file-header CRC, truncate the end, append junk.
            invalid = [raw[:offset] + bytes([raw[offset] ^ 1]) + raw[offset+1:],
                       raw[:-1], raw + b"trailing"]
            for index, fixture in enumerate(invalid):
                with self.subTest(format=format_name, case=index):
                    self.source.write_bytes(fixture)
                    with self.assertRaises(convert.Rejected):
                        convert.convert(self.source, self.output)
                    self.assertEqual(list(self.output.iterdir()), [])
                    self.assertEqual(self.source.read_bytes(), fixture)

    def test_rar5_without_data_crc_is_rejected(self):
        name, data = b"fixture", b"unverified"
        body = (b"\x02\x02" + vint(len(data)) + b"\x00" + vint(len(data))
                + vint(0o100644) + b"\x00\x01" + vint(len(name)) + name)
        raw = (convert.RAR5 + block5(b"\x01\x00\x00") + block5(body)
               + data + block5(b"\x05\x00\x00"))
        self.source.write_bytes(raw)
        with self.assertRaisesRegex(convert.Rejected, "lacks required CRC32"):
            convert.convert(self.source, self.output)
        self.assertEqual(list(self.output.iterdir()), [])
        self.assertEqual(self.source.read_bytes(), raw)

    def test_explicit_directories_and_conflicts(self):
        for builder in (rar4, rar5):
            for index, entries in enumerate([
                [("Game", None), ("Game/Picture", None), *self.entries],
                [("Game", None), ("game/Picture", None), *self.entries],
                [("Game", None), ("Game", None), *self.entries],
                [("Game", None), ("Game", b"conflict"), *self.entries],
            ]):
                with self.subTest(format=builder.__name__, case=index):
                    output = self.root / f"{builder.__name__}-{index}"
                    output.mkdir()
                    raw = builder(entries)
                    self.source.write_bytes(raw)
                    if index:
                        with self.assertRaises(convert.Rejected):
                            convert.convert(self.source, output)
                        self.assertEqual(list(output.iterdir()), [])
                    else:
                        receipt = convert.convert(self.source, output)
                        self.assertEqual(receipt["files"], len(self.entries))
                        with zipfile.ZipFile(output / "result" / "derived.zip") as archive:
                            self.assertEqual(archive.namelist(), [name for name, _ in self.entries])
                            for name, data in self.entries:
                                self.assertEqual(archive.read(name), data)
                    self.assertEqual(self.source.read_bytes(), raw)

    def test_unsupported_service_headers_fail_closed(self):
        raw4 = rar4(self.entries)
        raw5 = rar5(self.entries)
        cases = [
            raw4[:-len(block4(0x7b, 0))] + block4(0x7a, 0) + block4(0x7b, 0),
            raw5[:-len(block5(b"\x05\x00\x00"))] + block5(b"\x03\x00") + block5(b"\x05\x00\x00"),
            raw5[:-len(block5(b"\x05\x00\x00"))] + block5(b"\x03\x04") + block5(b"\x05\x00\x00"),
        ]
        for raw in cases:
            self.source.write_bytes(raw)
            with self.assertRaises(convert.Rejected):
                convert.convert(self.source, self.output)
            self.assertEqual(list(self.output.iterdir()), [])
            self.assertEqual(self.source.read_bytes(), raw)

    def test_limits_before_publication(self):
        self.source.write_bytes(rar4(self.entries))
        for setting, value in [("MAX_MEMBER", 2), ("MAX_TOTAL", 20),
                               ("MAX_MEMBERS", 1), ("MAX_DIRECTORIES", 1),
                               ("MAX_INPUT", 2)]:
            with self.subTest(setting=setting), patch.object(convert, setting, value):
                with self.assertRaises(convert.Rejected):
                    convert.convert(self.source, self.output)
                self.assertEqual(list(self.output.iterdir()), [])

    def test_deterministic_zip_and_receipt(self):
        raw = rar4(self.entries)
        self.source.write_bytes(raw)
        first = convert.convert(self.source, self.output)
        second_output = self.root / "second-output"
        second_output.mkdir()
        second = convert.convert(self.source, second_output)
        self.assertEqual(first, second)
        self.assertEqual((self.output / "result" / "derived.zip").read_bytes(),
                         (second_output / "result" / "derived.zip").read_bytes())
        self.assertEqual(self.source.read_bytes(), raw)

    def test_output_must_be_empty(self):
        self.source.write_bytes(rar4(self.entries))
        existing = self.output / "existing"
        existing.write_bytes(b"retain")
        with self.assertRaises(convert.Rejected):
            convert.convert(self.source, self.output)
        self.assertEqual(existing.read_bytes(), b"retain")


if __name__ == "__main__":
    unittest.main()

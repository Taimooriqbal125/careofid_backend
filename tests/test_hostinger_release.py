import hashlib
import importlib.util
import json
from pathlib import Path
import tempfile
import unittest

ROOT = Path(__file__).resolve().parent.parent
SPEC = importlib.util.spec_from_file_location("hostinger_release", ROOT / "bin/build-hostinger-release.py")
MODULE = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(MODULE)


class MigrationReleaseTest(unittest.TestCase):
    def test_lf_and_crlf_checkouts_match_every_existing_server_checksum(self):
        expected = json.loads((ROOT / ".hostinger/migration-checksums.json").read_text())
        for crlf in (False, True):
            with self.subTest(crlf=crlf), tempfile.TemporaryDirectory() as directory:
                destination = Path(directory)
                for name in expected:
                    content = (ROOT / "database/migrations" / name).read_bytes().replace(b"\r\n", b"\n")
                    if crlf:
                        content = content.replace(b"\n", b"\r\n")
                    (destination / name).write_bytes(content)
                MODULE.prepare_migrations(destination, expected)
                actual = {path.name: hashlib.sha256(path.read_bytes()).hexdigest() for path in destination.glob("*.php")}
                self.assertEqual(expected, actual)

    def test_real_sql_change_or_deleted_migration_is_rejected(self):
        original = b"<?php\r\nreturn 'CREATE TABLE original';\r\n"
        expected = {"202601010001_example.php": hashlib.sha256(original).hexdigest()}
        with tempfile.TemporaryDirectory() as directory:
            path = Path(directory) / next(iter(expected))
            path.write_bytes(original.replace(b"original", b"changed"))
            with self.assertRaisesRegex(ValueError, "content changed"):
                MODULE.prepare_migrations(Path(directory), expected)
            path.unlink()
            with self.assertRaisesRegex(ValueError, "missing"):
                MODULE.prepare_migrations(Path(directory), expected)

    def test_new_migrations_have_consistent_lf_endings(self):
        with tempfile.TemporaryDirectory() as directory:
            path = Path(directory) / "202701010001_new.php"
            path.write_bytes(b"<?php\r\nreturn 1;\r\n")
            MODULE.prepare_migrations(Path(directory), {})
            self.assertEqual(b"<?php\nreturn 1;\n", path.read_bytes())


if __name__ == "__main__":
    unittest.main()

import subprocess
import sys
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
EXAMPLE = ROOT / "examples" / "storage-growth"
EARLIER = EXAMPLE / "earlier.json"
LATER = EXAMPLE / "later.json"
EXPECTED = (
    "Elapsed: 1 day, 0:00:00 (compare snapshots from the SAME site)\n"
    "Table\tEarlier bytes\tLater bytes\tChange\n"
    "actionscheduler_actions\t100663296\t100663296\t+0.00 MiB\n"
    "actionscheduler_claims\t32768\tunknown\tunknown\n"
    "actionscheduler_groups\t32768\t32768\t+0.00 MiB\n"
    "actionscheduler_logs\t251658240\t325058560\t+70.00 MiB\n"
    "Database metadata estimates may lag and do not measure physical disk reclamation.\n"
)


def run_cli(earlier, later):
    return subprocess.run(
        [sys.executable, str(ROOT / "tools" / "compare.py"), str(earlier), str(later)],
        capture_output=True, text=True, check=False,
    )


class ExampleCliTests(unittest.TestCase):
    def test_example_output_matches_preview(self):
        result = run_cli(EARLIER, LATER)
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertEqual(result.stdout, EXPECTED)
        self.assertIn("```text\n" + EXPECTED + "```", (EXAMPLE / "README.md").read_text(encoding="utf-8"))

    def test_reverse_and_equal_times_rejected(self):
        for earlier, later in ((LATER, EARLIER), (EARLIER, EARLIER)):
            with self.subTest(earlier=earlier, later=later):
                result = run_cli(earlier, later)
                self.assertEqual(result.returncode, 2)
                self.assertIn("Second snapshot must be newer", result.stderr)


if __name__ == "__main__":
    unittest.main()

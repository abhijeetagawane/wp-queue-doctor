import importlib.util
import json
import tempfile
import unittest
from pathlib import Path

spec = importlib.util.spec_from_file_location("compare", Path(__file__).parents[1] / "tools" / "compare.py")
m = importlib.util.module_from_spec(spec)
spec.loader.exec_module(m)

class CompareTests(unittest.TestCase):
    def setUp(self):
        self.d = tempfile.TemporaryDirectory()
        self.a = Path(self.d.name) / "a.json"
        self.b = Path(self.d.name) / "b.json"
        self.a.write_text(json.dumps({"format":"wp-queue-doctor/1","captured_utc":"2026-12-24T00:00:00+00:00","tables":{"actions":{"data_bytes":100,"index_bytes":20},"logs":None}}))
        self.b.write_text(json.dumps({"format":"wp-queue-doctor/1","captured_utc":"2026-12-24T01:00:00+00:00","tables":{"actions":{"data_bytes":150,"index_bytes":20},"logs":{"data_bytes":50,"index_bytes":10}}}))
    def tearDown(self):
        self.d.cleanup()
    def test_growth(self):
        elapsed, rows = m.compare(self.a,self.b)
        self.assertEqual(elapsed.total_seconds(),3600)
        self.assertIn(("actions",120,170,50),rows)
    def test_missing_not_zero(self):
        self.assertIn(("logs",None,60,None),m.compare(self.a,self.b)[1])
    def test_reverse_date_rejected(self):
        with self.assertRaises(ValueError): m.compare(self.b,self.a)
    def test_invalid_format(self):
        self.a.write_text("{}")
        with self.assertRaises(ValueError): m.compare(self.a,self.b)
    def test_bad_bytes(self):
        self.assertIsNone(m.total({"data_bytes":-1,"index_bytes":0}))
        self.assertIsNone(m.total({"data_bytes":True,"index_bytes":0}))
        self.assertIsNone(m.total({"data_bytes":"10","index_bytes":20}))

if __name__ == "__main__":
    unittest.main()

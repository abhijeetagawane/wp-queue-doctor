#!/usr/bin/env python3
"""Compare two private WP Queue Doctor storage snapshots, locally."""
import argparse
import datetime as dt
import json
from pathlib import Path

def load(path):
    with Path(path).open(encoding="utf-8") as f:
        obj = json.load(f)
    if not isinstance(obj, dict) or obj.get("format") != "wp-queue-doctor/1" or not isinstance(obj.get("tables"), dict):
        raise ValueError("Not a WP Queue Doctor v1 snapshot")
    when = dt.datetime.fromisoformat(obj["captured_utc"].replace("Z", "+00:00"))
    if when.tzinfo is None:
        raise ValueError("Capture needs a timezone")
    return when, obj["tables"]

def total(row):
    if not isinstance(row, dict):
        return None
    data, index = row.get("data_bytes"), row.get("index_bytes")
    if any(type(v) is not int or v < 0 for v in (data, index)):
        return None
    return data + index

def compare(earlier, later):
    t1, a = load(earlier)
    t2, b = load(later)
    if t2 <= t1:
        raise ValueError("Second snapshot must be newer")
    results = []
    for name in sorted(set(a) | set(b)):
        before, after = total(a.get(name)), total(b.get(name))
        results.append((name, before, after, None if before is None or after is None else after - before))
    return t2-t1, results

def human(n):
    return "unknown" if n is None else f"{n / 1048576:+,.2f} MiB"

def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("earlier")
    p.add_argument("later")
    args = p.parse_args()
    try:
        elapsed, results = compare(args.earlier, args.later)
    except (OSError, KeyError, TypeError, ValueError) as exc:
        p.exit(2, f"Error: {exc}\n")
    print(f"Elapsed: {elapsed} (compare snapshots from the SAME site)")
    print("Table\tEarlier bytes\tLater bytes\tChange")
    for name, before, after, delta in results:
        print(f"{name}\t{before if before is not None else 'unknown'}\t{after if after is not None else 'unknown'}\t{human(delta)}")
    print("Database metadata estimates may lag and do not measure physical disk reclamation.")
if __name__ == "__main__":
    main()

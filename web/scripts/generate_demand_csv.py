#!/usr/bin/env python3
"""
Generate realistic dummy demand CSV based on dokumen.md Table 2.3 patterns.

Base demand 100-150, weekend dip -20%, seasonal sin wave, random noise +/-10,
occasional zeros (stockout illustration) per Table 2.3: 100,120,0,80,160.

Columns: date,demand (ISO YYYY-MM-DD, float) per docs/contracts/data.md.
Optional: --include-holiday adds is_holiday column for 2 holidays.

Usage:
  python3 generate_demand_csv.py --days 90 --output /tmp/demand-90d.csv
  python3 generate_demand_csv.py --days 60 --zeros 3 --output demand.csv
"""

import argparse
import csv
import math
import random
from datetime import datetime, timedelta


def generate(days: int, zeros: int, seed: int, include_holiday: bool):
    random.seed(seed)
    end_date = datetime.now().date() - timedelta(days=1)
    start_date = end_date - timedelta(days=days - 1)

    rows = []
    zero_indices = set(random.sample(range(days), min(zeros, days)))

    for i in range(days):
        dt = start_date + timedelta(days=i)
        # Seasonal: 30-day cycle + weekday pattern for pi_day eq2.39
        day_of_year = dt.timetuple().tm_yday
        seasonal = 15 * math.sin(2 * math.pi * day_of_year / 30)
        weekday = dt.weekday()  # 0 Mon
        # Monday slightly higher, Weekend lower (pi_day proportions)
        weekday_factor = {0: 8, 1: 5, 2: 2, 3: 5, 4: 10, 5: -15, 6: -12}.get(weekday, 0)
        base = 120 + seasonal + weekday_factor + random.uniform(-10, 10)
        demand = max(0, round(base))

        if i in zero_indices:
            demand = 0

        row = {"date": dt.isoformat(), "demand": demand}
        if include_holiday:
            # Mark ~2 random days as holiday + weekends as not holiday (keep simple)
            row["is_holiday"] = 1 if random.random() < 0.02 else 0

        rows.append(row)

    return rows


def main():
    parser = argparse.ArgumentParser(description="Generate dummy demand CSV")
    parser.add_argument("--days", type=int, default=90, help="Number of days")
    parser.add_argument("--zeros", type=int, default=3, help="Number of zero-demand rows (stockout illustration)")
    parser.add_argument("--seed", type=int, default=42, help="Random seed")
    parser.add_argument("--output", type=str, default="/tmp/demand-90d.csv", help="Output CSV path")
    parser.add_argument("--include-holiday", action="store_true", help="Include is_holiday column")
    args = parser.parse_args()

    if args.days < 5:
        parser.error("Need at least 5 days per FastAPI validation")

    rows = generate(args.days, args.zeros, args.seed, args.include_holiday)

    with open(args.output, "w", newline="") as f:
        fieldnames = ["date", "demand"] + (["is_holiday"] if args.include_holiday else [])
        writer = csv.DictWriter(f, fieldnames=fieldnames)
        writer.writeheader()
        for r in rows:
            writer.writerow({k: r[k] for k in fieldnames})

    non_zero = sum(1 for r in rows if r["demand"] > 0)
    zero_count = sum(1 for r in rows if r["demand"] == 0)
    avg = sum(r["demand"] for r in rows) / len(rows) if rows else 0
    print(f"Generated {len(rows)} rows -> {args.output}")
    print(f"  non-zero: {non_zero}, zeros: {zero_count}, avg: {avg:.1f}")
    print(f"  range: {rows[0]['date']} to {rows[-1]['date']}")
    print(f"  pi_day hint: weekdays have different means for eq2.39 (not 1/7 equal)")


if __name__ == "__main__":
    main()

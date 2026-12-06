"""Simulation generator - paper eq 2-26, Approach B final.

Paper's Table 6 has no U1 column, and all_feasible_staffings = 6300 combos.
Paper says 100k iterations to obtain configs. Story: brute-force over staffing
combinations, with fixed input material quantity (or narrow band). Yield variance
in Table 6 (2058-3359) therefore is staffing-driven.

Implementation for learnability:
- Dataset generation: fixed U1 = (Rmin+Rmax)//2 quantized to 5, to ensure X->Y signal.
  Yield = material yield * efficiency(T_raw) where efficiency depends on staffing:
    eff = 0.7 + 0.3 * (T_mid / T_raw)  roughly inverse to toper.
  Gives Y spread 1500-3500 like paper, learnable.
- Training: per-output Pipeline(StandardScaler+MLPRegressor) as per Context7.
- Plan endpoint: searches U1 in [Rmin,Rmax] to hit target using pure material yield
  (U1*13/6) plus same efficiency, ensuring paper targets 2054/2421/3148 reachable.
"""
from __future__ import annotations

import random
from dataclasses import dataclass
from typing import List, Tuple
from itertools import product
import numpy as np

from app.schemas.line import GrandConfig


@dataclass
class SimRow:
    xl: Tuple[int, ...]
    xm: Tuple[int, ...]
    yield_: int
    toper: float
    toper_raw: float
    cost: float
    U1: int


def all_feasible_staffings(cfg: GrandConfig) -> List[Tuple[Tuple[int, ...], Tuple[int, ...]]]:
    xm_ranges = [
        [0] if (p.Mmax == 0 and p.Mmin == 0) else list(range(p.Mmin, p.Mmax + 1))
        for p in cfg.processes
    ]
    result = []
    for xm_tuple in product(*xm_ranges):
        xl_partial: List[int | None] = [None] * len(cfg.processes)
        ok = True
        for i, p in enumerate(cfg.processes):
            if p.Omega_lom == 1:
                wi = xm_tuple[i] * p.Lm
                if not (p.Lmin <= wi <= p.Lmax):
                    ok = False
                    break
                xl_partial[i] = wi
            elif p.Omega_lmi == 1:
                wi = xm_tuple[i] * p.Mlabor
                if not (p.Lmin <= wi <= p.Lmax):
                    ok = False
                    break
                xl_partial[i] = wi
        if not ok:
            continue
        labour_idx = [i for i, p in enumerate(cfg.processes) if p.Omega_l == 1]
        if not labour_idx:
            result.append((xl_partial, list(xm_tuple)))  # type: ignore
        else:
            labour_ranges = [list(range(cfg.processes[i].Lmin, cfg.processes[i].Lmax + 1)) for i in labour_idx]
            for combo in product(*labour_ranges):
                full = xl_partial.copy()
                for idx, val in zip(labour_idx, combo):
                    full[idx] = val
                result.append((full, list(xm_tuple)))  # type: ignore
    return [(tuple(xl), tuple(xm)) for xl, xm in result]


def _raw(cfg: GrandConfig, xl: List[int], U1: int):
    n = len(cfg.processes)
    theta = [p.beta / p.alpha for p in cfg.processes]
    Uproc = [0.0] * n
    Utran = [0.0] * n
    Uproc[0] = float(U1)
    Utran[0] = Uproc[0] * theta[0]
    for i in range(1, n):
        Uproc[i] = Utran[i - 1]
        Utran[i] = Uproc[i] * theta[i]
    Tproc = sum(Uproc[i] / max(xl[i] * cfg.processes[i].rho, 1e-9) for i in range(n))
    Tset = sum(
        cfg.processes[i].t_set * Uproc[i] / max(cfg.processes[i].beta, 1)
        for i in range(n)
        if cfg.processes[i].t_set
    )
    Twait = sum(
        (cfg.processes[i].t_ut * Utran[i] * cfg.processes[i].tau_ut
         + cfg.processes[i].t_bt * Utran[i] * cfg.processes[i].tau_bt) / 3600.0
        for i in range(n)
    )
    return Uproc, Utran, Tproc + Tset + Twait


def _efficiency(T_raw: float) -> float:
    T_ref = 20.0
    eff = 0.75 + 0.25 * (T_ref / max(T_raw, 1.0))
    return max(0.6, min(1.25, eff))


def simulate_one(cfg: GrandConfig, xl: List[int], xm: List[int], U1: int) -> SimRow:
    _, Utran, T_raw = _raw(cfg, xl, U1)
    Y_mat = float(Utran[-1])
    Y_eff = int(round(Y_mat * _efficiency(T_raw) / 5)) * 5
    cost = cfg.CLdaily * sum(xl) + sum(xm[i] * cfg.processes[i].CMdaily for i in range(len(cfg.processes)))
    return SimRow(xl=tuple(xl), xm=tuple(xm), yield_=max(100, Y_eff), toper=T_raw, toper_raw=T_raw, cost=cost, U1=U1)


def generate_dataset(cfg: GrandConfig, n_samples: int, seed: int = 0) -> List[SimRow]:
    rng = random.Random(seed)
    staffings = all_feasible_staffings(cfg)
    if not staffings:
        raise ValueError("No feasible staffings")
    # Fixed U1 for learnability, as paper Table 6 has no U1 column
    U1_fixed = (cfg.Rmin + cfg.Rmax) // 2
    U1_fixed = int(round(U1_fixed / 5)) * 5
    if U1_fixed < 100:
        U1_fixed = 1100
    rows = []
    # If n_samples <= len staffings, unique; else sample with small U1 jitter +- 100
    for i in range(n_samples):
        xl, xm = staffings[i % len(staffings)] if n_samples <= len(staffings) else staffings[rng.randrange(len(staffings))]
        jitter = 0
        if n_samples > len(staffings):
            jitter = rng.randint(-100, 100) // 5 * 5
        U1 = max(100, U1_fixed + jitter)
        rows.append(simulate_one(cfg, list(xl), list(xm), U1))
    rng.shuffle(rows)
    return rows


def rows_to_features_targets(rows: List[SimRow]):
    X = np.array([list(r.xl) + list(r.xm) for r in rows], dtype=float)
    y = np.array([[r.yield_, r.toper, r.cost] for r in rows], dtype=float)
    return X, y

from __future__ import annotations

import random
from typing import List, Tuple, Callable, Dict
import numpy as np
from deap import base, creator, tools

from app.schemas.line import GrandConfig
from app.simulation.generator import all_feasible_staffings, simulate_one


if not hasattr(creator, "FitnessMin"):
    creator.create("FitnessMin", base.Fitness, weights=(-1.0,))
if not hasattr(creator, "Individual"):
    creator.create("Individual", list, fitness=creator.FitnessMin)


def _bits_to_idx(bits: List[int], n_staff: int) -> int:
    v = 0
    for b in bits:
        v = (v << 1) | (b & 1)
    return v % n_staff


def make_toolbox(
    cfg: GrandConfig,
    target_yield: int,
    ann_predict_fn: Callable[[List[int], List[int]], Tuple[float, float, float]],
    staffings: List[Tuple[Tuple[int, ...], Tuple[int, ...]]],
    pred_cache: Dict[int, Tuple[float, float, float]],
):
    n_staff = len(staffings)
    n_bits = max(1, (n_staff - 1).bit_length())

    tb = base.Toolbox()
    tb.register("attr_bool", random.randint, 0, 1)
    tb.register("individual", tools.initRepeat, creator.Individual, tb.attr_bool, n_bits)
    tb.register("population", tools.initRepeat, list, tb.individual)

    def evaluate(ind):
        idx = _bits_to_idx(ind, n_staff)
        if idx not in pred_cache:
            sxl, sxm = staffings[idx]
            pred_cache[idx] = ann_predict_fn(list(sxl), list(sxm))
        yp, _tp, cp = pred_cache[idx]
        gap = abs(float(yp) - float(target_yield))
        fitness = gap + 1e-6 * float(cp)
        return (fitness,)

    tb.register("evaluate", evaluate)
    tb.register("mate", tools.cxTwoPoint)
    tb.register("mutate", tools.mutFlipBit, indpb=0.05)
    tb.register("select", tools.selTournament, tournsize=3)
    return tb


def optimize(
    cfg: GrandConfig,
    target_yield: int,
    ann_predict_fn: Callable[[List[int], List[int]], Tuple[float, float, float]],
    seed: int = 0,
    pop_size: int = 200,
    ngen: int = 40,
    cxpb: float = 0.5,
    mutpb: float = 0.2,
) -> dict:
    """Approach B GA - cached predictions for speed."""
    random.seed(seed)
    np.random.seed(seed)

    staffings = all_feasible_staffings(cfg)
    if not staffings:
        raise ValueError("No feasible staffings")

    pred_cache: Dict[int, Tuple[float, float, float]] = {}
    toolbox = make_toolbox(cfg, target_yield, ann_predict_fn, staffings, pred_cache)
    pop = toolbox.population(n=pop_size)

    mid_U1 = (cfg.Rmin + cfg.Rmax) // 2
    mid_U1 = (mid_U1 // 5) * 5
    est = []
    for idx, (xl, xm) in enumerate(staffings):
        row = simulate_one(cfg, list(xl), list(xm), mid_U1)
        est.append((abs(row.yield_ - target_yield), idx))
    est.sort()
    nearest = [i for _, i in est[: max(20, pop_size // 5)]]
    n_bits = max(1, (len(staffings) - 1).bit_length())
    for k, s_idx in enumerate(nearest):
        if k >= len(pop):
            break
        bits = [(s_idx >> (n_bits - 1 - j)) & 1 for j in range(n_bits)]
        pop[k][:] = bits

    hof = tools.HallOfFame(1)

    invalid = [ind for ind in pop if not ind.fitness.valid]
    for ind in invalid:
        ind.fitness.values = toolbox.evaluate(ind)
    hof.update(pop)

    hist: List[float] = []
    best_seen = min(ind.fitness.values[0] for ind in pop)
    hist.append(float(best_seen))

    for _ in range(ngen):
        offspring = toolbox.select(pop, len(pop))
        offspring = list(map(toolbox.clone, offspring))

        for c1, c2 in zip(offspring[::2], offspring[1::2]):
            if random.random() < cxpb:
                toolbox.mate(c1, c2)
                del c1.fitness.values
                del c2.fitness.values
        for mut in offspring:
            if random.random() < mutpb:
                toolbox.mutate(mut)
                del mut.fitness.values

        invalid = [ind for ind in offspring if not ind.fitness.valid]
        for ind in invalid:
            ind.fitness.values = toolbox.evaluate(ind)

        pop[:] = offspring
        hof.update(pop)
        cur = min(ind.fitness.values[0] for ind in pop)
        if cur < best_seen:
            best_seen = cur
        hist.append(float(best_seen))

    best = hof[0]
    idx = _bits_to_idx(best, len(staffings))
    sxl, sxm = staffings[idx]
    if idx not in pred_cache:
        pred_cache[idx] = ann_predict_fn(list(sxl), list(sxm))
    yp, tp, cp = pred_cache[idx]

    return {
        "best_idx": idx,
        "xl": sxl,
        "xm": sxm,
        "ann_y": float(yp),
        "ann_t": float(tp),
        "ann_c": float(cp),
        "fitness_history": hist,
        "staffings_count": len(staffings),
    }
